<?php

namespace Tests\Feature\Api;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'ADMIN',
            'email' => 'admin.api@cargotrace.com',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->customer = User::factory()->create([
            'role' => 'CUSTOMER',
            'email' => 'customer.api@cargotrace.com',
            'password' => Hash::make('oldpassword123'),
        ]);
    }

    public function test_unauthenticated_settings_request_returns_401(): void
    {
        $this->getJson('/api/settings')->assertStatus(401);
    }

    public function test_authenticated_user_can_fetch_and_update_profile_password_and_preferences(): void
    {
        $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/settings')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.profile.email', 'customer.api@cargotrace.com')
            ->assertJsonMissingPath('data.system');

        $this->actingAs($this->customer, 'sanctum')
            ->patchJson('/api/settings/profile', [
                'name' => 'PT Samudera API',
                'email' => 'customer.api@cargotrace.com',
                'phone' => '+62812000111',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'PT Samudera API');

        // Wrong current password rejected
        $this->actingAs($this->customer, 'sanctum')
            ->putJson('/api/settings/password', [
                'current_password' => 'invalid-pass',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertStatus(422);

        // Valid password change
        $this->actingAs($this->customer, 'sanctum')
            ->putJson('/api/settings/password', [
                'current_password' => 'oldpassword123',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('newpass1234', $this->customer->fresh()->password));

        // Update preferences
        $this->actingAs($this->customer, 'sanctum')
            ->putJson('/api/settings/preferences', [
                'currency' => 'EUR',
                'timezone' => 'Europe/Amsterdam',
                'date_format' => 'd/m/Y H:i',
                'notify_delay' => true,
                'notify_exception' => false,
                'notify_arrival' => true,
                'map_auto_refresh' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.timezone', 'Europe/Amsterdam');
    }

    public function test_admin_system_settings_api_enforces_rbac(): void
    {
        $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/settings/system')
            ->assertStatus(403);

        $this->actingAs($this->customer, 'sanctum')
            ->putJson('/api/settings/system', [
                'delay_threshold_low' => 5.0,
                'delay_threshold_medium' => 20.0,
                'ais_stale_after_minutes' => 45,
                'support_contact_email' => 'help@cargotrace.com',
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/settings/system', [
                'delay_threshold_low' => 5.0,
                'delay_threshold_medium' => 20.0,
                'enable_weather_enrichment' => true,
                'enable_geocoding_lookup' => true,
                'ais_stale_after_minutes' => 45,
                'support_contact_email' => 'help@cargotrace.com',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.delay_threshold_low', '5.0')
            ->assertJsonPath('data.delay_threshold_medium', '20.0');

        $this->assertEquals('5.0', SystemSetting::getValue('delay_threshold_low'));
    }
}
