@extends('layouts.app')

@section('content')
<!-- Verification & Welcome Alert Pill -->
<div class="px-4 py-2.5 rounded-xl bg-emerald-950/70 border border-emerald-800/80 text-emerald-300 text-xs font-bold flex items-center justify-between shadow-xs">
    <div class="flex items-center gap-2">
        <span class="text-emerald-400 font-black text-sm">✓</span>
        <span>Verifikasi berhasil. Selamat datang {{ Auth::user()?->name ?? 'Pengguna' }}, {{ (Auth::user()?->role === 'OPERATOR') ? 'Logistics Dispatcher (OPERATOR!)' : ((Auth::user()?->role === 'ADMIN') ? 'System Administrator (ADMIN!)' : ((Auth::user()?->role === 'CUSTOMER') ? 'Cargo Shipper (CUSTOMER!)' : 'Maritime Dispatcher')) }}</span>
    </div>
    <button type="button" onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-emerald-200 font-bold px-2 text-base">&times;</button>
</div>

<!-- Hero Ocean Container Ship Banner -->
<div class="relative rounded-3xl overflow-hidden border border-slate-800/80 shadow-2xl bg-[#111c33] md:min-h-[240px] flex flex-col justify-between md:p-8 group" style="background-color: #111c33 !important; border: 1px solid #273854 !important;">
    <!-- Real Container Vessel Sailing Ocean (Consistent framing on mobile and desktop) -->
    <div class="relative w-full aspect-[16/9] max-h-[210px] md:max-h-none md:aspect-auto md:absolute md:right-0 md:top-0 md:bottom-0 md:w-3/4 lg:w-2/3 z-0 pointer-events-none overflow-hidden flex items-center justify-center md:justify-end">
        <img src="/images/cargo-ship-hero.jpg?v={{ file_exists(public_path('images/cargo-ship-hero.jpg')) ? filemtime(public_path('images/cargo-ship-hero.jpg')) : 1 }}"
             alt="Ocean Container Ship"
             class="w-full h-full object-cover object-center md:object-contain md:object-right transition-transform duration-1000 group-hover:scale-105"
             style="filter: brightness(0.95);">
        <!-- Seamless Mobile Bottom Fade -->
        <div class="md:hidden absolute inset-x-0 bottom-0 h-20 pointer-events-none" style="background: linear-gradient(180deg, transparent 0%, rgba(17, 28, 51, 0.72) 55%, #111c33 100%);"></div>
    </div>

    <!-- Oceanic Gradient Dark Overlays for High Contrast Text Readability (Desktop) -->
    <div class="hidden md:block absolute inset-0 z-1" style="background: linear-gradient(90deg, #0b1326 0%, rgba(7, 14, 27, 0.94) 38%, rgba(7, 14, 27, 0.5) 65%, transparent 100%);"></div>
    <div class="hidden md:block absolute inset-0 z-1" style="background: linear-gradient(0deg, rgba(7, 14, 27, 0.8) 0%, transparent 60%);"></div>

    <!-- AIS Satellite & Vector Radar Overlays -->
    <div class="absolute right-10 top-6 bottom-6 w-96 hidden lg:block z-1 pointer-events-none opacity-40">
        <svg class="w-full h-full text-cyan-400/40" viewBox="0 0 300 200" fill="none">
            <circle cx="200" cy="100" r="80" stroke="currentColor" stroke-dasharray="4 4" stroke-width="1"/>
            <circle cx="200" cy="100" r="50" stroke="currentColor" stroke-width="1"/>
            <circle cx="200" cy="100" r="20" stroke="currentColor" stroke-dasharray="2 2" stroke-width="1.5"/>
            <path d="M 50 160 L 150 110 L 220 80 L 290 60" stroke="#06b6d4" stroke-width="1.5" stroke-dasharray="6 4"/>
            <circle cx="150" cy="110" r="4" fill="#06b6d4" class="animate-ping"/>
            <circle cx="220" cy="80" r="3" fill="#38bdf8"/>
        </svg>
    </div>

    <div class="relative z-10 p-5 pt-2 md:p-0 flex flex-col justify-between flex-1">
        <!-- Content Overlaid On Left (Desktop) / Below Ship Showcase (Mobile) -->
        <div class="max-w-2xl">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 text-[11px] sm:text-xs text-cyan-400 font-semibold mb-2">
                <span class="font-bold text-white tracking-wide">CargoTrace Global</span>
                <span>/</span>
                <span>Jaringan 50 Pelabuhan Dunia</span>
                <span>/</span>
                <span class="text-cyan-300 font-mono font-bold">{{ Auth::user()?->role ?? 'OPERATOR' }}</span>
            </div>

            <h1 class="text-xl sm:text-2xl lg:text-3xl font-black text-white tracking-tight flex items-center gap-2.5">
                @if(Auth::check() && Auth::user()->isCustomer())
                    🚢 Portal Pelacakan Kargo & Kontainer Saya
                @elseif(Auth::check() && Auth::user()->isOperator())
                    🚢 Pusat Kontrol Operasional & Disposisi Armada Maritim
                @else
                    🚢 Global Ocean Freight & Enterprise Fleet Oversight
                @endif
            </h1>

            <p class="text-xs sm:text-sm text-slate-300 mt-2 leading-relaxed">
                @if(Auth::check() && Auth::user()->isCustomer())
                    Selamat datang, <b>{{ Auth::user()->name }}</b>. Memantau status pengiriman kargo pribadi Anda secara real-time dengan proteksi data terenkripsi.
                @else
                    Pemantauan pelayaran kapal kargo, radar satelit AIS, jaringan 50 pelabuhan container dunia, dan mitigasi keterlambatan rute laut.
                @endif
            </p>
        </div>

        <!-- Hero Action Buttons -->
        <div class="flex flex-wrap items-center gap-3 mt-5 sm:mt-6">
            <a href="#maritime-glossary"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900/70 hover:bg-slate-800/90 text-white font-bold text-xs backdrop-blur-md border border-white/20 transition shadow-lg">
                <span>📖</span>
                <span>Panduan Istilah</span>
            </a>
            <a href="{{ route('tracking.map') }}"
               class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-bold text-xs shadow-lg shadow-cyan-500/30 transition group border border-cyan-400/40">
                <svg class="w-4 h-4 text-white group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                </svg>
                <span>Buka Peta Pelayaran (AIS Map)</span>
            </a>
        </div>
    </div>
</div>

<!-- Role Data Isolation & Privacy Information Banner -->
<div class="p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-[#111e3b] via-[#0d182e] to-[#0a1224] border border-cyan-900/40 text-white shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4" style="background: linear-gradient(135deg, #111e3b 0%, #0d182e 50%, #0a1224 100%) !important; border: 1px solid rgba(6, 182, 212, 0.25) !important;">
    <div class="flex items-center gap-3.5">
        <div class="w-10 h-10 rounded-xl bg-blue-500/20 text-cyan-400 border border-blue-400/30 flex items-center justify-center font-bold text-lg shrink-0">
            @if(Auth::check() && Auth::user()->isCustomer()) 👤 @elseif(Auth::check() && Auth::user()->isOperator()) 🚢 @else 🛡️ @endif
        </div>
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-cyan-300">
                    MODE AKSES PENGGUNA: {{ Auth::user()?->role ?? 'TAMU' }}
                </h3>
                <span class="text-[9px] px-2 py-0.5 rounded-full bg-cyan-950 text-cyan-400 border border-cyan-800 font-bold">
                    Isolasi Akses Aktif
                </span>
            </div>
            <p class="text-xs text-slate-300 mt-1">
                @if(Auth::check() && Auth::user()->isCustomer())
                    Menampilkan <b>{{ $metrics['summary']['total_shipments'] }} kontainer</b> yang terdaftar atas nama perusahaan Anda. Data perusahaan kargo lain tidak dapat Anda akses demi menjaga privasi & rahasia dagang.
                @elseif(Auth::check() && Auth::user()->isOperator())
                    Menampilkan seluruh <b>{{ $metrics['summary']['total_shipments'] }} pengiriman operasional</b> lintas 50 pelabuhan global. Anda berwenang memantau AIS dan memperbarui status kargo.
                @else
                    Menampilkan ringkasan eksekutif seluruh <b>{{ $metrics['summary']['total_shipments'] }} pengiriman global</b> dengan total valuasi $ {{ number_format($metrics['summary']['total_cargo_valuation_usd'], 2) }} USD dan jejak audit kepatuhan.
                @endif
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <a href="{{ route('notifications.index') }}" class="px-3.5 py-2 rounded-xl bg-slate-800/90 hover:bg-slate-700 text-xs font-bold transition flex items-center gap-1.5 border border-slate-700 text-slate-200">
            <span class="text-amber-400">⚠️</span>
            <span>Lihat Notifikasi</span>
        </a>
    </div>
