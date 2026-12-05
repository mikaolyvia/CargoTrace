#!/usr/bin/env python3
"""
CargoTrace - Real-Time Open Waters AIS Maritime Data Collector
Collects actual AIS vessel positions via Open Waters AIS (WebSocket stream & REST snapshot)
and synchronizes validated telemetry with the CargoTrace Laravel API.

Official Open Waters AIS endpoints:
  - REST GeoJSON: https://ais.openwaters.io/v1/vessels
  - WebSocket v1: wss://ais.openwaters.io/v1/stream
  - WebSocket v0: wss://ais.openwaters.io/v0/stream (aisstream.io-compatible)
"""

import argparse
import asyncio
import json
import os
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timezone

try:
    import websockets  # Optional; falls back cleanly to REST polling if unavailable
    from websockets.exceptions import ConnectionClosed
    HAS_WEBSOCKETS = True
except ImportError:
    websockets = None
    ConnectionClosed = Exception
    HAS_WEBSOCKETS = False

DEFAULT_API_URL = os.getenv("CARGOTRACE_API_URL", "http://127.0.0.1:8000")
DEFAULT_EMAIL = os.getenv("CARGOTRACE_OPERATOR_EMAIL", "operator@cargotrace.com")
DEFAULT_PASSWORD = os.getenv("CARGOTRACE_OPERATOR_PASSWORD", "password")
DEFAULT_OPEN_WATERS_BASE = os.getenv("OPEN_WATERS_AIS_BASE_URL", "https://ais.openwaters.io")
DEFAULT_OPEN_WATERS_WS = os.getenv("OPEN_WATERS_AIS_WS_URL", "wss://ais.openwaters.io/v1/stream")
DEFAULT_OPEN_WATERS_KEY = os.getenv("OPEN_WATERS_AIS_API_KEY", "")

# Default monitoring bounding boxes: Port of Tanjung Priok & Port of Rotterdam
PRIORITY_BBOXES = [
    [-6.60, 106.38, -5.60, 107.38],   # Tanjung Priok / Jakarta Bay, Indonesia
    [51.45, 3.64, 52.45, 4.65],       # Port of Rotterdam / North Sea Approach, Netherlands
]


def is_valid_mmsi(mmsi) -> bool:
    s = str(mmsi or "").strip()
    return len(s) == 9 and s.isdigit() and s[0] in ("2", "3", "4", "5", "6", "7")


def is_valid_coord(lat, lon) -> bool:
    try:
        la = float(lat)
        lo = float(lon)
        return -90.0 <= la <= 90.0 and -180.0 <= lo <= 180.0
    except (TypeError, ValueError):
        return False


def utc_now_iso() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


