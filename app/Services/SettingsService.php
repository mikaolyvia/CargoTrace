<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class SettingsService
{
    public const ALLOWED_CURRENCIES = ['USD', 'IDR', 'EUR', 'SGD', 'JPY', 'CNY', 'GBP', 'AUD'];

    public const ALLOWED_TIMEZONES = [
        'Asia/Jakarta',
        'Asia/Singapore',
        'Asia/Tokyo',
        'UTC',
        'Europe/Amsterdam',
        'America/Los_Angeles',
    ];

    public const ALLOWED_DATE_FORMATS = [
        'd M Y, H:i',
        'Y-m-d H:i',
        'd/m/Y H:i',
    ];

    public const DEFAULT_USER_PREFERENCES = [
        'currency' => 'USD',
        'timezone' => 'Asia/Jakarta',
        'date_format' => 'd M Y, H:i',
        'notify_delay' => true,
        'notify_exception' => true,
        'notify_arrival' => true,
        'map_auto_refresh' => true,
    ];

    public const DEFAULT_SYSTEM_SETTINGS = [
        'delay_threshold_low' => '6.0',
        'delay_threshold_medium' => '24.0',
        'enable_weather_enrichment' => '1',
        'enable_geocoding_lookup' => '1',
        'ais_stale_after_minutes' => '60',
        'support_contact_email' => 'support@cargotrace.com',
    ];

    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Retrieve merged user preferences from SystemSetting storage.
     *
     * @return array<string, mixed>
     */
    public function getUserPreferences(User $user): array
    {
        $raw = SystemSetting::getValue($this->userPreferenceKey($user));
        if (! is_string($raw) || $raw === '') {
            return self::DEFAULT_USER_PREFERENCES;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return self::DEFAULT_USER_PREFERENCES;
        }

        return array_merge(self::DEFAULT_USER_PREFERENCES, [
            'currency' => in_array($decoded['currency'] ?? null, self::ALLOWED_CURRENCIES, true)
                ? $decoded['currency']
                : self::DEFAULT_USER_PREFERENCES['currency'],
            'timezone' => in_array($decoded['timezone'] ?? null, self::ALLOWED_TIMEZONES, true)
                ? $decoded['timezone']
                : self::DEFAULT_USER_PREFERENCES['timezone'],
            'date_format' => in_array($decoded['date_format'] ?? null, self::ALLOWED_DATE_FORMATS, true)
                ? $decoded['date_format']
                : self::DEFAULT_USER_PREFERENCES['date_format'],
            'notify_delay' => (bool) ($decoded['notify_delay'] ?? true),
            'notify_exception' => (bool) ($decoded['notify_exception'] ?? true),
            'notify_arrival' => (bool) ($decoded['notify_arrival'] ?? true),
            'map_auto_refresh' => (bool) ($decoded['map_auto_refresh'] ?? true),
        ]);
    }

    /**
     * Persist user preferences in SystemSetting storage and record an audit entry.
     *
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    public function updateUserPreferences(User $user, array $preferences): array
    {
        $previous = $this->getUserPreferences($user);

        $normalized = [
            'currency' => $preferences['currency'] ?? $previous['currency'],
            'timezone' => $preferences['timezone'] ?? $previous['timezone'],
            'date_format' => $preferences['date_format'] ?? $previous['date_format'],
            'notify_delay' => (bool) ($preferences['notify_delay'] ?? false),
            'notify_exception' => (bool) ($preferences['notify_exception'] ?? false),
            'notify_arrival' => (bool) ($preferences['notify_arrival'] ?? false),
            'map_auto_refresh' => (bool) ($preferences['map_auto_refresh'] ?? false),
        ];

        SystemSetting::setValue(
            $this->userPreferenceKey($user),
            json_encode($normalized, JSON_UNESCAPED_SLASHES),
            "User display and notification preferences for user #{$user->id}"
        );

        $this->auditService->log(
            'USER_PREFERENCES_UPDATED',
            $user,
            $previous,
            $normalized,
            $user
        );

        return $normalized;
    }

    /**
     * Update profile details (name, email, phone) and record audit trail.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ];

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);

        $newValues = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ];

        if ($oldValues !== $newValues) {
            $this->auditService->log(
                'PROFILE_UPDATED',
                $user,
                $oldValues,
                $newValues,
                $user
            );
        }

        return $user;
    }

    /**
     * Update user password securely, optionally revoke API tokens, notify user, and log audit trail.
     */
    public function changePassword(User $user, string $newPassword, bool $revokeApiTokens = false): int
    {
        $user->forceFill([
            'password' => Hash::make($newPassword),
        ])->save();

        $revokedCount = 0;
        if ($revokeApiTokens) {
            $revokedCount = $user->tokens()->count();
            $user->tokens()->delete();
        }

        Notification::create([
            'user_id' => $user->id,
            'title' => 'Kata Sandi Akun Diperbarui',
            'message' => 'Kata sandi akun CargoTrace Anda berhasil diubah pada ' . now()->format('d M Y, H:i') . ' WIB. Jika Anda tidak melakukan perubahan ini, segera hubungi Administrator.',
            'type' => 'INFO',
            'data' => [
                'event' => 'password_changed',
                'revoked_tokens' => $revokedCount,
            ],
        ]);

        $this->auditService->log(
            'PASSWORD_CHANGED',
            $user,
            null,
            ['revoked_api_tokens' => $revokedCount],
            $user
        );

        return $revokedCount;
    }

    /**
     * Retrieve global system configuration values with defaults.
     *
     * @return array<string, string>
     */
    public function getSystemSettings(): array
    {
        $result = [];
        foreach (self::DEFAULT_SYSTEM_SETTINGS as $key => $default) {
            $result[$key] = (string) SystemSetting::getValue($key, $default);
        }

        return $result;
    }

    /**
     * Update global system settings (Admin only) and log mutations.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function updateSystemSettings(User $admin, array $data): array
    {
        $descriptions = [
            'delay_threshold_low' => 'Maximum delay hours classified as LOW severity (default: 6.0 hours).',
            'delay_threshold_medium' => 'Maximum delay hours classified as MEDIUM severity (default: 24.0 hours). Values above this are HIGH.',
            'enable_weather_enrichment' => 'Enable or disable automated weather data fetching from Open-Meteo external API.',
            'enable_geocoding_lookup' => 'Enable or disable OpenStreetMap Nominatim geocoding lookup.',
            'ais_stale_after_minutes' => 'Minutes threshold before AIS vessel telemetry is considered stale.',
            'support_contact_email' => 'Primary support contact email displayed for operational assistance.',
        ];

        $oldValues = $this->getSystemSettings();

        $normalized = [
            'delay_threshold_low' => number_format((float) $data['delay_threshold_low'], 1, '.', ''),
            'delay_threshold_medium' => number_format((float) $data['delay_threshold_medium'], 1, '.', ''),
            'enable_weather_enrichment' => ! empty($data['enable_weather_enrichment']) ? '1' : '0',
            'enable_geocoding_lookup' => ! empty($data['enable_geocoding_lookup']) ? '1' : '0',
            'ais_stale_after_minutes' => (string) ((int) $data['ais_stale_after_minutes']),
            'support_contact_email' => (string) $data['support_contact_email'],
        ];

        foreach ($normalized as $key => $value) {
            SystemSetting::setValue($key, $value, $descriptions[$key] ?? null);
        }

        $this->auditService->log(
            'SYSTEM_SETTINGS_UPDATED',
            null,
            $oldValues,
            $normalized,
            $admin
        );

        return $normalized;
    }

    private function userPreferenceKey(User $user): string
    {
        return "user_pref.{$user->id}";
    }
}