</div>

<!-- Multi-Currency Valuation Banner with 3D Cargo Ship & World Map -->
<div class="relative overflow-hidden p-5 sm:p-6 rounded-2xl bg-[#15223c] border border-slate-700/80 shadow-xl flex flex-col lg:flex-row lg:items-center justify-between gap-5" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
    <!-- Subtle World Map Silhouette SVG in Background -->
    <div class="absolute -right-10 -bottom-10 w-96 h-48 opacity-5 pointer-events-none">
        <svg viewBox="0 0 1000 500" class="w-full h-full fill-white">
            <path d="M150,150 Q200,100 250,150 T350,150 Q400,200 450,250 T550,200 Q600,150 700,180 T800,220 Q850,250 900,200"/>
        </svg>
    </div>

    <div class="flex items-center gap-3.5 sm:gap-4 relative z-10">
        <!-- Container Ship Image Graphic for Valuation Card -->
        <div class="relative w-20 h-16 sm:w-24 sm:h-16 rounded-2xl overflow-hidden border border-cyan-500/50 shadow-lg shadow-cyan-500/25 shrink-0 group" style="background-color: #0b1326;">
            <img src="/images/cargo-ship-hero.jpg?v={{ file_exists(public_path('images/cargo-ship-hero.jpg')) ? filemtime(public_path('images/cargo-ship-hero.jpg')) : 1 }}" 
                 alt="Container Vessel Valuation" 
                 class="w-full h-full object-cover object-center group-hover:scale-110 transition-transform duration-500">
            <div class="absolute inset-0 bg-gradient-to-t from-[#15223c]/80 via-transparent to-transparent"></div>
            <span class="absolute bottom-1 right-1 text-[8px] font-black font-mono text-cyan-300 bg-[#0b1326]/90 border border-cyan-500/40 px-1 py-0.2 rounded flex items-center gap-0.5">
                <span>🚢</span> AIS
            </span>
        </div>
        <div>
            <h3 class="text-xs font-black uppercase tracking-wider text-white">Total Valuasi Kargo Maritim yang Sedang Berlayar</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Nilai pabean barang dikondisikan dengan kurs referensi antar-negara (Frankfurter API)</p>
        </div>
    </div>

    <!-- Currency Pills -->
    <div class="flex flex-wrap items-center gap-3 relative z-10">
        <div class="px-3.5 py-2 rounded-xl bg-slate-800/90 border border-slate-700 text-xs shadow-xs" style="background-color: #1e293b !important; border: 1px solid #334155 !important;">
            <span class="text-slate-400 font-semibold mr-1.5">USD:</span>
            <span class="font-mono font-black text-white text-sm">{{ $metrics['summary']['formatted_valuation_usd'] ?? '$ 0.00' }}</span>
        </div>
        <div class="px-3.5 py-2 rounded-xl bg-cyan-950/70 border border-cyan-800/80 text-xs shadow-xs" style="background-color: #082f49 !important; border: 1px solid #0369a1 !important;">
            <span class="text-cyan-400 font-semibold mr-1.5">Ekuivalen IDR:</span>
            <span class="font-mono font-black text-cyan-300 text-sm">{{ $metrics['summary']['formatted_valuation_idr'] ?? 'Rp 0' }}</span>
        </div>
        <div class="px-3.5 py-2 rounded-xl bg-blue-950/70 border border-blue-800/80 text-xs shadow-xs" style="background-color: #172554 !important; border: 1px solid #1d4ed8 !important;">
            <span class="text-blue-400 font-semibold mr-1.5">Ekuivalen EUR:</span>
            <span class="font-mono font-black text-blue-300 text-sm">{{ $metrics['summary']['formatted_valuation_eur'] ?? '€ 0.00' }}</span>
        </div>
    </div>
</div>

<!-- 5 Maritime KPI Metric Cards (Clean Enterprise Layout) -->
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4">
    <!-- Card 1: Total Kontainer -->
    <div class="bg-[#15223c] p-3.5 sm:p-5 rounded-2xl border border-slate-700/80 shadow-lg hover:border-cyan-500/40 transition group relative overflow-hidden flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="flex items-center justify-between text-slate-400 mb-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Kontainer <span class="text-[10px] text-slate-500 font-normal font-mono">(Total Shipments)</span></span>
            <div class="w-8 h-8 rounded-lg bg-blue-500/10 text-blue-400 border border-blue-500/20 flex items-center justify-center font-bold text-sm group-hover:scale-110 transition">
                📦
            </div>
        </div>
        <div>
            <div class="text-3xl font-black text-white">{{ number_format($metrics['summary']['total_shipments']) }}</div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-700/60 flex items-center justify-between text-[11px]">
            <span class="text-slate-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-cyan-400 shadow-sm shadow-cyan-400/50"></span>
                <span>Manifest Terdaftar</span>
            </span>
            <span class="font-bold text-cyan-400 font-mono">100% Valid</span>
        </div>
    </div>

    <!-- Card 2: Dalam Pelayaran -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-lg hover:border-amber-500/40 transition group relative overflow-hidden flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="flex items-center justify-between text-slate-400 mb-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Dalam Pelayaran</span>
            <div class="w-8 h-8 rounded-lg bg-amber-500/10 text-amber-400 border border-amber-500/20 flex items-center justify-center font-bold text-sm group-hover:scale-110 transition">
                🚢
            </div>
        </div>
        <div>
            <div class="text-3xl font-black text-amber-400">{{ number_format($metrics['summary']['in_transit']) }}</div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-700/60 flex items-center justify-between text-[11px]">
            <span class="text-slate-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-ping"></span>
                <span>Jalur Pelayaran</span>
            </span>
            <span class="font-bold text-amber-400 font-mono">AIS Aktif</span>
        </div>
    </div>

    <!-- Card 3: Delivered -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-lg hover:border-emerald-500/40 transition group relative overflow-hidden flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="flex items-center justify-between text-slate-400 mb-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Delivered</span>
            <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center font-bold text-sm group-hover:scale-110 transition">
                ⚓
            </div>
        </div>
        <div>
            <div class="text-3xl font-black text-emerald-400">{{ number_format($metrics['summary']['delivered']) }}</div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-700/60 flex items-center justify-between text-[11px]">
            <span class="text-slate-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-400 shadow-sm shadow-emerald-400/50"></span>
                <span>Pelabuhan Tujuan</span>
            </span>
            <span class="font-bold text-emerald-400 font-mono">Tuntas Sandar</span>
        </div>
    </div>

    <!-- Card 4: Delayed (Terlambat) -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-lg hover:border-rose-500/40 transition group relative overflow-hidden flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="flex items-center justify-between text-slate-400 mb-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Delayed (Terlambat)</span>
            <div class="w-8 h-8 rounded-lg bg-rose-500/10 text-rose-400 border border-rose-500/20 flex items-center justify-center font-bold text-sm group-hover:scale-110 transition">
                ⏱️
            </div>
        </div>
        <div>
            <div class="text-3xl font-black text-rose-500">{{ number_format($metrics['summary']['delayed']) }}</div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-700/60 flex items-center justify-between text-[11px]">
            <span class="text-slate-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-rose-400 shadow-sm shadow-rose-400/50"></span>
                <span>Rasio Keterlambatan</span>
            </span>
            <span class="font-bold text-rose-400 font-mono">{{ $metrics['summary']['delay_rate_percentage'] ?? 0 }}% Kargo</span>
        </div>
    </div>

    <!-- Card 5: Open Exceptions -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-lg hover:border-purple-500/40 transition group relative overflow-hidden flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="flex items-center justify-between text-slate-400 mb-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Open Exceptions</span>
            <div class="w-8 h-8 rounded-lg bg-purple-500/10 text-purple-400 border border-purple-500/20 flex items-center justify-center font-bold text-sm group-hover:scale-110 transition">
                ⚠️
            </div>
        </div>
        <div>
            <div class="text-3xl font-black text-purple-400">{{ number_format($metrics['summary']['open_exceptions']) }}</div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-700/60 flex items-center justify-between text-[11px]">
            <span class="text-slate-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-purple-400 shadow-sm shadow-purple-400/50"></span>
                <span>Kendala Lapangan</span>
            </span>
            <span class="font-bold text-purple-400 font-mono">Perlu Atensi</span>
        </div>
    </div>
