<?php

namespace Tests\Feature\Web;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShipmentWebTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private User $customer;
    private Carrier $carrier;
    private Location $origin;
    private Location $destination;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'ADMIN']);
        $this->operator = User::factory()->create(['role' => 'OPERATOR']);
        $this->customer = User::factory()->create(['role' => 'CUSTOMER']);

        $this->carrier = Carrier::factory()->create();
        $this->origin = Location::factory()->create();
        $this->destination = Location::factory()->create();
    }

    public function test_operator_or_admin_can_create_shipment_via_web(): void
    {
        $payload = [
            'customer_id' => $this->customer->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'expected_departure' => now()->addDay()->format('Y-m-d H:i:s'),
            'expected_arrival' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'item_name' => 'Textile Garments Batch 1',
            'quantity' => 10,
            'weight_kg' => 2500.50,
            'declared_value' => 35000.00,
        ];

        $response = $this->actingAs($this->operator)
            ->post('/shipments', $payload);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('shipments', [
            'customer_id' => $this->customer->id,
            'carrier_id' => $this->carrier->id,
            'cargo_type' => 'GENERAL',
            'current_status' => 'CREATED',
        ]);
    }

    public function test_customer_cannot_create_shipment_via_web(): void
    {
        $payload = [
            'customer_id' => $this->customer->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'expected_departure' => now()->addDay()->format('Y-m-d H:i:s'),
            'expected_arrival' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'item_name' => 'Illegal Customer Shipment',
            'quantity' => 1,
            'weight_kg' => 100,
        ];

        $response = $this->actingAs($this->customer)
            ->post('/shipments', $payload);

        $response->assertStatus(403);
    }

    public function test_admin_can_delete_shipment_via_web_and_operator_is_forbidden(): void
    {
        $shipment = Shipment::create([
            'shipment_number' => 'CT-20261130-9999',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'current_status' => 'CREATED',
            'expected_departure' => now(),
            'expected_arrival' => now()->addDays(3),
            'estimated_arrival' => now()->addDays(3),
        ]);

        // 1. Operator attempt must fail with 403 Forbidden
        $opResp = $this->actingAs($this->operator)
            ->delete("/shipments/{$shipment->id}");
        $opResp->assertStatus(403);
        $this->assertNotSoftDeleted($shipment);

        // 2. Admin attempt must succeed with redirect & session success
        $adminResp = $this->actingAs($this->admin)
            ->delete("/shipments/{$shipment->id}");
        $adminResp->assertRedirect('/dashboard');
        $adminResp->assertSessionHas('success');

        // Confirm soft delete
        $this->assertSoftDeleted($shipment);

        // Confirm audit log
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SHIPMENT_DELETED',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_operator_can_transition_shipment_status_via_web(): void
    {
        $shipment = Shipment::create([
            'shipment_number' => 'CT-20261130-1001',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'current_status' => 'CREATED',
            'expected_departure' => now(),
            'expected_arrival' => now()->addDays(3),
            'estimated_arrival' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->operator)
            ->patch("/shipments/{$shipment->id}/status", [
                'status' => 'BOOKED',
                'description' => 'Operator verified booking and slot.',
            ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('shipments', [
            'id' => $shipment->id,
            'current_status' => 'BOOKED',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'STATUS_TRANSITION',
            'user_id' => $this->operator->id,
        ]);
    }

    public function test_customer_cannot_transition_shipment_status_via_web(): void
    {
        $shipment = Shipment::create([
            'shipment_number' => 'CT-20261130-1002',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'current_status' => 'CREATED',
            'expected_departure' => now(),
            'expected_arrival' => now()->addDays(3),
            'estimated_arrival' => now()->addDays(3),
        ]);

        $response = $this->actingAs($this->customer)
            ->patch("/shipments/{$shipment->id}/status", [
                'status' => 'BOOKED',
            ]);

        $response->assertStatus(403);
    }

    public function test_operator_invalid_status_transition_via_web_returns_error(): void
    {
        $shipment = Shipment::create([
            'shipment_number' => 'CT-20261130-1003',
            'customer_id' => $this->customer->id,
            'created_by' => $this->operator->id,
            'carrier_id' => $this->carrier->id,
            'origin_id' => $this->origin->id,
            'destination_id' => $this->destination->id,
            'cargo_type' => 'GENERAL',
            'current_status' => 'CREATED',
            'expected_departure' => now(),
            'expected_arrival' => now()->addDays(3),
            'estimated_arrival' => now()->addDays(3),
        ]);

        // Attempting to jump directly from CREATED to DELIVERED
        $response = $this->actingAs($this->operator)
            ->patch("/shipments/{$shipment->id}/status", [
                'status' => 'DELIVERED',
            ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('shipments', [
            'id' => $shipment->id,
            'current_status' => 'CREATED',
        ]);
    }
}
