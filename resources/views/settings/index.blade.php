@extends('layouts.app')

@section('title', 'Pengaturan Akun & Sistem - CargoTrace')

@section('content')
@php
    $roleBadge = match($user->role) {
        'ADMIN' => 'bg-purple-950/80 text-purple-300 border-purple-700/80',
        'OPERATOR' => 'bg-cyan-950/80 text-cyan-300 border-cyan-700/80',
        default => 'bg-emerald-950/80 text-emerald-300 border-emerald-700/80',
    };
@endphp

<div class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="p-2.5 rounded-2xl bg-cyan-950/80 text-cyan-300 border border-cyan-800/80 text-lg">⚙️</span>
                <div>
                    <h1 class="text-xl font-black text-white tracking-tight">Pengaturan Akun, Keamanan & Preferensi</h1>
                    <p class="text-xs text-slate-300 mt-0.5">
                        Kelola informasi profil, ubah kata sandi, token akses API, preferensi tampilan{{ $user->isAdmin() ? ', serta konfigurasi sistem global' : '' }}.
                    </p>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2.5 self-start sm:self-center">
            <span class="px-3 py-1.5 rounded-xl border text-xs font-extrabold uppercase {{ $roleBadge }}">
                {{ $user->role }}
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs font-semibold text-slate-300">
                {{ $user->email }}
            </span>
        </div>
    </div>

    <!-- Validation Error Banner -->
    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-950/80 border border-rose-700/80 text-rose-200 text-xs space-y-1">
            <div class="font-extrabold flex items-center gap-2">
                <span>⚠️</span>
                <span>Terdapat kesalahan pada input Anda:</span>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-rose-300">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-700/80 pb-3 text-xs font-bold">
        <a href="{{ route('settings.index', ['tab' => 'profile']) }}"
           class="px-4 py-2.5 rounded-xl border transition flex items-center gap-2 {{ $activeTab === 'profile' ? 'bg-cyan-600 text-white border-cyan-500 shadow-md shadow-cyan-600/30' : 'bg-[#0d172c] text-slate-300 border-slate-700/60 hover:bg-[#15223c] hover:text-white' }}">
            <span>👤</span>
            <span>Profil Akun</span>
        </a>

        <a href="{{ route('settings.index', ['tab' => 'security']) }}"
           class="px-4 py-2.5 rounded-xl border transition flex items-center gap-2 {{ $activeTab === 'security' ? 'bg-cyan-600 text-white border-cyan-500 shadow-md shadow-cyan-600/30' : 'bg-[#0d172c] text-slate-300 border-slate-700/60 hover:bg-[#15223c] hover:text-white' }}">
            <span>🔐</span>
            <span>Keamanan & Password</span>
        </a>

        <a href="{{ route('settings.index', ['tab' => 'preferences']) }}"
           class="px-4 py-2.5 rounded-xl border transition flex items-center gap-2 {{ $activeTab === 'preferences' ? 'bg-cyan-600 text-white border-cyan-500 shadow-md shadow-cyan-600/30' : 'bg-[#0d172c] text-slate-300 border-slate-700/60 hover:bg-[#15223c] hover:text-white' }}">
            <span>🎛️</span>
            <span>Preferensi & Notifikasi</span>
        </a>

        @if($user->isAdmin())
            <a href="{{ route('settings.index', ['tab' => 'system']) }}"
               class="px-4 py-2.5 rounded-xl border transition flex items-center gap-2 {{ $activeTab === 'system' ? 'bg-purple-600 text-white border-purple-500 shadow-md shadow-purple-600/30' : 'bg-[#0d172c] text-slate-300 border-slate-700/60 hover:bg-[#15223c] hover:text-white' }}">
                <span>🛠️</span>
                <span>Konfigurasi Sistem</span>
            </a>

            <a href="{{ route('settings.index', ['tab' => 'users']) }}"
               class="px-4 py-2.5 rounded-xl border transition flex items-center gap-2 {{ $activeTab === 'users' ? 'bg-purple-600 text-white border-purple-500 shadow-md shadow-purple-600/30' : 'bg-[#0d172c] text-slate-300 border-slate-700/60 hover:bg-[#15223c] hover:text-white' }}">
                <span>👥</span>
                <span>Manajemen Pengguna ({{ $users->count() }})</span>
            </a>
        @endif
    </div>

    <!-- TAB 1: PROFILE -->
    @if($activeTab === 'profile')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-5" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <div>
                    <h2 class="text-base font-extrabold text-white">Informasi Profil Pengguna</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Perbarui nama tampilan, alamat email login, dan nomor kontak operasional Anda.</p>
                </div>

                <form action="{{ route('settings.profile.update') }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="profile_name" class="block text-xs font-bold text-slate-300 mb-1.5">Nama Lengkap / Nama Perusahaan</label>
                        <input type="text" id="profile_name" name="name" value="{{ old('name', $user->name) }}" required
                               class="w-full px-4 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="profile_email" class="block text-xs font-bold text-slate-300 mb-1.5">Alamat Email</label>
                            <input type="email" id="profile_email" name="email" value="{{ old('email', $user->email) }}" required
                                   class="w-full px-4 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                        </div>

                        <div>
                            <label for="profile_phone" class="block text-xs font-bold text-slate-300 mb-1.5">Nomor Telepon / WhatsApp</label>
                            <input type="text" id="profile_phone" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="+62812..."
                                   class="w-full px-4 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white placeholder-slate-500 focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow-md shadow-cyan-600/30 transition">
                            Simpan Perubahan Profil
                        </button>
                    </div>
                </form>
            </div>

            <!-- Account Metadata Card -->
            <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-4" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <h2 class="text-base font-extrabold text-white">Ringkasan Akun</h2>

                <div class="space-y-3 text-xs">
                    <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between">
                        <span class="text-slate-400">ID Pengguna</span>
                        <span class="font-mono font-bold text-white">#{{ $user->id }}</span>
                    </div>

                    <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between">
                        <span class="text-slate-400">Peran (RBAC)</span>
                        <span class="px-2 py-0.5 rounded-md border text-[10px] font-extrabold uppercase {{ $roleBadge }}">{{ $user->role }}</span>
                    </div>

                    <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between">
                        <span class="text-slate-400">Status Verifikasi</span>
                        @if($user->email_verified_at)
                            <span class="text-emerald-400 font-bold">Terverifikasi</span>
                        @else
                            <span class="text-amber-400 font-bold">Belum Verifikasi</span>
                        @endif
                    </div>

                    <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between">
                        <span class="text-slate-400">Token API Aktif</span>
                        <span class="font-mono font-bold text-cyan-300">{{ $tokens->count() }} token</span>
                    </div>

                    <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between">
                        <span class="text-slate-400">Terdaftar Sejak</span>
                        <span class="font-semibold text-slate-200">{{ $user->created_at?->format('d M Y') ?? '-' }}</span>
                    </div>
                </div>

                <div class="pt-2">
                    <a href="{{ route('settings.index', ['tab' => 'security']) }}" class="block w-full text-center py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-cyan-300 border border-slate-700 text-xs font-bold transition">
                        Ubah Kata Sandi & Keamanan &rarr;
                    </a>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 2: SECURITY & CHANGE PASSWORD -->
    @if($activeTab === 'security')
        @if(session('generated_api_token'))
            <div class="p-4 rounded-2xl bg-amber-950/70 border border-amber-600/80 text-amber-100 text-xs space-y-2">
                <div class="font-extrabold flex items-center gap-2 text-amber-300">
                    <span>🔑</span>
                    <span>Token API Personal Baru Anda (Hanya Ditampilkan Sekali)</span>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <code id="generated-token-text" class="flex-1 p-2.5 rounded-xl bg-[#070e1b] border border-amber-700/60 font-mono text-[11px] text-cyan-300 break-all">{{ session('generated_api_token') }}</code>
                    <button type="button" onclick="copyGeneratedToken()" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold transition shrink-0">
                        Salin Token
                    </button>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Change Password Form -->
            <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-5" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <div>
                    <h2 class="text-base font-extrabold text-white">Ganti Kata Sandi (Change Password)</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Gunakan minimal 8 karakter yang kuat dan berbeda dari kata sandi sebelumnya.</p>
                </div>

                <form action="{{ route('settings.password.update') }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="current_password" class="block text-xs font-bold text-slate-300 mb-1.5">Kata Sandi Saat Ini</label>
                        <div class="relative">
                            <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                                   class="w-full px-4 py-2.5 pr-16 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                            <button type="button" onclick="toggleSecretField('current_password', this)" class="absolute inset-y-0 right-2 px-2 text-[11px] font-bold text-slate-400 hover:text-cyan-300">
                                Lihat
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="new_password" class="block text-xs font-bold text-slate-300 mb-1.5">Kata Sandi Baru</label>
                        <div class="relative">
                            <input type="password" id="new_password" name="password" required minlength="8" autocomplete="new-password"
                                   class="w-full px-4 py-2.5 pr-16 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                            <button type="button" onclick="toggleSecretField('new_password', this)" class="absolute inset-y-0 right-2 px-2 text-[11px] font-bold text-slate-400 hover:text-cyan-300">
                                Lihat
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-xs font-bold text-slate-300 mb-1.5">Konfirmasi Kata Sandi Baru</label>
                        <div class="relative">
                            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                                   class="w-full px-4 py-2.5 pr-16 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition">
                            <button type="button" onclick="toggleSecretField('password_confirmation', this)" class="absolute inset-y-0 right-2 px-2 text-[11px] font-bold text-slate-400 hover:text-cyan-300">
                                Lihat
                            </button>
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 p-3 rounded-xl bg-[#0d172c] border border-slate-800 cursor-pointer">
                        <input type="checkbox" name="revoke_api_tokens" value="1" class="mt-0.5 rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
                        <span class="text-xs text-slate-300 leading-relaxed">
                            <b class="text-white block">Cabut semua token API aktif</b>
                            Direkomendasikan jika Anda mencurigai kebocoran kredensial pada integrasi API.
                        </span>
                    </label>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow-md shadow-cyan-600/30 transition">
                            Perbarui Kata Sandi
                        </button>
                    </div>
                </form>
            </div>

            <!-- Sanctum Personal Access Tokens Management -->
            <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-5" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold text-white">Token Akses API (Sanctum)</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Buat atau cabut token Bearer untuk integrasi sistem eksternal dan Python AIS collector.</p>
                    </div>
                    @if($tokens->isNotEmpty())
                        <form action="{{ route('settings.tokens.revoke_all') }}" method="POST" onsubmit="return confirm('Cabut seluruh token API aktif? Semua klien API harus login ulang.');">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-950/80 hover:bg-rose-900 border border-rose-700/80 text-rose-200 text-[11px] font-bold transition">
                                Cabut Semua
                            </button>
                        </form>
                    @endif
                </div>

                <form action="{{ route('settings.tokens.store') }}" method="POST" class="flex flex-col sm:flex-row gap-2">
                    @csrf
                    <input type="text" name="token_name" placeholder="Nama token (cth: ERP Sync / AIS Script)" required maxlength="60"
                           class="flex-1 px-4 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white placeholder-slate-500 focus:ring-2 focus:ring-cyan-500 outline-none transition">
                    <button type="submit" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-cyan-600 text-cyan-300 hover:text-white border border-slate-700 text-xs font-bold transition shrink-0">
                        + Buat Token
                    </button>
                </form>

                <div class="space-y-2 max-h-72 overflow-y-auto">
                    @forelse($tokens as $token)
                        <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-800 flex items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-bold text-white truncate">{{ $token->name }}</p>
                                <p class="text-[11px] text-slate-400">
                                    Dibuat {{ $token->created_at?->diffForHumans() }}
                                    &bull;
                                    {{ $token->last_used_at ? 'Terakhir dipakai ' . $token->last_used_at->diffForHumans() : 'Belum pernah dipakai' }}
                                </p>
                            </div>
                            <form action="{{ route('settings.tokens.destroy', $token->id) }}" method="POST" onsubmit="return confirm('Cabut token API ini?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-950/60 hover:bg-rose-900 text-rose-300 border border-rose-800/70 text-[11px] font-bold transition">
                                    Cabut
                                </button>
                            </form>
                        </div>
                    @empty
                        <div class="p-6 text-center rounded-2xl bg-[#0d172c] border border-slate-800 text-xs text-slate-400">
                            Belum ada token API personal yang aktif.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 3: PREFERENCES & NOTIFICATIONS -->
    @if($activeTab === 'preferences')
        <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-6" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
            <div>
                <h2 class="text-base font-extrabold text-white">Preferensi Tampilan & Notifikasi</h2>
                <p class="text-xs text-slate-400 mt-0.5">Sesuaikan format regional, mata uang utama valuasi, dan jenis peringatan operasional yang ingin Anda terima.</p>
            </div>

            <form action="{{ route('settings.preferences.update') }}" method="POST" class="space-y-6">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="pref_currency" class="block text-xs font-bold text-slate-300 mb-1.5">Mata Uang Tampilan Utama</label>
                        <select id="pref_currency" name="currency" class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 outline-none">
                            @foreach($allowedCurrencies as $curr)
                                <option value="{{ $curr }}" class="bg-[#0d172c]" {{ ($preferences['currency'] ?? 'USD') === $curr ? 'selected' : '' }}>
                                    {{ $curr }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="pref_timezone" class="block text-xs font-bold text-slate-300 mb-1.5">Zona Waktu Pelaporan</label>
                        <select id="pref_timezone" name="timezone" class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 outline-none">
                            @foreach($allowedTimezones as $tz)
                                <option value="{{ $tz }}" class="bg-[#0d172c]" {{ ($preferences['timezone'] ?? 'Asia/Jakarta') === $tz ? 'selected' : '' }}>
                                    {{ $tz }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="pref_date_format" class="block text-xs font-bold text-slate-300 mb-1.5">Format Tanggal & Jam</label>
                        <select id="pref_date_format" name="date_format" class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-cyan-500 outline-none">
                            @foreach($allowedDateFormats as $fmt)
                                <option value="{{ $fmt }}" class="bg-[#0d172c]" {{ ($preferences['date_format'] ?? 'd M Y, H:i') === $fmt ? 'selected' : '' }}>
                                    {{ now()->format($fmt) }} ({{ $fmt }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-cyan-700/60 transition">
                        <input type="checkbox" name="notify_delay" value="1" {{ !empty($preferences['notify_delay']) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Peringatan Keterlambatan (ETA Drift)</span>
                            <span class="text-slate-400">Terima notifikasi saat estimasi kedatangan kapal bergeser melewati batas normal.</span>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-cyan-700/60 transition">
                        <input type="checkbox" name="notify_exception" value="1" {{ !empty($preferences['notify_exception']) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Insiden & Gangguan Pelayaran</span>
                            <span class="text-slate-400">Terima peringatan terkait cuaca ekstrem, customs hold, atau antrean pelabuhan.</span>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-cyan-700/60 transition">
                        <input type="checkbox" name="notify_arrival" value="1" {{ !empty($preferences['notify_arrival']) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Kedatangan Kapal & Bongkar Muat</span>
                            <span class="text-slate-400">Notifikasi saat kapal berlabuh di pelabuhan tujuan dan status berubah menjadi DELIVERED.</span>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-cyan-700/60 transition">
                        <input type="checkbox" name="map_auto_refresh" value="1" {{ !empty($preferences['map_auto_refresh']) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-cyan-500 focus:ring-cyan-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Sinkronisasi Radar Peta AIS Otomatis</span>
                            <span class="text-slate-400">Aktifkan pembaruan otomatis posisi kapal pada halaman Peta Tracking Kargo.</span>
                        </div>
                    </label>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow-md shadow-cyan-600/30 transition">
                        Simpan Preferensi
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- TAB 4: SYSTEM SETTINGS (ADMIN ONLY) -->
    @if($activeTab === 'system' && $user->isAdmin())
        <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-6" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-extrabold text-white">Konfigurasi Sistem Global (Administrator)</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Mengatur ambang batas klasifikasi keterlambatan ETA (LOW / MEDIUM / HIGH) serta integrasi layanan eksternal.</p>
                </div>
                <span class="px-3 py-1 rounded-xl bg-purple-950/80 text-purple-300 border border-purple-700/80 text-[11px] font-bold self-start">
                    Khusus Admin
                </span>
            </div>

            <form action="{{ route('settings.system.update') }}" method="POST" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label for="delay_threshold_low" class="block text-xs font-bold text-slate-300 mb-1.5">Batas Delay LOW (Jam)</label>
                        <input type="number" step="0.5" min="0.5" max="168" id="delay_threshold_low" name="delay_threshold_low"
                               value="{{ old('delay_threshold_low', $systemSettings['delay_threshold_low'] ?? '6.0') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 outline-none">
                        <span class="text-[10px] text-slate-400 mt-1 block">Maksimal jam keterlambatan kategori LOW.</span>
                    </div>

                    <div>
                        <label for="delay_threshold_medium" class="block text-xs font-bold text-slate-300 mb-1.5">Batas Delay MEDIUM (Jam)</label>
                        <input type="number" step="0.5" min="1" max="720" id="delay_threshold_medium" name="delay_threshold_medium"
                               value="{{ old('delay_threshold_medium', $systemSettings['delay_threshold_medium'] ?? '24.0') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 outline-none">
                        <span class="text-[10px] text-slate-400 mt-1 block">Nilai di atas batas ini otomatis menjadi HIGH.</span>
                    </div>

                    <div>
                        <label for="ais_stale_after_minutes" class="block text-xs font-bold text-slate-300 mb-1.5">Batas Kedaluwarsa AIS (Menit)</label>
                        <input type="number" min="5" max="1440" id="ais_stale_after_minutes" name="ais_stale_after_minutes"
                               value="{{ old('ais_stale_after_minutes', $systemSettings['ais_stale_after_minutes'] ?? '60') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 outline-none">
                        <span class="text-[10px] text-slate-400 mt-1 block">Usia maksimum telemetri sebelum berstatus stale.</span>
                    </div>

                    <div>
                        <label for="support_contact_email" class="block text-xs font-bold text-slate-300 mb-1.5">Email Dukungan Operasional</label>
                        <input type="email" id="support_contact_email" name="support_contact_email"
                               value="{{ old('support_contact_email', $systemSettings['support_contact_email'] ?? 'support@cargotrace.com') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 outline-none">
                        <span class="text-[10px] text-slate-400 mt-1 block">Kontak eskalasi kendala pengiriman.</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-purple-600/60 transition">
                        <input type="checkbox" name="enable_weather_enrichment" value="1" {{ ($systemSettings['enable_weather_enrichment'] ?? '1') === '1' ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-purple-500 focus:ring-purple-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Aktifkan Pengayaan Cuaca Maritim (Open-Meteo)</span>
                            <span class="text-slate-400">Mengambil suhu laut, kondisi cuaca WMO, dan status gelombang pada pelabuhan & event tracking.</span>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#0d172c] border border-slate-800 cursor-pointer hover:border-purple-600/60 transition">
                        <input type="checkbox" name="enable_geocoding_lookup" value="1" {{ ($systemSettings['enable_geocoding_lookup'] ?? '1') === '1' ? 'checked' : '' }} class="mt-0.5 rounded border-slate-600 bg-slate-900 text-purple-500 focus:ring-purple-500">
                        <div class="text-xs">
                            <span class="font-bold text-white block">Aktifkan Pencarian Koordinat Nominatim</span>
                            <span class="text-slate-400">Resolusi otomatis koordinat lintang/bujur pelabuhan menggunakan OpenStreetMap Nominatim.</span>
                        </div>
                    </label>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold shadow-md shadow-purple-600/30 transition">
                        Simpan Konfigurasi Sistem
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- TAB 5: USER MANAGEMENT (ADMIN ONLY) -->
    @if($activeTab === 'users' && $user->isAdmin())
        <div class="space-y-6">
            <!-- Create New User -->
            <div class="bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg space-y-4" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <div>
                    <h2 class="text-base font-extrabold text-white">Tambah Akun Pengguna Baru</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Buat akun baru untuk Operator Logistik, Customer perusahaan, atau Administrator tambahan.</p>
                </div>

                <form action="{{ route('settings.users.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                    @csrf
                    <div class="lg:col-span-1">
                        <label class="block text-[11px] font-bold text-slate-300 mb-1">Nama</label>
                        <input type="text" name="name" required placeholder="Nama lengkap / PT"
                               class="w-full px-3 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="block text-[11px] font-bold text-slate-300 mb-1">Email</label>
                        <input type="email" name="email" required placeholder="user@perusahaan.com"
                               class="w-full px-3 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="block text-[11px] font-bold text-slate-300 mb-1">Telepon</label>
                        <input type="text" name="phone" placeholder="+628..."
                               class="w-full px-3 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="block text-[11px] font-bold text-slate-300 mb-1">Peran</label>
                        <select name="role" class="w-full px-3 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white outline-none focus:ring-2 focus:ring-purple-500">
                            <option value="CUSTOMER" class="bg-[#0d172c]">CUSTOMER</option>
                            <option value="OPERATOR" class="bg-[#0d172c]">OPERATOR</option>
                            <option value="ADMIN" class="bg-[#0d172c]">ADMIN</option>
                        </select>
                    </div>
                    <div class="lg:col-span-1">
                        <label class="block text-[11px] font-bold text-slate-300 mb-1">Password Awal</label>
                        <input type="password" name="password" required minlength="8" placeholder="Min. 8 karakter"
                               class="w-full px-3 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <button type="submit" class="w-full py-2 px-4 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold shadow-md shadow-purple-600/30 transition">
                            + Tambah User
                        </button>
                    </div>
                </form>
            </div>

            <!-- Users Table -->
            <div class="bg-[#15223c] rounded-3xl border border-slate-700/70 shadow-lg overflow-hidden" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#111c33] border-b border-slate-700/80 text-[10px] uppercase font-bold tracking-wider text-slate-400">
                            <tr>
                                <th class="py-3.5 px-4">Pengguna</th>
                                <th class="py-3.5 px-4">Kontak</th>
                                <th class="py-3.5 px-4">Peran & Reset Password</th>
                                <th class="py-3.5 px-4">Kargo</th>
                                <th class="py-3.5 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            @foreach($users as $managedUser)
                                @php $formId = 'update-user-' . $managedUser->id; @endphp
                                <tr class="hover:bg-[#1a2b47]/50 transition">
                                    <td class="py-3.5 px-4">
                                        <form id="{{ $formId }}" action="{{ route('settings.users.update', $managedUser->id) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                        </form>
                                        <input form="{{ $formId }}" type="text" name="name" value="{{ $managedUser->name }}" required
                                               class="w-full max-w-xs px-2.5 py-1.5 rounded-lg bg-[#0d172c] border border-slate-700/70 text-xs font-bold text-white mb-1">
                                        <div class="text-[11px] text-slate-400 font-mono">{{ $managedUser->email }}</div>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <input form="{{ $formId }}" type="text" name="phone" value="{{ $managedUser->phone }}" placeholder="-"
                                               class="w-36 px-2.5 py-1.5 rounded-lg bg-[#0d172c] border border-slate-700/70 text-xs text-slate-200">
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <select form="{{ $formId }}" name="role" class="px-2.5 py-1.5 rounded-lg bg-[#0d172c] border border-slate-700/70 text-xs font-bold text-white">
                                                <option value="ADMIN" class="bg-[#0d172c]" {{ $managedUser->role === 'ADMIN' ? 'selected' : '' }}>ADMIN</option>
                                                <option value="OPERATOR" class="bg-[#0d172c]" {{ $managedUser->role === 'OPERATOR' ? 'selected' : '' }}>OPERATOR</option>
                                                <option value="CUSTOMER" class="bg-[#0d172c]" {{ $managedUser->role === 'CUSTOMER' ? 'selected' : '' }}>CUSTOMER</option>
                                            </select>
                                            <input form="{{ $formId }}" type="password" name="new_password" minlength="8" placeholder="Reset password (opsional)"
                                                   class="w-44 px-2.5 py-1.5 rounded-lg bg-[#0d172c] border border-slate-700/70 text-xs text-white placeholder-slate-500">
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 font-mono text-slate-300">
                                        {{ $managedUser->shipments_count }} kargo
                                    </td>
                                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-2">
                                            <button form="{{ $formId }}" type="submit" class="px-3 py-1.5 rounded-xl bg-cyan-950/80 hover:bg-cyan-800 border border-cyan-700/80 text-cyan-200 text-[11px] font-bold transition">
                                                Simpan
                                            </button>
                                            @if($managedUser->id !== $user->id)
                                                <form action="{{ route('settings.users.destroy', $managedUser->id) }}" method="POST" onsubmit="return confirm('Hapus akun pengguna {{ $managedUser->name }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-950/70 hover:bg-rose-900 border border-rose-800/80 text-rose-300 text-[11px] font-bold transition">
                                                        Hapus
                                                    </button>
                                                </form>
                                            @else
                                                <span class="px-2.5 py-1 rounded-xl bg-slate-800 text-slate-400 text-[10px] font-bold">Akun Aktif</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    function toggleSecretField(inputId, btn) {
        const input = document.getElementById(inputId);
        if (!input) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        btn.textContent = isPassword ? 'Tutup' : 'Lihat';
    }

    function copyGeneratedToken() {
        const el = document.getElementById('generated-token-text');
        if (!el || !navigator.clipboard) return;
        navigator.clipboard.writeText(el.textContent.trim());
    }
</script>
@endsection
