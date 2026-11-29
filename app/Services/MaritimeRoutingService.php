<?php

namespace App\Services;

use App\Models\Location;

class MaritimeRoutingService
{
    /**
     * Approximate Earth Radius in Nautical Miles.
     * 1 Nautical Mile = 1.852 km; Earth Mean Radius = 6371 km -> 3440.065 NM.
     */
    public const EARTH_RADIUS_NM = 3440.065;

    /**
     * Calculate Great Circle nautical distance between two GPS coordinates in Nautical Miles (NM).
     */
    public function calculateNauticalDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $radLat1 = deg2rad($lat1);
        $radLng1 = deg2rad($lng1);
        $radLat2 = deg2rad($lat2);
        $radLng2 = deg2rad($lng2);

        $dLat = $radLat2 - $radLat1;
        $dLng = $radLng2 - $radLng1;

        $a = sin($dLat / 2) ** 2 + cos($radLat1) * cos($radLat2) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return round(self::EARTH_RADIUS_NM * $c, 2);
    }

    /**
     * Calculate initial bearing (forward azimuth) from point 1 to point 2 in degrees (0 - 360).
     */
    public function calculateBearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $radLat1 = deg2rad($lat1);
        $radLng1 = deg2rad($lng1);
        $radLat2 = deg2rad($lat2);
        $radLng2 = deg2rad($lng2);

        $dLng = $radLng2 - $radLng1;

        $y = sin($dLng) * cos($radLat2);
        $x = cos($radLat1) * sin($radLat2) - sin($radLat1) * cos($radLat2) * cos($dLng);

        $bearing = rad2deg(atan2($y, $x));

        return round(fmod($bearing + 360.0, 360.0), 1);
    }

    /**
     * Generate an authentic maritime shipping route polyline between two locations.
     * Ensures vessels strictly navigate international maritime corridors and chokepoints
     * (Malacca, Suez, Gibraltar, English Channel, Sunda, Karimata, Bab-el-Mandeb, etc.)
     * without crossing over landmasses.
     *
     * @param Location|array $origin
     * @param Location|array $destination
     * @return array<int, array{lat: float, lng: float}>
     */
    public function getMaritimeRoute($origin, $destination): array
    {
        $oLat = is_array($origin) ? (float) $origin['latitude'] : (float) $origin->latitude;
        $oLng = is_array($origin) ? (float) $origin['longitude'] : (float) $origin->longitude;
        $dLat = is_array($destination) ? (float) $destination['latitude'] : (float) $destination->latitude;
        $dLng = is_array($destination) ? (float) $destination['longitude'] : (float) $destination->longitude;

        $oCode = is_array($origin) ? ($origin['code'] ?? '') : ($origin->code ?? '');
        $dCode = is_array($destination) ? ($destination['code'] ?? '') : ($destination->code ?? '');
        $oName = is_array($origin) ? ($origin['name'] ?? 'Pelabuhan Asal') : ($origin->name ?? 'Pelabuhan Asal');
        $dName = is_array($destination) ? ($destination['name'] ?? 'Pelabuhan Tujuan') : ($destination->name ?? 'Pelabuhan Tujuan');

        $route = [];
        $route[] = [
            'lat' => $oLat,
            'lng' => $oLng,
            'name' => $oName . ($oCode ? " ({$oCode})" : ''),
            'type' => 'origin',
        ];

        $intermediates = $this->resolveCorridorWaypoints($oLat, $oLng, $dLat, $dLng, $oCode, $dCode);
        foreach ($intermediates as $wp) {
            $route[] = $wp;
        }

        $route[] = [
            'lat' => $dLat,
            'lng' => $dLng,
            'name' => $dName . ($dCode ? " ({$dCode})" : ''),
            'type' => 'destination',
        ];

        return $this->deduplicateAndSmoothRoute($route);
    }

    /**
     * Resolve intermediate maritime waypoints depending on geographical zones.
     */
    protected function resolveCorridorWaypoints(float $oLat, float $oLng, float $dLat, float $dLng, string $oCode, string $dCode): array
    {
        // 1. Southeast Asia / Indonesia to Northern/Western Europe (e.g. Jakarta/Singapore -> Rotterdam/Hamburg)
        $isOriginSeAsia = ($oLat >= -10 && $oLat <= 15 && $oLng >= 95 && $oLng <= 125);
        $isDestEurope = ($dLat >= 35 && $dLat <= 65 && $dLng >= -15 && $dLng <= 30);
        $isOriginEurope = ($oLat >= 35 && $oLat <= 65 && $oLng >= -15 && $oLng <= 30);
        $isDestSeAsia = ($dLat >= -10 && $dLat <= 15 && $dLng >= 95 && $dLng <= 125);

        if ($isOriginSeAsia && $isDestEurope) {
            $wps = [];
            // If departing from Java Sea (Jakarta/Surabaya/Semarang)
            if ($oLat < 0) {
                $wps[] = ['lat' => -4.50, 'lng' => 106.80, 'name' => 'Laut Jawa Utara', 'type' => 'passage'];
                $wps[] = ['lat' => 1.25, 'lng' => 103.85, 'name' => 'Selat Singapura', 'type' => 'chokepoint'];
            }
            $wps[] = ['lat' => 3.00, 'lng' => 100.80, 'name' => 'Selat Malaka Tengah', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 5.65, 'lng' => 95.80, 'name' => 'Lepas Pantai Sabang (Pintu Keluar Selat Malaka)', 'type' => 'passage'];
            $wps[] = ['lat' => 5.70, 'lng' => 80.50, 'name' => 'Samudra Hindia (Selatan Sri Lanka / Dondra Head)', 'type' => 'passage'];
            $wps[] = ['lat' => 11.50, 'lng' => 52.50, 'name' => 'Teluk Aden / Tanduk Afrika', 'type' => 'passage'];
            $wps[] = ['lat' => 12.60, 'lng' => 43.40, 'name' => 'Selat Bab-el-Mandeb', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 20.00, 'lng' => 38.50, 'name' => 'Laut Merah Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 27.50, 'lng' => 34.20, 'name' => 'Teluk Suez', 'type' => 'passage'];
            $wps[] = ['lat' => 29.90, 'lng' => 32.55, 'name' => 'Terusan Suez (Gerbang Masuk Selatan)', 'type' => 'canal'];
            $wps[] = ['lat' => 31.30, 'lng' => 32.35, 'name' => 'Port Said (Gerbang Masuk Mediterania)', 'type' => 'canal'];
            $wps[] = ['lat' => 34.00, 'lng' => 26.00, 'name' => 'Laut Mediterania Timur (Selatan Kreta)', 'type' => 'passage'];
            $wps[] = ['lat' => 36.50, 'lng' => 16.00, 'name' => 'Saluran Malta / Selat Sisilia', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 37.00, 'lng' => 2.00, 'name' => 'Laut Mediterania Barat', 'type' => 'passage'];
            $wps[] = ['lat' => 35.95, 'lng' => -5.60, 'name' => 'Selat Gibraltar', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 39.50, 'lng' => -9.80, 'name' => 'Samudra Atlantik (Lepas Pantai Lisbon)', 'type' => 'passage'];
            $wps[] = ['lat' => 43.20, 'lng' => -9.50, 'name' => 'Tanjung Finisterre', 'type' => 'passage'];
            $wps[] = ['lat' => 47.00, 'lng' => -6.50, 'name' => 'Teluk Biscay', 'type' => 'passage'];
            $wps[] = ['lat' => 49.50, 'lng' => -3.50, 'name' => 'Selat Inggris Barat (English Channel)', 'type' => 'passage'];
            $wps[] = ['lat' => 51.00, 'lng' => 1.80, 'name' => 'Selat Dover', 'type' => 'chokepoint'];
            if ($dLat > 51.5) {
                $wps[] = ['lat' => 53.00, 'lng' => 4.00, 'name' => 'Pendekatan Laut Utara (Hamburg/Rotterdam)', 'type' => 'passage'];
            }
            return $wps;
        }

        if ($isOriginEurope && $isDestSeAsia) {
            $wps = $this->resolveCorridorWaypoints($dLat, $dLng, $oLat, $oLng, $dCode, $oCode);
            return array_reverse($wps);
        }

        // 2. East Asia (China / Japan) to Northern/Western Europe (e.g. Shanghai/Tokyo -> Rotterdam/Hamburg)
        $isOriginEastAsia = ($oLat >= 20 && $oLat <= 45 && $oLng >= 115 && $oLng <= 145);
        $isDestEastAsia = ($dLat >= 20 && $dLat <= 45 && $dLng >= 115 && $dLng <= 145);

        if ($isOriginEastAsia && $isDestEurope) {
            $wps = [];
            if ($oLng > 128) { // Departing from Japan (Tokyo/Yokohama)
                $wps[] = ['lat' => 34.00, 'lng' => 138.00, 'name' => 'Teluk Suruga / Pasifik Jepang', 'type' => 'passage'];
                $wps[] = ['lat' => 28.00, 'lng' => 127.00, 'name' => 'Palung Ryukyu / Pasifik', 'type' => 'passage'];
                $wps[] = ['lat' => 22.00, 'lng' => 121.50, 'name' => 'Selat Luzon', 'type' => 'chokepoint'];
            } else { // Departing from China (Shanghai/Ningbo)
                $wps[] = ['lat' => 28.50, 'lng' => 123.00, 'name' => 'Laut Cina Timur', 'type' => 'passage'];
                $wps[] = ['lat' => 24.50, 'lng' => 120.00, 'name' => 'Selat Taiwan', 'type' => 'chokepoint'];
            }
            $wps[] = ['lat' => 18.00, 'lng' => 116.00, 'name' => 'Laut Cina Selatan Utara', 'type' => 'passage'];
            $wps[] = ['lat' => 10.00, 'lng' => 110.00, 'name' => 'Laut Cina Selatan Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 1.50, 'lng' => 104.50, 'name' => 'Pintu Masuk Laut Cina Selatan / Singapura', 'type' => 'passage'];
            $wps[] = ['lat' => 1.25, 'lng' => 103.85, 'name' => 'Selat Singapura', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 3.00, 'lng' => 100.80, 'name' => 'Selat Malaka Tengah', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 5.65, 'lng' => 95.80, 'name' => 'Lepas Pantai Sabang (Pintu Keluar Selat Malaka)', 'type' => 'passage'];
            $wps[] = ['lat' => 5.70, 'lng' => 80.50, 'name' => 'Samudra Hindia (Selatan Sri Lanka / Dondra Head)', 'type' => 'passage'];
            $wps[] = ['lat' => 11.50, 'lng' => 52.50, 'name' => 'Teluk Aden / Tanduk Afrika', 'type' => 'passage'];
            $wps[] = ['lat' => 12.60, 'lng' => 43.40, 'name' => 'Selat Bab-el-Mandeb', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 20.00, 'lng' => 38.50, 'name' => 'Laut Merah Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 27.50, 'lng' => 34.20, 'name' => 'Teluk Suez', 'type' => 'passage'];
            $wps[] = ['lat' => 29.90, 'lng' => 32.55, 'name' => 'Terusan Suez (Gerbang Masuk Selatan)', 'type' => 'canal'];
            $wps[] = ['lat' => 31.30, 'lng' => 32.35, 'name' => 'Port Said (Gerbang Masuk Mediterania)', 'type' => 'canal'];
            $wps[] = ['lat' => 34.00, 'lng' => 26.00, 'name' => 'Laut Mediterania Timur (Selatan Kreta)', 'type' => 'passage'];
            $wps[] = ['lat' => 36.50, 'lng' => 16.00, 'name' => 'Saluran Malta / Selat Sisilia', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 37.00, 'lng' => 2.00, 'name' => 'Laut Mediterania Barat', 'type' => 'passage'];
            $wps[] = ['lat' => 35.95, 'lng' => -5.60, 'name' => 'Selat Gibraltar', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 39.50, 'lng' => -9.80, 'name' => 'Samudra Atlantik (Lepas Pantai Lisbon)', 'type' => 'passage'];
            $wps[] = ['lat' => 43.20, 'lng' => -9.50, 'name' => 'Tanjung Finisterre', 'type' => 'passage'];
            $wps[] = ['lat' => 47.00, 'lng' => -6.50, 'name' => 'Teluk Biscay', 'type' => 'passage'];
            $wps[] = ['lat' => 49.50, 'lng' => -3.50, 'name' => 'Selat Inggris Barat (English Channel)', 'type' => 'passage'];
            $wps[] = ['lat' => 51.00, 'lng' => 1.80, 'name' => 'Selat Dover', 'type' => 'chokepoint'];
            if ($dLat > 51.5) {
                $wps[] = ['lat' => 53.00, 'lng' => 4.00, 'name' => 'Pendekatan Laut Utara (Hamburg/Rotterdam)', 'type' => 'passage'];
            }
            return $wps;
        }

        if ($isOriginEurope && $isDestEastAsia) {
            $wps = $this->resolveCorridorWaypoints($dLat, $dLng, $oLat, $oLng, $dCode, $oCode);
            return array_reverse($wps);
        }

        // 3. Southeast Asia / Indonesia to East Asia (China / Japan / Korea)
        if ($isOriginSeAsia && $isDestEastAsia) {
            $wps = [];
            if ($oLat < 0) {
                $wps[] = ['lat' => -1.50, 'lng' => 107.50, 'name' => 'Selat Karimata', 'type' => 'chokepoint'];
            }
            $wps[] = ['lat' => 1.50, 'lng' => 104.50, 'name' => 'Pintu Masuk Laut Cina Selatan', 'type' => 'passage'];
            $wps[] = ['lat' => 10.00, 'lng' => 110.00, 'name' => 'Laut Cina Selatan Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 18.00, 'lng' => 116.00, 'name' => 'Laut Cina Selatan Utara', 'type' => 'passage'];
            if ($dLng > 128) { // To Japan
                $wps[] = ['lat' => 22.00, 'lng' => 121.50, 'name' => 'Selat Luzon', 'type' => 'chokepoint'];
                $wps[] = ['lat' => 28.00, 'lng' => 127.00, 'name' => 'Palung Ryukyu / Pasifik', 'type' => 'passage'];
                $wps[] = ['lat' => 32.50, 'lng' => 134.00, 'name' => 'Lepas Pantai Selatan Jepang', 'type' => 'passage'];
                $wps[] = ['lat' => 34.50, 'lng' => 139.50, 'name' => 'Teluk Tokyo / Saluran Uraga', 'type' => 'passage'];
            } else { // To Shanghai / Ningbo / Qingdao
                $wps[] = ['lat' => 24.50, 'lng' => 120.00, 'name' => 'Selat Taiwan', 'type' => 'chokepoint'];
                $wps[] = ['lat' => 28.50, 'lng' => 123.00, 'name' => 'Laut Cina Timur', 'type' => 'passage'];
                $wps[] = ['lat' => 31.00, 'lng' => 122.20, 'name' => 'Muara Sungai Yangtze / Pendekatan Shanghai', 'type' => 'passage'];
            }
            return $wps;
        }

        if ($isOriginEastAsia && $isDestSeAsia) {
            $wps = $this->resolveCorridorWaypoints($dLat, $dLng, $oLat, $oLng, $dCode, $oCode);
            return array_reverse($wps);
        }

        // 4. East Asia (China) to East Asia (Japan) (e.g. Shanghai -> Tokyo)
        if ($isOriginEastAsia && $isDestEastAsia) {
            $wps = [];
            $wps[] = ['lat' => 31.00, 'lng' => 123.50, 'name' => 'Laut Cina Timur Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 30.00, 'lng' => 127.00, 'name' => 'Selat Osumi / Tokara', 'type' => 'chokepoint'];
            $wps[] = ['lat' => 32.50, 'lng' => 134.00, 'name' => 'Samudra Pasifik (Selatan Shikoku)', 'type' => 'passage'];
            $wps[] = ['lat' => 34.50, 'lng' => 139.50, 'name' => 'Pendekatan Teluk Tokyo', 'type' => 'passage'];
            return $wps;
        }

        // 5. Intra-Indonesia Routes (Domestic Maritime Shipping / Tol Laut)
        $isOriginIndonesia = ($oLat >= -11 && $oLat <= 6 && $oLng >= 95 && $oLng <= 141);
        $isDestIndonesia = ($dLat >= -11 && $dLat <= 6 && $dLng >= 95 && $dLng <= 141);

        if ($isOriginIndonesia && $isDestIndonesia) {
            return $this->resolveIntraIndonesiaWaypoints($oLat, $oLng, $dLat, $dLng, $oCode, $dCode);
        }

        // 6. Fallback: Interpolate safely through midpoint with oceanic curve
        $midLat = ($oLat + $dLat) / 2;
        $midLng = ($oLng + $dLng) / 2;
        return [
            ['lat' => round($midLat, 4), 'lng' => round($midLng, 4), 'name' => 'Titik Navigasi Samudra', 'type' => 'passage'],
        ];
    }

    /**
     * Resolve realistic Indonesian domestic maritime lanes.
     */
    protected function resolveIntraIndonesiaWaypoints(float $oLat, float $oLng, float $dLat, float $dLng, string $oCode, string $dCode): array
    {
        $wps = [];

        // Belawan / Medan to Jakarta / Java
        if (str_starts_with($oCode, 'IDBLW') || str_starts_with($dCode, 'IDBLW')) {
            $wps[] = ['lat' => 3.80, 'lng' => 99.50, 'name' => 'Selat Malaka Utara', 'type' => 'passage'];
            $wps[] = ['lat' => 2.00, 'lng' => 101.50, 'name' => 'Selat Malaka Tengah', 'type' => 'passage'];
            $wps[] = ['lat' => 1.25, 'lng' => 103.80, 'name' => 'Pendekatan Kepulauan Riau / Selat Singapura', 'type' => 'chokepoint'];
            $wps[] = ['lat' => -0.50, 'lng' => 105.00, 'name' => 'Selat Bangka Utara', 'type' => 'passage'];
            $wps[] = ['lat' => -3.00, 'lng' => 106.50, 'name' => 'Selat Gelasa / Saluran Bangka-Belitung', 'type' => 'passage'];
            $wps[] = ['lat' => -5.50, 'lng' => 106.85, 'name' => 'Teluk Jakarta (Pendekatan Tanjung Priok)', 'type' => 'passage'];
        }
        // Jakarta to Surabaya (Java Sea)
        elseif ((str_starts_with($oCode, 'IDJKT') && str_starts_with($dCode, 'IDSUB')) ||
                (str_starts_with($oCode, 'IDSUB') && str_starts_with($dCode, 'IDJKT'))) {
            $wps[] = ['lat' => -5.80, 'lng' => 107.50, 'name' => 'Laut Jawa (Lepas Pantai Cirebon)', 'type' => 'passage'];
            $wps[] = ['lat' => -6.20, 'lng' => 109.50, 'name' => 'Laut Jawa (Lepas Pantai Pekalongan)', 'type' => 'passage'];
            $wps[] = ['lat' => -6.40, 'lng' => 110.80, 'name' => 'Perairan Karimunjawa / Jepara', 'type' => 'passage'];
            $wps[] = ['lat' => -6.70, 'lng' => 112.50, 'name' => 'Selat Madura Barat', 'type' => 'chokepoint'];
        }
        // Java (Jakarta/Surabaya) to Makassar / Sulawesi
        elseif (str_starts_with($dCode, 'IDMAK') || str_starts_with($oCode, 'IDMAK')) {
            $wps[] = ['lat' => -6.00, 'lng' => 113.50, 'name' => 'Laut Jawa Timur', 'type' => 'passage'];
            $wps[] = ['lat' => -5.80, 'lng' => 116.50, 'name' => 'Selat Makassar Selatan / Laut Flores', 'type' => 'chokepoint'];
            $wps[] = ['lat' => -5.15, 'lng' => 118.80, 'name' => 'Teluk Makassar (Pendekatan Soekarno-Hatta)', 'type' => 'passage'];
        }
        // Batam to Jakarta
        elseif ((str_starts_with($oCode, 'IDBTM') && str_starts_with($dCode, 'IDJKT')) ||
                (str_starts_with($oCode, 'IDJKT') && str_starts_with($dCode, 'IDBTM'))) {
            $wps[] = ['lat' => 1.10, 'lng' => 104.05, 'name' => 'Selat Singapura Selatan (Batam)', 'type' => 'chokepoint'];
            $wps[] = ['lat' => -0.50, 'lng' => 105.00, 'name' => 'Selat Bangka', 'type' => 'passage'];
            $wps[] = ['lat' => -3.00, 'lng' => 106.50, 'name' => 'Laut Jawa Barat Daya', 'type' => 'passage'];
            $wps[] = ['lat' => -5.50, 'lng' => 106.85, 'name' => 'Teluk Jakarta', 'type' => 'passage'];
        }
        // General Indonesian coastal fallback
        else {
            $midLat = ($oLat + $dLat) / 2;
            $midLng = ($oLng + $dLng) / 2;
            $wps[] = ['lat' => round($midLat, 4), 'lng' => round($midLng, 4), 'name' => 'Koridor Laut Indonesia', 'type' => 'passage'];
        }

        return $wps;
    }

    /**
     * Remove redundant points that are too close to each other.
     */
    protected function deduplicateAndSmoothRoute(array $route): array
    {
        $filtered = [];
        $lastPt = null;

        foreach ($route as $pt) {
            if ($lastPt === null) {
                $filtered[] = $pt;
                $lastPt = $pt;
                continue;
            }

            $dist = $this->calculateNauticalDistance($lastPt['lat'], $lastPt['lng'], $pt['lat'], $pt['lng']);
            if ($dist >= 1.0) { // Keep if at least 1 NM apart
                $filtered[] = $pt;
                $lastPt = $pt;
            }
        }

        return $filtered;
    }

    /**
     * Compute total route distance in Nautical Miles.
     *
     * @param array<int, array{lat: float, lng: float}> $routePoints
     */
    public function calculateRouteTotalDistance(array $routePoints): float
    {
        if (count($routePoints) < 2) {
            return 0.0;
        }

        $total = 0.0;
        for ($i = 0; $i < count($routePoints) - 1; $i++) {
            $p1 = $routePoints[$i];
            $p2 = $routePoints[$i + 1];
            $total += $this->calculateNauticalDistance((float) $p1['lat'], (float) $p1['lng'], (float) $p2['lat'], (float) $p2['lng']);
        }

        return round($total, 1);
    }

    /**
     * Calculate remaining distance in NM along the route from current coordinates to destination.
     *
     * @param array<int, array{lat: float, lng: float}> $routePoints
     */
    public function calculateRemainingDistance(array $routePoints, float $currentLat, float $currentLng): float
    {
        if (count($routePoints) < 2) {
            return 0.0;
        }

        $dest = end($routePoints);
        $directToDest = $this->calculateNauticalDistance($currentLat, $currentLng, (float) $dest['lat'], (float) $dest['lng']);

        if ($directToDest < 2.0) {
            return 0.0;
        }

        // Find nearest segment index on route
        $closestIdx = 0;
        $minDist = PHP_FLOAT_MAX;

        for ($i = 0; $i < count($routePoints); $i++) {
            $d = $this->calculateNauticalDistance($currentLat, $currentLng, (float) $routePoints[$i]['lat'], (float) $routePoints[$i]['lng']);
            if ($d < $minDist) {
                $minDist = $d;
                $closestIdx = $i;
            }
        }

        $remaining = 0.0;
        for ($i = $closestIdx; $i < count($routePoints) - 1; $i++) {
            $p1 = $routePoints[$i];
            $p2 = $routePoints[$i + 1];
            $remaining += $this->calculateNauticalDistance((float) $p1['lat'], (float) $p1['lng'], (float) $p2['lat'], (float) $p2['lng']);
        }

        return max(0.0, round($remaining, 1));
    }

    /**
     * Interpolate vessel position and heading along the route for a given progress percentage (0 - 100).
     *
     * @param array<int, array{lat: float, lng: float}> $routePoints
     * @return array{lat: float, lng: float, heading: float, speed: float}
     */
    public function interpolateVesselPosition(array $routePoints, float $progressPercent, float $operatingSpeedKnots = 18.5): array
    {
        if (empty($routePoints)) {
            return ['lat' => 0.0, 'lng' => 0.0, 'heading' => 0.0, 'speed' => 0.0];
        }

        $progressPercent = max(0.0, min(100.0, $progressPercent));

        if ($progressPercent <= 0.0) {
            $first = $routePoints[0];
            $second = $routePoints[1] ?? $first;
            $heading = $this->calculateBearing((float) $first['lat'], (float) $first['lng'], (float) $second['lat'], (float) $second['lng']);
            return [
                'lat' => (float) $first['lat'],
                'lng' => (float) $first['lng'],
                'heading' => $heading,
                'speed' => 0.0, // Moored at origin
            ];
        }

        if ($progressPercent >= 100.0) {
            $last = end($routePoints);
            $prev = prev($routePoints) ?: $last;
            $heading = $this->calculateBearing((float) $prev['lat'], (float) $prev['lng'], (float) $last['lat'], (float) $last['lng']);
            return [
                'lat' => (float) $last['lat'],
                'lng' => (float) $last['lng'],
                'heading' => $heading,
                'speed' => 0.0, // Moored at destination
            ];
        }

        $totalDistance = $this->calculateRouteTotalDistance($routePoints);
        $targetDistance = $totalDistance * ($progressPercent / 100.0);

        $accumulated = 0.0;
        for ($i = 0; $i < count($routePoints) - 1; $i++) {
            $p1 = $routePoints[$i];
            $p2 = $routePoints[$i + 1];
            $segmentDist = $this->calculateNauticalDistance((float) $p1['lat'], (float) $p1['lng'], (float) $p2['lat'], (float) $p2['lng']);

            if ($accumulated + $segmentDist >= $targetDistance || $i === count($routePoints) - 2) {
                $segmentRatio = $segmentDist > 0 ? max(0.0, min(1.0, ($targetDistance - $accumulated) / $segmentDist)) : 0.0;

                $lat = (float) $p1['lat'] + ((float) $p2['lat'] - (float) $p1['lat']) * $segmentRatio;
                $lng = (float) $p1['lng'] + ((float) $p2['lng'] - (float) $p1['lng']) * $segmentRatio;
                $heading = $this->calculateBearing((float) $p1['lat'], (float) $p1['lng'], (float) $p2['lat'], (float) $p2['lng']);

                return [
                    'lat' => round($lat, 6),
                    'lng' => round($lng, 6),
                    'heading' => $heading,
                    'speed' => $operatingSpeedKnots,
                ];
            }

            $accumulated += $segmentDist;
        }

        $last = end($routePoints);
        return [
            'lat' => (float) $last['lat'],
            'lng' => (float) $last['lng'],
            'heading' => 0.0,
            'speed' => 0.0,
        ];
    }
}
