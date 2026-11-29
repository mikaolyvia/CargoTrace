<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'ADMIN',
            'name' => 'System Administrator',
            'email' => 'admin@cargotrace.com',
        ]);

        $this->operator = User::factory()->create([
            'role' => 'OPERATOR',
            'name' => 'Logistics Operator',
            'email' => 'operator@cargotrace.com',
        ]);

        $this->customer = User::factory()->create([
            'role' => 'CUSTOMER',
            'name' => 'Valued Client',
            'email' => 'customer@cargotrace.com',
        ]);
    }

    public function test_admin_can_list_users_with_filter_and_search(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/users?role=OPERATOR');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.role', 'OPERATOR');

        $searchResp = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/users?search=Administrator');

        $searchResp->assertStatus(200)
            ->assertJsonPath('data.0.email', 'admin@cargotrace.com');
    }

    public function test_admin_can_create_user(): void
    {
        $payload = [
            'name' => 'New Regional Operator',
            'email' => 'new.op@cargotrace.com',
            'password' => 'secret12345',
            'role' => 'OPERATOR',
            'phone' => '+6281234567890',
        ];

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/users', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'new.op@cargotrace.com')
            ->assertJsonPath('data.role', 'OPERATOR');

        $this->assertDatabaseHas('users', [
            'email' => 'new.op@cargotrace.com',
            'role' => 'OPERATOR',
        ]);
    }

    public function test_admin_can_show_and_update_user(): void
    {
        $targetUser = User::factory()->create([
            'name' => 'Draft Customer',
            'email' => 'draft@cargotrace.com',
            'role' => 'CUSTOMER',
        ]);

        // Show
        $showResp = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/users/{$targetUser->id}");
        $showResp->assertStatus(200)
            ->assertJsonPath('data.email', 'draft@cargotrace.com');

        // Update
        $updateResp = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/users/{$targetUser->id}", [
                'name' => 'Verified Premium Customer',
            ]);

        $updateResp->assertStatus(200)
            ->assertJsonPath('data.name', 'Verified Premium Customer');

        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'name' => 'Verified Premium Customer',
        ]);
    }

    public function test_admin_cannot_delete_self_but_can_delete_other_user(): void
    {
        // Attempt self-delete
        $selfDel = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/users/{$this->admin->id}");
        $selfDel->assertStatus(422);

        // Delete other user
        $otherUser = User::factory()->create(['role' => 'CUSTOMER']);
        $delResp = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/users/{$otherUser->id}");

        $delResp->assertStatus(200);
        $this->assertDatabaseMissing('users', ['id' => $otherUser->id]);
    }

    public function test_operator_and_customer_are_forbidden_from_managing_users(): void
    {
        // Operator attempt
        $opResp = $this->actingAs($this->operator, 'sanctum')
            ->getJson('/api/users');
        $opResp->assertStatus(403);

        // Customer attempt
        $custResp = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'Illegal User',
                'email' => 'illegal@test.com',
                'password' => 'password123',
                'role' => 'ADMIN',
            ]);
        $custResp->assertStatus(403);
    }
}
