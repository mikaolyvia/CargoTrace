<?php

namespace Tests\Feature\Web;

use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsWebTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $operator;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin CargoTrace',
            'email' => 'admin.settings@cargotrace.com',
            'role' => 'ADMIN',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->operator = User::factory()->create([
            'name' => 'Operator CargoTrace',
            'email' => 'operator.settings@cargotrace.com',
            'role' => 'OPERATOR',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Customer CargoTrace',
            'email' => 'customer.settings@cargotrace.com',
            'role' => 'CUSTOMER',
            'password' => Hash::make('oldpassword123'),
        ]);
    }

    public function test_guest_is_redirected_to_login_from_settings(): void
    {
        $response = $this->get(route('settings.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_see_role_appropriate_settings_tabs(): void
    {
        $custResp = $this->actingAs($this->customer)->get(route('settings.index'));
        $custResp->assertStatus(200)
            ->assertSee('Profil Akun', false)
            ->assertSee('Keamanan & Password', false)
            ->assertSee('Preferensi & Notifikasi', false)
            ->assertDontSee('Konfigurasi Sistem', false)
            ->assertDontSee('Manajemen Pengguna', false);

        $adminResp = $this->actingAs($this->admin)->get(route('settings.index'));
        $adminResp->assertStatus(200)
            ->assertSee('Konfigurasi Sistem', false)
            ->assertSee('Manajemen Pengguna', false);

        // Verify each tab renders cleanly without Blade errors
        $this->actingAs($this->customer)->get(route('settings.index', ['tab' => 'security']))
            ->assertStatus(200)
            ->assertSee('Ganti Kata Sandi', false);

        $this->actingAs($this->customer)->get(route('settings.index', ['tab' => 'preferences']))
            ->assertStatus(200)
            ->assertSee('Mata Uang Tampilan Utama', false);

        $this->actingAs($this->admin)->get(route('settings.index', ['tab' => 'system']))
            ->assertStatus(200)
            ->assertSee('Konfigurasi Sistem Global', false);

        $this->actingAs($this->admin)->get(route('settings.index', ['tab' => 'users']))
            ->assertStatus(200)
            ->assertSee('Tambah Akun Pengguna Baru', false);
    }

    public function test_user_can_update_profile_and_audit_is_logged(): void
    {
        $response = $this->actingAs($this->customer)->patch(route('settings.profile.update'), [
            'name' => 'PT Nusantara Logistik Baru',
            'email' => 'customer.updated@cargotrace.com',
            'phone' => '+6281999888777',
        ]);

        $response->assertRedirect(route('settings.index', ['tab' => 'profile']));

        $this->customer->refresh();
        $this->assertEquals('PT Nusantara Logistik Baru', $this->customer->name);
        $this->assertEquals('customer.updated@cargotrace.com', $this->customer->email);
        $this->assertEquals('+6281999888777', $this->customer->phone);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->customer->id,
            'action' => 'PROFILE_UPDATED',
        ]);
    }

    public function test_user_cannot_update_profile_with_duplicate_email(): void
    {
        $response = $this->actingAs($this->customer)->patch(route('settings.profile.update'), [
            'name' => 'Customer Test',
            'email' => $this->admin->email,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertEquals('customer.settings@cargotrace.com', $this->customer->fresh()->email);
    }

    public function test_user_can_change_password_and_optionally_revoke_tokens(): void
    {
        $this->customer->createToken('mobile-app');
        $this->assertCount(1, $this->customer->tokens);

        $response = $this->actingAs($this->customer)->put(route('settings.password.update'), [
            'current_password' => 'oldpassword123',
            'password' => 'newsecurepass456',
            'password_confirmation' => 'newsecurepass456',
            'revoke_api_tokens' => '1',
        ]);

        $response->assertRedirect(route('settings.index', ['tab' => 'security']));
        $response->assertSessionHas('success');

        $this->customer->refresh();
        $this->assertTrue(Hash::check('newsecurepass456', $this->customer->password));
        $this->assertCount(0, $this->customer->tokens()->get());

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->customer->id,
            'title' => 'Kata Sandi Akun Diperbarui',
        ]);

        $audit = AuditLog::where('user_id', $this->customer->id)
            ->where('action', 'PASSWORD_CHANGED')
            ->first();
        $this->assertNotNull($audit);
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
    }

    public function test_change_password_fails_with_wrong_current_password_or_same_password(): void
    {
        $wrongResp = $this->actingAs($this->customer)->put(route('settings.password.update'), [
            'current_password' => 'wrongpassword',
            'password' => 'newsecurepass456',
            'password_confirmation' => 'newsecurepass456',
        ]);

        $wrongResp->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('oldpassword123', $this->customer->fresh()->password));

        $sameResp = $this->actingAs($this->customer)->put(route('settings.password.update'), [
            'current_password' => 'oldpassword123',
            'password' => 'oldpassword123',
            'password_confirmation' => 'oldpassword123',
        ]);

        $sameResp->assertSessionHasErrors('password');
    }

    public function test_user_can_update_preferences(): void
    {
        $response = $this->actingAs($this->operator)->put(route('settings.preferences.update'), [
            'currency' => 'IDR',
            'timezone' => 'Asia/Singapore',
            'date_format' => 'Y-m-d H:i',
            'notify_delay' => '1',
            'notify_arrival' => '1',
        ]);

        $response->assertRedirect(route('settings.index', ['tab' => 'preferences']));

        $saved = json_decode((string) SystemSetting::getValue("user_pref.{$this->operator->id}"), true);
        $this->assertSame('IDR', $saved['currency']);
        $this->assertSame('Asia/Singapore', $saved['timezone']);
        $this->assertSame('Y-m-d H:i', $saved['date_format']);
        $this->assertTrue($saved['notify_delay']);
        $this->assertFalse($saved['notify_exception']);
        $this->assertTrue($saved['notify_arrival']);
        $this->assertFalse($saved['map_auto_refresh']);
    }

    public function test_user_can_create_and_revoke_own_tokens_and_cannot_revoke_others(): void
    {
        $createResp = $this->actingAs($this->operator)->post(route('settings.tokens.store'), [
            'token_name' => 'AIS Python Script',
        ]);
        $createResp->assertRedirect(route('settings.index', ['tab' => 'security']));
        $createResp->assertSessionHas('generated_api_token');

        $operatorToken = $this->operator->tokens()->first();
        $this->assertNotNull($operatorToken);

        // Customer cannot revoke Operator's token
        $idorResp = $this->actingAs($this->customer)->delete(route('settings.tokens.destroy', $operatorToken->id));
        $idorResp->assertStatus(404);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $operatorToken->id]);

        // Operator revokes own token
        $delResp = $this->actingAs($this->operator)->delete(route('settings.tokens.destroy', $operatorToken->id));
        $delResp->assertRedirect(route('settings.index', ['tab' => 'security']));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $operatorToken->id]);
    }

    public function test_only_admin_can_update_global_system_settings(): void
    {
        $payload = [
            'delay_threshold_low' => 8.0,
            'delay_threshold_medium' => 36.0,
            'ais_stale_after_minutes' => 90,
            'support_contact_email' => 'ops@cargotrace.com',
            'enable_weather_enrichment' => '1',
        ];

        $this->actingAs($this->customer)
            ->put(route('settings.system.update'), $payload)
            ->assertStatus(403);

        $this->actingAs($this->operator)
            ->put(route('settings.system.update'), $payload)
            ->assertStatus(403);

        $adminResp = $this->actingAs($this->admin)
            ->put(route('settings.system.update'), $payload);

        $adminResp->assertRedirect(route('settings.index', ['tab' => 'system']));
        $this->assertEquals('8.0', SystemSetting::getValue('delay_threshold_low'));
        $this->assertEquals('36.0', SystemSetting::getValue('delay_threshold_medium'));
        $this->assertEquals('1', SystemSetting::getValue('enable_weather_enrichment'));
        $this->assertEquals('0', SystemSetting::getValue('enable_geocoding_lookup'));
        $this->assertEquals('90', SystemSetting::getValue('ais_stale_after_minutes'));
        $this->assertEquals('ops@cargotrace.com', SystemSetting::getValue('support_contact_email'));
    }

    public function test_admin_can_manage_users_from_settings_and_non_admin_is_blocked(): void
    {
        $this->actingAs($this->operator)
            ->post(route('settings.users.store'), [
                'name' => 'Blocked User',
                'email' => 'blocked@cargotrace.com',
                'role' => 'CUSTOMER',
                'password' => 'secret1234',
            ])
            ->assertStatus(403);

        $createResp = $this->actingAs($this->admin)->post(route('settings.users.store'), [
            'name' => 'New Dispatcher',
            'email' => 'dispatcher2@cargotrace.com',
            'phone' => '+62811112222',
            'role' => 'OPERATOR',
            'password' => 'secret1234',
        ]);
        $createResp->assertRedirect(route('settings.index', ['tab' => 'users']));

        $newUser = User::where('email', 'dispatcher2@cargotrace.com')->firstOrFail();

        $updateResp = $this->actingAs($this->admin)->patch(route('settings.users.update', $newUser->id), [
            'name' => 'Senior Dispatcher',
            'role' => 'ADMIN',
            'phone' => '+62811113333',
            'new_password' => 'resetpass999',
        ]);
        $updateResp->assertRedirect(route('settings.index', ['tab' => 'users']));

        $newUser->refresh();
        $this->assertEquals('Senior Dispatcher', $newUser->name);
        $this->assertEquals('ADMIN', $newUser->role);
        $this->assertTrue(Hash::check('resetpass999', $newUser->password));

        // Admin cannot delete self
        $selfDel = $this->actingAs($this->admin)->delete(route('settings.users.destroy', $this->admin->id));
        $selfDel->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);

        // Admin can delete other user
        $delResp = $this->actingAs($this->admin)->delete(route('settings.users.destroy', $newUser->id));
        $delResp->assertRedirect(route('settings.index', ['tab' => 'users']));
        $this->assertDatabaseMissing('users', ['id' => $newUser->id]);
    }
}
