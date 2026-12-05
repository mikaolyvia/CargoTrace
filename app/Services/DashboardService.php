<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Carrier;
use App\Models\Notification;
use App\Models\PortCall;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        protected CurrencyService $currencyService,
        protected ?PortCallService $portCallService = null
    ) {
        $this->portCallService = $portCallService ?? app(PortCallService::class);
    }

    /**
     * Retrieve aggregated operational metrics tailored by user role and filters.
     *
     * @param User|null $user
     * @param array $filters
     * @return array
     */
    public function getMetrics(?User $user = null, array $filters = []): array
    {
        $isCustomer = $user && $user->isCustomer();
        $customerId = $isCustomer ? $user->id : null;

        // Base shipment query scoped by customer ownership if customer role
        $shipmentsQuery = Shipment::query();
        if ($customerId) {
            $shipmentsQuery->where('customer_id', $customerId);
        }

        $totalShipments = (clone $shipmentsQuery)->count();
        $inTransitCount = (clone $shipmentsQuery)->where('current_status', 'IN_TRANSIT')->count();
        $deliveredCount = (clone $shipmentsQuery)->where('current_status', 'DELIVERED')->count();
        $sailingVesselsCount = \App\Models\Vessel::where('status', 'UNDERWAY')->count();
        $latestAisSync = \App\Models\Vessel::max('last_position_at');

        $totalCargoValuationUsd = (float) ((clone $shipmentsQuery)->sum('total_declared_value') ?? 0.0);
        $totalCargoValuationIdr = $this->currencyService->convert($totalCargoValuationUsd, 'USD', 'IDR');
        $totalCargoValuationEur = $this->currencyService->convert($totalCargoValuationUsd, 'USD', 'EUR');

        // Delayed shipments query
        $delayedCount = (clone $shipmentsQuery)
            ->where(function ($q) {
                $q->where('is_delayed', true)
                    ->orWhere(function ($sub) {
                        $sub->where('current_status', '!=', 'DELIVERED')
                            ->where(function ($nested) {
                                $nested->whereColumn('estimated_arrival', '>', 'expected_arrival')
                                       ->orWhere('expected_arrival', '<', \Carbon\Carbon::now());
                            });
                    })->orWhere(function ($sub) {
                        $sub->where('current_status', 'DELIVERED')
                            ->whereNotNull('actual_arrival')
                            ->whereColumn('actual_arrival', '>', 'expected_arrival');
                    });
            })->count();

        // Open exceptions query
        $exceptionsQuery = ShipmentException::whereIn('status', [
            ShipmentException::STATUS_OPEN,
            ShipmentException::STATUS_INVESTIGATING,
        ]);

        if ($customerId) {
            $exceptionsQuery->whereHas('shipment', function ($q) use ($customerId) {
                $q->where('customer_id', $customerId);
            });
        }
        $openExceptionsCount = $exceptionsQuery->count();

        // Calculated rates
        $delayRate = $totalShipments > 0
            ? round(($delayedCount / $totalShipments) * 100, 1)
            : 0.0;

        $exceptionRate = $totalShipments > 0
            ? round(($openExceptionsCount / $totalShipments) * 100, 1)
            : 0.0;

        // 1. Status Distribution (for Doughnut/Bar Chart - 5 shipment statuses totaling 24)
        $statuses = ['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'];
        $statusCounts = (clone $shipmentsQuery)
            ->select('current_status', DB::raw('count(*) as count'))
            ->groupBy('current_status')
            ->pluck('count', 'current_status')
            ->toArray();

        $statusDistribution = [];
        foreach ($statuses as $st) {
            $statusDistribution[$st] = (int) ($statusCounts[$st] ?? 0);
        }

        // 2. Carrier Distribution (for Polar/Bar Chart)
        $carrierCounts = (clone $shipmentsQuery)
            ->join('carriers', 'shipments.carrier_id', '=', 'carriers.id')
            ->select('carriers.name as carrier_name', DB::raw('count(shipments.id) as count'))
            ->groupBy('carriers.id', 'carriers.name')
            ->orderByDesc('count')
            ->limit(5)
            ->pluck('count', 'carrier_name')
            ->toArray();

        // 3. Paginated & Filtered Shipments
        $sortField = in_array($filters['sort_by'] ?? '', ['created_at', 'expected_arrival', 'delay_hours', 'shipment_number', 'total_declared_value'])
            ? $filters['sort_by']
            : 'created_at';
        $sortDirection = strtolower($filters['sort_order'] ?? '') === 'asc' ? 'asc' : 'desc';

        $shipments = (clone $shipmentsQuery)
            ->filter($filters)
            ->with(['carrier:id,name,code', 'origin:id,name,city,country,currency_code,currency_symbol', 'destination:id,name,city,country,currency_code,currency_symbol', 'customer:id,name', 'vessel:id,name,imo_number,status', 'items'])
            ->orderBy($sortField, $sortDirection)
            ->paginate(10)
            ->withQueryString();

        // 4. Active Maritime Vessels Fleet (with live/delayed/simulated classification)
        if ($customerId) {
            // Customer only sees vessels carrying their own shipments
            $activeVessels = Vessel::with('carrier:id,name,code')
                ->whereHas('shipments', function ($q) use ($customerId) {
                    $q->where('customer_id', $customerId);
                })
                ->orderBy('name')
                ->get();
        } else {
            // Admin and Operator have global visibility across all vessels
            $activeVessels = Vessel::with('carrier:id,name,code')
                ->orderBy('name')
                ->get();
        }

        $nowUtc = Carbon::now('UTC');
        $liveThreshold = (int) config('services.open_waters_ais.live_threshold_minutes', 15);
        $staleThreshold = (int) config('services.open_waters_ais.stale_after_minutes', 60);

        $activeVessels->each(function (Vessel $vessel) use ($nowUtc, $liveThreshold, $staleThreshold) {
            $rawSource = strtoupper((string) ($vessel->last_data_source ?? 'AIS_SIMULATOR'));
            $isSimulated = str_contains($rawSource, 'SIMULAT') || $vessel->last_data_type === 'SIMULATED';
            $aisTs = $vessel->last_ais_timestamp ?? $vessel->last_position_at;

            if (! $isSimulated && $aisTs) {
                $ageMin = max(0, (int) $aisTs->copy()->utc()->diffInMinutes($nowUtc));
                if ($ageMin <= $liveThreshold) {
                    $vessel->computed_data_type = 'LIVE_AIS';
                    $vessel->computed_validity_label = 'Live AIS';
                } elseif ($ageMin <= $staleThreshold) {
                    $vessel->computed_data_type = 'DELAYED_AIS';
                    $vessel->computed_validity_label = "Delayed AIS ({$ageMin}m)";
                } else {
                    $vessel->computed_data_type = 'DELAYED_AIS';
                    $vessel->computed_validity_label = 'Expired AIS';
                }
            } else {
                $vessel->computed_data_type = 'SIMULATED';
                $vessel->computed_validity_label = 'Simulated Data';
            }
        });

        // 4b. Historical Port Calls (Arrivals & Departures) strictly scoped for Customer role
        $portCallsQuery = PortCall::with(['vessel:id,name,imo_number,mmsi', 'port:id,code,unlocode,name,city,country']);
        if ($customerId) {
            $portCallsQuery->where(function ($q) use ($customerId) {
                $q->whereHas('vessel.shipments', fn ($sq) => $sq->where('customer_id', $customerId))
                  ->orWhereHas('port.originShipments', fn ($sq) => $sq->where('customer_id', $customerId))
                  ->orWhereHas('port.destinationShipments', fn ($sq) => $sq->where('customer_id', $customerId));
            });
        }

        $recentArrivals = (clone $portCallsQuery)
            ->whereNotNull('arrival_time')
            ->orderByDesc('arrival_time')
            ->limit(6)
            ->get();

        $recentDepartures = (clone $portCallsQuery)
            ->whereNotNull('departure_time')
            ->orderByDesc('departure_time')
            ->limit(6)
            ->get();

        $dataSources = VesselDataSource::orderBy('provider_key')->get();
        $hasLiveAisFeed = $activeVessels->contains(fn ($v) => $v->computed_data_type === 'LIVE_AIS');

        // 5. Role-specific recent items
        $recentAuditLogs = [];
        $recentNotifications = [];

        if (! $isCustomer) {
            $recentAuditLogs = AuditLog::with('user:id,name,role')
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();
        }

        if ($user) {
            $recentNotifications = Notification::where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(6)
                ->get();
        }

        return [
            'summary' => [
                'total_shipments' => $totalShipments,
                'in_transit' => $inTransitCount,
                'sailing_vessels' => $sailingVesselsCount,
                'latest_ais_sync' => $latestAisSync,
                'has_live_ais_feed' => $hasLiveAisFeed,
                'delivered' => $deliveredCount,
                'delayed' => $delayedCount,
                'open_exceptions' => $openExceptionsCount,
                'delay_rate_percentage' => $delayRate,
                'exception_rate_percentage' => $exceptionRate,
                'total_cargo_valuation_usd' => $totalCargoValuationUsd,
                'total_cargo_valuation_idr' => $totalCargoValuationIdr,
                'total_cargo_valuation_eur' => $totalCargoValuationEur,
                'formatted_valuation_usd' => '$ ' . number_format($totalCargoValuationUsd, 2),
                'formatted_valuation_idr' => 'Rp ' . number_format($totalCargoValuationIdr, 0, ',', '.'),
                'formatted_valuation_eur' => '€ ' . number_format($totalCargoValuationEur, 2, ',', '.'),
            ],
            'charts' => [
                'status_distribution' => $statusDistribution,
                'carrier_distribution' => $carrierCounts,
            ],
            'shipments' => $shipments,
            'recent_shipments' => $shipments,
            'active_vessels' => $activeVessels,
            'recent_arrivals' => $recentArrivals,
            'recent_departures' => $recentDepartures,
            'data_sources' => $dataSources,
            'ais_trail_limitations' => $this->portCallService?->getFreeTierLimitations(),
            'recent_audit_logs' => $recentAuditLogs,
            'recent_notifications' => $recentNotifications,
            'user' => [
                'id' => $user?->id,
                'name' => $user?->name,
                'role' => $user?->role,
                'is_customer' => $isCustomer,
            ],
        ];
    }
}
