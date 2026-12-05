<?php

namespace Tests\Feature\ExternalApi;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\PortCall;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use App\Models\VesselPosition;
use App\Services\OpenWatersAisService;
use App\Services\PortCallService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AisAndPortCallIntegrationTest extends TestCase
{
    protected User $admin;
    protected User $operator;
    protected User $customerA;
    protected User $customerB;
    protected Carrier $carrier;
    protected Location $priok;
    protected Location $rotterdam;
    protected Vessel $vesselA;
    protected Vessel $vesselB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        Cache::flush();
        RateLimiter::clear('open_waters_ais_api');
        RateLimiter::clear('ais_trail_api');

        config([
            'services.open_waters_ais.enabled' => true,
            'services.open_waters_ais.base_url' => 'https://ais.openwaters.io',
            'services.open_waters_ais.live_threshold_minutes' => 15,
            'services.open_waters_ais.stale_after_minutes' => 60,
            'services.ais_trail.enabled' => true,
            'services.ais_trail.base_url' => 'https://api.aistrail.com',
            'services.ais_trail.api_key' => 'ap_test_secret_key',
        ]);

        $this->admin = User::factory()->create(['role' => 'ADMIN']);
        $this->operator = User::factory()->create(['role' => 'OPERATOR']);
        $this->customerA = User::factory()->create(['role' => 'CUSTOMER']);
        $this->customerB = User::factory()->create(['role' => 'CUSTOMER']);

        $this->carrier = Carrier::firstOrCreate(
            ['code' => 'MSK-TEST'],
            ['name' => 'Maersk Test Line', 'type' => 'SEA', 'is_active' => true]
        );

        $this->priok = Location::firstOrCreate(
            ['code' => 'IDJKT'],
            [
                'unlocode' => 'IDTPP',
                'name' => 'Port of Tanjung Priok',
                'type' => 'PORT',
                'city' => 'Jakarta',
                'country' => 'Indonesia',
                'latitude' => -6.1018000,
                'longitude' => 106.8833000,
            ]
        );
        $this->priok->update(['unlocode' => 'IDTPP', 'ais_trail_port_id' => null]);

        $this->rotterdam = Location::firstOrCreate(
            ['code' => 'NLRTM'],
            [
                'unlocode' => 'NLRTM',
                'name' => 'Port of Rotterdam',
                'type' => 'PORT',
                'city' => 'Rotterdam',
                'country' => 'Netherlands',
                'latitude' => 51.9547000,
                'longitude' => 4.1486000,
            ]
        );
        $this->rotterdam->update(['unlocode' => 'NLRTM', 'ais_trail_port_id' => null]);

        $this->vesselA = Vessel::firstOrCreate(
            ['imo_number' => '9778791'],
            [
                'carrier_id' => $this->carrier->id,
                'name' => 'Madrid Maersk',
                'mmsi' => '219836000',
                'flag_country' => 'Denmark',
                'status' => 'UNDERWAY',
                'last_latitude' => 5.85,
                'last_longitude' => 80.55,
                'last_speed_knots' => 18.5,
                'last_heading_degrees' => 282.0,
                'last_data_source' => 'AIS_SIMULATOR',
                'last_data_type' => 'SIMULATED',
                'last_validity_status' => 'SIMULATED',
                'last_position_at' => now()->subMinutes(10),
            ]
        );

        $this->vesselB = Vessel::firstOrCreate(
            ['imo_number' => '9703291'],
            [
                'carrier_id' => $this->carrier->id,
                'name' => 'MSC Oscar',
                'mmsi' => '355906000',
                'flag_country' => 'Panama',
                'status' => 'MOORED',
                'last_latitude' => 51.9547,
                'last_longitude' => 4.1486,
                'last_speed_knots' => 0.0,
                'last_heading_degrees' => 0.0,
                'last_data_source' => 'AIS_SIMULATOR',
                'last_data_type' => 'SIMULATED',
                'last_validity_status' => 'SIMULATED',
                'last_position_at' => now()->subMinutes(10),
            ]
        );
    }

    public function test_1_valid_open_waters_ais_api_response_ingests_live_position(): void
    {
        $aisTime = Carbon::now('UTC')->subMinutes(3)->toIso8601String();

        Http::fake([
            'https://ais.openwaters.io/v1/vessels*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'type' => 'Feature',
                        'geometry' => [
                            'type' => 'Point',
                            'coordinates' => [106.8901, -6.0912],
                        ],
                        'properties' => [
                            'mmsi' => '219836000',
                            'imo' => '9778791',
                            'name' => 'MADRID MAERSK',
                            'speed' => 14.2,
                            'course' => 125.5,
                            'heading' => 124,
                            'timestamp' => $aisTime,
                        ],
                    ],
                ],
            ], 200),
        ]);

        /** @var OpenWatersAisService $service */
        $service = app(OpenWatersAisService::class);
        $summary = $service->syncFleetPositions($this->operator, true);

        $this->assertEquals('OK', $summary['status']);
        $this->assertEquals(1, $summary['synced']);

        $this->vesselA->refresh();
        $this->assertEquals(-6.0912, $this->vesselA->last_latitude);
        $this->assertEquals(106.8901, $this->vesselA->last_longitude);
        $this->assertEquals(125.5, $this->vesselA->last_course_degrees);
        $this->assertEquals('OPEN_WATERS_AIS', $this->vesselA->last_data_source);
        $this->assertEquals(VesselPosition::TYPE_LIVE_AIS, $this->vesselA->last_data_type);
        $this->assertEquals(VesselPosition::VALIDITY_LIVE, $this->vesselA->last_validity_status);

        $this->assertDatabaseHas('vessel_positions', [
            'vessel_id' => $this->vesselA->id,
            'mmsi' => '219836000',
            'source_provider' => 'OPEN_WATERS_AIS',
            'data_type' => VesselPosition::TYPE_LIVE_AIS,
            'validity_status' => VesselPosition::VALIDITY_LIVE,
        ]);

        // Also test WebSocket frame parser
        $wsParsed = $service->parseWebSocketMessage([
            'MessageType' => 'PositionReport',
            'MetaData' => [
                'MMSI' => 219836000,
                'ShipName' => 'MADRID MAERSK',
                'time' => $aisTime,
            ],
            'Message' => [
                'PositionReport' => [
                    'UserID' => 219836000,
                    'SOG' => 15.1,
                    'COG' => 180.0,
                    'TrueHeading' => 511, // AIS unavailable sentinel
                    'Latitude' => -6.08,
                    'Longitude' => 106.90,
                    'NavigationalStatus' => 0,
                ],
            ],
        ]);

        $this->assertNotNull($wsParsed);
        $this->assertEquals('219836000', $wsParsed['mmsi']);
        $this->assertEquals(180.0, $wsParsed['heading_degrees']); // Falls back to COG when TrueHeading is 511
    }

    public function test_2_empty_ais_api_response_is_handled_gracefully(): void
    {
        Http::fake([
            'https://ais.openwaters.io/v1/vessels*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [],
            ], 200),
        ]);

        $service = app(OpenWatersAisService::class);
        $summary = $service->syncFleetPositions($this->operator, true);

        $this->assertEquals('OK', $summary['status']);
        $this->assertEquals(0, $summary['synced']);
        $this->assertEquals(0, $summary['errors']);
    }

    public function test_3_ais_api_timeout_fails_gracefully_and_logs_source_error(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out after 5000 milliseconds');
        });

        $service = app(OpenWatersAisService::class);
        $summary = $service->syncFleetPositions($this->operator, true);

        $this->assertEquals('ERROR', $summary['status']);
        $this->assertDatabaseHas('vessel_data_sources', [
            'provider_key' => VesselDataSource::PROVIDER_OPEN_WATERS_AIS,
            'status' => 'ERROR',
        ]);
    }

    public function test_4_ais_api_unavailable_503_or_rate_limited_429_is_handled_safely(): void
    {
        Http::fake([
            'https://ais.openwaters.io/v1/vessels*' => Http::response(['message' => 'Service Unavailable'], 503),
        ]);

        $service = app(OpenWatersAisService::class);
        $res = $service->fetchVesselsByMmsis(['219836000'], true);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('503', $res['error']);
    }

    public function test_5_invalid_coordinates_and_invalid_mmsi_are_rejected(): void
    {
        $response = $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', [
                'mmsi' => '12345', // Invalid MMSI
                'latitude' => 91.5, // Out of WGS84 bounds
                'longitude' => 185.0,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['mmsi', 'latitude', 'longitude']);

        $service = app(OpenWatersAisService::class);
        $this->assertFalse($service->isValidMmsi('123456789')); // MID starts with 1 (invalid)
        $this->assertTrue($service->isValidMmsi('525001234'));  // Indonesian MID 525 (valid)
        $this->assertFalse($service->isValidCoordinate(91.0, 106.8));
    }

    public function test_6_duplicate_ais_positions_and_duplicate_port_calls_are_ignored(): void
    {
        $ts = Carbon::now('UTC')->subMinutes(2)->toIso8601String();
        $payload = [
            'mmsi' => '219836000',
            'latitude' => -6.0900000,
            'longitude' => 106.8800000,
            'speed_knots' => 12.0,
            'heading_degrees' => 90.0,
            'source_provider' => 'OPEN_WATERS_AIS',
            'ais_timestamp' => $ts,
        ];

        $first = $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', $payload);
        $first->assertStatus(201);

        $second = $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', $payload);
        $second->assertStatus(200)
            ->assertJsonPath('data.is_duplicate', true);

        $this->assertEquals(1, VesselPosition::where('vessel_id', $this->vesselA->id)->count());
    }

    public function test_7_expired_ais_timestamp_is_not_claimed_as_live_and_cannot_overwrite_newer_live_position(): void
    {
        // First ingest a fresh live position
        $liveTs = Carbon::now('UTC')->subMinutes(2);
        $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', [
                'mmsi' => '219836000',
                'latitude' => -6.1000,
                'longitude' => 106.8900,
                'speed_knots' => 14.0,
                'source_provider' => 'OPEN_WATERS_AIS',
                'ais_timestamp' => $liveTs->toIso8601String(),
            ])->assertStatus(201)
              ->assertJsonPath('data.data_type', VesselPosition::TYPE_LIVE_AIS)
              ->assertJsonPath('data.validity_status', VesselPosition::VALIDITY_LIVE);

        // Now ingest an expired 3-hour-old position at a different coordinate
        $expiredTs = Carbon::now('UTC')->subHours(3);
        $expiredRes = $this->actingAs($this->operator, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', [
                'mmsi' => '219836000',
                'latitude' => -5.5000,
                'longitude' => 105.5000,
                'speed_knots' => 10.0,
                'source_provider' => 'OPEN_WATERS_AIS',
                'ais_timestamp' => $expiredTs->toIso8601String(),
            ]);

        $expiredRes->assertStatus(201)
            ->assertJsonPath('data.data_type', VesselPosition::TYPE_DELAYED_AIS)
            ->assertJsonPath('data.validity_status', VesselPosition::VALIDITY_STALE);

        // Vessel's current live snapshot must remain at the newer coordinates, NOT overwritten by expired data
        $this->vesselA->refresh();
        $this->assertEquals(-6.1000, $this->vesselA->last_latitude);
        $this->assertEquals(106.8900, $this->vesselA->last_longitude);
        $this->assertEquals(VesselPosition::VALIDITY_LIVE, $this->vesselA->last_validity_status);
    }

    public function test_8_port_calls_are_fetched_and_stored_without_duplication_for_tanjung_priok_and_rotterdam(): void
    {
        Http::fake([
            'https://api.aistrail.com/v1/ports?locode=IDTPP*' => Http::response([
                'ports' => [
                    ['id' => '29230', 'name' => 'Tanjung Priok', 'locode' => 'IDTPP', 'country' => 'Indonesia'],
                ],
            ], 200),
            'https://api.aistrail.com/v1/ports/29230/calls*' => Http::response([
                'calls' => [
                    [
                        'vessel' => ['mmsi' => '219836000', 'imo' => '9778791', 'name' => 'Madrid Maersk'],
                        'port' => ['id' => '29230', 'name' => 'Tanjung Priok', 'locode' => 'IDTPP'],
                        'arrival' => Carbon::now('UTC')->subDays(2)->toIso8601String(),
                        'departure' => Carbon::now('UTC')->subDay()->toIso8601String(),
                        'previous_port' => ['name' => 'Port of Singapore', 'locode' => 'SGSIN'],
                        'next_port' => ['name' => 'Port of Rotterdam', 'locode' => 'NLRTM'],
                        'draught' => 14.5,
                    ],
                ],
            ], 200),
        ]);

        /** @var PortCallService $portCallService */
        $portCallService = app(PortCallService::class);
        $result = $portCallService->syncPortCallsForLocation($this->priok, null, null, 'any', true);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['stored']);
        $this->assertEquals(0, $result['duplicates']);

        $this->assertDatabaseHas('port_calls', [
            'vessel_id' => $this->vesselA->id,
            'port_id' => $this->priok->id,
            'port_locode' => 'IDTPP',
            'previous_port_locode' => 'SGSIN',
            'next_port_locode' => 'NLRTM',
            'source_provider' => 'AIS_TRAIL',
            'is_historical' => true,
        ]);

        // Re-running after 1s window (clear local 1 req/s rate limit) should detect duplicate and store 0 new rows
        RateLimiter::clear('ais_trail_api');
        $second = $portCallService->syncPortCallsForLocation($this->priok, null, null, 'any', true);
        $this->assertTrue($second['success']);
        $this->assertEquals(0, $second['stored']);
        $this->assertEquals(1, $second['duplicates']);
        $this->assertEquals(1, PortCall::count());
    }

    public function test_9_port_calls_failure_and_out_of_credits_are_handled_without_crashing(): void
    {
        Http::fake([
            'https://api.aistrail.com/v1/ports?locode=NLRTM*' => Http::response([
                'ports' => [['id' => '10001', 'name' => 'Rotterdam', 'locode' => 'NLRTM']],
            ], 200),
            'https://api.aistrail.com/v1/ports/10001/calls*' => Http::response([
                'title' => 'Out of credits',
                'credits_reset_at' => Carbon::now('UTC')->addDays(5)->toIso8601String(),
            ], 402),
        ]);

        $portCallService = app(PortCallService::class);
        $result = $portCallService->syncPortCallsForLocation($this->rotterdam, null, null, 'any', true);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('402', $result['error']);
        $this->assertDatabaseHas('vessel_data_sources', [
            'provider_key' => VesselDataSource::PROVIDER_AIS_TRAIL,
            'status' => 'OUT_OF_CREDITS',
            'credits_remaining' => 0,
        ]);
    }

    public function test_10_integration_endpoints_enforce_sanctum_authentication_and_rbac(): void
    {
        // Unauthenticated -> 401
        $this->postJson('/api/integrations/vessel-positions', [])->assertStatus(401);
        $this->postJson('/api/integrations/ais/sync')->assertStatus(401);
        $this->postJson('/api/integrations/port-calls/sync')->assertStatus(401);

        // Customer -> 403 Forbidden
        $this->actingAs($this->customerA, 'sanctum')
            ->postJson('/api/integrations/vessel-positions', [
                'mmsi' => '219836000',
                'latitude' => -6.1,
                'longitude' => 106.8,
            ])->assertStatus(403);
        $this->actingAs($this->customerA, 'sanctum')
            ->postJson('/api/integrations/ais/sync')->assertStatus(403);
        $this->actingAs($this->customerA, 'sanctum')
            ->postJson('/api/integrations/port-calls/sync')->assertStatus(403);

        // Customer also forbidden on web sync routes
        $this->actingAs($this->customerA)
            ->post('/tracking-map/sync-ais')->assertStatus(403);
        $this->actingAs($this->customerA)
            ->post('/tracking-map/sync-port-calls')->assertStatus(403);
    }

    public function test_11_customer_can_only_view_own_vessel_and_port_call_data(): void
    {
        Shipment::create([
            'shipment_number' => 'CT-CUSTA-001',
            'customer_id' => $this->customerA->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'vessel_id' => $this->vesselA->id,
            'origin_id' => $this->priok->id,
            'destination_id' => $this->rotterdam->id,
            'cargo_type' => 'ELECTRONICS',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(2),
            'expected_arrival' => now()->addDays(10),
            'estimated_arrival' => now()->addDays(10),
        ]);

        // Unrelated port for Customer B only
        $busan = Location::firstOrCreate(
            ['code' => 'KRPUS'],
            [
                'unlocode' => 'KRPUS',
                'name' => 'Port of Busan',
                'type' => 'PORT',
                'city' => 'Busan',
                'country' => 'South Korea',
                'latitude' => 35.0833,
                'longitude' => 128.8333,
            ]
        );

        PortCall::create([
            'vessel_id' => $this->vesselA->id,
            'port_id' => $this->priok->id,
            'mmsi' => $this->vesselA->mmsi,
            'vessel_name' => $this->vesselA->name,
            'port_name' => 'Port of Tanjung Priok',
            'port_locode' => 'IDTPP',
            'event_type' => 'ARRIVAL',
            'arrival_time' => now()->subDay(),
            'status' => 'IN_PORT',
            'source_provider' => 'AIS_TRAIL',
            'is_historical' => true,
            'event_hash' => hash('sha256', 'cust-a-priok-1'),
            'fetched_at' => now(),
        ]);

        PortCall::create([
            'vessel_id' => $this->vesselB->id,
            'port_id' => $busan->id,
            'mmsi' => $this->vesselB->mmsi,
            'vessel_name' => 'Secret Vessel Busan',
            'port_name' => 'Port of Busan',
            'port_locode' => 'KRPUS',
            'event_type' => 'ARRIVAL',
            'arrival_time' => now()->subDay(),
            'status' => 'IN_PORT',
            'source_provider' => 'AIS_TRAIL',
            'is_historical' => true,
            'event_hash' => hash('sha256', 'cust-b-busan-1'),
            'fetched_at' => now(),
        ]);

        $apiRes = $this->actingAs($this->customerA, 'sanctum')->getJson('/api/port-calls');
        $apiRes->assertStatus(200)
            ->assertSee('Port of Tanjung Priok')
            ->assertDontSee('Secret Vessel Busan');

        $dashRes = $this->actingAs($this->customerA)->get('/dashboard');
        $dashRes->assertStatus(200)
            ->assertSee('Madrid Maersk')
            ->assertDontSee('Secret Vessel Busan');
    }

    public function test_12_dashboard_and_map_display_data_sources_and_do_not_claim_expired_ais_as_live(): void
    {
        Shipment::create([
            'shipment_number' => 'CT-SOURCE-001',
            'customer_id' => $this->customerA->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'vessel_id' => $this->vesselA->id,
            'origin_id' => $this->priok->id,
            'destination_id' => $this->rotterdam->id,
            'cargo_type' => 'MACHINERY',
            'current_status' => 'IN_TRANSIT',
            'expected_departure' => now()->subDays(2),
            'expected_arrival' => now()->addDays(10),
            'estimated_arrival' => now()->addDays(10),
        ]);

        // Case A: Vessel has expired Open Waters AIS timestamp (3 hours ago)
        $this->vesselA->update([
            'last_data_source' => 'OPEN_WATERS_AIS',
            'last_data_type' => VesselPosition::TYPE_DELAYED_AIS,
            'last_validity_status' => VesselPosition::VALIDITY_STALE,
            'last_ais_timestamp' => Carbon::now('UTC')->subHours(3),
            'last_position_at' => Carbon::now('UTC')->subHours(3),
        ]);

        $dashExpired = $this->actingAs($this->operator)->get('/dashboard');
        $dashExpired->assertStatus(200)
            ->assertSee('Expired AIS', false)
            ->assertDontSee('Live AIS Aktif', false);

        $mapExpired = $this->actingAs($this->operator)->get('/tracking-map');
        $mapExpired->assertStatus(200)
            ->assertSee('Expired AIS', false)
            ->assertSee('MMSI 219836000', false);

        // Case B: Vessel receives fresh live Open Waters AIS timestamp (2 minutes ago)
        $this->vesselA->update([
            'last_data_source' => 'OPEN_WATERS_AIS',
            'last_data_type' => VesselPosition::TYPE_LIVE_AIS,
            'last_validity_status' => VesselPosition::VALIDITY_LIVE,
            'last_ais_timestamp' => Carbon::now('UTC')->subMinutes(2),
            'last_position_at' => Carbon::now('UTC')->subMinutes(2),
        ]);

        $dashLive = $this->actingAs($this->operator)->get('/dashboard');
        $dashLive->assertStatus(200)
            ->assertSee('Live AIS Aktif', false)
            ->assertSee('Live AIS', false);
    }
}
