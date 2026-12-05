<?php

namespace App\Services;

use App\Models\Location;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use App\Models\VesselPosition;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class OpenWatersAisService
{
    public const PROVIDER_NAME = 'OPEN_WATERS_AIS';

    /**
     * Validate a 9-digit maritime MMSI (ITU ship station MID 200-799).
     */
    public function isValidMmsi(?string $mmsi): bool
    {
        if ($mmsi === null) {
            return false;
        }

        $trimmed = trim($mmsi);

        return preg_match('/^[2-7]\d{8}$/', $trimmed) === 1;
    }

    /**
     * Validate geographic WGS84 coordinates and reject AIS "unavailable" sentinels (91, 181).
     */
    public function isValidCoordinate(?float $latitude, ?float $longitude): bool
    {
        if ($latitude === null || $longitude === null) {
            return false;
        }

        if (! is_finite($latitude) || ! is_finite($longitude)) {
            return false;
        }

        return $latitude >= -90.0 && $latitude <= 90.0
            && $longitude >= -180.0 && $longitude <= 180.0;
    }

    /**
     * Classify AIS timestamp freshness relative to server receive time (all UTC).
     *
     * @return array{data_type: string, validity_status: string, age_minutes: int}
     */
    public function classifyFreshness(Carbon $aisTimestamp, ?Carbon $receivedAt = null, bool $isSimulated = false): array
    {
        if ($isSimulated) {
            return [
                'data_type' => VesselPosition::TYPE_SIMULATED,
                'validity_status' => VesselPosition::VALIDITY_SIMULATED,
                'age_minutes' => 0,
            ];
        }

        $received = ($receivedAt ?? Carbon::now('UTC'))->copy()->utc();
        $aisUtc = $aisTimestamp->copy()->utc();

        // Reject future timestamps skewed more than 5 minutes ahead
        if ($aisUtc->gt($received->copy()->addMinutes(5))) {
            return [
                'data_type' => VesselPosition::TYPE_DELAYED_AIS,
                'validity_status' => VesselPosition::VALIDITY_INVALID,
                'age_minutes' => 0,
            ];
        }

        $ageMinutes = max(0, (int) $aisUtc->diffInMinutes($received));
        $liveMinutes = (int) config('services.open_waters_ais.live_threshold_minutes', 15);
        $staleMinutes = (int) config('services.open_waters_ais.stale_after_minutes', 60);

        if ($ageMinutes <= $liveMinutes) {
            return [
                'data_type' => VesselPosition::TYPE_LIVE_AIS,
                'validity_status' => VesselPosition::VALIDITY_LIVE,
                'age_minutes' => $ageMinutes,
            ];
        }

        if ($ageMinutes <= $staleMinutes) {
            return [
                'data_type' => VesselPosition::TYPE_DELAYED_AIS,
                'validity_status' => VesselPosition::VALIDITY_DELAYED,
                'age_minutes' => $ageMinutes,
            ];
        }

        return [
            'data_type' => VesselPosition::TYPE_DELAYED_AIS,
            'validity_status' => VesselPosition::VALIDITY_STALE,
            'age_minutes' => $ageMinutes,
        ];
    }

    /**
     * Fetch vessel snapshot from Open Waters AIS REST API (`GET /v1/vessels`) by MMSI list.
     *
     * @param array<int, string> $mmsis
     * @return array{success: bool, vessels: array<int, array>, error: ?string, from_cache: bool}
     */
    public function fetchVesselsByMmsis(array $mmsis, bool $bypassCache = false): array
    {
        $validMmsis = array_values(array_unique(array_filter(
            array_map(fn ($m) => trim((string) $m), $mmsis),
            fn ($m) => $this->isValidMmsi($m)
        )));

        if (empty($validMmsis)) {
            return ['success' => false, 'vessels' => [], 'error' => 'No valid 9-digit MMSI numbers provided.', 'from_cache' => false];
        }

        sort($validMmsis);
        $cacheKey = 'open_waters_ais:mmsis:' . md5(implode(',', $validMmsis));

        return $this->fetchFromVesselsEndpoint(['mmsi' => implode(',', $validMmsis)], $cacheKey, $bypassCache);
    }

    /**
     * Fetch vessel snapshot from Open Waters AIS REST API (`GET /v1/vessels`) within a bounding box.
     *
     * @return array{success: bool, vessels: array<int, array>, error: ?string, from_cache: bool}
     */
    public function fetchVesselsInBbox(float $minLat, float $minLon, float $maxLat, float $maxLon, bool $bypassCache = false): array
    {
        if (! $this->isValidCoordinate($minLat, $minLon) || ! $this->isValidCoordinate($maxLat, $maxLon)) {
            return ['success' => false, 'vessels' => [], 'error' => 'Invalid bounding box coordinates.', 'from_cache' => false];
        }

        $bbox = sprintf('%.4F,%.4F,%.4F,%.4F', $minLat, $minLon, $maxLat, $maxLon);
        $cacheKey = 'open_waters_ais:bbox:' . md5($bbox);

        return $this->fetchFromVesselsEndpoint(['bbox' => $bbox], $cacheKey, $bypassCache);
    }

    /**
     * Fetch vessel snapshot around a port Location with configurable radius in degrees (default ~0.5°).
     */
    public function fetchVesselsNearPort(Location $port, float $deltaDegrees = 0.5, bool $bypassCache = false): array
    {
        $minLat = max(-90.0, (float) $port->latitude - $deltaDegrees);
        $maxLat = min(90.0, (float) $port->latitude + $deltaDegrees);
        $minLon = max(-180.0, (float) $port->longitude - $deltaDegrees);
        $maxLon = min(180.0, (float) $port->longitude + $deltaDegrees);

        return $this->fetchVesselsInBbox($minLat, $minLon, $maxLat, $maxLon, $bypassCache);
    }

    /**
     * Synchronize registered fleet vessels from Open Waters AIS REST API into local database.
     *
     * @return array{synced: int, skipped: int, errors: int, status: string, message: string}
     */
    public function syncFleetPositions(?User $actor = null, bool $bypassCache = false): array
    {
        $vessels = Vessel::whereNotNull('mmsi')->get();
        $mmsis = $vessels->pluck('mmsi')->filter(fn ($m) => $this->isValidMmsi($m))->values()->all();

        if (empty($mmsis)) {
            return [
                'synced' => 0,
                'skipped' => 0,
                'errors' => 0,
                'status' => 'SKIPPED',
                'message' => 'Tidak ada kapal dengan MMSI valid untuk disinkronkan.',
            ];
        }

        $response = $this->fetchVesselsByMmsis($mmsis, $bypassCache);

        if (! $response['success']) {
            return [
                'synced' => 0,
                'skipped' => 0,
                'errors' => 1,
                'status' => 'ERROR',
                'message' => $response['error'] ?? 'Gagal mengambil data Open Waters AIS.',
            ];
        }

        $synced = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($response['vessels'] as $normalized) {
            try {
                $result = $this->ingestPositionPayload($normalized, $actor, true);
                if (($result['status'] ?? '') === 'created') {
                    $synced++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $errors++;
                Log::warning('OpenWatersAisService: Failed ingesting vessel payload', [
                    'mmsi' => $normalized['mmsi'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'errors' => $errors,
            'status' => 'OK',
            'message' => "Sinkronisasi Open Waters AIS selesai: {$synced} posisi baru disimpan, {$skipped} diabaikan (duplikat/tidak berubah).",
        ];
    }

    /**
     * Execute rate-limited, cached HTTP GET against `{base_url}/v1/vessels`.
     */
    protected function fetchFromVesselsEndpoint(array $queryParams, string $cacheKey, bool $bypassCache = false): array
    {
        if (! config('services.open_waters_ais.enabled', true)) {
            $this->updateDataSourceStatus('DISABLED', 'Open Waters AIS integration is disabled via configuration.');
            return ['success' => false, 'vessels' => [], 'error' => 'Open Waters AIS integration is disabled.', 'from_cache' => false];
        }

        $ttl = (int) config('services.open_waters_ais.cache_ttl', 120);
        if (! $bypassCache) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return ['success' => true, 'vessels' => $cached, 'error' => null, 'from_cache' => true];
            }
        }

        $rateLimit = max(1, (int) config('services.open_waters_ais.rate_limit_per_minute', 30));
        $allowed = RateLimiter::attempt('open_waters_ais_api', $rateLimit, static fn () => true, 60);
        if (! $allowed) {
            $this->updateDataSourceStatus('RATE_LIMITED', 'Local rate-limit guard triggered for Open Waters AIS.');
            return ['success' => false, 'vessels' => [], 'error' => 'Rate limit exceeded for Open Waters AIS.', 'from_cache' => false];
        }

        $baseUrl = rtrim((string) config('services.open_waters_ais.base_url', 'https://ais.openwaters.io'), '/');
        $timeout = (int) config('services.open_waters_ais.timeout', 5);
        $connectTimeout = (int) config('services.open_waters_ais.connect_timeout', 3);
        $apiKey = config('services.open_waters_ais.api_key');

        try {
            $request = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->retry(2, 250, function (Throwable $exception) {
                    if ($exception instanceof RequestException && $exception->response) {
                        return $exception->response->serverError();
                    }

                    return true;
                }, throw: false);

            if (! empty($apiKey)) {
                $request = $request->withToken((string) $apiKey);
            }

            $response = $request->get("{$baseUrl}/v1/vessels", $queryParams);

            if ($response->status() === 429) {
                $this->updateDataSourceStatus('RATE_LIMITED', 'Provider returned HTTP 429 Too Many Requests.');
                return ['success' => false, 'vessels' => [], 'error' => 'Open Waters AIS rate limit reached (HTTP 429).', 'from_cache' => false];
            }

            if (! $response->successful()) {
                $this->updateDataSourceStatus('ERROR', "HTTP {$response->status()} returned from Open Waters AIS.");
                return ['success' => false, 'vessels' => [], 'error' => "Open Waters AIS unavailable (HTTP {$response->status()}).", 'from_cache' => false];
            }

            $json = $response->json();
            if (! is_array($json)) {
                $this->updateDataSourceStatus('ERROR', 'Invalid JSON payload received from Open Waters AIS.');
                return ['success' => false, 'vessels' => [], 'error' => 'Invalid JSON payload from Open Waters AIS.', 'from_cache' => false];
            }

            $features = $json['features'] ?? (isset($json['type']) && $json['type'] === 'Feature' ? [$json] : []);
            if (! is_array($features)) {
                $features = [];
            }

            $normalized = [];
            foreach ($features as $feature) {
                if (! is_array($feature)) {
                    continue;
                }
                $parsed = $this->parseGeoJsonFeature($feature);
                if ($parsed !== null) {
                    $normalized[] = $parsed;
                }
            }

            // Skip caching huge global/busy-port snapshots that can exceed MySQL max_allowed_packet
            if (count($normalized) <= 300) {
                try {
                    Cache::put($cacheKey, $normalized, $ttl);
                } catch (Throwable) {
                    // Non-fatal: cache write failure must not discard fetched AIS data
                }
            }
            $this->updateDataSourceStatus('CONNECTED', null, true);

            return ['success' => true, 'vessels' => $normalized, 'error' => null, 'from_cache' => false];
        } catch (Throwable $e) {
            Log::warning('OpenWatersAisService request exception', [
                'message' => $e->getMessage(),
            ]);
            $this->updateDataSourceStatus('ERROR', $e->getMessage());

            return ['success' => false, 'vessels' => [], 'error' => 'Connection error to Open Waters AIS: ' . $e->getMessage(), 'from_cache' => false];
        }
    }

    /**
     * Parse an Open Waters AIS GeoJSON Feature into normalized telemetry.
     */
    public function parseGeoJsonFeature(array $feature): ?array
    {
        $props = $feature['properties'] ?? $feature;
        if (! is_array($props)) {
            return null;
        }

        $coords = $feature['geometry']['coordinates'] ?? null;
        $lon = $props['lon'] ?? (is_array($coords) && isset($coords[0]) ? $coords[0] : null);
        $lat = $props['lat'] ?? (is_array($coords) && isset($coords[1]) ? $coords[1] : null);

        $latFloat = is_numeric($lat) ? (float) $lat : null;
        $lonFloat = is_numeric($lon) ? (float) $lon : null;

        if (! $this->isValidCoordinate($latFloat, $lonFloat)) {
            return null;
        }

        $mmsi = isset($props['mmsi']) ? trim((string) $props['mmsi']) : null;
        if (! $this->isValidMmsi($mmsi)) {
            return null;
        }

        $rawSpeed = $props['sog'] ?? $props['speed'] ?? null;
        $speed = $rawSpeed !== null && is_numeric($rawSpeed) ? (float) $rawSpeed : null;
        if ($speed !== null && ($speed < 0 || $speed > 60)) {
            $speed = null;
        }

        $rawCourse = $props['cog'] ?? $props['course'] ?? null;
        $course = $rawCourse !== null && is_numeric($rawCourse) ? (float) $rawCourse : null;
        if ($course !== null && ($course < 0 || $course >= 360)) {
            $course = null;
        }

        $heading = isset($props['heading']) && is_numeric($props['heading']) ? (float) $props['heading'] : null;
        if ($heading !== null && ($heading < 0 || $heading >= 360 || (int) $heading === 511)) {
            $heading = null;
        }

        $aisTimestamp = null;
        $rawTs = $props['seen'] ?? $props['timestamp'] ?? null;
        if (! empty($rawTs)) {
            try {
                $aisTimestamp = Carbon::parse($rawTs)->utc();
            } catch (Throwable) {
                $aisTimestamp = null;
            }
        } elseif (isset($props['age_s']) && is_numeric($props['age_s'])) {
            $aisTimestamp = Carbon::now('UTC')->subSeconds(max(0, (int) $props['age_s']));
        }

        if ($aisTimestamp === null) {
            return null;
        }

        $navStatus = $props['nav_status'] ?? $props['status'] ?? null;
        $vesselStatus = ($speed !== null && $speed <= 0.5) ? 'MOORED' : 'UNDERWAY';

        return [
            'mmsi' => $mmsi,
            'imo_number' => isset($props['imo']) ? trim((string) $props['imo']) : null,
            'vessel_name' => isset($props['name']) ? trim((string) $props['name']) : null,
            'latitude' => round($latFloat, 7),
            'longitude' => round($lonFloat, 7),
            'speed_knots' => $speed !== null ? round($speed, 2) : null,
            'course_degrees' => $course !== null ? round($course, 2) : null,
            'heading_degrees' => $heading !== null ? round($heading, 2) : ($course !== null ? round($course, 2) : null),
            'status' => $vesselStatus,
            'nav_status' => $navStatus ? (string) $navStatus : null,
            'ais_timestamp' => $aisTimestamp->toIso8601String(),
            'source_provider' => self::PROVIDER_NAME,
            'raw_metadata' => [
                'destination' => $props['destination'] ?? null,
                'eta' => $props['eta'] ?? null,
                'flag' => $props['flag'] ?? null,
                'ship_type' => $props['type'] ?? null,
                'age_s' => $props['age_s'] ?? null,
            ],
        ];
    }

    /**
     * Parse an `aisstream.io`-compatible WebSocket frame (`wss://ais.openwaters.io/v0/stream`)
     * or native `/v1/stream` message into normalized telemetry.
     */
    public function parseWebSocketMessage(array $frame): ?array
    {
        // Native Open Waters AIS v1/stream event frame
        if (($frame['type'] ?? null) === 'event') {
            $msg = is_array($frame['message'] ?? null) ? $frame['message'] : [];
            $mmsi = (string) ($frame['mmsi'] ?? $msg['UserID'] ?? '');
            $lat = $frame['lat'] ?? $msg['Latitude'] ?? null;
            $lon = $frame['lon'] ?? $msg['Longitude'] ?? null;
            $latFloat = is_numeric($lat) ? (float) $lat : null;
            $lonFloat = is_numeric($lon) ? (float) $lon : null;

            if (! $this->isValidMmsi($mmsi) || ! $this->isValidCoordinate($latFloat, $lonFloat)) {
                return null;
            }

            $rawTime = $frame['time'] ?? $frame['seen'] ?? null;
            if (empty($rawTime)) {
                return null;
            }

            try {
                $aisTimestamp = Carbon::parse($rawTime)->utc();
            } catch (Throwable) {
                return null;
            }

            $sogRaw = $msg['Sog'] ?? $msg['SOG'] ?? null;
            $cogRaw = $msg['Cog'] ?? $msg['COG'] ?? null;
            $sog = is_numeric($sogRaw) ? (float) $sogRaw : null;
            $cog = is_numeric($cogRaw) ? (float) $cogRaw : null;
            $heading = isset($msg['TrueHeading']) && is_numeric($msg['TrueHeading']) ? (float) $msg['TrueHeading'] : null;
            if ($heading !== null && ($heading >= 360 || (int) $heading === 511)) {
                $heading = null;
            }

            return [
                'mmsi' => $mmsi,
                'imo_number' => null,
                'vessel_name' => null,
                'latitude' => round($latFloat, 7),
                'longitude' => round($lonFloat, 7),
                'speed_knots' => $sog !== null ? round($sog, 2) : null,
                'course_degrees' => $cog !== null && $cog < 360 ? round($cog, 2) : null,
                'heading_degrees' => $heading !== null ? round($heading, 2) : ($cog !== null && $cog < 360 ? round($cog, 2) : null),
                'status' => ($sog !== null && $sog <= 0.5) ? 'MOORED' : 'UNDERWAY',
                'nav_status' => isset($msg['NavigationalStatus']) ? (string) $msg['NavigationalStatus'] : null,
                'ais_timestamp' => $aisTimestamp->toIso8601String(),
                'source_provider' => self::PROVIDER_NAME,
                'raw_metadata' => [
                    'message_type' => $frame['msg_type'] ?? 'PositionReport',
                    'source' => $frame['source'] ?? null,
                ],
            ];
        }

        if (($frame['MessageType'] ?? null) === 'PositionReport' && isset($frame['Message']['PositionReport'])) {
            $report = $frame['Message']['PositionReport'];
            $meta = $frame['MetaData'] ?? [];

            $mmsi = (string) ($meta['MMSI'] ?? $report['UserID'] ?? '');
            $lat = isset($report['Latitude']) && is_numeric($report['Latitude']) ? (float) $report['Latitude'] : null;
            $lon = isset($report['Longitude']) && is_numeric($report['Longitude']) ? (float) $report['Longitude'] : null;

            if (! $this->isValidMmsi($mmsi) || ! $this->isValidCoordinate($lat, $lon)) {
                return null;
            }

            $sog = isset($report['SOG']) && is_numeric($report['SOG']) ? (float) $report['SOG'] : null;
            $cog = isset($report['COG']) && is_numeric($report['COG']) ? (float) $report['COG'] : null;
            $heading = isset($report['TrueHeading']) && is_numeric($report['TrueHeading']) ? (float) $report['TrueHeading'] : null;
            if ($heading !== null && ($heading >= 360 || (int) $heading === 511)) {
                $heading = null;
            }

            $timeRaw = $meta['time'] ?? $meta['time_utc'] ?? null;
            if (empty($timeRaw)) {
                return null;
            }

            try {
                $aisTimestamp = Carbon::parse($timeRaw)->utc();
            } catch (Throwable) {
                return null;
            }

            return [
                'mmsi' => $mmsi,
                'imo_number' => null,
                'vessel_name' => isset($meta['ShipName']) ? trim((string) $meta['ShipName']) : null,
                'latitude' => round($lat, 7),
                'longitude' => round($lon, 7),
                'speed_knots' => $sog !== null ? round($sog, 2) : null,
                'course_degrees' => $cog !== null && $cog < 360 ? round($cog, 2) : null,
                'heading_degrees' => $heading !== null ? round($heading, 2) : ($cog !== null && $cog < 360 ? round($cog, 2) : null),
                'status' => ($sog !== null && $sog <= 0.5) ? 'MOORED' : 'UNDERWAY',
                'nav_status' => isset($report['NavigationalStatus']) ? (string) $report['NavigationalStatus'] : null,
                'ais_timestamp' => $aisTimestamp->toIso8601String(),
                'source_provider' => self::PROVIDER_NAME,
                'raw_metadata' => [
                    'message_type' => 'PositionReport',
                    'rate_of_turn' => $report['RateOfTurn'] ?? null,
                ],
            ];
        }

        // Fallback: native `/v1/stream` GeoJSON Feature or flat JSON
        return $this->parseGeoJsonFeature($frame);
    }

    /**
     * Validate, deduplicate, classify freshness, and persist a normalized vessel position.
     *
     * @return array{status: string, message: string, position: ?VesselPosition, vessel: ?Vessel, propagated_shipments: int, validity_status: string, data_type: string}
     */
    public function ingestPositionPayload(array $payload, ?User $actor = null, bool $propagateToShipments = true): array
    {
        $lat = isset($payload['latitude']) ? (float) $payload['latitude'] : null;
        $lng = isset($payload['longitude']) ? (float) $payload['longitude'] : null;

        if (! $this->isValidCoordinate($lat, $lng)) {
            return [
                'status' => 'invalid',
                'message' => 'Koordinat geografis tidak valid.',
                'position' => null,
                'vessel' => null,
                'propagated_shipments' => 0,
                'validity_status' => VesselPosition::VALIDITY_INVALID,
                'data_type' => VesselPosition::TYPE_DELAYED_AIS,
            ];
        }

        $mmsi = ! empty($payload['mmsi']) ? trim((string) $payload['mmsi']) : null;
        if ($mmsi !== null && ! $this->isValidMmsi($mmsi)) {
            return [
                'status' => 'invalid',
                'message' => 'Format MMSI tidak valid (harus 9 digit maritime MID 2xx-7xx).',
                'position' => null,
                'vessel' => null,
                'propagated_shipments' => 0,
                'validity_status' => VesselPosition::VALIDITY_INVALID,
                'data_type' => VesselPosition::TYPE_DELAYED_AIS,
            ];
        }

        $imo = ! empty($payload['imo_number']) ? trim((string) $payload['imo_number']) : null;

        $vessel = Vessel::query()
            ->when($mmsi && $imo, fn ($q) => $q->where('mmsi', $mmsi)->orWhere('imo_number', $imo))
            ->when($mmsi && ! $imo, fn ($q) => $q->where('mmsi', $mmsi))
            ->when(! $mmsi && $imo, fn ($q) => $q->where('imo_number', $imo))
            ->first();

        if (! $vessel) {
            return [
                'status' => 'not_found',
                'message' => 'Kapal dengan MMSI/IMO tersebut tidak terdaftar di CargoTrace.',
                'position' => null,
                'vessel' => null,
                'propagated_shipments' => 0,
                'validity_status' => VesselPosition::VALIDITY_INVALID,
                'data_type' => VesselPosition::TYPE_DELAYED_AIS,
            ];
        }

        $receivedAt = Carbon::now('UTC');
        $rawTs = $payload['ais_timestamp'] ?? $payload['recorded_at'] ?? null;
        $aisTimestamp = $rawTs ? Carbon::parse($rawTs)->utc() : $receivedAt->copy();

        $sourceProvider = strtoupper((string) ($payload['source_provider'] ?? $payload['source'] ?? self::PROVIDER_NAME));
        $isSimulated = str_contains($sourceProvider, 'SIMULAT');

        $freshness = $this->classifyFreshness($aisTimestamp, $receivedAt, $isSimulated);
        $dataType = $payload['data_type'] ?? $freshness['data_type'];
        $validityStatus = $payload['validity_status'] ?? $freshness['validity_status'];

        $latRounded = round($lat, 7);
        $lngRounded = round($lng, 7);

        // Deduplication check: identical ais_timestamp OR same coordinates within 5 minutes
        $sameExactTimestamp = $vessel->positions()
            ->where('ais_timestamp', $aisTimestamp)
            ->where('latitude', $latRounded)
            ->where('longitude', $lngRounded)
            ->exists();

        if ($sameExactTimestamp) {
            return [
                'status' => 'duplicate',
                'message' => 'Posisi kapal pada timestamp AIS tersebut sudah tersimpan. Duplikasi diabaikan.',
                'position' => null,
                'vessel' => $vessel,
                'propagated_shipments' => 0,
                'validity_status' => $validityStatus,
                'data_type' => $dataType,
            ];
        }

        if ($vessel->last_latitude !== null && $vessel->last_longitude !== null) {
            $isSameLocation = abs($vessel->last_latitude - $latRounded) < 0.0001
                && abs($vessel->last_longitude - $lngRounded) < 0.0001;
            $lastTime = $vessel->last_ais_timestamp ?? $vessel->last_position_at;
            $isRecent = $lastTime && abs($aisTimestamp->diffInMinutes($lastTime)) < 5;

            if ($isSameLocation && $isRecent) {
                return [
                    'status' => 'duplicate',
                    'message' => 'Posisi kapal sama dengan data sebelumnya dalam interval singkat. Duplikasi diabaikan.',
                    'position' => null,
                    'vessel' => $vessel,
                    'propagated_shipments' => 0,
                    'validity_status' => $validityStatus,
                    'data_type' => $dataType,
                ];
            }
        }

        $speed = isset($payload['speed_knots']) && $payload['speed_knots'] !== null ? (float) $payload['speed_knots'] : null;
        $heading = isset($payload['heading_degrees']) && $payload['heading_degrees'] !== null ? (float) $payload['heading_degrees'] : null;
        $course = isset($payload['course_degrees']) && $payload['course_degrees'] !== null ? (float) $payload['course_degrees'] : null;
        $status = (string) ($payload['status'] ?? 'UNDERWAY');
        $navStatus = $payload['nav_status'] ?? null;

        // Persist inside DB transaction (pure DB operations, external HTTP already finished)
        $position = DB::transaction(function () use (
            $vessel,
            $mmsi,
            $latRounded,
            $lngRounded,
            $speed,
            $heading,
            $course,
            $status,
            $navStatus,
            $sourceProvider,
            $dataType,
            $validityStatus,
            $aisTimestamp,
            $receivedAt,
            $payload
        ) {
            $pos = VesselPosition::create([
                'vessel_id' => $vessel->id,
                'mmsi' => $mmsi ?? $vessel->mmsi,
                'latitude' => $latRounded,
                'longitude' => $lngRounded,
                'speed_knots' => $speed,
                'heading_degrees' => $heading,
                'course_degrees' => $course,
                'status' => $status,
                'nav_status' => $navStatus,
                'source' => $sourceProvider,
                'source_provider' => $sourceProvider,
                'data_type' => $dataType,
                'validity_status' => $validityStatus,
                'recorded_at' => $aisTimestamp,
                'ais_timestamp' => $aisTimestamp,
                'received_at' => $receivedAt,
                'raw_metadata' => $payload['raw_metadata'] ?? null,
            ]);

            // Protect vessel's current snapshot: do not overwrite newer live data with older/invalid AIS
            $existingLatest = $vessel->last_ais_timestamp ?? $vessel->last_position_at;
            $shouldUpdateLatest = $validityStatus !== VesselPosition::VALIDITY_INVALID
                && ($existingLatest === null || $aisTimestamp->gte($existingLatest));

            if ($shouldUpdateLatest) {
                $vessel->update([
                    'last_latitude' => $latRounded,
                    'last_longitude' => $lngRounded,
                    'last_speed_knots' => $speed,
                    'last_heading_degrees' => $heading,
                    'last_course_degrees' => $course,
                    'status' => $status,
                    'last_position_at' => $aisTimestamp,
                    'last_data_source' => $sourceProvider,
                    'last_data_type' => $dataType,
                    'last_validity_status' => $validityStatus,
                    'last_ais_timestamp' => $aisTimestamp,
                    'last_received_at' => $receivedAt,
                ]);
            }

            return $pos;
        });

        // Propagate intermediate tracking event outside transaction (WeatherService safe)
        $propagatedCount = 0;
        if ($propagateToShipments && $validityStatus !== VesselPosition::VALIDITY_INVALID) {
            $eventActor = $actor
                ?? User::where('role', 'OPERATOR')->first()
                ?? User::where('role', 'ADMIN')->first()
                ?? User::first();

            if ($eventActor) {
                /** @var TrackingService $trackingService */
                $trackingService = app(TrackingService::class);
                $activeShipments = $vessel->shipments()
                    ->where('current_status', 'IN_TRANSIT')
                    ->get();

                foreach ($activeShipments as $shipment) {
                    $trackingService->recordIntermediateEvent($shipment, 'IN_TRANSIT', [
                        'event_time' => $aisTimestamp,
                        'latitude' => $latRounded,
                        'longitude' => $lngRounded,
                        'description' => sprintf(
                            '%s (%s): Vessel %s at %.4f, %.4f | Speed: %s kts, Heading: %s° (AIS UTC: %s).',
                            $sourceProvider,
                            $validityStatus,
                            $vessel->name,
                            $latRounded,
                            $lngRounded,
                            $speed ?? '-',
                            $heading ?? '-',
                            $aisTimestamp->format('Y-m-d H:i')
                        ),
                    ], $eventActor);
                    $propagatedCount++;
                }
            }
        }

        return [
            'status' => 'created',
            'message' => 'Posisi kapal berhasil diperbarui.',
            'position' => $position,
            'vessel' => $vessel->fresh(),
            'propagated_shipments' => $propagatedCount,
            'validity_status' => $validityStatus,
            'data_type' => $dataType,
        ];
    }

    /**
     * Track provider health & usage safely in `vessel_data_sources` (without storing secrets).
     */
    protected function updateDataSourceStatus(string $status, ?string $error = null, bool $isSuccess = false): void
    {
        try {
            $record = VesselDataSource::firstOrCreate(
                ['provider_key' => VesselDataSource::PROVIDER_OPEN_WATERS_AIS],
                [
                    'name' => 'Open Waters AIS (ais.openwaters.io)',
                    'data_category' => 'VESSEL_POSITION',
                    'is_enabled' => (bool) config('services.open_waters_ais.enabled', true),
                    'is_free_tier' => true,
                    'rate_limit_description' => 'Free / Beta anonymous & feeder token; 30 req/min client guard',
                    'limitations_note' => 'Jaringan AIS komunitas & pemerintah terbuka (beta, tanpa SLA formal). Cakupan bervariasi tergantung stasiun penerima di wilayah terkait.',
                ]
            );

            $now = Carbon::now('UTC');
            $record->update([
                'is_enabled' => (bool) config('services.open_waters_ais.enabled', true),
                'status' => $status,
                'requests_count' => $record->requests_count + 1,
                'last_sync_at' => $now,
                'last_success_at' => $isSuccess ? $now : $record->last_success_at,
                'last_error' => $isSuccess ? null : ($error ? mb_substr($error, 0, 500) : $record->last_error),
            ]);
        } catch (Throwable) {
            // Never let metadata logging crash AIS ingestion
        }
    }
}
