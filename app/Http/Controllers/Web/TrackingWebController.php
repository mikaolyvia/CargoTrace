<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\PortCall;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use App\Models\VesselPosition;
use App\Services\CurrencyService;
use App\Services\EtaService;
use App\Services\MaritimeRoutingService;
use App\Services\OpenWatersAisService;
use App\Services\PortCallService;
use App\Services\TrackingService;
use App\Services\WeatherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrackingWebController extends Controller
{
    public function __construct(
        protected CurrencyService $currencyService,
        protected WeatherService $weatherService,
        protected TrackingService $trackingService,
        protected EtaService $etaService,
        protected MaritimeRoutingService $routingService,
        protected ?OpenWatersAisService $openWatersAisService = null,
        protected ?PortCallService $portCallService = null
    ) {
        $this->openWatersAisService = $openWatersAisService ?? app(OpenWatersAisService::class);
        $this->portCallService = $portCallService ?? app(PortCallService::class);
    }

    /**
     * Render the Live Maritime Tracking & Global AIS Map view.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $isCustomer = $user && $user->isCustomer();

        // Query parameters
        $code = $request->query('code');
        $search = trim($request->query('q', $request->query('search', $request->query('region', ''))));
        $vesselId = $request->query('vessel_id');
        $country = $request->query('country');
        $portId = $request->query('port_id');
        $status = $request->query('status');
        $dataSourceFilter = $request->query('data_source');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        // Base Query scoped by role
        $query = Shipment::with([
            'carrier:id,name,code,contact_phone',
            'customer:id,name,email,phone',
            'origin:id,name,city,country,currency_code,currency_symbol,latitude,longitude,code,unlocode',
            'destination:id,name,city,country,currency_code,currency_symbol,latitude,longitude,code,unlocode',
            'currentLocation:id,name,city,country,latitude,longitude',
            'vessel:id,name,imo_number,mmsi,status,flag_country,last_latitude,last_longitude,last_speed_knots,last_heading_degrees,last_course_degrees,last_position_at,last_data_source,last_data_type,last_validity_status,last_ais_timestamp,last_received_at',
            'trackingEvents' => fn ($q) => $q->orderBy('event_time', 'asc'),
            'trackingEvents.location:id,name',
            'items',
            'exceptions',
        ])->orderByDesc('created_at');

        // Role-based customer isolation
        if ($isCustomer) {
            $query->where('customer_id', $user->id);
        }

        // Filter: Search Keyword
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('shipment_number', 'like', "%{$search}%")
                  ->orWhere('container_number', 'like', "%{$search}%")
                  ->orWhere('cargo_type', 'like', "%{$search}%")
                  ->orWhereHas('destination', function ($locQ) use ($search) {
                      $locQ->where('country', 'like', "%{$search}%")
                           ->orWhere('city', 'like', "%{$search}%")
                           ->orWhere('name', 'like', "%{$search}%")
                           ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('origin', function ($locQ) use ($search) {
                      $locQ->where('country', 'like', "%{$search}%")
                           ->orWhere('city', 'like', "%{$search}%")
                           ->orWhere('name', 'like', "%{$search}%")
                           ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('vessel', function ($vQ) use ($search) {
                      $vQ->where('name', 'like', "%{$search}%")
                         ->orWhere('imo_number', 'like', "%{$search}%");
                  })
                  ->orWhereHas('items', function ($itemQ) use ($search) {
                      $itemQ->where('item_name', 'like', "%{$search}%")
                            ->orWhere('hs_code', 'like', "%{$search}%");
                  });
            });
        }

        // Filter: Vessel
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }

        // Filter: Country (Origin or Destination)
        if ($country) {
            $query->where(function ($q) use ($country) {
                $q->whereHas('destination', fn ($locQ) => $locQ->where('country', $country))
                  ->orWhereHas('origin', fn ($locQ) => $locQ->where('country', $country));
            });
        }

        // Filter: Port
        if ($portId) {
            $query->where(function ($q) use ($portId) {
                $q->where('origin_id', $portId)
                  ->orWhere('destination_id', $portId);
            });
        }

        // Filter: Status (including DELAYED pseudo-status)
        if ($status) {
            if ($status === 'DELAYED') {
                $query->where('is_delayed', true);
            } else {
                $query->where('current_status', $status);
            }
        }

        // Filter: Data Source (LIVE_AIS, DELAYED_AIS, SIMULATED)
        if ($dataSourceFilter) {
            $query->whereHas('vessel', fn ($vq) => $vq->where('last_data_type', $dataSourceFilter));
        }

        // Filter: Date Range
        if ($startDate) {
            $query->whereDate('expected_departure', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('expected_arrival', '<=', $endDate);
        }

        $shipments = $query->get();

        // Dynamic Summary Statistics based on active query
        $summary = [
            'total_monitored' => $shipments->count(),
            'total_vessels' => $shipments->pluck('vessel_id')->filter()->unique()->count(),
            'in_transit_count' => $shipments->where('current_status', 'IN_TRANSIT')->count(),
            'delayed_count' => $shipments->where('is_delayed', true)->count(),
            'arrived_count' => $shipments->where('current_status', 'DELIVERED')->count(),
        ];

        // Selected shipment resolution
        $selectedShipment = null;
        if ($code) {
            $selectedShipment = $shipments->firstWhere('tracking_number', $code);
        }

        if (! $selectedShipment && $shipments->isNotEmpty()) {
            $selectedShipment = $shipments->first();
        }

        // Calculate Multi-Currency Valuation & Live Weather for selected shipment
        $valuation = null;
        $vesselWeather = null;
        $destinationWeather = null;
        $destinationPortActivity = null;
        $etaDetails = null;

        if ($selectedShipment) {
            $baseAmount = (float) ($selectedShipment->total_declared_value ?? 0.0);
            $baseCurrency = $selectedShipment->currency ?? 'USD';

            $valuation = $this->currencyService->calculateShipmentValuation(
                $baseAmount,
                $baseCurrency,
                $selectedShipment->origin?->country,
                $selectedShipment->destination?->country
            );

            // Compute item conversions for the destination country currency
            $destCurrencyCode = $valuation['destination']['code'];
            $selectedShipment->items->each(function ($item) use ($baseCurrency, $destCurrencyCode) {
                $item->unit_price_dest = $this->currencyService->convert((float) $item->unit_price, $baseCurrency, $destCurrencyCode);
                $item->total_price_dest = $this->currencyService->convert((float) $item->total_price, $baseCurrency, $destCurrencyCode);
                $item->unit_price_dest_formatted = $this->currencyService->format($item->unit_price_dest, $destCurrencyCode);
                $item->total_price_dest_formatted = $this->currencyService->format($item->total_price_dest, $destCurrencyCode);
            });

            // Vessel Live Marine Weather
            if ($selectedShipment->vessel && $selectedShipment->vessel->last_latitude && $selectedShipment->vessel->last_longitude) {
                $vesselWeather = $this->weatherService->getCurrentWeather(
                    (float) $selectedShipment->vessel->last_latitude,
                    (float) $selectedShipment->vessel->last_longitude
                );
            }

            // Destination Port Weather & Activity
            if ($selectedShipment->destination && $selectedShipment->destination->latitude && $selectedShipment->destination->longitude) {
                $destinationWeather = $this->weatherService->getCurrentWeather(
                    (float) $selectedShipment->destination->latitude,
                    (float) $selectedShipment->destination->longitude
                );

                // Port Activity / Inbound Congestion metric
                $inboundVesselsQuery = Shipment::where('destination_id', $selectedShipment->destination_id)
                    ->whereIn('current_status', ['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT'])
                    ->whereNotNull('vessel_id');

                $inboundVesselsCount = (clone $inboundVesselsQuery)->distinct('vessel_id')->count('vessel_id');
                if ($inboundVesselsCount === 0 && $selectedShipment->vessel_id) {
                    $inboundVesselsCount = 1;
                }

                $inboundShipmentsCount = Shipment::where('destination_id', $selectedShipment->destination_id)
                    ->whereIn('current_status', ['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT'])
                    ->count();

                $destinationPortActivity = [
                    'inbound_vessels' => $inboundVesselsCount,
                    'inbound_shipments' => $inboundShipmentsCount,
                    'congestion_level' => $inboundVesselsCount > 3 ? 'Padat (High Traffic)' : ($inboundVesselsCount > 1 ? 'Moderat' : 'Lancar (Normal)'),
                    'status' => 'Operasional Terbuka 24/7 (Open)',
                ];
            }

            // Authoritative Single-Source ETA & Delay Calculation from EtaService
            $etaDetails = $this->etaService->analyzeComprehensiveEta($selectedShipment, $vesselWeather, $destinationPortActivity);
        }

        // Global Port Dataset with comprehensive Indonesian and World Ports
        $globalPorts = Location::where('type', 'PORT')
            ->orderBy('name')
            ->get(['id', 'code', 'unlocode', 'name', 'city', 'country', 'latitude', 'longitude', 'currency_code', 'currency_symbol']);

        // Prepare synchronized map data for ALL active monitored shipments
        $activeShipmentsMapData = $shipments->map(function ($s) {
            $vessel = $s->vessel;
            $etaInfo = $this->etaService->analyzeComprehensiveEta($s);
            $routeCoords = ($s->origin && $s->destination)
                ? $this->routingService->getMaritimeRoute($s->origin, $s->destination)
                : [];

            return [
                'id' => $s->id,
                'tracking_number' => $s->tracking_number,
                'container_number' => $s->container_number ?? '-',
                'cargo_type' => $s->cargo_type,
                'current_status' => $s->current_status,
                'operational_status' => $etaInfo['operational_status'],
                'customer_name' => $s->customer?->name ?? 'Customer',
                'customer_phone' => $s->customer?->phone ?? '+62 811-9876-5432',
                'carrier_name' => $s->carrier?->name ?? 'Carrier',
                'carrier_phone' => $s->carrier?->contact_phone ?? '+45 3363 3363',
                'total_weight_kg' => (float) $s->total_weight_kg,
                'total_volume_cbm' => (float) $s->total_volume_cbm,
                'total_declared_value' => (float) $s->total_declared_value,
                'currency' => $s->currency ?? 'USD',
                'origin' => [
                    'id' => $s->origin?->id,
                    'name' => $s->origin?->name,
                    'code' => $s->origin?->code,
                    'city' => $s->origin?->city,
                    'country' => $s->origin?->country,
                    'lat' => (float) ($s->origin?->latitude ?? 0),
                    'lng' => (float) ($s->origin?->longitude ?? 0),
                ],
                'destination' => [
                    'id' => $s->destination?->id,
                    'name' => $s->destination?->name,
                    'code' => $s->destination?->code,
                    'city' => $s->destination?->city,
                    'country' => $s->destination?->country,
                    'lat' => (float) ($s->destination?->latitude ?? 0),
                    'lng' => (float) ($s->destination?->longitude ?? 0),
                ],
                'vessel' => $vessel ? [
                    'id' => $vessel->id,
                    'name' => $vessel->name,
                    'imo_number' => $vessel->imo_number,
                    'mmsi' => $vessel->mmsi,
                    'flag_country' => $vessel->flag_country,
                    'status' => $vessel->status,
                    'lat' => (float) ($vessel->last_latitude ?? $s->origin?->latitude ?? 0),
                    'lng' => (float) ($vessel->last_longitude ?? $s->origin?->longitude ?? 0),
                    'speed_knots' => (float) ($vessel->last_speed_knots ?? 18.5),
                    'heading_degrees' => (float) ($vessel->last_heading_degrees ?? 280.0),
                    'course_degrees' => $vessel->last_course_degrees !== null ? (float) $vessel->last_course_degrees : null,
                    'data_source' => $vessel->last_data_source ?? 'AIS_SIMULATOR',
                    'data_type' => $etaInfo['ais_mode'],
                    'validity_status' => $etaInfo['validity_status'],
                    'data_source_label' => $etaInfo['data_source_label'],
                    'ais_timestamp' => $vessel->last_ais_timestamp ? $vessel->last_ais_timestamp->copy()->utc()->format('d M Y, H:i') . ' UTC' : ($vessel->last_position_at ? $vessel->last_position_at->copy()->utc()->format('d M Y, H:i') . ' UTC' : 'Simulated'),
                    'received_at' => $vessel->last_received_at ? $vessel->last_received_at->copy()->utc()->format('d M Y, H:i') . ' UTC' : null,
                    'last_position_at' => $vessel->last_position_at ? $vessel->last_position_at->format('d M Y, H:i') : 'Simulated Real-time',
                    'is_stale' => $etaInfo['is_stale_ais'],
                    'time_ago' => $etaInfo['ais_time_ago'],
                ] : null,
                'eta' => [
                    'scheduled_departure' => $s->expected_departure ? $s->expected_departure->format('d M Y, H:i') : '-',
                    'scheduled_eta' => $s->expected_arrival ? $s->expected_arrival->format('d M Y, H:i') : '-',
                    'current_eta' => $etaInfo['estimated_arrival'] ? $etaInfo['estimated_arrival']->format('d M Y, H:i') : '-',
                    'actual_arrival' => $s->actual_arrival ? $s->actual_arrival->format('d M Y, H:i') : null,
                    'delay_hours' => $etaInfo['delay_hours'],
                    'severity' => $etaInfo['severity'],
                    'is_delayed' => $etaInfo['is_delayed'],
                    'difference_label' => $etaInfo['difference_label'],
                    'delay_reason' => $etaInfo['delay_reason'],
                    'calculation_reason' => $etaInfo['calculation_reason'],
                    'progress_percent' => $etaInfo['progress_percent'],
                    'remaining_distance_nm' => $etaInfo['remaining_distance_nm'],
                    'total_distance_nm' => $etaInfo['total_distance_nm'],
                    'current_speed_knots' => $etaInfo['current_speed_knots'],
                ],
                'route_coordinates' => $routeCoords,
                'items' => $s->items->map(fn ($it) => [
                    'id' => $it->id,
                    'item_name' => $it->item_name,
                    'hs_code' => $it->hs_code ?? '-',
                    'quantity' => (int) $it->quantity,
                    'weight_kg' => (float) $it->weight_kg,
                    'unit_price' => (float) $it->unit_price,
                    'total_price' => (float) $it->total_price,
                    'length_cm' => (float) ($it->length_cm ?? 0),
                    'width_cm' => (float) ($it->width_cm ?? 0),
                    'height_cm' => (float) ($it->height_cm ?? 0),
                ])->values()->all(),
                'tracking_waypoints' => $s->trackingEvents->map(fn ($ev) => [
                    'event_type' => $ev->event_type,
                    'location_name' => $ev->location?->name ?? 'Sea Checkpoint',
                    'lat' => (float) $ev->latitude,
                    'lng' => (float) $ev->longitude,
                    'event_time' => $ev->event_time ? $ev->event_time->format('d M Y, H:i') : null,
                    'description' => $ev->description,
                    'weather_condition' => $ev->weather_condition,
                    'weather_temp_c' => $ev->weather_temp_c,
                ]),
            ];
        });

        // Master Data for Select Filters
        $vesselsList = Vessel::orderBy('name')->get(['id', 'name', 'imo_number', 'mmsi', 'status']);
        $portsList = Location::where('type', 'PORT')->orderBy('name')->get(['id', 'code', 'unlocode', 'name', 'city', 'country']);
        $countriesList = Location::distinct()->pluck('country')->filter()->values();
        $statusesList = ['CREATED', 'BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED', 'DELAYED'];

        // Port Calls (Arrivals, Departures, & Vessel History) scoped strictly for Customer role
        $portCallsQuery = PortCall::with(['vessel:id,name,imo_number,mmsi', 'port:id,code,unlocode,name,city,country']);
        if ($isCustomer) {
            $portCallsQuery->where(function ($q) use ($user) {
                $q->whereHas('vessel.shipments', fn ($sq) => $sq->where('customer_id', $user->id))
                  ->orWhereHas('port.originShipments', fn ($sq) => $sq->where('customer_id', $user->id))
                  ->orWhereHas('port.destinationShipments', fn ($sq) => $sq->where('customer_id', $user->id));
            });
        }
        if ($portId) {
            $portCallsQuery->where('port_id', $portId);
        }
        if ($vesselId) {
            $portCallsQuery->where('vessel_id', $vesselId);
        }

        $portArrivals = (clone $portCallsQuery)->whereNotNull('arrival_time')->orderByDesc('arrival_time')->limit(10)->get();
        $portDepartures = (clone $portCallsQuery)->whereNotNull('departure_time')->orderByDesc('departure_time')->limit(10)->get();
        $selectedVesselPortCalls = ($selectedShipment && $selectedShipment->vessel_id)
            ? PortCall::with('port:id,code,unlocode,name,city,country')
                ->where('vessel_id', $selectedShipment->vessel_id)
                ->orderByDesc('arrival_time')
                ->orderByDesc('departure_time')
                ->limit(10)
                ->get()
            : collect();

        $dataSources = VesselDataSource::orderBy('provider_key')->get();
        $hasLiveAis = $activeShipmentsMapData->contains(fn ($item) => ($item['vessel']['data_type'] ?? '') === 'LIVE_AIS');

        return view('tracking.map', [
            'shipments' => $shipments,
            'selectedShipment' => $selectedShipment,
            'summary' => $summary,
            'valuation' => $valuation,
            'vesselWeather' => $vesselWeather,
            'destinationWeather' => $destinationWeather,
            'destinationPortActivity' => $destinationPortActivity,
            'etaDetails' => $etaDetails,
            'globalPorts' => $globalPorts,
            'activeShipmentsMapData' => $activeShipmentsMapData,
            'rates' => $this->currencyService->getRates(),
            'vesselsList' => $vesselsList,
            'portsList' => $portsList,
            'countriesList' => $countriesList,
            'statusesList' => $statusesList,
            'portArrivals' => $portArrivals,
            'portDepartures' => $portDepartures,
            'selectedVesselPortCalls' => $selectedVesselPortCalls,
            'dataSources' => $dataSources,
            'aisTrailLimitations' => $this->portCallService->getFreeTierLimitations(),
            'hasLiveAis' => $hasLiveAis,
            'filters' => [
                'search' => $search,
                'vessel_id' => $vesselId,
                'country' => $country,
                'port_id' => $portId,
                'status' => $status,
                'data_source' => $dataSourceFilter,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'currencyService' => $this->currencyService,
            'user' => $user,
        ]);
    }

    /**
     * Export tracking voyage log and shipment details to CSV format.
     */
    public function export(Request $request): StreamedResponse
    {
        $code = $request->query('code');
        $shipment = Shipment::with([
            'carrier',
            'origin',
            'destination',
            'vessel',
            'trackingEvents' => fn ($q) => $q->orderBy('event_time', 'asc'),
            'trackingEvents.location:id,name',
            'items',
            'exceptions',
        ])->where('shipment_number', $code)->firstOrFail();

        $filename = "CargoTrace-Voyage-{$shipment->shipment_number}-" . now()->format('Ymd_His') . ".csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($shipment) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM for Microsoft Excel compatibility

            // 1. Header Information
            fputcsv($handle, ['CARGOTRACE MARITIME SHIPMENT REPORT']);
            fputcsv($handle, ['Tracking Number', $shipment->shipment_number]);
            fputcsv($handle, ['Container Number', $shipment->container_number ?? '-']);
            fputcsv($handle, ['Ocean Carrier', $shipment->carrier->name ?? '-']);
            fputcsv($handle, ['Vessel', ($shipment->vessel->name ?? '-') . " (IMO: " . ($shipment->vessel->imo_number ?? '-') . ")"]);
            fputcsv($handle, ['Origin Port', ($shipment->origin->name ?? '-') . " (" . ($shipment->origin->country ?? '-') . ")"]);
            fputcsv($handle, ['Destination Port', ($shipment->destination->name ?? '-') . " (" . ($shipment->destination->country ?? '-') . ")"]);
            fputcsv($handle, ['Cargo Type', $shipment->cargo_type]);
            fputcsv($handle, ['Total Declared Value', $shipment->currency . ' ' . number_format($shipment->total_declared_value, 2)]);
            fputcsv($handle, ['Status', $shipment->current_status]);
            fputcsv($handle, ['Expected Arrival', $shipment->expected_arrival ? $shipment->expected_arrival->toIso8601String() : '-']);
            fputcsv($handle, ['Estimated Arrival', $shipment->estimated_arrival ? $shipment->estimated_arrival->toIso8601String() : '-']);
            fputcsv($handle, []);

            // 2. Item Manifest
            fputcsv($handle, ['CARGO MANIFEST ITEMS']);
            fputcsv($handle, ['Item Name', 'HS Code', 'Quantity', 'Weight (kg)', 'Unit Price (USD)', 'Total Price (USD)']);
            foreach ($shipment->items as $item) {
                fputcsv($handle, [
                    $item->item_name,
                    $item->hs_code ?? '-',
                    $item->quantity,
                    $item->weight_kg,
                    number_format($item->unit_price, 2),
                    number_format($item->total_price, 2),
                ]);
            }
            fputcsv($handle, []);

            // 3. Chronological Tracking Timeline
            fputcsv($handle, ['CHRONOLOGICAL VOYAGE TIMELINE']);
            fputcsv($handle, ['Event Type', 'Date & Time (UTC)', 'Location', 'Coordinates', 'Weather Condition', 'Temperature', 'Notes']);
            foreach ($shipment->trackingEvents as $ev) {
                fputcsv($handle, [
                    $ev->event_type,
                    $ev->event_time ? $ev->event_time->toIso8601String() : '-',
                    $ev->location_name ?? '-',
                    ($ev->latitude && $ev->longitude) ? "{$ev->latitude}, {$ev->longitude}" : '-',
                    $ev->weather_condition ?? '-',
                    $ev->weather_temp_c !== null ? "{$ev->weather_temp_c}°C" : '-',
                    $ev->notes ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Simulate a live AIS telemetry ping along realistic maritime corridors.
     * Advances vessel position along oceanic waypoints, prevents crossing over land,
     * updates ETA dynamically, and transitions status to ARRIVED upon reaching destination.
     */
    public function simulateAis(Request $request)
    {
        $shipmentId = $request->input('shipment_id');
        $shipment = Shipment::with(['vessel', 'origin', 'destination'])->findOrFail($shipmentId);

        if (! $shipment->vessel) {
            return back()->with('error', 'Shipment ini belum memiliki kapal yang ditugaskan.');
        }

        $vessel = $shipment->vessel;
        $routePoints = $this->routingService->getMaritimeRoute($shipment->origin, $shipment->destination);

        $currentLat = (float) ($vessel->last_latitude ?? $shipment->origin->latitude);
        $currentLng = (float) ($vessel->last_longitude ?? $shipment->origin->longitude);

        // Calculate current progress along route (0 to 100)
        $currentProgress = 0.0;
        if ($shipment->current_status === 'DELIVERED') {
            $currentProgress = 100.0;
        } else {
            $totalDist = $this->routingService->calculateRouteTotalDistance($routePoints);
            $remaining = $this->routingService->calculateRemainingDistance($routePoints, $currentLat, $currentLng);
            if ($totalDist > 0) {
                $currentProgress = max(0.0, min(95.0, round((($totalDist - $remaining) / $totalDist) * 100.0, 1)));
            }
        }

        // Advance progress by 12%
        $newProgress = min(100.0, $currentProgress + 12.0);
        $speed = rand(175, 205) / 10.0; // 17.5 to 20.5 knots
        $pos = $this->routingService->interpolateVesselPosition($routePoints, $newProgress, $speed);

        $isArrived = ($newProgress >= 100.0);

        $nowUtc = Carbon::now('UTC');

        // Update vessel position and navigation status (explicitly marked as SIMULATED)
        $vessel->update([
            'last_latitude' => $pos['lat'],
            'last_longitude' => $pos['lng'],
            'last_speed_knots' => $isArrived ? 0.0 : $pos['speed'],
            'last_heading_degrees' => $pos['heading'],
            'last_course_degrees' => $pos['heading'],
            'last_position_at' => $nowUtc,
            'last_data_source' => 'AIS_SIMULATOR',
            'last_data_type' => VesselPosition::TYPE_SIMULATED,
            'last_validity_status' => VesselPosition::VALIDITY_SIMULATED,
            'last_ais_timestamp' => $nowUtc,
            'last_received_at' => $nowUtc,
            'status' => $isArrived ? 'MOORED' : 'UNDERWAY',
        ]);

        // Record historical simulated telemetry
        VesselPosition::create([
            'vessel_id' => $vessel->id,
            'mmsi' => $vessel->mmsi,
            'latitude' => $pos['lat'],
            'longitude' => $pos['lng'],
            'speed_knots' => $isArrived ? 0.0 : $pos['speed'],
            'heading_degrees' => $pos['heading'],
            'course_degrees' => $pos['heading'],
            'status' => $isArrived ? 'MOORED' : 'UNDERWAY',
            'nav_status' => $isArrived ? 'MOORED' : 'UNDERWAY_USING_ENGINE',
            'source' => 'AIS_SIMULATOR',
            'source_provider' => 'AIS_SIMULATOR',
            'data_type' => VesselPosition::TYPE_SIMULATED,
            'validity_status' => VesselPosition::VALIDITY_SIMULATED,
            'recorded_at' => $nowUtc,
            'ais_timestamp' => $nowUtc,
            'received_at' => $nowUtc,
        ]);

        // If arrived, transition shipment to DELIVERED
        if ($isArrived && $shipment->current_status !== 'DELIVERED') {
            $shipment->update([
                'current_status' => 'DELIVERED',
                'actual_arrival' => now(),
                'current_location_id' => $shipment->destination_id,
            ]);
        } elseif ($shipment->current_status === 'BOOKED' || $shipment->current_status === 'PICKED_UP' || $shipment->current_status === 'CREATED') {
            $shipment->update([
                'current_status' => 'IN_TRANSIT',
            ]);
        }

        // Recalculate delay using single backend source of truth
        $this->etaService->recalculateDelay($shipment);

        // Record tracking event
        $actor = $request->user() ?? \App\Models\User::where('role', 'OPERATOR')->first() ?? $shipment->creator;
        $eventType = $isArrived ? 'ARRIVED' : 'IN_TRANSIT';
        $locationId = $isArrived ? $shipment->destination_id : null;

        $desc = $isArrived
            ? "Kapal {$vessel->name} telah tiba dan sandar di pelabuhan tujuan {$shipment->destination->name}. Status: DELIVERED / ARRIVED (Progres 100%)."
            : "Pembaruan telemetri otomatis satelit AIS di koridor pelayaran laut. Kecepatan: {$speed} knots, Haluan: {$pos['heading']}°, Progres: {$newProgress}%.";

        $this->trackingService->recordIntermediateEvent(
            $shipment,
            $eventType,
            [
                'location_id' => $locationId,
                'latitude' => $pos['lat'],
                'longitude' => $pos['lng'],
                'event_time' => now(),
                'description' => $desc,
            ],
            $actor
        );

        $msg = $isArrived
            ? "Kapal {$vessel->name} telah tiba di pelabuhan tujuan ({$shipment->destination->name}). Status pengiriman berhasil diperbarui menjadi DELIVERED."
            : "Telemetri satelit AIS berhasil disimulasikan untuk kapal {$vessel->name}. Posisi maritim baru: [{$pos['lat']}, {$pos['lng']}], Kecepatan: {$speed} knots, Progres: {$newProgress}%.";

        return back()->with('success', $msg);
    }

    /**
     * Trigger real-time Open Waters AIS synchronization from Tracking UI (Operator/Admin only).
     */
    public function syncRealAis(Request $request)
    {
        $summary = $this->openWatersAisService->syncFleetPositions($request->user(), true);

        if ($summary['status'] === 'ERROR') {
            return back()->with('error', $summary['message']);
        }

        return back()->with('success', $summary['message']);
    }

    /**
     * Trigger AIS Trail port calls synchronization for priority ports (Operator/Admin only).
     */
    public function syncPortCalls(Request $request)
    {
        $results = $this->portCallService->syncPriorityPorts(true);
        $storedTotal = collect($results)->sum('stored');
        $errors = collect($results)->pluck('error')->filter()->values();

        if ($storedTotal === 0 && $errors->isNotEmpty()) {
            return back()->with('error', 'Port Calls Sync: ' . $errors->first());
        }

        return back()->with('success', "Sinkronisasi AIS Trail Port Calls selesai: {$storedTotal} catatan kedatangan/keberangkatan baru disimpan.");
    }
}