class CargoTraceAisCollector:
    def __init__(
        self,
        base_url: str = DEFAULT_API_URL,
        email: str = DEFAULT_EMAIL,
        password: str = DEFAULT_PASSWORD,
        open_waters_base: str = DEFAULT_OPEN_WATERS_BASE,
        open_waters_ws: str = DEFAULT_OPEN_WATERS_WS,
        open_waters_key: str = DEFAULT_OPEN_WATERS_KEY,
    ):
        self.base_url = base_url.rstrip("/")
        self.email = email
        self.password = password
        self.open_waters_base = open_waters_base.rstrip("/")
        self.open_waters_ws = open_waters_ws
        self.open_waters_key = open_waters_key
        self.token = None
        self._token_lock = threading.Lock()
        self.last_pushed = {}  # mmsi -> (lat, lon, timestamp)

        self.metrics = {
            "frames_received": 0,
            "last_frame_at": None,
            "valid_positions_parsed": 0,
            "positions_sent_success": 0,
            "positions_deduplicated": 0,
            "invalid_or_ignored_frames": 0,
            "reconnect_count": 0,
            "last_disconnect_reason": None,
            "token_refreshes": 0,
        }

    def log(self, message: str):
        now = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC")
        print(f"[{now}] [AIS-Collector] {message}", flush=True)

    def log_stats(self, prefix: str = "WS-Metrics"):
        m = self.metrics
        self.log(
            f"{prefix}: frames_received={m['frames_received']}, "
            f"last_frame_at={m['last_frame_at'] or 'never'}, "
            f"valid_positions_parsed={m['valid_positions_parsed']}, "
            f"positions_sent_success={m['positions_sent_success']}, "
            f"deduplicated={m['positions_deduplicated']}, "
            f"ignored_or_invalid={m['invalid_or_ignored_frames']}, "
            f"reconnects={m['reconnect_count']}, "
            f"token_refreshes={m['token_refreshes']}, "
            f"last_disconnect={m['last_disconnect_reason'] or 'none'}"
        )

    def login(self) -> bool:
        with self._token_lock:
            self.log(f"Authenticating with CargoTrace API ({self.base_url})...")
            url = f"{self.base_url}/api/login"
            payload = json.dumps({"email": self.email, "password": self.password}).encode("utf-8")

            req = urllib.request.Request(
                url,
                data=payload,
                headers={"Content-Type": "application/json", "Accept": "application/json"},
                method="POST",
            )

            try:
                with urllib.request.urlopen(req, timeout=10) as resp:
                    data = json.loads(resp.read().decode("utf-8"))
                    token = data.get("data", {}).get("token")
                    if not token:
                        raise ValueError("Missing Sanctum token in login response.")
                    self.token = token
                    self.log("Authentication successful. Sanctum token acquired.")
                    return True
            except urllib.error.HTTPError as e:
                self.log(f"Login failed: HTTP {e.code}")
                return False
            except Exception as e:
                self.log(f"Connection error during login: {e}")
                return False

    def _authorized_json_request(self, method: str, path: str, payload_dict: dict | None = None) -> tuple[int, dict]:
        """Execute an HTTP request against CargoTrace API with automatic 401 token refresh and 1 retry."""
        if not self.token and not self.login():
            return 0, {}

        url = f"{self.base_url}{path}"
        body = (
            json.dumps({k: v for k, v in payload_dict.items() if v is not None}).encode("utf-8")
            if payload_dict is not None
            else None
        )

        for attempt in range(2):
            with self._token_lock:
                current_token = self.token
            if not current_token:
                if not self.login():
                    return 0, {}
                with self._token_lock:
                    current_token = self.token

            headers = {
                "Accept": "application/json",
                "Authorization": f"Bearer {current_token}",
            }
            if body is not None:
                headers["Content-Type"] = "application/json"

            req = urllib.request.Request(url, data=body, headers=headers, method=method)

            try:
                with urllib.request.urlopen(req, timeout=10) as resp:
                    raw = resp.read().decode("utf-8")
                    return resp.status, json.loads(raw) if raw else {}
            except urllib.error.HTTPError as e:
                if e.code == 401 and attempt == 0:
                    self.log("Sanctum token expired or rejected (HTTP 401). Refreshing token...")
                    with self._token_lock:
                        self.token = None
                    if self.login():
                        self.metrics["token_refreshes"] += 1
                        continue
                    return 401, {}
                raw_err = ""
                try:
                    raw_err = e.read().decode("utf-8")
                except Exception:
                    pass
                try:
                    err_json = json.loads(raw_err) if raw_err else {}
                except json.JSONDecodeError:
                    err_json = {}
                return e.code, err_json
            except Exception as e:
                self.log(f"HTTP request error on {method} {path}: {e}")
                return 0, {}

        return 0, {}

    def fetch_registered_mmsis(self) -> list:
        status, body = self._authorized_json_request("GET", "/api/vessels")
        if status != 200:
            self.log(f"Could not load fleet MMSIs from CargoTrace (status={status}).")
            return []
        vessels = body.get("data", {}).get("data", [])
        return [str(v["mmsi"]).strip() for v in vessels if is_valid_mmsi(v.get("mmsi"))]

    def normalize_geojson_feature(self, feature: dict) -> dict | None:
        if not isinstance(feature, dict):
            return None

        props = feature.get("properties") if isinstance(feature.get("properties"), dict) else feature
        coords = (feature.get("geometry") or {}).get("coordinates") or []

        lon = props.get("lon", coords[0] if len(coords) > 0 else None)
        lat = props.get("lat", coords[1] if len(coords) > 1 else None)
        mmsi = props.get("mmsi")

        if not is_valid_mmsi(mmsi) or not is_valid_coord(lat, lon):
            return None

        ts = props.get("seen") or props.get("timestamp")
        if not ts:
            return None

        heading = props.get("heading")
        if heading is not None:
            try:
                heading = float(heading)
                if heading < 0 or heading >= 360 or int(heading) == 511:
                    heading = None
            except (TypeError, ValueError):
                heading = None

        course = props.get("cog") if props.get("cog") is not None else props.get("course")
        if course is not None:
            try:
                course = float(course)
                if course < 0 or course >= 360:
                    course = None
            except (TypeError, ValueError):
                course = None

        speed = props.get("sog") if props.get("sog") is not None else props.get("speed")
        if speed is not None:
            try:
                speed = float(speed)
                if speed < 0 or speed > 60:
                    speed = None
            except (TypeError, ValueError):
                speed = None

        raw_nav = props.get("nav_status") if props.get("nav_status") is not None else props.get("status")

        return {
            "mmsi": str(mmsi).strip(),
            "imo_number": str(props["imo"]).strip() if props.get("imo") else None,
            "latitude": round(float(lat), 7),
            "longitude": round(float(lon), 7),
            "speed_knots": round(speed, 2) if speed is not None else None,
            "course_degrees": round(course, 2) if course is not None else None,
            "heading_degrees": round(heading, 2) if heading is not None else (round(course, 2) if course is not None else None),
            "status": "MOORED" if (speed is not None and speed <= 0.5) else "UNDERWAY",
            "nav_status": str(raw_nav) if raw_nav is not None else None,
            "source_provider": "OPEN_WATERS_AIS",
            "ais_timestamp": str(ts),
        }

    def normalize_ws_frame(self, frame: dict) -> dict | None:
        if not isinstance(frame, dict):
            return None

        # 1. Native Open Waters AIS v1/stream event frame
        if frame.get("type") == "event":
            msg = frame.get("message") if isinstance(frame.get("message"), dict) else {}
            mmsi = frame.get("mmsi") or msg.get("UserID")
            lat = frame.get("lat") if frame.get("lat") is not None else msg.get("Latitude")
            lon = frame.get("lon") if frame.get("lon") is not None else msg.get("Longitude")
            ts = frame.get("time") or frame.get("seen")
            if not is_valid_mmsi(mmsi) or not is_valid_coord(lat, lon) or not ts:
                return None

            sog = msg.get("Sog") if msg.get("Sog") is not None else msg.get("SOG")
            cog = msg.get("Cog") if msg.get("Cog") is not None else msg.get("COG")
            hdg = msg.get("TrueHeading")
            try:
                sog_f = float(sog) if sog is not None else None
                if sog_f is not None and (sog_f < 0 or sog_f > 60):
                    sog_f = None
            except (TypeError, ValueError):
                sog_f = None

            try:
                cog_f = float(cog) if cog is not None else None
                if cog_f is not None and (cog_f < 0 or cog_f >= 360):
                    cog_f = None
            except (TypeError, ValueError):
                cog_f = None

            try:
                hdg_f = float(hdg) if hdg is not None else None
                if hdg_f is not None and (hdg_f < 0 or hdg_f >= 360 or int(hdg_f) == 511):
                    hdg_f = None
            except (TypeError, ValueError):
                hdg_f = None

            nav_val = msg.get("NavigationalStatus")

            return {
                "mmsi": str(mmsi).strip(),
                "latitude": round(float(lat), 7),
                "longitude": round(float(lon), 7),
                "speed_knots": round(sog_f, 2) if sog_f is not None else None,
                "course_degrees": round(cog_f, 2) if cog_f is not None else None,
                "heading_degrees": round(hdg_f, 2) if hdg_f is not None else (round(cog_f, 2) if cog_f is not None else None),
                "status": "MOORED" if (sog_f is not None and sog_f <= 0.5) else "UNDERWAY",
                "nav_status": str(nav_val) if nav_val is not None else None,
                "source_provider": "OPEN_WATERS_AIS",
                "ais_timestamp": str(ts),
            }

        # 2. Skip known v1 control frames cleanly
        if frame.get("type") in ("welcome", "subscribed", "ping", "pong", "heartbeat", "error"):
            return None

        # 3. aisstream.io-compatible v0/stream frame
        if frame.get("MessageType") == "PositionReport":
            report = (frame.get("Message") or {}).get("PositionReport") or {}
            meta = frame.get("MetaData") or {}
            mmsi = meta.get("MMSI") or report.get("UserID")
            lat = report.get("Latitude")
            lon = report.get("Longitude")
            ts = meta.get("time") or meta.get("time_utc")
            if not is_valid_mmsi(mmsi) or not is_valid_coord(lat, lon) or not ts:
                return None

            sog = report.get("SOG")
            cog = report.get("COG")
            hdg = report.get("TrueHeading")
            try:
                sog_f = float(sog) if sog is not None else None
                if sog_f is not None and (sog_f < 0 or sog_f > 60):
                    sog_f = None
            except (TypeError, ValueError):
                sog_f = None

            try:
                cog_f = float(cog) if cog is not None else None
                if cog_f is not None and (cog_f < 0 or cog_f >= 360):
                    cog_f = None
            except (TypeError, ValueError):
                cog_f = None

            try:
                hdg_f = float(hdg) if hdg is not None else None
                if hdg_f is not None and (hdg_f < 0 or hdg_f >= 360 or int(hdg_f) == 511):
                    hdg_f = None
            except (TypeError, ValueError):
                hdg_f = None

            return {
                "mmsi": str(mmsi).strip(),
                "latitude": round(float(lat), 7),
                "longitude": round(float(lon), 7),
                "speed_knots": round(sog_f, 2) if sog_f is not None else None,
                "course_degrees": round(cog_f, 2) if cog_f is not None else None,
                "heading_degrees": round(hdg_f, 2) if hdg_f is not None else (round(cog_f, 2) if cog_f is not None else None),
                "status": "MOORED" if (sog_f is not None and sog_f <= 0.5) else "UNDERWAY",
                "nav_status": str(report.get("NavigationalStatus")) if report.get("NavigationalStatus") is not None else None,
                "source_provider": "OPEN_WATERS_AIS",
                "ais_timestamp": str(ts),
            }

        return self.normalize_geojson_feature(frame)

    def fetch_open_waters_rest(self, mmsis: list) -> list:
        results = []
        headers = {"Accept": "application/json"}
        if self.open_waters_key:
            headers["Authorization"] = f"Bearer {self.open_waters_key}"

        if mmsis:
            query = urllib.parse.urlencode({"mmsi": ",".join(mmsis)})
            url = f"{self.open_waters_base}/v1/vessels?{query}"
            req = urllib.request.Request(url, headers=headers, method="GET")
            try:
                with urllib.request.urlopen(req, timeout=10) as resp:
                    data = json.loads(resp.read().decode("utf-8"))
                    for feature in data.get("features", []):
                        parsed = self.normalize_geojson_feature(feature)
                        if parsed:
                            self.metrics["valid_positions_parsed"] += 1
                            results.append(parsed)
                        else:
                            self.metrics["invalid_or_ignored_frames"] += 1
            except urllib.error.HTTPError as e:
                self.log(f"Open Waters REST error: HTTP {e.code}")
            except Exception as e:
                self.log(f"Open Waters REST connection failed: {e}")

        return results

    def push_vessel_position(self, payload_dict: dict) -> bool:
        mmsi = payload_dict.get("mmsi")
        sig = (payload_dict.get("latitude"), payload_dict.get("longitude"), payload_dict.get("ais_timestamp"))
        if mmsi and self.last_pushed.get(mmsi) == sig:
            self.metrics["positions_deduplicated"] += 1
            return False

        status, result = self._authorized_json_request("POST", "/api/integrations/vessel-positions", payload_dict)
        if status in (200, 201):
            self.last_pushed[mmsi] = sig
            data = result.get("data", {})
            if data.get("is_duplicate"):
                self.metrics["positions_deduplicated"] += 1
                return False
            self.metrics["positions_sent_success"] += 1
            self.log(
                f"Synced MMSI {mmsi} -> ({payload_dict['latitude']:.4f}, {payload_dict['longitude']:.4f}) "
                f"[{data.get('validity_status', 'OK')}] | Propagated: {data.get('propagated_shipments', 0)}"
            )
            return True

        if status not in (0, 404):
            self.log(f"CargoTrace API error for MMSI {mmsi}: HTTP {status}")
        return False

    def build_subscribe_payload(self, mmsis: list) -> dict:
        if "/v0/stream" in self.open_waters_ws:
            subscribe_msg = {
                "APIKey": self.open_waters_key or "anonymous",
                "BoundingBoxes": [
                    [[-6.60, 106.38], [-5.60, 107.38]],
                    [[51.45, 3.64], [52.45, 4.65]],
                ],
                "FilterMessageTypes": ["PositionReport"],
            }
            if mmsis:
                subscribe_msg["FiltersShipMMSI"] = mmsis[:10]
            return subscribe_msg

        subscribe_msg = {
            "type": "subscribe",
            "snapshot": True,
        }
        if mmsis:
            # Open Waters anonymous stream permits up to 10 MMSIs per connection
            subscribe_msg["mmsi"] = [int(m) for m in mmsis[:10]]
        else:
            subscribe_msg["bbox"] = PRIORITY_BBOXES
        return subscribe_msg

    def process_raw_ws_message(self, raw_msg: str | bytes, mmsi_set: set[str]) -> dict | None:
        self.metrics["frames_received"] += 1
        self.metrics["last_frame_at"] = utc_now_iso()

        if isinstance(raw_msg, bytes):
            try:
                raw_msg = raw_msg.decode("utf-8")
            except UnicodeDecodeError:
                self.metrics["invalid_or_ignored_frames"] += 1
                return None

        try:
            frame = json.loads(raw_msg)
        except (json.JSONDecodeError, TypeError):
            self.metrics["invalid_or_ignored_frames"] += 1
            return None

        if not isinstance(frame, dict):
            self.metrics["invalid_or_ignored_frames"] += 1
            return None

        msg_type = frame.get("type")
        if msg_type == "welcome":
            limits = frame.get("limits") or {}
            self.log(
                f"Open Waters WS welcome (role={frame.get('role', 'unknown')}, "
                f"limits: conns={limits.get('conns')}, mmsis={limits.get('mmsis')}, rate={limits.get('rate')})"
            )
            return None
        if msg_type == "subscribed":
            self.log("Open Waters WS subscription acknowledged by server.")
            return None
        if msg_type == "error":
            self.log(f"Open Waters WS server error: {frame.get('message') or frame.get('error') or frame}")
            return None
        if msg_type in ("ping", "pong", "heartbeat"):
            return None

        parsed = self.normalize_ws_frame(frame)
        if not parsed:
            self.metrics["invalid_or_ignored_frames"] += 1
            return None

        if mmsi_set and parsed.get("mmsi") not in mmsi_set:
            self.metrics["invalid_or_ignored_frames"] += 1
            return None

        self.metrics["valid_positions_parsed"] += 1
        return parsed

    def run_rest_cycle(self):
        if not self.token and not self.login():
            return
        mmsis = self.fetch_registered_mmsis()
        if not mmsis:
            self.log("No valid MMSI vessels found in CargoTrace.")
            return
        vessels = self.fetch_open_waters_rest(mmsis)
        self.log(f"Open Waters AIS REST returned {len(vessels)} matching vessel reports.")
        synced = sum(1 for v in vessels if self.push_vessel_position(v))
        self.log(f"REST cycle complete: {synced} new positions ingested.")
        self.log_stats("REST-Metrics")

    async def run_websocket_loop(
        self,
        mmsis: list,
        initial_backoff: float = 2.0,
        max_reconnect_delay: float = 60.0,
        ping_interval: float | None = 20.0,
        ping_timeout: float | None = 20.0,
        close_timeout: float = 10.0,
        stats_interval: float = 60.0,
        min_stable_seconds: float = 10.0,
        max_cycles: int | None = None,
    ):
        if not HAS_WEBSOCKETS:
            raise RuntimeError("Python 'websockets' library not installed.")

        backoff = initial_backoff
        cycle = 0
        while max_cycles is None or cycle < max_cycles:
            cycle += 1
            connected_at = None
            received_any_frame = False
            stats_task = None

            try:
                headers = {}
                if self.open_waters_key:
                    headers["Authorization"] = f"Bearer {self.open_waters_key}"

                self.log(f"Connecting to Open Waters AIS WebSocket: {self.open_waters_ws}")
                async with websockets.connect(
                    self.open_waters_ws,
                    additional_headers=headers if headers else None,
                    open_timeout=10,
                    ping_interval=ping_interval,
                    ping_timeout=ping_timeout,
                    close_timeout=close_timeout,
                ) as ws:
                    connected_at = time.monotonic()

                    # Refresh MMSI list if initially empty
                    if not mmsis:
                        mmsis = await asyncio.to_thread(self.fetch_registered_mmsis)

                    subscribe_msg = self.build_subscribe_payload(mmsis)
                    await ws.send(json.dumps(subscribe_msg))
                    self.log("WebSocket subscription sent. Listening for live AIS frames...")

                    async def periodic_stats():
                        while True:
                            await asyncio.sleep(stats_interval)
                            self.log_stats("WS-Heartbeat-Metrics")

                    if stats_interval and stats_interval > 0:
                        stats_task = asyncio.create_task(periodic_stats())

                    mmsi_set = set(mmsis)
                    async for raw_msg in ws:
                        received_any_frame = True
                        parsed = self.process_raw_ws_message(raw_msg, mmsi_set)
                        if parsed:
                            await asyncio.to_thread(self.push_vessel_position, parsed)

                reason = "Server closed WebSocket connection cleanly."
                self.metrics["last_disconnect_reason"] = reason
            except asyncio.CancelledError:
                raise
            except ConnectionClosed as e:
                rcvd = getattr(e, "rcvd", None)
                code = rcvd.code if rcvd is not None else None
                close_reason = (rcvd.reason if rcvd is not None else "") or ""
                reason = f"ConnectionClosed(code={code}, reason={close_reason or str(e)})"
                self.metrics["last_disconnect_reason"] = reason
            except Exception as e:
                reason = f"{type(e).__name__}: {e}"
                self.metrics["last_disconnect_reason"] = reason
            finally:
                if stats_task is not None:
                    stats_task.cancel()
                    try:
                        await stats_task
                    except asyncio.CancelledError:
                        pass

            # Reset backoff only when connection stayed healthy long enough; otherwise keep exponential backoff
            elapsed = (time.monotonic() - connected_at) if connected_at is not None else 0.0
            if connected_at is not None and elapsed >= min_stable_seconds and received_any_frame:
                backoff = initial_backoff

            if max_cycles is not None and cycle >= max_cycles:
                self.log_stats("WS-Final-Metrics")
                break

            self.metrics["reconnect_count"] += 1
            self.log(
                f"WebSocket disconnected ({self.metrics['last_disconnect_reason']}). "
                f"Reconnect #{self.metrics['reconnect_count']} in {backoff:.1f}s..."
            )
            self.log_stats("WS-Disconnect-Metrics")
            await asyncio.sleep(backoff)
            backoff = min(max_reconnect_delay, backoff * 2)


