<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function __construct(
        protected SettingsService $settingsService
    ) {}

    /**
     * Get the authenticated user's profile, preferences, and (for Admin) system settings.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = [
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
            ],
            'preferences' => $this->settingsService->getUserPreferences($user),
            'active_tokens_count' => $user->tokens()->count(),
        ];

        if ($user->isAdmin()) {
            $data['system'] = $this->settingsService->getSystemSettings();
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    /**
     * Update authenticated user's profile.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $updated = $this->settingsService->updateProfile($user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => [
                'id' => $updated->id,
                'name' => $updated->name,
                'email' => $updated->email,
                'phone' => $updated->phone,
                'role' => $updated->role,
            ],
        ], 200);
    }

    /**
     * Change authenticated user's password.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
            'revoke_api_tokens' => ['nullable', 'boolean'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'The current password is incorrect.',
                'errors' => [
                    'current_password' => ['The current password is incorrect.'],
                ],
            ], 422);
        }

        $revokedCount = $this->settingsService->changePassword(
            $user,
            $validated['password'],
            $request->boolean('revoke_api_tokens')
        );

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
            'data' => [
                'revoked_tokens' => $revokedCount,
            ],
        ], 200);
    }

    /**
     * Update authenticated user's preferences.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'currency' => ['required', Rule::in(SettingsService::ALLOWED_CURRENCIES)],
            'timezone' => ['required', Rule::in(SettingsService::ALLOWED_TIMEZONES)],
            'date_format' => ['required', Rule::in(SettingsService::ALLOWED_DATE_FORMATS)],
            'notify_delay' => ['nullable', 'boolean'],
            'notify_exception' => ['nullable', 'boolean'],
            'notify_arrival' => ['nullable', 'boolean'],
            'map_auto_refresh' => ['nullable', 'boolean'],
        ]);

        $saved = $this->settingsService->updateUserPreferences($user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Preferences updated successfully.',
            'data' => $saved,
        ], 200);
    }

    /**
     * Retrieve global system configuration (Admin only).
     */
    public function system(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->settingsService->getSystemSettings(),
        ], 200);
    }

    /**
     * Update global system configuration (Admin only).
     */
    public function updateSystem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'delay_threshold_low' => ['required', 'numeric', 'min:0.5', 'max:168'],
            'delay_threshold_medium' => ['required', 'numeric', 'gt:delay_threshold_low', 'max:720'],
            'enable_weather_enrichment' => ['nullable', 'boolean'],
            'enable_geocoding_lookup' => ['nullable', 'boolean'],
            'ais_stale_after_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'support_contact_email' => ['required', 'email', 'max:150'],
        ]);

        $updated = $this->settingsService->updateSystemSettings($request->user(), $validated);

        return response()->json([
            'success' => true,
            'message' => 'System settings updated successfully.',
            'data' => $updated,
        ], 200);
    }
}
