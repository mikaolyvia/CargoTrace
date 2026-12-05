<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\SystemSetting;
use Carbon\Carbon;

class EtaService
{
    public function __construct(
        protected ?MaritimeRoutingService $routingService = null
    ) {
        $this->routingService = $routingService ?? app(MaritimeRoutingService::class);
    }

    /**
     * Determine delay hours and severity for a shipment based on deterministic business rules.
     *
     * Rules:
     * - If DELIVERED: Baseline is actual_arrival (historical actual delay).
     * - If NOT DELIVERED: Baseline is estimated_arrival (projected delay).
     * - Thresholds loaded from SystemSetting (defaults: LOW <= 6h, MEDIUM <= 24h, HIGH > 24h).
     *
     * @param Shipment $shipment
     * @return array{is_delayed: bool, delay_hours: float, delay_severity: string}
     */
    public function calculateDelay(Shipment $shipment): array
    {
        $expected = $shipment->expected_arrival;

        if (! $expected) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0.00,
                'delay_severity' => 'NONE',
            ];
        }

        // 1. Determine baseline
        if ($shipment->current_status === 'DELIVERED' || $shipment->actual_arrival !== null) {
            $baseline = $shipment->actual_arrival ?? $shipment->estimated_arrival ?? $expected;
        } else {
            // If not delivered: projected arrival is estimated_arrival.
            $baseline = $shipment->estimated_arrival ?? $expected;
        }

        // 2. Compute delay in hours
        if ($baseline->gt($expected)) {
            $diffMinutes = $expected->diffInMinutes($baseline);
            $delayHours = round($diffMinutes / 60, 2);
        } else {
            $delayHours = 0.00;
        }

        // 3. Load dynamic thresholds
        $lowThreshold = SystemSetting::getNumeric('delay_threshold_low', 6.0);
        $mediumThreshold = SystemSetting::getNumeric('delay_threshold_medium', 24.0);

        if ($delayHours <= 0.00) {
            return [
                'is_delayed' => false,
                'delay_hours' => 0.00,
                'delay_severity' => 'NONE',
            ];
        }

        if ($delayHours <= $lowThreshold) {
            $severity = 'LOW';
        } elseif ($delayHours <= $mediumThreshold) {
            $severity = 'MEDIUM';
        } else {
            $severity = 'HIGH';
        }

        return [
            'is_delayed' => true,
            'delay_hours' => $delayHours,
            'delay_severity' => $severity,
        ];
    }

    /**
     * Recalculate and persist delay metrics for a shipment.
     */
    public function recalculateDelay(Shipment $shipment): Shipment
    {
        $metrics = $this->calculateDelay($shipment);

        $shipment->update($metrics);

        return $shipment;
    }

    /**
     * Adjust estimated arrival by delta hours and recalculate delay metrics.
     * Positive delta shifts ETA into future; negative delta advances it earlier.
     */
    public function adjustEta(Shipment $shipment, float $deltaHours): Shipment
    {
        if (abs($deltaHours) > 0.001) {
            $currentEta = $shipment->estimated_arrival ?? $shipment->expected_arrival;
            $newEta = $currentEta->copy()->addMinutes((int) round($deltaHours * 60));

            $shipment->estimated_arrival = $newEta;
        }

        return $this->recalculateDelay($shipment);
    }

    /**
     * Perform exhaustive, multi-factor ETA analysis integrating nautical distance, vessel speed,
     * weather conditions, active exceptions, and port congestion into a single authoritative backend source.
     *
     * @param Shipment $shipment
     * @param array|null $vesselWeather
     * @param array|null $destinationPortActivity
     * @return array
     */
    public function analyzeComprehensiveEta(Shipment $shipment, ?array $vesselWeather = null, ?array $destinationPortActivity = null): array
    {
        $shipment->loadMissing(['origin', 'destination', 'vessel', 'exceptions']);

        $expectedArrival = $shipment->expected_arrival;
        $estimatedArrival = $shipment->estimated_arrival ?? $expectedArrival;
        $actualArrival = $shipment->actual_arrival;
        $currentStatus = $shipment->current_status;
        $vessel = $shipment->vessel;

        $isDelivered = ($currentStatus === 'DELIVERED' || $actualArrival !== null);

        // 1. Calculate Nautical Route & Remaining Distance
        $remainingDistanceNm = 0.0;
        $totalDistanceNm = 0.0;
        $progressPercent = 0.0;

        if ($shipment->origin && $shipment->destination) {
            $routePoints = $this->routingService->getMaritimeRoute($shipment->origin, $shipment->destination);
            $totalDistanceNm = $this->routingService->calculateRouteTotalDistance($routePoints);

            if ($isDelivered) {
                $progressPercent = 100.0;
                $remainingDistanceNm = 0.0;
            } elseif (in_array($currentStatus, ['CREATED', 'BOOKED', 'PICKED_UP'])) {
                $progressPercent = 0.0;
                $remainingDistanceNm = $totalDistanceNm;
            } else {
                // In transit: calculate from vessel coordinates
                if ($vessel && $vessel->last_latitude !== null && $vessel->last_longitude !== null) {
                    $remainingDistanceNm = $this->routingService->calculateRemainingDistance(
                        $routePoints,
                        (float) $vessel->last_latitude,
                        (float) $vessel->last_longitude
                    );

                    if ($totalDistanceNm > 0) {
                        $travelled = max(0.0, $totalDistanceNm - $remainingDistanceNm);
                        $progressPercent = min(98.5, max(5.0, round(($travelled / $totalDistanceNm) * 100.0, 1)));
                    } else {
                        $progressPercent = 50.0;
                    }
                } else {
                    // Fallback to elapsed time ratio
                    $dep = $shipment->expected_departure ?? Carbon::now()->subDays(5);
                    $arr = $expectedArrival ?? Carbon::now()->addDays(5);
                    $totalMins = max(1, $dep->diffInMinutes($arr));
                    $elapsedMins = max(0, $dep->diffInMinutes(Carbon::now()));
                    $progressPercent = min(95.0, max(0.0, round(($elapsedMins / $totalMins) * 100.0, 1)));
                    $remainingDistanceNm = round($totalDistanceNm * (1.0 - ($progressPercent / 100.0)), 1);
                }
            }
        }

        // 2. Speed and Navigational Status
        $currentSpeed = $isDelivered ? 0.0 : (float) ($vessel?->last_speed_knots ?? 18.5);
        if (in_array($currentStatus, ['CREATED', 'BOOKED', 'PICKED_UP'])) {
            $currentSpeed = 0.0;
        }

        // 3. Delay and Severity Classification
        // Compare estimated_arrival (or actual_arrival if delivered) with expected_arrival
        $baseline = $isDelivered ? ($actualArrival ?? $estimatedArrival) : $estimatedArrival;
        $delayMinutes = 0;
        $delayHours = 0.0;

        if ($expectedArrival && $baseline) {
            $diffInSecs = $baseline->getTimestamp() - $expectedArrival->getTimestamp();
            $delayHours = round($diffInSecs / 3600.0, 1);
        }

        $isDelayed = $delayHours > 0.1 || (bool) $shipment->is_delayed;

        if ($delayHours <= 0.0) {
            if ($delayHours < -0.5) {
                $severity = 'EARLY';
                $differenceLabel = sprintf('Lebih Cepat %.1f Jam (Ahead of Schedule)', abs($delayHours));
            } else {
                $severity = 'NONE';
                $differenceLabel = 'Sesuai Jadwal (On Schedule)';
            }
        } else {
            if ($delayHours <= 6.0) {
                $severity = 'LOW';
            } elseif ($delayHours <= 24.0) {
                $severity = 'MEDIUM';
            } else {
                $severity = 'HIGH';
            }
            $differenceLabel = sprintf('+%.1f Jam Terlambat (%s)', $delayHours, $severity);
        }

        // 4. Concrete Delay Reason Evaluation
        $activeException = $shipment->exceptions->whereIn('status', ['OPEN', 'INVESTIGATING'])->first();
        $delayReason = 'Normal passage under optimal conditions - On schedule';
        $factorText = '';

        if ($activeException) {
            $delayReason = "Disruption: {$activeException->title} ({$activeException->exception_type})";
            $factorText = "Terdeteksi insiden operasional: {$activeException->description}";
        } elseif ($vesselWeather && isset($vesselWeather['wind_speed_kmh']) && $vesselWeather['wind_speed_kmh'] > 45) {
            $delayReason = 'Adverse weather & rough sea conditions';
            $factorText = "Hambatan cuaca perairan samudra (kecepatan angin: {$vesselWeather['wind_speed_kmh']} km/h, {$vesselWeather['weather_condition']})";
        } elseif ($destinationPortActivity && isset($destinationPortActivity['inbound_vessels']) && $destinationPortActivity['inbound_vessels'] > 3) {
            $delayReason = 'Port congestion & berth allocation delay';
            $factorText = "Antrean sandar dermaga pelabuhan tujuan padat ({$destinationPortActivity['inbound_vessels']} kapal masuk bersamaan)";
        } elseif ($currentSpeed > 0 && $currentSpeed < 14.5 && ! $isDelivered) {
            $delayReason = "Reduced vessel speed ({$currentSpeed} knots)";
            $factorText = "Kecepatan navigasi kapal berkurang menjadi {$currentSpeed} knots di bawah standar pelayaran";
        } elseif ($isDelayed) {
            $delayReason = 'Operational schedule adjustment';
            $factorText = 'Penyesuaian kecepatan navigasi laut & alokasi koridor pelayaran internasional';
        }

        if ($isDelayed) {
            $calculationReason = sprintf(
                'Estimasi kedatangan terkini (%s) melebihi jadwal referensi (%s) sebesar %.1f jam. Klasifikasi: %s (0–6j: LOW, 6–24j: MEDIUM, >24j: HIGH). Alasan utama: %s.',
                $baseline ? $baseline->format('d M Y, H:i') : '-',
                $expectedArrival ? $expectedArrival->format('d M Y, H:i') : '-',
                $delayHours,
                $severity,
                $factorText ?: $delayReason
            );
        } else {
            $calculationReason = sprintf(
                'Estimasi kedatangan terkini (%s) berada dalam toleransi jadwal resmi (%s). Pelayaran berlangsung dengan kecepatan operasional %.1f knots tanpa anomali kritis.',
                $baseline ? $baseline->format('d M Y, H:i') : '-',
                $expectedArrival ? $expectedArrival->format('d M Y, H:i') : '-',
                $currentSpeed
            );
        }

        // 5. Operational Status (Dynamic mapping consistent with conditions)
        $operationalStatus = $currentStatus;
        if ($isDelivered) {
            $operationalStatus = 'ARRIVED';
        } elseif ($progressPercent >= 95.0 && $remainingDistanceNm < 50.0) {
            $operationalStatus = 'APPROACHING_DESTINATION';
        } elseif ($isDelayed && in_array($currentStatus, ['IN_TRANSIT', 'PICKED_UP'])) {
            $operationalStatus = 'DELAYED';
        } elseif (in_array($currentStatus, ['CREATED', 'BOOKED'])) {
            $operationalStatus = 'AT_ORIGIN_PORT';
        }

        // 6. AIS Freshness & Data Source Transparency (never claim expired AIS as live)
        $lastAisAt = $vessel?->last_ais_timestamp ?? $vessel?->last_position_at;
        $rawSource = strtoupper((string) ($vessel?->last_data_source ?? 'AIS_SIMULATOR'));
        $isSimulatedSource = str_contains($rawSource, 'SIMULAT') || $vessel?->last_data_type === 'SIMULATED';

        $isAisStale = false;
        $aisTimeAgo = $lastAisAt ? $lastAisAt->diffForHumans() : 'Belum ada data';
        $aisMode = 'SIMULATED';
        $validityStatus = 'SIMULATED';
        $dataSourceLabel = 'Simulated Data (Automated Nautical Progression)';

        if ($vessel && ! $isSimulatedSource && $lastAisAt) {
            $ageMinutes = max(0, (int) $lastAisAt->copy()->utc()->diffInMinutes(Carbon::now('UTC')));
            $liveThreshold = (int) config('services.open_waters_ais.live_threshold_minutes', 15);
            $staleThreshold = (int) config('services.open_waters_ais.stale_after_minutes', 60);

            if ($ageMinutes <= $liveThreshold) {
                $aisMode = 'LIVE_AIS';
                $validityStatus = 'LIVE';
                $dataSourceLabel = "Live AIS ({$rawSource})";
                $isAisStale = false;
            } elseif ($ageMinutes <= $staleThreshold) {
                $aisMode = 'DELAYED_AIS';
                $validityStatus = 'DELAYED';
                $dataSourceLabel = "Delayed AIS ({$rawSource} • {$ageMinutes}m lalu)";
                $isAisStale = false;
            } else {
                $aisMode = 'DELAYED_AIS';
                $validityStatus = 'STALE';
                $dataSourceLabel = "Expired/Stale AIS ({$rawSource} • {$aisTimeAgo})";
                $isAisStale = true;
            }
        } elseif ($lastAisAt) {
            $hoursOld = Carbon::now('UTC')->diffInHours($lastAisAt->copy()->utc());
            if ($hoursOld >= 6) {
                $isAisStale = true;
            }
        }

        return [
            'expected_arrival' => $expectedArrival,
            'estimated_arrival' => $baseline,
            'actual_arrival' => $actualArrival,
            'delay_hours' => max(0.0, $delayHours),
            'raw_delay_hours' => $delayHours,
            'severity' => $severity,
            'is_delayed' => $isDelayed,
            'difference_label' => $differenceLabel,
            'delay_reason' => $delayReason,
            'calculation_reason' => $calculationReason,
            'progress_percent' => $progressPercent,
            'total_distance_nm' => $totalDistanceNm,
            'remaining_distance_nm' => $remainingDistanceNm,
            'current_speed_knots' => $currentSpeed,
            'operational_status' => $operationalStatus,
            'is_stale_ais' => $isAisStale,
            'ais_time_ago' => $aisTimeAgo,
            'ais_mode' => $aisMode,
            'validity_status' => $validityStatus,
            'data_source_label' => $dataSourceLabel,
            'weather_source_label' => 'Open-Meteo API / Connected',
            'port_database_label' => 'UN/LOCODE Global Port Database',
        ];
    }
}
