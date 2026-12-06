<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsWebController extends Controller
{
    public function __construct(
        protected SettingsService $settingsService,
        protected AuditService $auditService
    ) {}

    /**
     * Render the unified Settings & Security Hub.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $activeTab = $request->query('tab', 'profile');

        $allowedTabs = ['profile', 'security', 'preferences'];
        if ($user->isAdmin()) {
            $allowedTabs[] = 'system';
            $allowedTabs[] = 'users';
        }

        if (! in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'profile';
        }

        $tokens = $user->tokens()->orderByDesc('created_at')->get(['id', 'name', 'last_used_at', 'created_at']);

        $users = $user->isAdmin()
            ? User::withCount('shipments')->orderBy('role')->orderBy('name')->get()
            : collect();

        return view('settings.index', [
            'user' => $user,
            'activeTab' => $activeTab,
            'preferences' => $this->settingsService->getUserPreferences($user),
            'systemSettings' => $user->isAdmin() ? $this->settingsService->getSystemSettings() : [],
            'tokens' => $tokens,
            'users' => $users,
            'allowedCurrencies' => SettingsService::ALLOWED_CURRENCIES,
            'allowedTimezones' => SettingsService::ALLOWED_TIMEZONES,
            'allowedDateFormats' => SettingsService::ALLOWED_DATE_FORMATS,
        ]);
    }

    /**
     * Update authenticated user's profile information.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [
            'name.required' => 'Nama lengkap atau nama perusahaan wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
        ]);

        $this->settingsService->updateProfile($user, $validated);

        return redirect()
            ->route('settings.index', ['tab' => 'profile'])
            ->with('success', 'Profil akun berhasil diperbarui.');
    }

    /**
     * Update authenticated user's password after verifying current password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
            'revoke_api_tokens' => ['nullable', 'boolean'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi untuk verifikasi keamanan.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return redirect()
                ->route('settings.index', ['tab' => 'security'])
                ->withErrors(['current_password' => 'Kata sandi saat ini yang Anda masukkan tidak sesuai.']);
        }

        $revokeTokens = $request->boolean('revoke_api_tokens');
        $revokedCount = $this->settingsService->changePassword($user, $validated['password'], $revokeTokens);

        $request->session()->regenerate();

        $message = 'Kata sandi akun berhasil diubah.';
        if ($revokeTokens && $revokedCount > 0) {
            $message .= " Sebanyak {$revokedCount} token API aktif juga telah dicabut.";
        }

        return redirect()
            ->route('settings.index', ['tab' => 'security'])
            ->with('success', $message);
    }

    /**
     * Update user display and notification preferences.
     */
    public function updatePreferences(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'currency' => ['required', Rule::in(SettingsService::ALLOWED_CURRENCIES)],
            'timezone' => ['required', Rule::in(SettingsService::ALLOWED_TIMEZONES)],
            'date_format' => ['required', Rule::in(SettingsService::ALLOWED_DATE_FORMATS)],
        ]);

        $this->settingsService->updateUserPreferences($user, [
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
            'date_format' => $validated['date_format'],
            'notify_delay' => $request->boolean('notify_delay'),
            'notify_exception' => $request->boolean('notify_exception'),
            'notify_arrival' => $request->boolean('notify_arrival'),
            'map_auto_refresh' => $request->boolean('map_auto_refresh'),
        ]);

        return redirect()
            ->route('settings.index', ['tab' => 'preferences'])
            ->with('success', 'Preferensi tampilan & notifikasi berhasil disimpan.');
    }

    /**
     * Create a new Sanctum Personal Access Token for the authenticated user.
     */
    public function storeToken(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'token_name' => ['required', 'string', 'max:60'],
        ], [
            'token_name.required' => 'Nama label token API wajib diisi.',
        ]);

        $token = $user->createToken($validated['token_name']);

        $this->auditService->log(
            'API_TOKEN_CREATED',
            $user,
            null,
            ['token_name' => $validated['token_name']],
            $user
        );

        return redirect()
            ->route('settings.index', ['tab' => 'security'])
            ->with('success', 'Token API baru berhasil dibuat. Salin token sekarang karena tidak akan ditampilkan lagi.')
            ->with('generated_api_token', $token->plainTextToken);
    }

    /**
     * Revoke a single Personal Access Token owned by the authenticated user.
     */
    public function destroyToken(Request $request, int $tokenId): RedirectResponse
    {
        $user = $request->user();
        $token = $user->tokens()->where('id', $tokenId)->first();

        if (! $token) {
            abort(404, 'Token API tidak ditemukan.');
        }

        $tokenName = $token->name;
        $token->delete();

        $this->auditService->log(
            'API_TOKEN_REVOKED',
            $user,
            ['token_name' => $tokenName],
            null,
            $user
        );

        return redirect()
            ->route('settings.index', ['tab' => 'security'])
            ->with('success', "Token API '{$tokenName}' berhasil dicabut.");
    }

    /**
     * Revoke all Personal Access Tokens for the authenticated user.
     */
    public function revokeAllTokens(Request $request): RedirectResponse
    {
        $user = $request->user();
        $count = $user->tokens()->count();
        $user->tokens()->delete();

        $this->auditService->log(
            'API_TOKENS_REVOKED_ALL',
            $user,
            ['revoked_count' => $count],
            null,
            $user
        );

        return redirect()
            ->route('settings.index', ['tab' => 'security'])
            ->with('success', "Seluruh ({$count}) token API aktif berhasil dicabut.");
    }

    /**
     * Update global system settings (Admin only).
     */
    public function updateSystemSettings(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Administrator yang dapat mengubah konfigurasi sistem global.');
        }

        $validated = $request->validate([
            'delay_threshold_low' => ['required', 'numeric', 'min:0.5', 'max:168'],
            'delay_threshold_medium' => ['required', 'numeric', 'gt:delay_threshold_low', 'max:720'],
            'ais_stale_after_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'support_contact_email' => ['required', 'email', 'max:150'],
        ], [
            'delay_threshold_medium.gt' => 'Ambang batas keterlambatan SEDANG (Medium) harus lebih besar dari ambang batas RINGAN (Low).',
        ]);

        $this->settingsService->updateSystemSettings($user, [
            'delay_threshold_low' => $validated['delay_threshold_low'],
            'delay_threshold_medium' => $validated['delay_threshold_medium'],
            'enable_weather_enrichment' => $request->boolean('enable_weather_enrichment'),
            'enable_geocoding_lookup' => $request->boolean('enable_geocoding_lookup'),
            'ais_stale_after_minutes' => $validated['ais_stale_after_minutes'],
            'support_contact_email' => $validated['support_contact_email'],
        ]);

        return redirect()
            ->route('settings.index', ['tab' => 'system'])
            ->with('success', 'Konfigurasi sistem global berhasil diperbarui.');
    }

    /**
     * Create a new user account from Admin Settings (Admin only).
     */
    public function storeUser(Request $request): RedirectResponse
    {
        $admin = $request->user();
        if (! $admin || ! $admin->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Administrator yang dapat mengelola pengguna.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:ADMIN,OPERATOR,CUSTOMER'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $created = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
        ]);

        $this->auditService->log(
            'USER_CREATED',
            $created,
            null,
            [
                'name' => $created->name,
                'email' => $created->email,
                'role' => $created->role,
            ],
            $admin
        );

        return redirect()
            ->route('settings.index', ['tab' => 'users'])
            ->with('success', "Pengguna {$created->name} ({$created->role}) berhasil ditambahkan.");
    }

    /**
     * Update an existing user's role or reset their password (Admin only).
     */
    public function updateUser(Request $request, User $targetUser): RedirectResponse
    {
        $admin = $request->user();
        if (! $admin || ! $admin->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Administrator yang dapat memperbarui pengguna.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'role' => ['required', 'in:ADMIN,OPERATOR,CUSTOMER'],
            'phone' => ['nullable', 'string', 'max:30'],
            'new_password' => ['nullable', 'string', 'min:8'],
        ]);

        if ($admin->id === $targetUser->id && $validated['role'] !== $targetUser->role) {
            return redirect()
                ->route('settings.index', ['tab' => 'users'])
                ->with('error', 'Anda tidak dapat menurunkan peran akun Administrator Anda sendiri.');
        }

        $oldValues = [
            'name' => $targetUser->name,
            'role' => $targetUser->role,
            'phone' => $targetUser->phone,
        ];

        $updateData = [
            'name' => $validated['name'],
            'role' => $validated['role'],
            'phone' => $validated['phone'] ?? null,
        ];

        $passwordReset = false;
        if (! empty($validated['new_password'])) {
            $updateData['password'] = Hash::make($validated['new_password']);
            $passwordReset = true;
        }

        $targetUser->update($updateData);

        $this->auditService->log(
            'USER_UPDATED',
            $targetUser,
            $oldValues,
            [
                'name' => $targetUser->name,
                'role' => $targetUser->role,
                'phone' => $targetUser->phone,
                'password_reset' => $passwordReset,
            ],
            $admin
        );

        return redirect()
            ->route('settings.index', ['tab' => 'users'])
            ->with('success', "Data pengguna {$targetUser->name} berhasil diperbarui.");
    }

    /**
     * Delete a user account (Admin only, cannot self-delete).
     */
    public function destroyUser(Request $request, User $targetUser): RedirectResponse
    {
        $admin = $request->user();
        if (! $admin || ! $admin->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Administrator yang dapat menghapus pengguna.');
        }

        if ($admin->id === $targetUser->id) {
            return redirect()
                ->route('settings.index', ['tab' => 'users'])
                ->with('error', 'Anda tidak dapat menghapus akun Administrator yang sedang aktif digunakan.');
        }

        $deletedSnapshot = [
            'name' => $targetUser->name,
            'email' => $targetUser->email,
            'role' => $targetUser->role,
        ];

        $targetUser->tokens()->delete();
        $targetUser->delete();

        $this->auditService->log(
            'USER_DELETED',
            null,
            $deletedSnapshot,
            null,
            $admin
        );

        return redirect()
            ->route('settings.index', ['tab' => 'users'])
            ->with('success', "Pengguna {$deletedSnapshot['name']} berhasil dihapus.");
    }
}
