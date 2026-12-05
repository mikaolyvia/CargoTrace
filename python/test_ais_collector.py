#!/usr/bin/env python3
"""Unit and mock-WebSocket tests for python/ais_collector.py."""

import asyncio
import io
import json
import unittest
import urllib.error
from unittest.mock import patch

import websockets

import ais_collector
from ais_collector import CargoTraceAisCollector


class FakeHttpResponse:
    def __init__(self, status: int, body: dict):
        self.status = status
        self._raw = json.dumps(body).encode("utf-8")

    def read(self):
        return self._raw

    def __enter__(self):
        return self

    def __exit__(self, exc_type, exc_val, exc_tb):
        return False


class AisCollectorTest(unittest.TestCase):
    def setUp(self):
        self.collector = CargoTraceAisCollector(
            base_url="http://127.0.0.1:8000",
            email="operator@cargotrace.com",
            password="password",
        )

    def test_parses_open_waters_v1_event_frame_and_heading_511_fallback(self):
        raw = json.dumps({
            "type": "event",
            "time": "2026-12-04T09:00:28Z",
            "mmsi": 219836000,
            "msg_type": "PositionReport",
            "lat": -6.0912,
            "lon": 106.8901,
            "message": {
                "UserID": 219836000,
                "NavigationalStatus": 5,
                "Sog": 14.5,
                "Cog": 122.4,
                "TrueHeading": 511,
            },
        })

        parsed = self.collector.process_raw_ws_message(raw, {"219836000"})
        self.assertIsNotNone(parsed)
        self.assertEqual(parsed["mmsi"], "219836000")
        self.assertEqual(parsed["latitude"], -6.0912)
        self.assertEqual(parsed["longitude"], 106.8901)
        self.assertEqual(parsed["speed_knots"], 14.5)
        self.assertEqual(parsed["course_degrees"], 122.4)
        self.assertEqual(parsed["heading_degrees"], 122.4)  # Falls back to Cog when 511
        self.assertEqual(parsed["nav_status"], "5")
        self.assertEqual(self.collector.metrics["frames_received"], 1)
        self.assertEqual(self.collector.metrics["valid_positions_parsed"], 1)
        self.assertIsNotNone(self.collector.metrics["last_frame_at"])

    def test_parses_v0_position_report_and_geojson_feature(self):
        v0 = {
            "MessageType": "PositionReport",
            "MetaData": {"MMSI": 353083000, "time": "2026-12-04T09:01:00Z"},
            "Message": {
                "PositionReport": {
                    "UserID": 353083000,
                    "SOG": 15.1,
                    "COG": 343.7,
                    "TrueHeading": 342,
                    "Latitude": 47.6845,
                    "Longitude": -5.5668,
                    "NavigationalStatus": 0,
                }
            },
        }
        parsed_v0 = self.collector.normalize_ws_frame(v0)
        self.assertIsNotNone(parsed_v0)
        self.assertEqual(parsed_v0["mmsi"], "353083000")
        self.assertEqual(parsed_v0["heading_degrees"], 342.0)

        geojson = {
            "type": "Feature",
            "geometry": {"type": "Point", "coordinates": [4.1486, 51.9547]},
            "properties": {
                "mmsi": 355906000,
                "imo": 9703291,
                "sog": 0.0,
                "cog": 90.0,
                "heading": 92,
                "seen": "2026-12-04T09:02:00Z",
                "nav_status": 5,
            },
        }
        parsed_geo = self.collector.normalize_geojson_feature(geojson)
        self.assertIsNotNone(parsed_geo)
        self.assertEqual(parsed_geo["status"], "MOORED")
        self.assertEqual(parsed_geo["nav_status"], "5")

    def test_handles_invalid_and_control_frames_safely(self):
        mmsi_set = {"219836000"}

        # Malformed JSON
        self.assertIsNone(self.collector.process_raw_ws_message("{bad-json", mmsi_set))
        # Non-dict JSON
        self.assertIsNone(self.collector.process_raw_ws_message("[1, 2, 3]", mmsi_set))
        # Out-of-bounds coordinates (AIS 91/181 sentinel)
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({
            "type": "event", "time": "2026-12-04T09:00:00Z", "mmsi": 219836000, "lat": 91.0, "lon": 181.0
        }), mmsi_set))
        # Invalid MMSI
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({
            "type": "event", "time": "2026-12-04T09:00:00Z", "mmsi": 123456789, "lat": -6.1, "lon": 106.8
        }), mmsi_set))
        # Non-position ShipStaticData event
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({
            "type": "event", "time": "2026-12-04T09:00:00Z", "mmsi": 219836000, "msg_type": "ShipStaticData"
        }), mmsi_set))
        # Control frames (welcome, subscribed, error, ping)
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({
            "type": "welcome", "role": "anonymous", "limits": {"conns": 2, "mmsis": 10, "rate": 20}
        }), mmsi_set))
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({"type": "subscribed"}), mmsi_set))
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({"type": "error", "message": "bad"}), mmsi_set))
        self.assertIsNone(self.collector.process_raw_ws_message(json.dumps({"type": "ping"}), mmsi_set))

        self.assertEqual(self.collector.metrics["frames_received"], 9)
        self.assertEqual(self.collector.metrics["valid_positions_parsed"], 0)
        self.assertEqual(self.collector.metrics["invalid_or_ignored_frames"], 5)

    def test_sanctum_token_refreshes_on_401_and_retries_without_dropping_position(self):
        self.collector.token = "expired_token"
        calls = []

        def fake_urlopen(req, timeout=10):
            calls.append((req.full_url, req.get_header("Authorization")))
            if req.full_url.endswith("/api/integrations/vessel-positions") and len(calls) == 1:
                raise urllib.error.HTTPError(
                    req.full_url, 401, "Unauthorized", {}, io.BytesIO(b'{"message":"Unauthenticated."}')
                )
            if req.full_url.endswith("/api/login"):
                return FakeHttpResponse(200, {"data": {"token": "fresh_token_123"}})
            if req.full_url.endswith("/api/integrations/vessel-positions"):
                return FakeHttpResponse(201, {"data": {"validity_status": "LIVE", "propagated_shipments": 1}})
            raise AssertionError(f"Unexpected URL: {req.full_url}")

        payload = {
            "mmsi": "219836000",
            "latitude": -6.1,
            "longitude": 106.88,
            "ais_timestamp": "2026-12-04T09:05:00Z",
        }

        with patch("urllib.request.urlopen", side_effect=fake_urlopen):
            ok = self.collector.push_vessel_position(payload)

        self.assertTrue(ok)
        self.assertEqual(self.collector.token, "fresh_token_123")
        self.assertEqual(self.collector.metrics["token_refreshes"], 1)
        self.assertEqual(self.collector.metrics["positions_sent_success"], 1)
        self.assertEqual(len(calls), 3)

    def test_websocket_reconnect_exponential_backoff_and_ping_pong_with_mock_server(self):
        async def run_test():
            connection_attempts = 0
            received_subscribes = []

            async def handler(ws):
                nonlocal connection_attempts
                connection_attempts += 1
                await ws.send(json.dumps({
                    "type": "welcome",
                    "role": "anonymous",
                    "limits": {"conns": 2, "mmsis": 10, "rate": 20},
                }))
                sub_raw = await ws.recv()
                received_subscribes.append(json.loads(sub_raw))

                # On first connection, send a position and abruptly close without close frame (triggers reconnect)
                if connection_attempts == 1:
                    await ws.send(json.dumps({
                        "type": "event",
                        "time": "2026-12-04T09:10:00Z",
                        "mmsi": 219836000,
                        "lat": 53.5937,
                        "lon": 8.5205,
                        "message": {"Sog": 0.0, "Cog": 330.0, "TrueHeading": 331},
                    }))
                    await asyncio.sleep(0.02)
                    ws.transport.abort()
                else:
                    # Wait long enough for ping/pong heartbeat interval (0.15s) to succeed
                    await asyncio.sleep(0.25)
                    await ws.send(json.dumps({
                        "type": "event",
                        "time": "2026-12-04T09:11:00Z",
                        "mmsi": 219836000,
                        "lat": 53.5940,
                        "lon": 8.5210,
                        "message": {"Sog": 1.2, "Cog": 330.0, "TrueHeading": 331},
                    }))
                    await ws.close(code=1000, reason="Test complete")

            async with websockets.serve(handler, "127.0.0.1", 0) as server:
                port = server.sockets[0].getsockname()[1]
                collector = CargoTraceAisCollector(
                    open_waters_ws=f"ws://127.0.0.1:{port}/v1/stream",
                )
                collector.token = "test_token"

                sleep_delays = []
                orig_sleep = asyncio.sleep

                async def capture_sleep(delay):
                    if delay in (0.06, 0.11, 0.12):
                        sleep_delays.append(delay)
                    await orig_sleep(min(delay, 0.05))

                with patch.object(collector, "push_vessel_position", return_value=True) as mock_push:
                    with patch("ais_collector.asyncio.sleep", side_effect=capture_sleep):
                        await collector.run_websocket_loop(
                            mmsis=["219836000"],
                            initial_backoff=0.06,
                            max_reconnect_delay=0.11,
                            ping_interval=0.15,
                            ping_timeout=0.5,
                            stats_interval=0,
                            min_stable_seconds=5.0,
                            max_cycles=3,
                        )

                self.assertEqual(connection_attempts, 3)
                self.assertEqual(collector.metrics["reconnect_count"], 2)
                self.assertEqual(collector.metrics["valid_positions_parsed"], 3)
                self.assertEqual(collector.metrics["frames_received"], 6)
                self.assertEqual(mock_push.call_count, 3)
                # Exponential backoff doubled and capped at max_reconnect_delay (0.06 -> 0.11)
                self.assertEqual(sleep_delays, [0.06, 0.11])
                self.assertEqual(collector.metrics["last_disconnect_reason"], "Server closed WebSocket connection cleanly.")
                self.assertEqual(received_subscribes[0]["type"], "subscribe")
                self.assertEqual(received_subscribes[0]["mmsi"], [219836000])

        asyncio.run(run_test())


if __name__ == "__main__":
    unittest.main(verbosity=2)