</div>

<!-- Maritime Fleet AIS & Port Calls Telemetry -->
<div id="vessels-section" class="bg-gradient-to-r from-slate-900 to-slate-800 rounded-3xl p-6 text-white shadow-lg border border-slate-700/60">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full {{ !empty($metrics['summary']['has_live_ais_feed']) ? 'bg-emerald-400 animate-ping' : 'bg-cyan-400 animate-ping' }}"></span>
                <h2 class="text-lg font-black tracking-tight text-white">
                    @if($user && $user->isCustomer())
                        Armada Kapal Pengangkut Kargo Anda (AIS Telemetry)
                    @else
                        Fleet Telemetry (Open Waters AIS &amp; Fallback Simulation)
                    @endif
                </h2>
            </div>
            <p class="text-xs text-slate-400 mt-0.5">
                @if($user && $user->isCustomer())
                    Memantau posisi koordinat AIS kapal kontainer yang membawa muatan kargo milik <span class="text-cyan-300 font-semibold">{{ $user->name }}</span> beserta label sumber &amp; kebaruan data.
                @else
                    Integrasi Open Waters AIS (<code class="text-cyan-300">ais.openwaters.io</code>), AIS Trail Port Calls, dan endpoint ingest (<code class="text-cyan-300">/api/integrations/vessel-positions</code>).
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(!empty($metrics['summary']['has_live_ais_feed']))
                <span class="px-2.5 py-1 rounded-full bg-emerald-950/80 border border-emerald-700 text-[11px] font-mono font-bold text-emerald-300 flex items-center gap-1.5">
                    <span>🛰️</span> Live AIS Aktif • Sinkron {{ \Carbon\Carbon::parse($metrics['summary']['latest_ais_sync'])->diffForHumans() }}
                </span>
            @elseif(!empty($metrics['summary']['latest_ais_sync']))
                <span class="px-2.5 py-1 rounded-full bg-slate-800 border border-slate-700 text-[11px] font-mono font-bold text-cyan-400 flex items-center gap-1.5">
                    <span>📡</span> AIS Feed: {{ \Carbon\Carbon::parse($metrics['summary']['latest_ais_sync'])->diffForHumans() }} (Delayed/Simulated)
                </span>
            @else
                <span class="px-2.5 py-1 rounded-full bg-slate-800 border border-slate-700 text-[11px] font-mono font-bold text-slate-400 flex items-center gap-1.5">
                    <span>📡</span> AIS Feed: Siap Terima Data
                </span>
            @endif
        </div>
    </div>

    <!-- Active Vessel Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($metrics['active_vessels'] as $vessel)
            @php
                $vDataType = $vessel->computed_data_type ?? 'SIMULATED';
                $vLabel = $vessel->computed_validity_label ?? 'Simulated Data';
                $vBadgeClass = $vDataType === 'LIVE_AIS'
                    ? 'bg-emerald-950/90 text-emerald-300 border-emerald-700'
                    : ($vDataType === 'DELAYED_AIS'
                        ? 'bg-amber-950/90 text-amber-300 border-amber-700'
                        : 'bg-indigo-950/90 text-indigo-300 border-indigo-700');
            @endphp
            <div class="p-4 rounded-2xl bg-slate-800/80 border border-slate-700/80 hover:border-cyan-500/50 transition">
                <div class="flex items-center justify-between mb-3 gap-2">
                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-cyan-500/10 text-cyan-400 flex items-center justify-center font-bold text-base shrink-0">
                            🚢
                        </div>
                        <div class="min-w-0">
                            <h4 class="font-extrabold text-sm text-white tracking-tight truncate">{{ $vessel->name }}</h4>
                            <p class="text-[10px] text-slate-400 font-mono truncate">IMO: {{ $vessel->imo_number }} • MMSI: {{ $vessel->mmsi ?? '-' }}</p>
                        </div>
                    </div>
                    <div class="flex flex-col items-end gap-1 shrink-0">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-mono {{ $vessel->status === 'UNDERWAY' ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40' : 'bg-slate-700 text-slate-300' }}">
                            {{ $vessel->status }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[9px] font-extrabold border {{ $vBadgeClass }}">
                            {{ $vLabel }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs mb-3 bg-slate-900/60 p-2.5 rounded-xl border border-slate-700/50">
                    <div>
                        <span class="text-slate-400 text-[10px] block">Kecepatan:</span>
                        <span class="font-bold text-white font-mono">{{ $vessel->last_speed_knots ?? 0 }} kn</span>
                    </div>
                    <div>
                        <span class="text-slate-400 text-[10px] block">Haluan / Course:</span>
                        <span class="font-bold text-white font-mono">{{ $vessel->last_heading_degrees ?? 0 }}°{{ $vessel->last_course_degrees !== null ? ' / ' . $vessel->last_course_degrees . '°' : '' }}</span>
                    </div>
                    <div class="col-span-2 pt-1 border-t border-slate-800 flex items-center justify-between gap-2">
                        <div>
                            <span class="text-slate-400 text-[10px] block">Koordinat AIS Terkini:</span>
                            <span class="font-mono text-cyan-300 text-[11px]">
                                {{ number_format($vessel->last_latitude ?? 0, 4) }}°, {{ number_format($vessel->last_longitude ?? 0, 4) }}°
                            </span>
                        </div>
                        <div class="text-right">
                            <span class="text-slate-400 text-[10px] block">Sumber:</span>
                            <span class="font-mono text-[10px] text-slate-300">{{ $vessel->last_data_source ?? 'AIS_SIMULATOR' }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[11px] text-slate-400 pt-2 border-t border-slate-700/60">
                    <span class="flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full {{ $vDataType === 'LIVE_AIS' ? 'bg-emerald-400' : ($vDataType === 'DELAYED_AIS' ? 'bg-amber-400' : 'bg-indigo-400') }}"></span>
                        {{ ($vessel->last_ais_timestamp ?? $vessel->last_position_at) ? ($vessel->last_ais_timestamp ?? $vessel->last_position_at)->copy()->utc()->format('d M H:i') . ' UTC' : 'Belum ada timestamp' }}
                    </span>
                    <a href="{{ route('tracking.map') }}?vessel_id={{ $vessel->id }}" class="text-cyan-400 hover:text-cyan-300 font-bold transition">
                        Buka di Peta &rarr;
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full text-center py-6 text-slate-400 text-xs">
                Tidak ada data armada kapal maritim yang aktif.
            </div>
        @endforelse
    </div>
</div>

<!-- Historical Port Calls (Arrivals & Departures) & Provider Status Panel -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Recent Arrivals -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-xl space-y-3">
        <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
            <div>
                <h3 class="text-sm font-extrabold text-white">Kedatangan Kapal (Port Calls)</h3>
                <p class="text-[11px] text-slate-400">Tanjung Priok, Rotterdam &amp; pelabuhan lain</p>
            </div>
            <span class="px-2 py-0.5 rounded-full bg-purple-950 text-purple-300 border border-purple-700 text-[9px] font-bold">HISTORICAL</span>
        </div>
        <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
            @forelse(($metrics['recent_arrivals'] ?? collect()) as $call)
                <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-800 text-xs flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold text-white truncate">{{ $call->vessel_name ?? $call->vessel?->name ?? 'Vessel' }}</div>
                        <div class="text-[10px] text-slate-400 truncate">{{ $call->port_name }} ({{ $call->port_locode ?? '-' }})</div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="font-mono text-[10px] text-emerald-400 font-bold">{{ $call->arrival_time ? $call->arrival_time->copy()->utc()->format('d M H:i') . ' UTC' : '-' }}</div>
                        <div class="text-[9px] text-purple-300">{{ $call->status }}</div>
                    </div>
                </div>
            @empty
                <p class="text-xs text-slate-500 text-center py-6">Belum ada data kedatangan port calls tersimpan.</p>
            @endforelse
        </div>
    </div>

    <!-- Recent Departures -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-xl space-y-3">
        <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
            <div>
                <h3 class="text-sm font-extrabold text-white">Keberangkatan Kapal (Port Calls)</h3>
                <p class="text-[11px] text-slate-400">Riwayat departure &amp; pelabuhan berikutnya</p>
            </div>
            <span class="px-2 py-0.5 rounded-full bg-purple-950 text-purple-300 border border-purple-700 text-[9px] font-bold">AIS TRAIL</span>
        </div>
        <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
            @forelse(($metrics['recent_departures'] ?? collect()) as $call)
                <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-800 text-xs flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold text-white truncate">{{ $call->vessel_name ?? $call->vessel?->name ?? 'Vessel' }}</div>
                        <div class="text-[10px] text-slate-400 truncate">{{ $call->port_name }} &rarr; {{ $call->next_port_name ?? '-' }}</div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="font-mono text-[10px] text-cyan-400 font-bold">{{ $call->departure_time ? $call->departure_time->copy()->utc()->format('d M H:i') . ' UTC' : '-' }}</div>
                        <div class="text-[9px] text-purple-300">{{ $call->status }}</div>
                    </div>
                </div>
            @empty
                <p class="text-xs text-slate-500 text-center py-6">Belum ada data keberangkatan port calls tersimpan.</p>
            @endforelse
        </div>
    </div>

    <!-- Data Sources & Free Tier Limitations -->
    <div class="bg-[#15223c] p-5 rounded-2xl border border-slate-700/80 shadow-xl space-y-3">
        <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
            <div>
                <h3 class="text-sm font-extrabold text-white">Status Sumber Data &amp; Kuota Free Tier</h3>
                <p class="text-[11px] text-slate-400">Transparansi paket gratis &amp; keterbatasan API</p>
            </div>
            <span class="px-2 py-0.5 rounded-full bg-cyan-950 text-cyan-300 border border-cyan-800 text-[9px] font-bold">FREE TIER</span>
        </div>
        <div class="space-y-2 text-xs">
            @forelse(($metrics['data_sources'] ?? collect()) as $ds)
                <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-800 space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-white">{{ $ds->name }}</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-bold {{ $ds->status === 'CONNECTED' ? 'bg-emerald-950 text-emerald-300 border border-emerald-700' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">{{ $ds->status }}</span>
                    </div>
                    <div class="text-[10px] text-slate-400">{{ $ds->rate_limit_description }}</div>
                    @if($ds->monthly_credit_limit)
                        <div class="text-[10px] text-amber-300 font-mono">
                            Kredit terpakai: {{ $ds->credits_used_this_month }} / {{ $ds->monthly_credit_limit }} (Sisa: {{ $ds->credits_remaining }})
                        </div>
                    @endif
                </div>
            @empty
                <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-800 text-[11px] text-slate-300 space-y-1">
                    <div class="font-bold text-cyan-300">Open Waters AIS &amp; AIS Trail Siap Dikonfigurasi</div>
                    <p class="text-[10px] text-slate-400 leading-relaxed">
                        {{ $metrics['ais_trail_limitations']['notes'] ?? 'AIS Trail Free Tier: 500 kredit/bulan, riwayat 7 hari, 1 req/detik.' }}
                    </p>
                </div>
            @endforelse
        </div>
    </div>
</div>

<!-- Charts Row: Status Doughnut & Carrier Distribution (Chart.js Data Visualization) -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Status Distribution Doughnut Chart with Legend -->
    <div class="bg-[#15223c] p-6 rounded-2xl border border-slate-700/80 shadow-xl flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div>
            <div class="flex items-center justify-between mb-2">
                <h3 class="text-sm font-extrabold text-white tracking-tight">Distribusi Status Pengiriman</h3>
                <span class="text-[10px] font-bold text-cyan-400 uppercase tracking-wider font-mono">Chart.js Maritim</span>
            </div>
            <div class="relative h-56 flex items-center justify-center">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
        <div class="mt-4 pt-4 border-t border-slate-800 grid grid-cols-2 sm:grid-cols-5 gap-2 text-[11px] text-slate-300">
            <div class="flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-full bg-slate-400 shrink-0"></span>
                <span>Created ({{ $metrics['charts']['status_distribution']['CREATED'] ?? 0 }})</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-full bg-indigo-500 shrink-0"></span>
                <span>Booked ({{ $metrics['charts']['status_distribution']['BOOKED'] ?? 0 }})</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shrink-0"></span>
                <span>Picked Up ({{ $metrics['charts']['status_distribution']['PICKED_UP'] ?? 0 }})</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shrink-0"></span>
                <span>In Transit ({{ $metrics['charts']['status_distribution']['IN_TRANSIT'] ?? 0 }})</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0"></span>
                <span>Delivered ({{ $metrics['charts']['status_distribution']['DELIVERED'] ?? 0 }})</span>
            </div>
        </div>
    </div>

    <!-- Carrier Distribution Bar Chart -->
    <div class="bg-[#15223c] p-6 rounded-2xl border border-slate-700/80 shadow-xl lg:col-span-2 flex flex-col justify-between" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div>
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-sm font-extrabold text-white tracking-tight">Beban Muatan Ocean Carrier</h3>
                <span class="text-[10px] font-bold text-cyan-400 uppercase tracking-wider font-mono">Maersk • Evergreen • MSC • DHL • SQC</span>
            </div>
            <div class="relative h-56">
                <canvas id="carrierChart"></canvas>
            </div>
        </div>
        <div class="mt-4 pt-4 border-t border-slate-800 flex items-center justify-between text-xs text-slate-400">
            <span>Data muatan dihitung otomatis dari shipment maritim terdaftar</span>
            <span class="font-bold text-cyan-400">Terverifikasi Sistem</span>
        </div>
    </div>
</div>

<!-- Active Ocean Shipments Table with Server-Side Search & Multi-Criteria Filters -->
<div id="shipments-table" class="bg-[#15223c] rounded-2xl border border-slate-700/80 shadow-xl overflow-hidden" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
    <div class="p-6 border-b border-slate-800 flex flex-col gap-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h3 class="text-base font-extrabold text-white tracking-tight">Daftar Pengiriman Kontainer</h3>
                <p class="text-xs text-slate-400 mt-0.5">Filter berdasarkan nomor resi, status pelayaran, carrier, pelabuhan rute, dan keterlambatan</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(Auth::check() && (Auth::user()->isAdmin() || Auth::user()->isOperator()))
                    <button type="button" onclick="document.getElementById('createShipmentModal').classList.remove('hidden')"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-bold text-xs shadow-lg shadow-cyan-500/25 transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span>+ Daftarkan Kargo Baru</span>
                    </button>
                @endif
                <a href="{{ route('tracking.map') }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-bold text-xs border border-slate-700 transition">
                    <span>Telusuri di Peta</span> &rarr;
                </a>
            </div>
        </div>

        <!-- Filter Bar Form -->
        <form method="GET" action="{{ route('dashboard') }}" class="bg-[#0d172c] p-4 rounded-xl border border-slate-800 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 text-xs text-slate-200" style="background-color: #0d172c !important; border: 1px solid #273854 !important;">
            <!-- Keyword Search -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Cari Resi / Kontainer / Kargo</label>
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="CT-..., MSKU-..., Mesin..."
                       class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white placeholder-slate-500">
            </div>

            <!-- Status Filter -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Status Pengiriman</label>
                <select name="status" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="">Semua Status</option>
                    <option value="CREATED" {{ ($filters['status'] ?? '') === 'CREATED' ? 'selected' : '' }}>CREATED</option>
                    <option value="BOOKED" {{ ($filters['status'] ?? '') === 'BOOKED' ? 'selected' : '' }}>BOOKED</option>
                    <option value="PICKED_UP" {{ ($filters['status'] ?? '') === 'PICKED_UP' ? 'selected' : '' }}>PICKED_UP</option>
                    <option value="IN_TRANSIT" {{ ($filters['status'] ?? '') === 'IN_TRANSIT' ? 'selected' : '' }}>IN_TRANSIT</option>
                    <option value="DELIVERED" {{ ($filters['status'] ?? '') === 'DELIVERED' ? 'selected' : '' }}>DELIVERED</option>
                </select>
            </div>

            <!-- Carrier Filter -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Ocean Carrier</label>
                <select name="carrier_id" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="">Semua Carrier</option>
                    @foreach($carriers as $c)
                        <option value="{{ $c->id }}" {{ ($filters['carrier_id'] ?? '') == $c->id ? 'selected' : '' }}>
                            {{ $c->name }} ({{ $c->code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Origin Port -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Pelabuhan Asal</label>
                <select name="origin_id" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="">Semua Pelabuhan Asal</option>
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" {{ ($filters['origin_id'] ?? '') == $loc->id ? 'selected' : '' }}>
                            {{ $loc->name }} ({{ $loc->city }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Destination Port -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Pelabuhan Tujuan</label>
                <select name="destination_id" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="">Semua Pelabuhan Tujuan</option>
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" {{ ($filters['destination_id'] ?? '') == $loc->id ? 'selected' : '' }}>
                            {{ $loc->name }} ({{ $loc->city }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Delay Status -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Status Keterlambatan</label>
                <select name="delay_status" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="">Semua Jadwal</option>
                    <option value="delayed" {{ ($filters['delay_status'] ?? '') === 'delayed' ? 'selected' : '' }}>Terlambat (Delayed Only)</option>
                    <option value="on_schedule" {{ ($filters['delay_status'] ?? '') === 'on_schedule' ? 'selected' : '' }}>Tepat Waktu (On Schedule)</option>
                </select>
            </div>

            <!-- Date From -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Dari Tanggal (Date From)</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                       class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
            </div>

            <!-- Date To -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Sampai Tanggal (Date To)</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                       class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
            </div>

            <!-- Sorting -->
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Urutkan</label>
                <select name="sort_by" class="w-full px-3 py-2 rounded-lg bg-[#0e182e] border border-slate-700/80 focus:outline-none focus:border-cyan-500 text-xs text-white">
                    <option value="created_at" {{ ($filters['sort_by'] ?? '') === 'created_at' ? 'selected' : '' }}>Waktu Pendaftaran (Terbaru)</option>
                    <option value="expected_arrival" {{ ($filters['sort_by'] ?? '') === 'expected_arrival' ? 'selected' : '' }}>Estimasi ETA Kedatangan</option>
                    <option value="delay_hours" {{ ($filters['sort_by'] ?? '') === 'delay_hours' ? 'selected' : '' }}>Durasi Keterlambatan</option>
                    <option value="shipment_number" {{ ($filters['sort_by'] ?? '') === 'shipment_number' ? 'selected' : '' }}>Nomor Resi</option>
                </select>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-3 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white font-bold text-xs transition">
                    Terapkan Filter
                </button>
                <a href="{{ route('dashboard') }}" class="py-2 px-3 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs border border-slate-700 transition">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-[#0d172c] text-slate-400 uppercase font-bold text-[10px] tracking-wider border-b border-slate-800">
                <tr>
                    <th class="px-6 py-3.5">No. Resi & Kontainer</th>
                    <th class="px-6 py-3.5">Kapal & Carrier</th>
                    <th class="px-6 py-3.5">Rute Pelabuhan</th>
                    <th class="px-6 py-3.5">Nilai Kargo (Mata Uang)</th>
                    <th class="px-6 py-3.5">Status Pengiriman</th>
                    <th class="px-6 py-3.5">Estimasi ETA</th>
                    <th class="px-6 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/80">
                @forelse($metrics['shipments'] as $shipment)
                    <tr class="hover:bg-[#111e38]/50 transition">
                        <!-- Tracking & Container & Shipper -->
                        <td class="px-6 py-4">
                            <div class="font-black text-white font-mono text-sm">{{ $shipment->tracking_number }}</div>
                            <div class="text-[11px] text-cyan-400 font-semibold font-mono mt-0.5 flex items-center gap-1">
                                <span>📦</span> {{ $shipment->container_number ?? 'ISO CONTAINER' }}
                            </div>
                            <div class="text-[10px] text-slate-400 font-medium mt-1 flex items-center gap-1">
                                <span>🏢</span> <span class="truncate max-w-[140px] text-slate-300">{{ $shipment->customer->name ?? 'Shipper' }}</span>
                                <span class="text-slate-600">•</span>
                                <a href="tel:{{ $shipment->customer->phone ?? '' }}" class="text-cyan-400 hover:underline font-mono font-bold">{{ $shipment->customer->phone ?? '+62 811-9876-5432' }}</a>
                            </div>
                        </td>

                        <!-- Vessel & Carrier -->
                        <td class="px-6 py-4">
                            <div class="font-extrabold text-white flex items-center gap-1.5">
                                <span class="text-cyan-400">🚢</span>
                                <span>{{ $shipment->vessel->name ?? 'Ocean Vessel' }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                <span>{{ $shipment->carrier->name ?? 'Carrier Line' }} ({{ $shipment->carrier->code ?? 'MSK' }})</span>
                            </div>
                            <div class="text-[10px] text-emerald-400 font-mono font-semibold mt-0.5 flex items-center gap-1">
                                <span>📞</span> <span>Hotline:</span>
                                <a href="tel:{{ $shipment->carrier->contact_phone ?? '' }}" class="hover:underline font-bold">{{ $shipment->carrier->contact_phone ?? '+45 3363 3363' }}</a>
                            </div>
                        </td>

                        <!-- Route -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2 text-slate-200 font-semibold">
                                <span class="px-1.5 py-0.5 rounded bg-slate-800 text-[10px] font-bold text-slate-300 border border-slate-700">
                                    {{ $shipment->origin->city ?? 'Origin' }}
                                </span>
                                <span class="text-cyan-400 font-bold">&rarr;</span>
                                <span class="px-1.5 py-0.5 rounded bg-cyan-950 text-[10px] font-bold text-cyan-300 border border-cyan-800">
                                    {{ $shipment->destination->city ?? 'Destination' }}
                                </span>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1">
                                Pelabuhan: {{ $shipment->origin->name ?? '-' }} ke {{ $shipment->destination->name ?? '-' }}
                            </div>
                        </td>

                        <!-- Cargo Value & Country Currency -->
                        <td class="px-6 py-4">
                            <div class="font-extrabold text-white font-mono text-sm">
                                $ {{ number_format($shipment->total_declared_value, 2) }}
                            </div>
                            <div class="text-[11px] text-emerald-400 font-semibold mt-0.5">
                                @php
                                    $currencyService = app(\App\Services\CurrencyService::class);
                                    $destCur = $currencyService->getCurrencyForCountry($shipment->destination->country ?? null);
                                    $destVal = $currencyService->convert((float)$shipment->total_declared_value, 'USD', $destCur['code']);
                                    $formattedDest = $currencyService->format($destVal, $destCur['code']);
                                @endphp
                                <span>≈ {{ $formattedDest }} ({{ $destCur['code'] }})</span>
                            </div>
                        </td>

                        <!-- Status Badge -->
                        <td class="px-6 py-4">
                            @if($shipment->current_status === 'DELIVERED')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-950/70 text-emerald-300 border border-emerald-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> DELIVERED
                                </span>
                            @elseif($shipment->current_status === 'IN_TRANSIT')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-cyan-950/70 text-cyan-300 border border-cyan-800 animate-pulse">
                                    <span class="w-1.5 h-1.5 rounded-full bg-cyan-400"></span> IN TRANSIT
                                </span>
                            @elseif($shipment->current_status === 'BOOKED' || $shipment->current_status === 'PICKED_UP')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-indigo-950/70 text-indigo-300 border border-indigo-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-400"></span> {{ $shipment->current_status }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-slate-800 text-slate-300 border border-slate-700">
                                    {{ $shipment->current_status }}
                                </span>
                            @endif
                        </td>

                        <!-- ETA & Delay -->
                        <td class="px-6 py-4">
                            <div class="font-bold text-slate-200">
                                {{ $shipment->estimated_arrival ? $shipment->estimated_arrival->format('d M Y, H:i') : '-' }}
                            </div>
                            @if($shipment->isDelayed())
                                <div class="text-[10px] font-bold text-rose-400 flex items-center gap-1 mt-0.5">
                                    <span>⚠️ Terlambat</span>
                                    <span>+{{ $shipment->delay_hours }}h ({{ $shipment->delay_severity }})</span>
                                </div>
                            @else
                                <div class="text-[10px] font-bold text-emerald-400 flex items-center gap-1 mt-0.5">
                                    <span>✓ On Schedule</span>
                                </div>
                            @endif
                        </td>

                        <!-- Action -->
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('tracking.map') }}?code={{ $shipment->tracking_number }}"
                                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-cyan-950/80 hover:bg-cyan-600 text-cyan-300 hover:text-white font-bold text-xs border border-cyan-800/80 transition cursor-pointer">
                                    <span>Track</span>
                                    <span>&rarr;</span>
                                </a>

                                @if(Auth::check() && (Auth::user()->isOperator() || Auth::user()->isAdmin()))
                                    @php
                                        $nextStatusMap = [
                                            'CREATED' => 'BOOKED',
                                            'BOOKED' => 'PICKED_UP',
                                            'PICKED_UP' => 'IN_TRANSIT',
                                            'IN_TRANSIT' => 'DELIVERED',
                                        ];
                                        $nextStatus = $nextStatusMap[$shipment->current_status] ?? null;
                                    @endphp

                                    @if($nextStatus)
                                        <button type="button"
                                                onclick="openStatusModal('{{ $shipment->id }}', '{{ $shipment->tracking_number }}', '{{ $shipment->current_status }}', '{{ $nextStatus }}')"
                                                title="Perbarui Status Kargo (Linear Lifecycle)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-indigo-950/70 hover:bg-indigo-600 text-indigo-300 hover:text-white font-bold text-xs border border-indigo-800/80 transition cursor-pointer">
                                            <span>⚡ Ubah Status</span>
                                        </button>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-950/40 text-emerald-400 font-mono text-[10px] border border-emerald-900/60" title="Status Terminal Terkunci">
                                            🔒 Selesai
                                        </span>
                                    @endif
                                @endif

                                @if(Auth::check() && Auth::user()->isAdmin())
                                    <form method="POST" action="{{ route('shipments.destroy', $shipment->id) }}"
                                          onsubmit="return confirm('Apakah Anda yakin ingin menghapus (Soft Delete) pengiriman {{ $shipment->tracking_number }}? Aksi ini akan dicatat ke Jejak Audit.');"
                                          class="inline-block">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                title="Hapus Pengiriman Kargo (Admin Only)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-950/60 hover:bg-rose-600 text-rose-300 hover:text-white font-bold text-xs transition cursor-pointer border border-rose-800/80">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                            <span>Hapus</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-8 text-center text-slate-500">
                            Tidak ada pengiriman kontainer yang sesuai dengan kriteria filter saat ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Server-Side Pagination Links -->
    <div class="px-6 py-4 border-t border-slate-800">
        {{ $metrics['shipments']->links() }}
    </div>
</div>

<!-- Role Specific Panel: Notifications for Customer OR Audit Logs for Operator/Admin -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    @if(Auth::check() && Auth::user()->isCustomer())
        <!-- Customer View: My Recent Cargo Alerts -->
        <div class="bg-[#15223c] p-6 rounded-2xl border border-slate-700/80 shadow-xl">
            <div class="flex items-center justify-between mb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="p-1.5 rounded-lg bg-cyan-950 text-cyan-400 border border-cyan-800">🔔</span>
                    <h3 class="text-sm font-extrabold text-white tracking-tight">Pemberitahuan Terkini Kargo Anda</h3>
                </div>
                <a href="{{ route('notifications.index') }}" class="text-xs font-bold text-cyan-400 hover:text-cyan-300">
                    Buka Semua &rarr;
                </a>
            </div>
            <div class="space-y-3">
                @forelse($metrics['recent_notifications'] as $notif)
                    <div class="p-3.5 rounded-xl bg-[#0d172c] border border-slate-800 flex items-start gap-3 text-xs">
                        <span class="text-base shrink-0 mt-0.5">
                            {{ $notif->type === 'WARNING' ? '⚠️' : ($notif->type === 'SUCCESS' ? '✅' : 'ℹ️') }}
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-slate-200">{{ $notif->title }}</div>
                            <p class="text-[11px] text-slate-400 mt-0.5 leading-relaxed">{{ $notif->message }}</p>
                            <span class="text-[10px] text-slate-500 mt-1 block">{{ $notif->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 text-center py-6">Belum ada notifikasi baru untuk pengiriman Anda.</p>
                @endforelse
            </div>
        </div>
    @else
        <!-- Admin & Operator View: Operational Audit Log Feed -->
        <div class="bg-[#15223c] p-6 rounded-2xl border border-slate-700/80 shadow-xl">
            <div class="flex items-center justify-between mb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="p-1.5 rounded-lg bg-purple-950 text-purple-400 border border-purple-800">🛡️</span>
                    <h3 class="text-sm font-extrabold text-white tracking-tight">Jejak Audit Aktivitas Sistem Terkini</h3>
                </div>
                <a href="{{ route('audit.index') }}" class="text-xs font-bold text-purple-400 hover:text-purple-300">
                    Buka Halaman Audit Trail &rarr;
                </a>
            </div>
            <div class="space-y-3">
                @forelse($metrics['recent_audit_logs'] as $log)
                    <div class="p-3 rounded-xl bg-[#0d172c] border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                        <div>
                            <div class="font-bold text-slate-200 flex items-center gap-2">
                                <span class="px-1.5 py-0.5 rounded bg-purple-900/60 text-purple-300 font-mono text-[10px] uppercase font-bold border border-purple-700/60">{{ $log->action }}</span>
                                <span>{{ $log->entity_type && $log->entity_type !== 'SYSTEM' ? class_basename($log->entity_type) : 'Shipment' }} #{{ $log->entity_id ?? $log->id }}</span>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-0.5">Oleh: {{ $log->user->name ?? 'System Worker' }} ({{ $log->user->role ?? 'DAEMON' }})</p>
                        </div>
                        <span class="text-[10px] text-slate-500 font-mono">{{ $log->created_at->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 text-center py-4">Belum ada aktivitas audit log.</p>
                @endforelse
            </div>
        </div>
    @endif

    <!-- Security & Compliance Policy Card -->
    <div class="bg-[#15223c] p-6 rounded-2xl border border-slate-700/80 shadow-xl flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between mb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="p-1.5 rounded-lg bg-emerald-950 text-emerald-400 border border-emerald-800">🔒</span>
                    <h3 class="text-sm font-extrabold text-white tracking-tight">Keamanan Data & Isolasi Multi-Tenant</h3>
                </div>
                <span class="text-[10px] font-bold text-emerald-400 uppercase tracking-wider font-mono bg-emerald-950 px-2 py-0.5 rounded border border-emerald-800">
                    RBAC SECURED
                </span>
            </div>
            <div class="space-y-3 text-xs text-slate-300">
                <div class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800 flex items-center justify-center font-bold shrink-0">✓</span>
                    <p><b class="text-white">Isolasi Hak Akses Kargo:</b> Pelanggan hanya dapat melihat data kontainer miliknya sendiri. Data operasional internal dan manifes kargo pelanggan lain terlindungi.</p>
                </div>
                <div class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800 flex items-center justify-center font-bold shrink-0">✓</span>
                    <p><b class="text-white">Peralihan Akun Terverifikasi:</b> Setiap pergantian sesi wajib melalui proses logout dan verifikasi kata sandi demi menjaga integritas privasi sesi.</p>
                </div>
                <div class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800 flex items-center justify-center font-bold shrink-0">✓</span>
                    <p><b class="text-white">Jaringan 50 Pelabuhan Global:</b> Terintegrasi dengan pelabuhan utama dunia di Asia, Timur Tengah, Eropa, Amerika, dan Afrika menggunakan standar UN/LOCODE.</p>
                </div>
            </div>
        </div>
        <div class="mt-6 pt-4 border-t border-slate-800 flex items-center justify-between text-xs text-slate-500">
            <span>CargoTrace Maritime SaaS &copy; 2026</span>
            <span class="font-bold text-cyan-400">Multi-Role RBAC Enforced</span>
        </div>
    </div>
</div>

<!-- Maritime Glossary & Guide Section (Agar Pengguna Tidak Bingung) -->
<div id="maritime-glossary" class="bg-[#15223c] p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-xl space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-800 pb-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="p-2 rounded-xl bg-cyan-950 text-cyan-400 border border-cyan-800 text-lg">📚</span>
                <h2 class="text-lg font-black text-white tracking-tight">Panduan & Glosarium Istilah Logistik Maritim</h2>
            </div>
            <p class="text-xs text-slate-400 mt-1">
                Penjelasan istilah teknis agar seluruh pengguna (Admin, Operator, dan Customer) memahami makna data pengiriman.
            </p>
        </div>
        <span class="text-xs font-semibold px-3 py-1 rounded-full bg-slate-800 border border-slate-700 text-cyan-300 w-fit">
            Panduan Edukasi Pengguna
        </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <!-- Item 1: AIS -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">📡</span>
                <h4 class="text-xs font-bold text-white">AIS (Automatic Identification System)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                Pemancar satelit dan radio kapal otomatis yang menyiarkan koordinat GPS, kecepatan (*knots*), dan arah haluan secara langsung ke stasiun darat dan satelit.
            </p>
        </div>

        <!-- Item 2: ETA vs Expected Arrival -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">⏱️</span>
                <h4 class="text-xs font-bold text-white">ETA vs Jadwal Awal (Expected)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                <b class="text-slate-200">Expected:</b> Jadwal kontrak saat pemesanan.<br>
                <b class="text-slate-200">Estimated Time of Arrival (ETA):</b> Estimasi kedatangan terkini yang dikalkulasi otomatis sesuai kecepatan dan cuaca laut.
            </p>
        </div>

        <!-- Item 3: UN/LOCODE -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">⚓</span>
                <h4 class="text-xs font-bold text-white">UN/LOCODE (Kode Pelabuhan PBB)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                Standar PBB untuk lokasi pelabuhan 5 digit. Contoh: <b class="text-cyan-300">IDJKT</b> (Jakarta Tanjung Priok), <b class="text-cyan-300">SGSIN</b> (Singapura), <b class="text-cyan-300">NLRTM</b> (Rotterdam), <b class="text-cyan-300">CNSHA</b> (Shanghai).
            </p>
        </div>

        <!-- Item 4: Delay Severity -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">⚠️</span>
                <h4 class="text-xs font-bold text-white">Tingkat Keterlambatan (Delay Severity)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                • <b class="text-amber-400">Minor:</b> Deviasi &lt; 12 jam (wajar dalam pelayaran).<br>
                • <b class="text-amber-400">Medium:</b> Deviasi 12–24 jam (misal antrean sandar).<br>
                • <b class="text-rose-400">Major:</b> Deviasi &gt; 24 jam (badai atau inspeksi pabean).
            </p>
        </div>

        <!-- Item 5: HS Code -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">📋</span>
                <h4 class="text-xs font-bold text-white">HS Code (Harmonized System)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                Kode klasifikasi pabean internasional 6–8 digit yang mendefinisikan jenis komoditas kargo untuk kepabeanan dan penetapan tarif bea masuk.
            </p>
        </div>

        <!-- Item 6: Port Congestion & Berthing -->
        <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-800 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base">🏗️</span>
                <h4 class="text-xs font-bold text-white">Antrean Sandar (Port Congestion)</h4>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                Kondisi saat dermaga pelabuhan penuh sehingga kapal harus menunggu di area labuh jangkar (*anchorage*) sebelum dapat membongkar kontainer.
            </p>
        </div>
    </div>
</div>

@if(Auth::check() && (Auth::user()->isAdmin() || Auth::user()->isOperator()))
<!-- Modal Tambah Kargo Baru (Operator & Administrator) -->
<div id="createShipmentModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-[#15223c] rounded-3xl border border-slate-700 shadow-2xl max-w-2xl w-full p-6 sm:p-8 space-y-6 animate-in fade-in zoom-in duration-200 my-8 text-white">
        <div class="flex items-center justify-between border-b border-slate-800 pb-4">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-cyan-950 text-cyan-400 border border-cyan-800 flex items-center justify-center font-bold text-lg">
                    🚢
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-white tracking-tight">Pendaftaran Pengiriman Kargo Baru</h3>
                    <p class="text-xs text-slate-400">Daftarkan kargo kontainer baru ke dalam alur siklus hidup sistem logistik</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('createShipmentModal').classList.add('hidden')"
                    class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center font-bold text-lg transition">
                &times;
            </button>
        </div>

        <form method="POST" action="{{ route('shipments.store') }}" class="space-y-4 text-xs">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Customer -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Pemilik Kargo (Customer) <span class="text-rose-400">*</span></label>
                    <select name="customer_id" required class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                        <option value="">-- Pilih Customer --</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->email }})</option>
                        @endforeach
                    </select>
                </div>

                <!-- Customer Phone -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">No. Telepon / Hotline PT Pengirim</label>
                    <input type="text" name="customer_phone" placeholder="Contoh: +62 811-9876-5432"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <!-- Carrier -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Shipping Line (Carrier) <span class="text-rose-400">*</span></label>
                    <select name="carrier_id" required class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                        <option value="">-- Pilih Carrier --</option>
                        @foreach($carriers as $cr)
                            <option value="{{ $cr->id }}">{{ $cr->name }} ({{ $cr->code }})</option>
                        @endforeach
                    </select>
                </div>

                <!-- Origin Port -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Pelabuhan Asal (Origin) <span class="text-rose-400">*</span></label>
                    <select name="origin_id" required class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                        <option value="">-- Pilih Pelabuhan Asal --</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->name }} [{{ $loc->code }}] - {{ $loc->country }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Destination Port -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Pelabuhan Tujuan (Destination) <span class="text-rose-400">*</span></label>
                    <select name="destination_id" required class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                        <option value="">-- Pilih Pelabuhan Tujuan --</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->name }} [{{ $loc->code }}] - {{ $loc->country }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Cargo Type -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Jenis Kargo <span class="text-rose-400">*</span></label>
                    <select name="cargo_type" required class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                        <option value="GENERAL">GENERAL (Barang Umum / Standar)</option>
                        <option value="REEFER">REEFER (Kontainer Berpendingin)</option>
                        <option value="HAZMAT">HAZMAT (Bahan Kimia / Berbahaya)</option>
                        <option value="FRAGILE">FRAGILE (Barang Pecah Belah)</option>
                        <option value="OVERSIZED">OVERSIZED (Alat Berat / Dimensi Khusus)</option>
                    </select>
                </div>

                <!-- Item Description -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Deskripsi Barang Kargo <span class="text-rose-400">*</span></label>
                    <input type="text" name="item_name" required placeholder="Contoh: Mesin Industri CNC & Suku Cadang"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <!-- Quantity & Weight -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Jumlah Kontainer / Paket <span class="text-rose-400">*</span></label>
                    <input type="number" name="quantity" required min="1" value="1"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-300 mb-1">Total Berat Kargo (Kg) <span class="text-rose-400">*</span></label>
                    <input type="number" step="0.01" name="weight_kg" required min="1" value="5000"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <!-- Declared Value (USD) -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Nilai Pabean Kargo (USD) <span class="text-rose-400">*</span></label>
                    <input type="number" step="0.01" name="declared_value" required min="0" value="45000"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <!-- Expected Departure -->
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Jadwal Keberangkatan (ETD) <span class="text-rose-400">*</span></label>
                    <input type="datetime-local" name="expected_departure" required value="{{ now()->format('Y-m-d\TH:i') }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>

                <!-- Expected Arrival -->
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-300 mb-1">Jadwal Tiba Rencana (ETA) <span class="text-rose-400">*</span></label>
                    <input type="datetime-local" name="expected_arrival" required value="{{ now()->addDays(7)->format('Y-m-d\TH:i') }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white focus:ring-2 focus:ring-cyan-500 focus:outline-none">
                </div>
            </div>

            <div class="pt-4 border-t border-slate-800 flex items-center justify-end gap-3">
                <button type="button" onclick="document.getElementById('createShipmentModal').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold transition">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2 rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-bold shadow-lg shadow-cyan-500/25 transition">
                    + Simpan & Daftarkan Kargo
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Update Status Kargo (Operator & Administrator Lifecycle State Machine) -->
<div id="updateStatusModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-[#15223c] rounded-3xl border border-slate-700 shadow-2xl max-w-lg w-full p-6 space-y-5 animate-in fade-in zoom-in duration-200 text-white">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <div>
                <h3 class="text-lg font-black text-white flex items-center gap-2">
                    <span>⚡</span> <span>Update Status Pengiriman</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Dikendalikan oleh aturan bisnis siklus hidup kargo (Backend Lifecycle)</p>
            </div>
            <button type="button" onclick="closeStatusModal()"
                    class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center font-bold text-lg transition">
                &times;
            </button>
        </div>

        <form id="updateStatusForm" method="POST" action="" class="space-y-4 text-xs">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" id="modal-next-status-input" value="">

            <!-- Shipment Info & Visual Transition -->
            <div class="p-4 rounded-2xl bg-[#0d172c] border border-slate-700 space-y-3">
                <div class="flex items-center justify-between text-slate-300">
                    <span class="text-slate-400 font-bold">Nomor Kargo:</span>
                    <span id="modal-shipment-number" class="font-mono font-black text-cyan-400 text-sm">CT-XXXX</span>
                </div>

                <div class="pt-2 border-t border-slate-800">
                    <span class="text-slate-400 font-bold block mb-1.5">Alur Transisi Status Resmi:</span>
                    <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-900/90 border border-slate-800">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] text-slate-400">Saat ini:</span>
                            <span id="modal-current-status-badge" class="px-2 py-0.5 rounded-md font-mono font-bold text-[11px] bg-slate-800 text-slate-200">CREATED</span>
                        </div>
                        <span class="text-cyan-400 font-black text-sm">&rarr;</span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] text-cyan-300">Target:</span>
                            <span id="modal-next-status-badge" class="px-2.5 py-0.5 rounded-md font-mono font-black text-[11px] bg-cyan-950 text-cyan-300 border border-cyan-700">BOOKED</span>
                        </div>
                    </div>
                </div>

                <p class="text-[10px] text-slate-400 leading-relaxed italic">
                    ℹ️ Transisi status divalidasi ketat di backend. Alur sah: <b>CREATED &rarr; BOOKED &rarr; PICKED_UP &rarr; IN_TRANSIT &rarr; DELIVERED</b>. Status terminal (DELIVERED) tidak dapat diubah kembali.
                </p>
            </div>

            <!-- Operational Notes -->
            <div>
                <label class="block font-bold text-slate-300 mb-1">Catatan Operasional / Keterangan Event (Opsional)</label>
                <textarea name="description" id="modal-status-description" rows="2"
                          placeholder="Misal: Kontainer telah diinspeksi dan diverifikasi di pelabuhan muat."
                          class="w-full px-3 py-2 rounded-xl border border-slate-700 bg-[#0d172c] font-medium text-white placeholder-slate-500 focus:ring-2 focus:ring-cyan-500 focus:outline-none"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-800 flex items-center justify-end gap-2.5">
                <button type="button" onclick="closeStatusModal()"
                        class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold transition">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-cyan-600 hover:from-indigo-500 hover:to-cyan-500 text-white font-bold shadow-lg shadow-cyan-500/25 transition flex items-center gap-1.5 cursor-pointer">
                    <span>⚡ Konfirmasi Transisi Status</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openStatusModal(shipmentId, trackingNumber, currentStatus, nextStatus) {
        const form = document.getElementById('updateStatusForm');
        form.action = `/shipments/${shipmentId}/status`;
        document.getElementById('modal-shipment-number').textContent = trackingNumber;
        document.getElementById('modal-current-status-badge').textContent = currentStatus;
        document.getElementById('modal-next-status-badge').textContent = nextStatus;
        document.getElementById('modal-next-status-input').value = nextStatus;
        document.getElementById('modal-status-description').value = `Status kargo beralih dari ${currentStatus} ke ${nextStatus}.`;
        document.getElementById('updateStatusModal').classList.remove('hidden');
    }

    function closeStatusModal() {
        document.getElementById('updateStatusModal').classList.add('hidden');
    }
</script>
@endif

<!-- Chart.js Initialization Script -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Status Doughnut Chart with Legend and Center Metric Text
        const statusCtx = document.getElementById('statusChart');
        if (statusCtx) {
            const statusDist = @json($metrics['charts']['status_distribution']);
            const totalShipments = {{ (int) ($metrics['summary']['total_shipments'] ?? 0) }};

            // Custom Chart.js Plugin to draw center number and label exactly in the doughnut hole
            const centerTextPlugin = {
                id: 'centerTextPlugin',
                afterDraw(chart) {
                    const { ctx, chartArea } = chart;
                    if (!chartArea) return;

                    const centerX = (chartArea.left + chartArea.right) / 2;
                    const centerY = (chartArea.top + chartArea.bottom) / 2;

                    ctx.save();
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';

                    // Number (Total Count)
                    ctx.font = '800 26px "Plus Jakarta Sans", system-ui, sans-serif';
                    ctx.fillStyle = '#ffffff';
                    ctx.fillText(String(totalShipments), centerX, centerY - 8);

                    // Subtitle Label
                    ctx.font = '700 9px "Plus Jakarta Sans", system-ui, sans-serif';
                    ctx.fillStyle = '#94a3b8';
                    ctx.fillText('TOTAL KARGO', centerX, centerY + 14);

                    ctx.restore();
                }
            };

            new Chart(statusCtx, {
                type: 'doughnut',
                plugins: [centerTextPlugin],
                data: {
                    labels: Object.keys(statusDist),
                    datasets: [{
                        data: Object.values(statusDist),
                        backgroundColor: [
                            '#64748b', // CREATED
                            '#6366f1', // BOOKED
                            '#06b6d4', // PICKED_UP
                            '#f59e0b', // IN_TRANSIT
                            '#10b981'  // DELIVERED
                        ],
                        borderWidth: 2,
                        borderColor: '#15223c',
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                padding: 8,
                                color: '#cbd5e1',
                                font: {
                                    size: 10,
                                    family: 'Plus Jakarta Sans, sans-serif',
                                    weight: 'bold'
                                }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.parsed || 0;
                                    const percentage = totalShipments > 0 ? ((value / totalShipments) * 100).toFixed(1) : 0;
                                    return ` ${label}: ${value} unit (${percentage}%)`;
                                }
                            }
                        }
                    },
                    cutout: '68%'
                }
            });
        }

        // Carrier Bar Chart (Horizontal layout to prevent label collisions)
        const carrierCtx = document.getElementById('carrierChart');
        if (carrierCtx) {
            const carrierDist = @json($metrics['charts']['carrier_distribution']);
            new Chart(carrierCtx, {
                type: 'bar',
                data: {
                    labels: Object.keys(carrierDist),
                    datasets: [{
                        label: 'Jumlah Kontainer',
                        data: Object.values(carrierDist),
                        backgroundColor: [
                            '#0284c7', // Maersk
                            '#059669', // Evergreen
                            '#d97706', // MSC
                            '#dc2626', // DHL
                            '#7c3aed'  // SQC
                        ],
                        borderRadius: 6,
                        borderSkipped: false
                    }]
                },
                options: {
                    indexAxis: 'y', // Horizontal bars prevent X-axis label collision
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: { stepSize: 1, color: '#94a3b8', font: { size: 10 } },
                            grid: { color: '#1e293b' }
                        },
                        y: {
                            grid: { display: false },
                            ticks: {
                                font: { size: 11, weight: '600', family: 'Plus Jakarta Sans, sans-serif' },
                                color: '#e2e8f0'
                            }
                        }
                    },
                    plugins: {
                        legend: { display: false }
                    }
                }
            });
        }
    });
</script>
@endsection
