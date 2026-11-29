<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class TrackingEventSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Seeds rich, chronological tracking events with real intermediate waypoints along maritime lanes.
     */
    public function run(): void
    {
        $operator = User::where('email', 'operator@cargotrace.com')->first();
        $shipments = Shipment::with(['origin', 'destination', 'vessel'])->get();

        foreach ($shipments as $shipment) {
            // Delete old events to ensure clean, updated waypoints
            $shipment->trackingEvents()->delete();

            $departure = $shipment->expected_departure ?? Carbon::now()->subDays(6);
            $originLoc = $shipment->origin;
            $destLoc = $shipment->destination;
            $vessel = $shipment->vessel;

            // 1. ORDER_CREATED (At Origin Port)
            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'location_id' => $originLoc->id,
                'created_by' => $operator->id,
                'event_type' => 'ORDER_CREATED',
                'event_time' => $departure->copy()->subDays(3),
                'description' => "Booking elektronik diterbitkan. Alokasi slot kontainer #{$shipment->container_number} disetujui pada carrier {$shipment->carrier?->name}.",
                'latitude' => $originLoc->latitude,
                'longitude' => $originLoc->longitude,
                'weather_condition' => 'Clear Sky',
                'weather_temp_c' => 30.0,
            ]);

            if (in_array($shipment->current_status, ['BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'])) {
                // 2. BOOKING_CONFIRMED (At Origin Port)
                TrackingEvent::create([
                    'shipment_id' => $shipment->id,
                    'location_id' => $originLoc->id,
                    'created_by' => $operator->id,
                    'event_type' => 'BOOKING_CONFIRMED',
                    'event_time' => $departure->copy()->subDays(2),
                    'description' => "Ruang muat dikonfirmasi di atas kapal {$vessel?->name}. Dokumen Bill of Lading (B/L) resmi diterbitkan.",
                    'latitude' => $originLoc->latitude,
                    'longitude' => $originLoc->longitude,
                    'weather_condition' => 'Scattered Clouds',
                    'weather_temp_c' => 29.5,
                ]);
            }

            if (in_array($shipment->current_status, ['PICKED_UP', 'IN_TRANSIT', 'DELIVERED'])) {
                // 3. PICKED_UP (Gated-in and lashed at Origin terminal)
                TrackingEvent::create([
                    'shipment_id' => $shipment->id,
                    'location_id' => $originLoc->id,
                    'created_by' => $operator->id,
                    'event_type' => 'PICKED_UP',
                    'event_time' => $departure->copy()->subHours(8),
                    'description' => "Kontainer {$shipment->container_number} masuk gerbang dermaga {$originLoc->name}, pemeriksaan fisik dan timbang lolos verifikasi pabean.",
                    'latitude' => $originLoc->latitude,
                    'longitude' => $originLoc->longitude,
                    'weather_condition' => 'Partly Cloudy',
                    'weather_temp_c' => 28.5,
                ]);

                // 4. DEPARTED (Vessel departed berth)
                TrackingEvent::create([
                    'shipment_id' => $shipment->id,
                    'location_id' => null,
                    'created_by' => $operator->id,
                    'event_type' => 'DEPARTED',
                    'event_time' => $departure->copy(),
                    'description' => "Kapal {$vessel?->name} lepas tali dermaga {$originLoc->name} dan bertolak menuju koridor laut internasional.",
                    'latitude' => round($originLoc->latitude + ($destLoc->latitude > $originLoc->latitude ? 0.35 : -0.35), 4),
                    'longitude' => round($originLoc->longitude + 0.30, 4),
                    'weather_condition' => 'Calm Waters',
                    'weather_temp_c' => 28.0,
                ]);
            }

            if (in_array($shipment->current_status, ['IN_TRANSIT', 'DELIVERED'])) {
                $routingService = app(\App\Services\MaritimeRoutingService::class);
                $routePoints = $routingService->getMaritimeRoute($originLoc, $destLoc);

                // Use the resolved intermediate sea waypoints (excluding origin and destination)
                $count = count($routePoints);
                if ($count > 2) {
                    $step = max(1, (int) floor(($count - 2) / 4));
                    $dayStep = 1;
                    for ($i = 1; $i < $count - 1; $i += $step) {
                        $wp = $routePoints[$i];
                        $time = $departure->copy()->addDays($dayStep)->addHours(rand(2, 8));
                        $dayStep += 2;

                        TrackingEvent::create([
                            'shipment_id' => $shipment->id,
                            'location_id' => null,
                            'created_by' => $operator->id,
                            'event_type' => 'IN_TRANSIT',
                            'event_time' => $time,
                            'description' => "Navigasi koridor maritim internasional. Haluan terjaga pada jalur laut aman.",
                            'latitude' => $wp['lat'],
                            'longitude' => $wp['lng'],
                            'weather_condition' => 'Gentle Sea Breeze',
                            'weather_temp_c' => 27.5,
                        ]);
                    }
                } else {
                    // Default intermediate point
                    $midLat = round(($originLoc->latitude + $destLoc->latitude) / 2, 4);
                    $midLng = round(($originLoc->longitude + $destLoc->longitude) / 2, 4);
                    TrackingEvent::create([
                        'shipment_id' => $shipment->id,
                        'location_id' => null,
                        'created_by' => $operator->id,
                        'event_type' => 'IN_TRANSIT',
                        'event_time' => $departure->copy()->addDays(1),
                        'description' => "Pelayaran jalur laut terbuka menuju pelabuhan tujuan.",
                        'latitude' => $midLat,
                        'longitude' => $midLng,
                        'weather_condition' => 'Clear Sky',
                        'weather_temp_c' => 28.0,
                    ]);
                }
            }

            if ($shipment->current_status === 'DELIVERED') {
                $actual = $shipment->actual_arrival ?? Carbon::now()->subDays(1);
                // Arrival Event
                TrackingEvent::create([
                    'shipment_id' => $shipment->id,
                    'location_id' => $destLoc->id,
                    'created_by' => $operator->id,
                    'event_type' => 'ARRIVED',
                    'event_time' => $actual->copy()->subHours(3),
                    'description' => "Kapal merapat di dermaga {$destLoc->name}. Pengawasan pandu pelabuhan selesai.",
                    'latitude' => $destLoc->latitude,
                    'longitude' => $destLoc->longitude,
                    'weather_condition' => 'Calm Sea',
                    'weather_temp_c' => 18.0,
                ]);

                // Delivered Event
                TrackingEvent::create([
                    'shipment_id' => $shipment->id,
                    'location_id' => $destLoc->id,
                    'created_by' => $operator->id,
                    'event_type' => 'DELIVERED',
                    'event_time' => $actual,
                    'description' => "Kontainer selesai dibongkar dari palka kapal, lolos pemeriksaan pabean impor, dan diserahkan ke terminal penerima.",
                    'latitude' => $destLoc->latitude,
                    'longitude' => $destLoc->longitude,
                    'weather_condition' => 'Partly Cloudy',
                    'weather_temp_c' => 18.5,
                ]);
            }
        }
    }
}