def main():
    parser = argparse.ArgumentParser(description="CargoTrace Real-Time Open Waters AIS Collector")
    parser.add_argument("--url", default=DEFAULT_API_URL, help="Base URL of CargoTrace Laravel API")
    parser.add_argument("--email", default=DEFAULT_EMAIL, help="Operator/Admin email")
    parser.add_argument("--password", default=DEFAULT_PASSWORD, help="Operator/Admin password")
    parser.add_argument("--mode", choices=["auto", "ws", "rest"], default="auto", help="Collection mode")
    parser.add_argument("--once", action="store_true", help="Run a single REST sync cycle and exit")
    parser.add_argument("--interval", type=int, default=120, help="REST polling interval in seconds (default: 120)")
    args = parser.parse_args()

    collector = CargoTraceAisCollector(
        base_url=args.url,
        email=args.email,
        password=args.password,
    )

    if args.once or args.mode == "rest" or (args.mode == "auto" and not HAS_WEBSOCKETS):
        if args.mode == "ws" and not HAS_WEBSOCKETS:
            collector.log("ERROR: --mode ws requires 'pip install websockets'.")
            raise SystemExit(1)

        if args.once:
            collector.run_rest_cycle()
        else:
            collector.log(f"Running Open Waters AIS REST polling every {args.interval}s (rate-limit friendly).")
            try:
                while True:
                    collector.run_rest_cycle()
                    time.sleep(args.interval)
            except KeyboardInterrupt:
                collector.log("Collector stopped by user.")
    else:
        mmsis = collector.fetch_registered_mmsis()
        try:
            asyncio.run(collector.run_websocket_loop(mmsis))
        except KeyboardInterrupt:
            collector.log("WebSocket collector stopped by user.")


if __name__ == "__main__":
    main()
