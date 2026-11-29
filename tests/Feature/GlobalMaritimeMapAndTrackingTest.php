<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vessel;
use App\Services\EtaService;
use App\Services\MaritimeRoutingService;
use App\Services\TrackingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalMaritimeMapAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private User $customer;
    private MaritimeRoutingService $routingService;
    private EtaService $etaService;
    private TrackingService $trackingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'ADMIN']);
        $this->operator = User::factory()->create(['role' => 'OPERATOR']);
        $this->customer = User::factory()->create(['role' => 'CUSTOMER']);

        $this->routingService = app(MaritimeRoutingService::class);
        $this->etaService = app(EtaService::class);
        $this->trackingService = app(TrackingService::class);
    }

    public function test_global_and_indonesian_ports_are_seeded_and_searchable(): void
    {
        $this->seed(\Database\Seeders\LocationSeeder::class);

        // Verify key Indonesian ports exist with valid coordinates and UN/LOCODE
        $priok = Location::where('code', 'IDJKT')->first();
        $this->assertNotNull($priok);
        $this->assertEquals('Port of Tanjung Priok', $priok->name);
        $this->assertEquals('PORT', $priok->type);
        $this->assertEquals('Indonesia', $priok->country);

        $belawan = Location::where('code', 'IDBLW')->first();
        $this->assertNotNull($belawan);
        $this->assertEquals('Port of Belawan', $belawan->name);

        $perak = Location::where('code', 'IDSUB')->first();
        $this->assertNotNull($perak);
        $this->assertEquals('Port of Tanjung Perak', $perak->name);

        $makassar = Location::where('code', 'IDMAK')->first();
        $this->assertNotNull($makassar);
        $this->assertEquals('Port of Makassar', $makassar->name);

        // Verify international ports exist
        $rotterdam = Location::where('code', 'NLRTM')->first();
        $this->assertNotNull($rotterdam);
        $this->assertEquals('Netherlands', $rotterdam->country);

        $singapore = Location::where('code', 'SGSIN')->first();
        $this->assertNotNull($singapore);

        // Verify tracking map view passes global ports to frontend
        $carrier = Carrier::factory()->create();
        $shipment = Shipment::create([
            'shipment_number' => 'CT-TEST-001',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'ELECTRONICS',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(3),
            'expected_arrival' => now()->addDays(15),
            'estimated_arrival' => now()->addDays(15),
        ]);

        $response = $this->actingAs($this->operator)->get('/tracking-map');
        $response->assertStatus(200);
        $response->assertViewHas('globalPorts');
        $response->assertViewHas('activeShipmentsMapData');

        $portsInView = $response->viewData('globalPorts');
        $this->assertGreaterThan(30, $portsInView->count());
        $this->assertTrue($portsInView->contains('code', 'IDJKT'));
        $this->assertTrue($portsInView->contains('code', 'IDBLW'));
        $this->assertTrue($portsInView->contains('code', 'IDMAK'));
    }

    public function test_maritime_routing_service_generates_sea_corridor_without_land_crossing(): void
    {
        $origin = [
            'code' => 'IDJKT',
            'latitude' => -6.1018,
            'longitude' => 106.8833,
        ];
        $dest = [
            'code' => 'NLRTM',
            'latitude' => 51.9547,
            'longitude' => 4.1486,
        ];

        $route = $this->routingService->getMaritimeRoute($origin, $dest);

        $this->assertNotEmpty($route);
        $this->assertGreaterThan(10, count($route));

        // Start at origin and end at destination
        $this->assertEquals(-6.1018, $route[0]['lat']);
        $this->assertEquals(106.8833, $route[0]['lng']);
        $this->assertEquals(51.9547, end($route)['lat']);
        $this->assertEquals(4.1486, end($route)['lng']);

        // Verify key sea straits are included in route
        $hasMalacca = false;
        $hasSuez = false;
        $hasGibraltar = false;

        foreach ($route as $pt) {
            if ($pt['lat'] > 1.0 && $pt['lat'] < 4.0 && $pt['lng'] > 100.0 && $pt['lng'] < 104.0) {
                $hasMalacca = true;
            }
            if ($pt['lat'] > 28.0 && $pt['lat'] < 32.0 && $pt['lng'] > 31.0 && $pt['lng'] < 34.0) {
                $hasSuez = true;
            }
            if ($pt['lat'] > 34.0 && $pt['lat'] < 37.0 && $pt['lng'] > -7.0 && $pt['lng'] < -4.0) {
                $hasGibraltar = true;
            }
        }

        $this->assertTrue($hasMalacca, 'Route must navigate via Malacca Strait');
        $this->assertTrue($hasSuez, 'Route must navigate via Suez Canal corridor');
        $this->assertTrue($hasGibraltar, 'Route must navigate via Strait of Gibraltar');
    }

    public function test_vessel_position_interpolation_and_progress_consistency(): void
    {
        $origin = ['code' => 'IDJKT', 'latitude' => -6.10, 'longitude' => 106.88];
        $dest = ['code' => 'NLRTM', 'latitude' => 51.95, 'longitude' => 4.14];
        $route = $this->routingService->getMaritimeRoute($origin, $dest);

        // Progress 0% -> at origin
        $pos0 = $this->routingService->interpolateVesselPosition($route, 0.0);
        $this->assertEquals(-6.10, $pos0['lat']);
        $this->assertEquals(106.88, $pos0['lng']);
        $this->assertEquals(0.0, $pos0['speed']);

        // Progress 50% -> in sea corridor at operating speed
        $pos50 = $this->routingService->interpolateVesselPosition($route, 50.0, 19.0);
        $this->assertNotEquals(-6.10, $pos50['lat']);
        $this->assertEquals(19.0, $pos50['speed']);
        $this->assertGreaterThan(0.0, $pos50['heading']);

        // Progress 100% -> at destination
        $pos100 = $this->routingService->interpolateVesselPosition($route, 100.0);
        $this->assertEquals(51.95, $pos100['lat']);
        $this->assertEquals(4.14, $pos100['lng']);
        $this->assertEquals(0.0, $pos100['speed']);
    }

    public function test_comprehensive_eta_analysis_delivers_single_source_of_truth(): void
    {
        $carrier = Carrier::factory()->create();
        $priok = Location::factory()->create(['code' => 'IDJKT', 'latitude' => -6.10, 'longitude' => 106.88]);
        $rotterdam = Location::factory()->create(['code' => 'NLRTM', 'latitude' => 51.95, 'longitude' => 4.14]);

        $vessel = Vessel::create([
            'carrier_id' => $carrier->id,
            'name' => 'Atlantic Voyager',
            'imo_number' => '9999001',
            'flag_country' => 'Panama',
            'last_latitude' => 12.50,
            'last_longitude' => 43.50, // Near Bab-el-Mandeb
            'last_speed_knots' => 18.5,
            'last_heading_degrees' => 320.0,
            'last_position_at' => now()->subMinutes(15),
            'status' => 'UNDERWAY',
        ]);

        $expectedArrival = Carbon::now()->addDays(10);

        // Case A: On-time shipment
        $shipmentOnTime = Shipment::create([
            'shipment_number' => 'CT-ETA-001',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'vessel_id' => $vessel->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'Machinery',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(5),
            'expected_arrival' => $expectedArrival,
            'estimated_arrival' => $expectedArrival, // exactly on schedule
        ]);

        $analysis = $this->etaService->analyzeComprehensiveEta($shipmentOnTime);
        $this->assertFalse($analysis['is_delayed']);
        $this->assertEquals('NONE', $analysis['severity']);
        $this->assertStringContainsString('On Schedule', $analysis['difference_label']);
        $this->assertStringContainsString('Normal passage', $analysis['delay_reason']);
        $this->assertGreaterThan(0.0, $analysis['remaining_distance_nm']);
        $this->assertGreaterThan(0.0, $analysis['progress_percent']);

        // Case B: Medium Delayed shipment (14 hours late)
        $shipmentDelayed = Shipment::create([
            'shipment_number' => 'CT-ETA-002',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'vessel_id' => $vessel->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'Machinery',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(5),
            'expected_arrival' => $expectedArrival,
            'estimated_arrival' => $expectedArrival->copy()->addHours(14),
            'is_delayed' => true,
        ]);

        $delayedAnalysis = $this->etaService->analyzeComprehensiveEta($shipmentDelayed);
        $this->assertTrue($delayedAnalysis['is_delayed']);
        $this->assertEquals(14.0, $delayedAnalysis['delay_hours']);
        $this->assertEquals('MEDIUM', $delayedAnalysis['severity']);
        $this->assertStringContainsString('+14.0 Jam Terlambat (MEDIUM)', $delayedAnalysis['difference_label']);

        // Case C: High Delayed shipment (> 24 hours) with adverse weather
        $shipmentHigh = Shipment::create([
            'shipment_number' => 'CT-ETA-003',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'vessel_id' => $vessel->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'Machinery',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(5),
            'expected_arrival' => $expectedArrival,
            'estimated_arrival' => $expectedArrival->copy()->addHours(36),
            'is_delayed' => true,
        ]);

        $highAnalysis = $this->etaService->analyzeComprehensiveEta($shipmentHigh, [
            'weather_condition' => 'Thunderstorm & Heavy Swell',
            'weather_temp_c' => 24.0,
            'wind_speed_kmh' => 55.0,
        ]);
        $this->assertTrue($highAnalysis['is_delayed']);
        $this->assertEquals('HIGH', $highAnalysis['severity']);
        $this->assertStringContainsString('Adverse weather', $highAnalysis['delay_reason']);

        // Case D: Delivered / Arrived shipment
        $shipmentArrived = Shipment::create([
            'shipment_number' => 'CT-ETA-004',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'vessel_id' => $vessel->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'Machinery',
            'current_status' => 'DELIVERED',
            'expected_departure' => now()->subDays(20),
            'expected_arrival' => now()->subDays(2),
            'estimated_arrival' => now()->subDays(2),
            'actual_arrival' => now()->subDays(2),
        ]);

        $arrivedAnalysis = $this->etaService->analyzeComprehensiveEta($shipmentArrived);
        $this->assertEquals('ARRIVED', $arrivedAnalysis['operational_status']);
        $this->assertEquals(100.0, $arrivedAnalysis['progress_percent']);
        $this->assertEquals(0.0, $arrivedAnalysis['remaining_distance_nm']);
        $this->assertEquals(0.0, $arrivedAnalysis['current_speed_knots']);
    }

    public function test_ais_simulation_advances_vessel_along_nautical_lane(): void
    {
        $carrier = Carrier::factory()->create();
        $priok = Location::factory()->create(['code' => 'IDJKT', 'latitude' => -6.10, 'longitude' => 106.88]);
        $rotterdam = Location::factory()->create(['code' => 'NLRTM', 'latitude' => 51.95, 'longitude' => 4.14]);

        $vessel = Vessel::create([
            'carrier_id' => $carrier->id,
            'name' => 'Oceanic Explorer',
            'imo_number' => '9999002',
            'flag_country' => 'Denmark',
            'last_latitude' => -6.10,
            'last_longitude' => 106.88,
            'last_speed_knots' => 0.0,
            'last_heading_degrees' => 0.0,
            'last_position_at' => now()->subHours(1),
            'status' => 'MOORED',
        ]);

        $shipment = Shipment::create([
            'shipment_number' => 'CT-SIM-001',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $carrier->id,
            'vessel_id' => $vessel->id,
            'origin_id' => $priok->id,
            'destination_id' => $rotterdam->id,
            'cargo_type' => 'Commodities',
            'current_status' => 'BOOKED',
            'expected_departure' => now()->subHours(6),
            'expected_arrival' => now()->addDays(20),
            'estimated_arrival' => now()->addDays(20),
        ]);

        // Trigger AIS ping simulation
        $response = $this->actingAs($this->operator)
            ->post('/tracking-map/simulate-ais', [
                'shipment_id' => $shipment->id,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $vessel->refresh();
        $shipment->refresh();

        // Vessel should have advanced, status now UNDERWAY, speed > 15 knots
        $this->assertNotEquals(-6.10, (float) $vessel->last_latitude);
        $this->assertEquals('UNDERWAY', $vessel->status);
        $this->assertGreaterThan(15.0, (float) $vessel->last_speed_knots);
        $this->assertEquals('IN_TRANSIT', $shipment->current_status);

        // Tracking event should be recorded
        $latestEvent = $shipment->trackingEvents()->latest('id')->first();
        $this->assertNotNull($latestEvent);
        $this->assertEquals('IN_TRANSIT', $latestEvent->event_type);
    }
}
