<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Open-Meteo Weather API Integration (P12)
    |--------------------------------------------------------------------------
    |
    | Open-Meteo provides free, open-source weather forecasts without requiring
    | an API key for compliant non-commercial usage.
    |
    */
    'open_meteo' => [
        'base_url' => env('OPEN_METEO_BASE_URL', 'https://api.open-meteo.com/v1/forecast'),
        'timeout' => (int) env('OPEN_METEO_TIMEOUT', 3),
        'connect_timeout' => (int) env('OPEN_METEO_CONNECT_TIMEOUT', 2),
        'cache_ttl' => (int) env('OPEN_METEO_CACHE_TTL', 1800),
        'enabled' => filter_var(env('OPEN_METEO_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenStreetMap Nominatim Geocoding API Integration (P12)
    |--------------------------------------------------------------------------
    |
    | OpenStreetMap Nominatim provides forward and reverse geocoding services.
    | Compliance requires a valid User-Agent header and rate-limit considerations.
    |
    */
    'geocoding' => [
        'base_url' => env('GEOCODING_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'timeout' => (int) env('GEOCODING_TIMEOUT', 3),
        'connect_timeout' => (int) env('GEOCODING_CONNECT_TIMEOUT', 2),
        'cache_ttl' => (int) env('GEOCODING_CACHE_TTL', 86400),
        'enabled' => filter_var(env('GEOCODING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'user_agent' => env('GEOCODING_USER_AGENT', 'CargoTrace-Platform/1.0 (contact@cargotrace.test)'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Open Waters AIS Vessel Tracking API Integration
    |--------------------------------------------------------------------------
    |
    | Open Waters AIS (ais.openwaters.io) provides community-driven live AIS
    | vessel traffic via REST GeoJSON (/v1/vessels) and WebSocket streams
    | (/v1/stream and aisstream.io-compatible /v0/stream).
    |
    */
    'open_waters_ais' => [
        'base_url' => env('OPEN_WATERS_AIS_BASE_URL', 'https://ais.openwaters.io'),
        'ws_url' => env('OPEN_WATERS_AIS_WS_URL', 'wss://ais.openwaters.io/v1/stream'),
        'api_key' => env('OPEN_WATERS_AIS_API_KEY'),
        'timeout' => (int) env('OPEN_WATERS_AIS_TIMEOUT', 5),
        'connect_timeout' => (int) env('OPEN_WATERS_AIS_CONNECT_TIMEOUT', 3),
        'cache_ttl' => (int) env('OPEN_WATERS_AIS_CACHE_TTL', 120),
        'live_threshold_minutes' => (int) env('OPEN_WATERS_AIS_LIVE_MINUTES', 15),
        'stale_after_minutes' => (int) env('OPEN_WATERS_AIS_STALE_MINUTES', 60),
        'rate_limit_per_minute' => (int) env('OPEN_WATERS_AIS_RATE_LIMIT_PER_MINUTE', 30),
        'enabled' => filter_var(env('OPEN_WATERS_AIS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | AIS Trail Port Calls & Maritime Intelligence API Integration
    |--------------------------------------------------------------------------
    |
    | AIS Trail (api.aistrail.com) provides port lookup (/v1/ports) and port
    | call arrivals/departures (/v1/ports/{port_id}/calls, /v1/vessels/{mmsi}/port-calls).
    | Free Tier: 500 credits/month, 7 days history, 1 req/s rate limit.
    |
    */
    'ais_trail' => [
        'base_url' => env('AIS_TRAIL_BASE_URL', 'https://api.aistrail.com'),
        'api_key' => env('AIS_TRAIL_API_KEY'),
        'timeout' => (int) env('AIS_TRAIL_TIMEOUT', 8),
        'connect_timeout' => (int) env('AIS_TRAIL_CONNECT_TIMEOUT', 3),
        'cache_ttl' => (int) env('AIS_TRAIL_CACHE_TTL', 900),
        'port_cache_ttl' => (int) env('AIS_TRAIL_PORT_CACHE_TTL', 86400),
        'rate_limit_per_second' => (int) env('AIS_TRAIL_RATE_LIMIT_PER_SEC', 1),
        'free_monthly_credits' => (int) env('AIS_TRAIL_FREE_MONTHLY_CREDITS', 500),
        'history_days_limit' => (int) env('AIS_TRAIL_HISTORY_DAYS_LIMIT', 7),
        'enabled' => filter_var(env('AIS_TRAIL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

];
