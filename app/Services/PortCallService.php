<?php

namespace App\Services;

use App\Models\Location;
use App\Models\PortCall;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class PortCallService
{
    public const PROVIDER_NAME = 'AIS_TRAIL';

    /**
     * Resolve and cache the external AIS Trail port ID for a CargoTrace Location.
     * Uses public `/v1/ports` endpoint (0 credits consumed).
     */
    public function resolveExternalPortId(Location $port): ?string
    {
        if (! empty($port->ais_trail_port_id)) {
            return (string) $port->ais_trail_port_id;
        }

        if (! config('services.ais_trail.enabled', true)) {
            return null;
        }

        $locode = strtoupper((string) ($port->unlocode ?: $port->code));
        $cacheKey = "ais_trail:port_lookup:{$locode}";
        $ttl = (int) config('services.ais_trail.port_cache_ttl', 86400);

        $cachedId = Cache::get($cacheKey);
        if (is_string($cachedId) && $cachedId !== '') {
            $port->update(['ais_trail_port_id' => $cachedId]);
            return $cachedId;
        }

        $baseUrl = rtrim((string) config('services.ais_trail.base_url', 'https://api.aistrail.com'), '/');
        $timeout = (int) config('services.ais_trail.timeout', 8);
        $connectTimeout = (int) config('services.ais_trail.connect_timeout', 3);
        $apiKey = config('services.ais_trail.api_key');

        try {
            $query = $locode !== '' ? ['locode' => $locode] : ['q' => $port->city ?: $port->name];

            $http = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson();
            if (! empty($apiKey)) {
                $http = $http->withToken((string) $apiKey);
            }

            $response = $http->get("{$baseUrl}/v1/ports", $query);

            // Fallback to name/city search if locode lookup returned empty
            if ($response->successful() && empty($response->json('ports')) && $locode !== '') {
                $httpRetry = Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->acceptJson();
                if (! empty($apiKey)) {
                    $httpRetry = $httpRetry->withToken((string) $apiKey);
                }
                $response = $httpRetry->get("{$baseUrl}/v1/ports", ['q' => $port->city ?: $port->name]);
            }

            if (! $response->successful()) {
                return null;
            }

            $ports = $response->json('ports', []);
            if (! is_array($ports) || empty($ports)) {
                return null;
            }

            $matched = collect($ports)->first(function ($item) use ($locode) {
                return isset($item['locode']) && strtoupper((string) $item['locode']) === $locode;
            }) ?? $ports[0];

            $externalId = isset($matched['id']) ? (string) $matched['id'] : null;
            if ($externalId) {
                Cache::put($cacheKey, $externalId, $ttl);
                $port->update(['ais_trail_port_id' => $externalId]);
            }

            return $externalId;
        } catch (Throwable $e) {
            Log::warning('PortCallService: Port lookup failed', [
                'port_code' => $port->code,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Fetch and persist port calls (arrivals/departures) for a CargoTrace port Location
     * using AIS Trail `GET /v1/ports/{port_id}/calls`.
     *
     * @return array{success: bool, fetched: int, stored: int, duplicates: int, error: ?string, from_cache: bool, limitations: array}
     */
    public function syncPortCallsForLocation(
        Location $port,
        ?Carbon $from = null,
        ?Carbon $to = null,
        string $event = 'any',
        bool $bypassCache = false
    ): array {
        $limitations = $this->getFreeTierLimitations();

        if (! config('services.ais_trail.enabled', true)) {
            $this->updateDataSourceStatus('DISABLED', 'AIS Trail integration is disabled.');
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'AIS Trail integration is disabled via configuration.',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $apiKey = config('services.ais_trail.api_key');
        if (empty($apiKey)) {
            $this->updateDataSourceStatus('CONFIGURED', 'AIS_TRAIL_API_KEY belum dikonfigurasi. Endpoint siap digunakan setelah kredensial ditambahkan.');
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'AIS_TRAIL_API_KEY belum diatur di environment (.env).',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $externalPortId = $this->resolveExternalPortId($port);
        if (! $externalPortId) {
            $this->updateDataSourceStatus('ERROR', "Gagal memetakan ID pelabuhan AIS Trail untuk {$port->name}.");
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => "Port ID untuk {$port->name} tidak ditemukan di AIS Trail /v1/ports.",
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $nowUtc = Carbon::now('UTC');
        $historyLimitDays = (int) config('services.ais_trail.history_days_limit', 7);
        $earliestAllowed = $nowUtc->copy()->subDays($historyLimitDays);

        // Incremental sync window if previous port calls exist
        if ($from === null) {
            $lastFetched = PortCall::where('port_id', $port->id)->max('fetched_at');
            $from = $lastFetched
                ? Carbon::parse($lastFetched)->utc()->subHour()
                : $nowUtc->copy()->subDays(min(3, $historyLimitDays));
        } else {
            $from = $from->copy()->utc();
        }

        // Enforce Free Tier 7-day history cap
        if ($from->lt($earliestAllowed)) {
            $from = $earliestAllowed;
        }

        $to = ($to ?? $nowUtc)->copy()->utc();
        $event = in_array($event, ['arrival', 'departure', 'any'], true) ? $event : 'any';

        $cacheKey = sprintf(
            'ais_trail:port_calls:%s:%s:%s:%s',
            $externalPortId,
            $from->format('Y-m-d-H'),
            $to->format('Y-m-d-H'),
            $event
        );

        $ttl = (int) config('services.ais_trail.cache_ttl', 900);
        if (! $bypassCache) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $persisted = $this->persistPortCallRecords($cached, $port, $externalPortId);
                return [
                    'success' => true,
                    'fetched' => count($cached),
                    'stored' => $persisted['stored'],
                    'duplicates' => $persisted['duplicates'],
                    'error' => null,
                    'from_cache' => true,
                    'limitations' => $limitations,
                ];
            }
        }

        $rateLimitPerSec = max(1, (int) config('services.ais_trail.rate_limit_per_second', 1));
        if (! RateLimiter::attempt('ais_trail_api', $rateLimitPerSec, static fn () => true, 1)) {
            $this->updateDataSourceStatus('RATE_LIMITED', 'Local 1 req/s rate limit guard triggered for AIS Trail Free Tier.');
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'Rate limit AIS Trail Free Tier tercapai (maksimal 1 request/detik).',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $baseUrl = rtrim((string) config('services.ais_trail.base_url', 'https://api.aistrail.com'), '/');
        $timeout = (int) config('services.ais_trail.timeout', 8);
        $connectTimeout = (int) config('services.ais_trail.connect_timeout', 3);

        try {
            $response = Http::withToken((string) $apiKey)
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->retry(1, 500, function (Throwable $exception) {
                    if ($exception instanceof RequestException && $exception->response) {
                        return $exception->response->serverError();
                    }
                    return true;
                }, throw: false)
                ->get("{$baseUrl}/v1/ports/{$externalPortId}/calls", [
                    'from' => $from->toIso8601String(),
                    'to' => $to->toIso8601String(),
                    'event' => $event,
                    'layout' => 'calls',
                ]);

            if ($response->status() === 402) {
                $resetAt = $response->json('credits_reset_at');
                $this->updateDataSourceStatus('OUT_OF_CREDITS', 'Kuota kredit bulanan AIS Trail habis (HTTP 402).', false, 0, $resetAt);
                return [
                    'success' => false,
                    'fetched' => 0,
                    'stored' => 0,
                    'duplicates' => 0,
                    'error' => 'Kredit API AIS Trail habis (HTTP 402 Out of credits).',
                    'from_cache' => false,
                    'limitations' => $limitations,
                ];
            }

            if ($response->status() === 429) {
                $this->updateDataSourceStatus('RATE_LIMITED', 'Provider returned HTTP 429 Rate limited.');
                return [
                    'success' => false,
                    'fetched' => 0,
                    'stored' => 0,
                    'duplicates' => 0,
                    'error' => 'Rate limit AIS Trail tercapai (HTTP 429).',
                    'from_cache' => false,
                    'limitations' => $limitations,
                ];
            }

            if (! $response->successful()) {
                $this->updateDataSourceStatus('ERROR', "HTTP {$response->status()} dari AIS Trail.");
                return [
                    'success' => false,
                    'fetched' => 0,
                    'stored' => 0,
                    'duplicates' => 0,
                    'error' => "AIS Trail gagal merespons (HTTP {$response->status()}).",
                    'from_cache' => false,
                    'limitations' => $limitations,
                ];
            }

            $json = $response->json();
            $records = $json['calls'] ?? $json['port_calls'] ?? $json['data'] ?? [];
            if (! is_array($records)) {
                $records = [];
            }

            Cache::put($cacheKey, $records, $ttl);

            $persisted = $this->persistPortCallRecords($records, $port, $externalPortId);
            // Per AIS Trail docs: 1 credit per returned record, 0 credits on empty result
            $creditsConsumed = count($records);
            $this->updateDataSourceStatus('CONNECTED', null, true, $creditsConsumed);

            return [
                'success' => true,
                'fetched' => count($records),
                'stored' => $persisted['stored'],
                'duplicates' => $persisted['duplicates'],
                'error' => null,
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        } catch (Throwable $e) {
            Log::warning('PortCallService request exception', [
                'port_code' => $port->code,
                'message' => $e->getMessage(),
            ]);
            $this->updateDataSourceStatus('ERROR', $e->getMessage());

            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'Koneksi ke AIS Trail gagal: ' . $e->getMessage(),
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }
    }

    /**
     * Fetch port calls for a specific vessel MMSI (`GET /v1/vessels/{mmsi}/port-calls`).
     */
    public function syncPortCallsForVessel(Vessel $vessel, bool $bypassCache = false): array
    {
        $limitations = $this->getFreeTierLimitations();

        if (empty($vessel->mmsi)) {
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'Kapal tidak memiliki nomor MMSI.',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        if (! config('services.ais_trail.enabled', true)) {
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'AIS Trail integration is disabled.',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $apiKey = config('services.ais_trail.api_key');
        if (empty($apiKey)) {
            $this->updateDataSourceStatus('CONFIGURED', 'AIS_TRAIL_API_KEY belum dikonfigurasi.');
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'AIS_TRAIL_API_KEY belum diatur di environment (.env).',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $cacheKey = "ais_trail:vessel_calls:{$vessel->mmsi}";
        $ttl = (int) config('services.ais_trail.cache_ttl', 900);
        if (! $bypassCache) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $persisted = $this->persistPortCallRecords($cached, null, null, $vessel);
                return [
                    'success' => true,
                    'fetched' => count($cached),
                    'stored' => $persisted['stored'],
                    'duplicates' => $persisted['duplicates'],
                    'error' => null,
                    'from_cache' => true,
                    'limitations' => $limitations,
                ];
            }
        }

        $rateLimitPerSec = max(1, (int) config('services.ais_trail.rate_limit_per_second', 1));
        if (! RateLimiter::attempt('ais_trail_api', $rateLimitPerSec, static fn () => true, 1)) {
            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'Rate limit AIS Trail tercapai (1 req/detik).',
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }

        $baseUrl = rtrim((string) config('services.ais_trail.base_url', 'https://api.aistrail.com'), '/');
        $timeout = (int) config('services.ais_trail.timeout', 8);
        $connectTimeout = (int) config('services.ais_trail.connect_timeout', 3);

        try {
            $response = Http::withToken((string) $apiKey)
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->acceptJson()
                ->get("{$baseUrl}/v1/vessels/{$vessel->mmsi}/port-calls");

            if (! $response->successful()) {
                $statusMsg = $response->status() === 402 ? 'Kredit AIS Trail habis (HTTP 402).' : "HTTP {$response->status()} dari AIS Trail.";
                $this->updateDataSourceStatus($response->status() === 402 ? 'OUT_OF_CREDITS' : 'ERROR', $statusMsg);
                return [
                    'success' => false,
                    'fetched' => 0,
                    'stored' => 0,
                    'duplicates' => 0,
                    'error' => $statusMsg,
                    'from_cache' => false,
                    'limitations' => $limitations,
                ];
            }

            $records = $response->json('port_calls') ?? $response->json('calls') ?? $response->json('data') ?? [];
            if (! is_array($records)) {
                $records = [];
            }

            Cache::put($cacheKey, $records, $ttl);
            $persisted = $this->persistPortCallRecords($records, null, null, $vessel);
            $this->updateDataSourceStatus('CONNECTED', null, true, count($records));

            return [
                'success' => true,
                'fetched' => count($records),
                'stored' => $persisted['stored'],
                'duplicates' => $persisted['duplicates'],
                'error' => null,
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        } catch (Throwable $e) {
            Log::warning('PortCallService vessel port-calls exception', [
                'mmsi' => $vessel->mmsi,
                'message' => $e->getMessage(),
            ]);
            $this->updateDataSourceStatus('ERROR', $e->getMessage());

            return [
                'success' => false,
                'fetched' => 0,
                'stored' => 0,
                'duplicates' => 0,
                'error' => 'Koneksi ke AIS Trail gagal: ' . $e->getMessage(),
                'from_cache' => false,
                'limitations' => $limitations,
            ];
        }
    }

    /**
     * Synchronize priority ports: Port of Tanjung Priok (IDTPP/IDJKT) & Port of Rotterdam (NLRTM).
     */
    public function syncPriorityPorts(bool $bypassCache = false): array
    {
        $priorityPorts = Location::where('type', 'PORT')
            ->where(function ($q) {
                $q->whereIn('code', ['IDJKT', 'IDTPP', 'NLRTM'])
                    ->orWhereIn('unlocode', ['IDTPP', 'NLRTM']);
            })
            ->get();

        $results = [];
        foreach ($priorityPorts as $port) {
            $results[$port->code] = $this->syncPortCallsForLocation($port, null, null, 'any', $bypassCache);
        }

        return $results;
    }

    /**
     * Normalize and store port call records while strictly avoiding duplicates
     * and preserving historical classification.
     *
     * @return array{stored: int, duplicates: int}
     */
    protected function persistPortCallRecords(
        array $records,
        ?Location $defaultPort = null,
        ?string $defaultExternalPortId = null,
        ?Vessel $defaultVessel = null
    ): array {
        $stored = 0;
        $duplicates = 0;
        $fetchedAt = Carbon::now('UTC');

        foreach ($records as $item) {
            if (! is_array($item)) {
                continue;
            }

            $vesselData = is_array($item['vessel'] ?? null) ? $item['vessel'] : [];
            $portData = is_array($item['port'] ?? null) ? $item['port'] : [];
            $prevPort = is_array($item['previous_port'] ?? null) ? $item['previous_port'] : [];
            $nextPort = is_array($item['next_port'] ?? null) ? $item['next_port'] : [];

            $mmsi = $item['mmsi'] ?? $vesselData['mmsi'] ?? $defaultVessel?->mmsi;
            $imo = $item['imo'] ?? $item['imo_number'] ?? $vesselData['imo'] ?? $defaultVessel?->imo_number;
            $vesselName = $item['vessel_name'] ?? $vesselData['name'] ?? $defaultVessel?->name;

            $portLocode = $item['port_locode'] ?? $portData['locode'] ?? $defaultPort?->unlocode ?? $defaultPort?->code;
            $portName = $item['port_name'] ?? $portData['name'] ?? $defaultPort?->name ?? 'Unknown Port';
            $externalPortId = $item['port_id'] ?? $portData['id'] ?? $defaultExternalPortId;

            $arrivalTime = null;
            if (! empty($item['arrival'])) {
                $arrivalTime = Carbon::parse($item['arrival'])->utc();
            } elseif (! empty($item['arrival_time'])) {
                $arrivalTime = Carbon::parse($item['arrival_time'])->utc();
            }

            $departureTime = null;
            if (! empty($item['departure'])) {
                $departureTime = Carbon::parse($item['departure'])->utc();
            } elseif (! empty($item['departure_time'])) {
                $departureTime = Carbon::parse($item['departure_time'])->utc();
            }

            // Determine event type & status cleanly without faking real-time
            if ($arrivalTime && ! $departureTime) {
                $eventType = PortCall::EVENT_ARRIVAL;
                $status = strtoupper((string) ($item['status'] ?? 'IN_PORT'));
            } elseif ($departureTime) {
                $eventType = PortCall::EVENT_DEPARTURE;
                $status = strtoupper((string) ($item['status'] ?? 'DEPARTED'));
            } else {
                $eventType = PortCall::EVENT_CALL;
                $status = strtoupper((string) ($item['status'] ?? 'HISTORICAL'));
            }

            // Free tier returns historical/archive data (do not mark as real-time live)
            $isHistorical = true;

            $matchedVessel = $defaultVessel ?? Vessel::query()
                ->when($mmsi, fn ($q) => $q->where('mmsi', (string) $mmsi))
                ->when(! $mmsi && $imo, fn ($q) => $q->where('imo_number', (string) $imo))
                ->first();

            $matchedPort = $defaultPort ?? Location::query()
                ->where('type', 'PORT')
                ->when($portLocode, function ($q) use ($portLocode) {
                    $upper = strtoupper((string) $portLocode);
                    $q->where('unlocode', $upper)->orWhere('code', $upper);
                })
                ->first();

            $hashPayload = [
                'source_provider' => self::PROVIDER_NAME,
                'mmsi' => $mmsi,
                'imo_number' => $imo,
                'vessel_name' => $vesselName,
                'port_locode' => $portLocode,
                'external_port_id' => $externalPortId,
                'port_name' => $portName,
                'event_type' => $eventType,
                'arrival_time' => $arrivalTime?->toIso8601String(),
                'departure_time' => $departureTime?->toIso8601String(),
            ];

            $eventHash = PortCall::buildEventHash($hashPayload);

            $existing = PortCall::where('event_hash', $eventHash)->first();
            if ($existing) {
                $duplicates++;
                continue;
            }

            $draught = $item['draught'] ?? $item['draught_arrival'] ?? $item['draught_departure'] ?? null;

            PortCall::create([
                'vessel_id' => $matchedVessel?->id,
                'port_id' => $matchedPort?->id,
                'mmsi' => $mmsi ? (string) $mmsi : null,
                'imo_number' => $imo ? (string) $imo : null,
                'vessel_name' => $vesselName ? (string) $vesselName : null,
                'port_name' => (string) $portName,
                'port_locode' => $portLocode ? strtoupper((string) $portLocode) : null,
                'external_port_id' => $externalPortId ? (string) $externalPortId : null,
                'event_type' => $eventType,
                'arrival_time' => $arrivalTime,
                'departure_time' => $departureTime,
                'previous_port_name' => $prevPort['name'] ?? ($item['previous_port_name'] ?? null),
                'previous_port_locode' => $prevPort['locode'] ?? ($item['previous_port_locode'] ?? null),
                'next_port_name' => $nextPort['name'] ?? ($item['next_port_name'] ?? null),
                'next_port_locode' => $nextPort['locode'] ?? ($item['next_port_locode'] ?? null),
                'draught_meters' => is_numeric($draught) ? (float) $draught : null,
                'status' => $status,
                'source_provider' => self::PROVIDER_NAME,
                'is_historical' => $isHistorical,
                'event_hash' => $eventHash,
                'fetched_at' => $fetchedAt,
                'raw_payload' => [
                    'cargo_estimate' => $item['cargo_estimate'] ?? null,
                    'dwell_hours' => $item['dwell_hours'] ?? null,
                ],
            ]);

            $stored++;
        }

        return ['stored' => $stored, 'duplicates' => $duplicates];
    }

    /**
     * Explicit Free Tier limitations summary for transparent UI & API disclosure.
     */
    public function getFreeTierLimitations(): array
    {
        $limit = (int) config('services.ais_trail.free_monthly_credits', 500);
        $historyDays = (int) config('services.ais_trail.history_days_limit', 7);
        $rateLimit = (int) config('services.ais_trail.rate_limit_per_second', 1);

        return [
            'plan' => 'Free Tier',
            'monthly_credits' => $limit,
            'history_window_days' => $historyDays,
            'rate_limit_per_second' => $rateLimit,
            'global_multi_port_search_supported' => false,
            'data_nature' => 'Historical / Archive Port Calls (bukan stream real-time)',
            'notes' => "Paket gratis AIS Trail dibatasi {$limit} kredit/bulan (1 kredit per record port-call), riwayat maksimal {$historyDays} hari terakhir, rate limit {$rateLimit} req/detik, dan endpoint global /v1/port-calls hanya tersedia pada paket berbayar.",
        ];
    }

    /**
     * Record AIS Trail credit consumption & status in `vessel_data_sources` (never storing secrets).
     */
    protected function updateDataSourceStatus(
        string $status,
        ?string $error = null,
        bool $isSuccess = false,
        int $creditsConsumed = 0,
        ?string $creditResetAt = null
    ): void {
        try {
            $monthlyLimit = (int) config('services.ais_trail.free_monthly_credits', 500);

            $record = VesselDataSource::firstOrCreate(
                ['provider_key' => VesselDataSource::PROVIDER_AIS_TRAIL],
                [
                    'name' => 'AIS Trail Port Calls (api.aistrail.com)',
                    'data_category' => 'PORT_CALLS',
                    'is_enabled' => (bool) config('services.ais_trail.enabled', true),
                    'is_free_tier' => true,
                    'monthly_credit_limit' => $monthlyLimit,
                    'credits_used_this_month' => 0,
                    'credits_remaining' => $monthlyLimit,
                    'rate_limit_description' => 'Free Tier: 1 req/s, 500 credits/month, 7 days history',
                    'limitations_note' => $this->getFreeTierLimitations()['notes'],
                ]
            );

            $now = Carbon::now('UTC');
            $used = $record->credits_used_this_month + max(0, $creditsConsumed);
            $remaining = $status === 'OUT_OF_CREDITS' ? 0 : max(0, $monthlyLimit - $used);

            $record->update([
                'is_enabled' => (bool) config('services.ais_trail.enabled', true),
                'status' => $status,
                'requests_count' => $record->requests_count + 1,
                'credits_used_this_month' => $used,
                'credits_remaining' => $remaining,
                'credit_reset_at' => $creditResetAt ? Carbon::parse($creditResetAt)->utc() : $record->credit_reset_at,
                'last_sync_at' => $now,
                'last_success_at' => $isSuccess ? $now : $record->last_success_at,
                'last_error' => $isSuccess ? null : ($error ? mb_substr($error, 0, 500) : $record->last_error),
            ]);
        } catch (Throwable) {
            // Do not fail sync if metadata persistence errors
        }
    }
}
