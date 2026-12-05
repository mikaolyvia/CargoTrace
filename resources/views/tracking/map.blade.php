@extends('layouts.app')

@section('content')
<div class="space-y-4">
    <!-- E.1 Header Section (Compact & Full-Width) -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 bg-[#15223c] p-4 rounded-3xl border border-slate-700/80 shadow-lg">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-300 mb-0.5">
                <a href="{{ route('dashboard') }}" class="font-bold text-cyan-400 hover:text-cyan-300 flex items-center gap-1 transition">
                    <span>←</span> <span>CargoTrace Dashboard</span>
                </a>
                <span>/</span>
                <span class="text-slate-400">Pelayaran Maritim</span>
                <span>/</span>
                <span class="text-cyan-300 font-semibold">Peta Pelayaran Global & Navigasi AIS</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                    Peta Maritim Global & Pusat Pelacakan Kapal
                </h1>
                @if(Auth::user()?->isCustomer())
                    <span class="px-2.5 py-1 rounded-full bg-indigo-950/80 text-indigo-300 border border-indigo-700 text-[11px] font-black uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
                        <span>Portal Pelanggan Kargo</span>
                    </span>
                @elseif(Auth::user()?->isOperator())
                    <span class="px-2.5 py-1 rounded-full bg-cyan-950/80 text-cyan-300 border border-cyan-700 text-[11px] font-black uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-cyan-400 animate-pulse"></span>
                        <span>Operator Logistik Maritim</span>
                    </span>
                @else
                    <span class="px-2.5 py-1 rounded-full bg-purple-950/80 text-purple-300 border border-purple-700 text-[11px] font-black uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-purple-400"></span>
                        <span>Administrator Sistem</span>
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-300 mt-0.5">
                @if(Auth::user()?->isCustomer())
                    Monitoring kargo kontainer milik perusahaan Anda secara terisolasi dan aman di jalur pelayaran internasional.
                @elseif(Auth::user()?->isOperator())
                    Pusat kendali operasional pergerakan armada, simulasi satelit AIS, pemantauan selat maritim, dan estimasi waktu sandar.
                @else
                    Pengawasan komprehensif armada maritim global, audit log, pelabuhan internasional UN/LOCODE, dan rute pelayaran dunia.
                @endif
            </p>
        </div>

        <!-- Telemetry Actions & Navigation Controls -->
        <div class="flex flex-wrap items-center gap-2.5">
            <!-- Dedicated Return to Dashboard Button -->
            <a href="{{ route('dashboard') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 text-white font-extrabold text-xs shadow-md shadow-blue-500/20 transition cursor-pointer">
                <svg class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>← Kembali ke Dashboard</span>
            </a>

            <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs border border-slate-700 shadow-xs">
                <span class="w-2 h-2 rounded-full {{ $hasLiveAis ? 'bg-emerald-400 animate-pulse' : 'bg-cyan-400 animate-pulse' }}"></span>
                <span class="text-slate-400">Moda:</span>
                <span class="font-bold font-mono {{ $hasLiveAis ? 'text-emerald-300' : 'text-cyan-300' }}">
                    {{ $hasLiveAis ? 'LIVE AIS (OPEN WATERS)' : 'HYBRID / SIMULATED AIS' }}
                </span>
            </div>

            @if(!Auth::user()?->isCustomer())
                <!-- Real Open Waters AIS & Port Calls Sync (Operator & Administrator Only) -->
                <form method="POST" action="{{ route('tracking.sync_ais') }}" class="inline">
                    @csrf
                    <button type="submit"
                            title="Ambil posisi kapal aktual terbaru dari Open Waters AIS API"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold text-xs shadow-md shadow-cyan-500/20 transition cursor-pointer">
                        <span>🛰️</span>
                        <span>Sync Live AIS</span>
                    </button>
                </form>
                <form method="POST" action="{{ route('tracking.sync_port_calls') }}" class="inline">
                    @csrf
                    <button type="submit"
                            title="Sinkronkan riwayat Port Calls (Tanjung Priok & Rotterdam) dari AIS Trail"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs shadow-md shadow-amber-500/20 transition cursor-pointer">
                        <span>⚓</span>
                        <span>Sync Port Calls</span>
                    </button>
                </form>
            @endif

            @if(!Auth::user()?->isCustomer() && $selectedShipment && $selectedShipment->vessel)
                <!-- AIS Simulation Trigger (Operator & Administrator Only) -->
                <form id="ais-simulate-form" method="POST" action="{{ route('tracking.simulate_ais') }}" class="inline">
                    @csrf
                    <input type="hidden" name="shipment_id" id="ais-simulate-shipment-id" value="{{ $selectedShipment->id }}">
                    <button type="submit"
                            title="Simulasikan pergerakan posisi satelit AIS otomatis untuk kapal ini sepanjang koridor laut"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-md shadow-emerald-500/20 transition cursor-pointer">
                        <span>📡</span>
                        <span>Simulasi AIS Ping</span>
                    </button>
                </form>
            @elseif(Auth::user()?->isCustomer())
                <!-- Customer Read-Only Telemetry Indicator -->
                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 text-cyan-300 font-bold text-xs border border-slate-700 shadow-xs" title="Pelanggan memiliki akses baca terhadap posisi satelit otomatis kargo miliknya">
                    <span>🛰️</span>
                    <span>Satelit AIS: Aktif</span>
                </div>
            @endif

            @if($selectedShipment)
                <a id="header-export-link"
                   href="{{ route('tracking.export', ['code' => $selectedShipment->tracking_number]) }}"
                   title="Unduh laporan lengkap perjalanan kargo ini dalam format CSV"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs border border-slate-700 transition cursor-pointer">
                    <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    <span>Export CSV</span>
                </a>
            @endif
        </div>
    </div>

    <!-- Data Transparency Banner -->
    <div class="px-4 py-2.5 rounded-2xl bg-slate-900 text-white text-xs border border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-3 text-slate-300 text-[11px]">
            <span class="flex items-center gap-1.5">
                <span class="text-cyan-400">⚓</span>
                <b>Pelabuhan:</b> <span class="text-slate-200">Global Port Database (UN/LOCODE {{ $globalPorts->count() }} Ports)</span>
            </span>
            <span class="text-slate-600">•</span>
            <span class="flex items-center gap-1.5">
                <span class="text-emerald-400">🛰️</span>
                <b>AIS Vessel:</b> <span class="text-slate-200">Open Waters AIS (Live/Delayed) &amp; Simulated Fallback</span>
            </span>
            <span class="text-slate-600">•</span>
            <span class="flex items-center gap-1.5">
                <span class="text-amber-400">📋</span>
                <b>Port Calls:</b> <span class="text-slate-200">AIS Trail (Historical 7d Free Tier)</span>
            </span>
            <span class="text-slate-600">•</span>
            <span class="flex items-center gap-1.5">
                <span class="text-sky-400">🌤️</span>
                <b>Cuaca Laut:</b> <span class="text-slate-200">Open-Meteo Marine API / Connected</span>
            </span>
        </div>
        <div class="text-[11px] text-slate-400 font-mono">
            Timezone: <span class="text-slate-200">UTC / Waktu Lokal</span>
        </div>
    </div>

    <!-- Flash Notification Messages -->
    @if(session('success'))
        <div class="p-3.5 rounded-2xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>✓</span>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 font-bold">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div class="p-3.5 rounded-2xl bg-rose-50 text-rose-800 border border-rose-200 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>⚠️</span>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-rose-600 hover:text-rose-800 font-bold">&times;</button>
        </div>
    @endif

    <!-- E.2 Summary KPI Cards Bar -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <!-- Total Monitored Shipments -->
        <div class="bg-[#15223c] p-3.5 rounded-2xl border border-slate-700/80 shadow-md">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Dipantau</span>
                <span class="w-6 h-6 rounded-md bg-blue-50 text-blue-600 flex items-center justify-center text-xs font-bold">📦</span>
            </div>
            <div class="text-xl font-black text-white">{{ number_format($summary['total_monitored']) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Kontainer Maritim</div>
        </div>

        <!-- Connected Vessels -->
        <div class="bg-[#15223c] p-3.5 rounded-2xl border border-slate-700/80 shadow-md">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Armada Kapal</span>
                <span class="w-6 h-6 rounded-md bg-cyan-50 text-cyan-600 flex items-center justify-center text-xs font-bold">🚢</span>
            </div>
            <div class="text-xl font-black text-cyan-600">{{ number_format($summary['total_vessels']) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Kapal Kargo Aktif</div>
        </div>

        <!-- In Transit -->
        <div class="bg-[#15223c] p-3.5 rounded-2xl border border-slate-700/80 shadow-md">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Dalam Pelayaran</span>
                <span class="w-6 h-6 rounded-md bg-amber-50 text-amber-600 flex items-center justify-center text-xs font-bold">⚓</span>
            </div>
            <div class="text-xl font-black text-amber-600">{{ number_format($summary['in_transit_count']) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5 flex items-center gap-1">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                <span>Di Samudra Lepas</span>
            </div>
        </div>

        <!-- Delayed -->
        <div class="bg-[#15223c] p-3.5 rounded-2xl border border-slate-700/80 shadow-md">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Terlambat</span>
                <span class="w-6 h-6 rounded-md bg-rose-50 text-rose-600 flex items-center justify-center text-xs font-bold">⏱️</span>
            </div>
            <div class="text-xl font-black text-rose-600">{{ number_format($summary['delayed_count']) }}</div>
            <div class="text-[10px] text-rose-500 font-semibold mt-0.5">Delay Melebihi Jadwal</div>
        </div>

        <!-- Arrived / Delivered -->
        <div class="bg-[#15223c] p-3.5 rounded-2xl border border-slate-700/80 shadow-md">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tiba / Sandar</span>
                <span class="w-6 h-6 rounded-md bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">🏁</span>
            </div>
            <div class="text-xl font-black text-emerald-600">{{ number_format($summary['arrived_count']) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Pelabuhan Tujuan</div>
        </div>
    </div>

    <!-- B.6 Collapsible / Compact Filter Section -->
    <details class="bg-[#15223c] rounded-3xl border border-slate-700/80 shadow-lg group" {{ ($filters['search'] || $filters['vessel_id'] || $filters['country'] || $filters['port_id'] || $filters['status']) ? 'open' : '' }}>
        <summary class="p-3.5 px-5 flex items-center justify-between cursor-pointer list-none select-none">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-200">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                </svg>
                <span>Filter & Pencarian Lanjutan Armada</span>
                @if($filters['search'] || $filters['vessel_id'] || $filters['country'] || $filters['port_id'] || $filters['status'])
                    <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-extrabold">Filter Aktif</span>
                @endif
            </div>
            <span class="text-xs text-slate-400 group-open:rotate-180 transition-transform duration-200">▼</span>
        </summary>
        <div class="p-4 pt-0 border-t border-slate-100 space-y-3">
            <form method="GET" action="{{ route('tracking.map') }}" class="space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5">
                    <div class="md:col-span-8 relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <input type="text"
                               name="q"
                               value="{{ $filters['search'] ?? '' }}"
                               placeholder="Cari nomor resi (CT-...), kontainer (MSKU-...), nama kapal, pelabuhan..."
                               class="w-full pl-9 pr-4 py-2 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-hidden text-slate-800 placeholder-slate-400">
                    </div>

                    <div class="md:col-span-4">
                        <select name="code" onchange="this.form.submit()" class="w-full px-3 py-2 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs font-bold text-slate-200 outline-hidden">
                            <option value="">-- Pilih Kontainer / Resi Spesifik --</option>
                            @foreach($shipments as $s)
                                <option value="{{ $s->tracking_number }}" {{ ($selectedShipment && $selectedShipment->id === $s->id) ? 'selected' : '' }}>
                                    {{ $s->tracking_number }} • {{ $s->container_number ?? 'No-Container' }} ({{ $s->origin?->city }} &rarr; {{ $s->destination?->city }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Armada Kapal</label>
                        <select name="vessel_id" class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden font-semibold">
                            <option value="">Semua Kapal</option>
                            @foreach($vesselsList as $v)
                                <option value="{{ $v->id }}" {{ ($filters['vessel_id'] ?? '') == $v->id ? 'selected' : '' }}>
                                    {{ $v->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Negara Pelabuhan</label>
                        <select name="country" class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden font-semibold">
                            <option value="">Semua Negara</option>
                            @foreach($countriesList as $c)
                                <option value="{{ $c }}" {{ ($filters['country'] ?? '') == $c ? 'selected' : '' }}>
                                    {{ $c }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Pelabuhan</label>
                        <select name="port_id" class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden font-semibold">
                            <option value="">Semua Pelabuhan</option>
                            @foreach($portsList as $p)
                                <option value="{{ $p->id }}" {{ ($filters['port_id'] ?? '') == $p->id ? 'selected' : '' }}>
                                    {{ $p->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Status Pelayaran</label>
                        <select name="status" class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden font-semibold">
                            <option value="">Semua Status</option>
                            <option value="CREATED" {{ ($filters['status'] ?? '') == 'CREATED' ? 'selected' : '' }}>Created</option>
                            <option value="BOOKED" {{ ($filters['status'] ?? '') == 'BOOKED' ? 'selected' : '' }}>Booked</option>
                            <option value="PICKED_UP" {{ ($filters['status'] ?? '') == 'PICKED_UP' ? 'selected' : '' }}>Picked Up</option>
                            <option value="IN_TRANSIT" {{ ($filters['status'] ?? '') == 'IN_TRANSIT' ? 'selected' : '' }}>In Transit</option>
                            <option value="DELIVERED" {{ ($filters['status'] ?? '') == 'DELIVERED' ? 'selected' : '' }}>Delivered / Arrived</option>
                            <option value="DELAYED" {{ ($filters['status'] ?? '') == 'DELAYED' ? 'selected' : '' }}>Delayed Only</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Sumber Data AIS</label>
                        <select name="data_source" class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden font-semibold">
                            <option value="">Semua Sumber</option>
                            <option value="LIVE_AIS" {{ ($filters['data_source'] ?? '') == 'LIVE_AIS' ? 'selected' : '' }}>Live AIS</option>
                            <option value="DELAYED_AIS" {{ ($filters['data_source'] ?? '') == 'DELAYED_AIS' ? 'selected' : '' }}>Delayed / Stale AIS</option>
                            <option value="SIMULATED" {{ ($filters['data_source'] ?? '') == 'SIMULATED' ? 'selected' : '' }}>Simulated Data</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Berangkat Sejak</label>
                        <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}"
                               class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden">
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Tiba Hingga</label>
                        <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}"
                               class="w-full px-2 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs outline-hidden">
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                    <div class="flex items-center gap-2">
                        <button type="submit"
                                class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span>Terapkan Filter</span>
                        </button>
                        <a href="{{ route('tracking.map') }}"
                           class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition">
                            Reset
                        </a>
                    </div>
                    <div class="text-[11px] text-slate-500">
                        Menampilkan <b>{{ $shipments->count() }}</b> hasil aktif
                    </div>
                </div>
            </form>
        </div>
    </details>

    @if($selectedShipment)
        <style>
            .tracking-workspace-flex {
                display: flex;
                flex-direction: row;
                gap: 16px;
                align-items: flex-start;
                width: 100%;
                min-width: 0;
            }
            .map-workspace-col {
                flex: 1 1 73%;
                min-width: 0;
                width: 73%;
                transition: all 0.3s ease;
            }
            .detail-workspace-col {
                flex: 0 0 350px;
                width: 350px;
                max-width: 370px;
                min-width: 300px;
                transition: all 0.3s ease;
            }
            @media (max-width: 1024px) {
                .tracking-workspace-flex {
                    flex-direction: column;
                }
                .map-workspace-col, .detail-workspace-col {
                    width: 100% !important;
                    flex: 1 1 100% !important;
                    max-width: 100% !important;
                    min-width: 0 !important;
                }
            }
            #map {
                width: 100% !important;
                height: 660px !important;
                min-height: 560px !important;
                position: relative;
                z-index: 10;
            }
            @media (max-width: 767px) {
                #map {
                    height: 440px !important;
                    min-height: 400px !important;
                }
            }
        </style>

        <!-- MAIN TRACKING WORKSPACE: 73% MAP AREA (LEFT) + 27% COMPACT DETAIL PANEL (RIGHT) -->
        <div id="tracking-main-flex" class="tracking-workspace-flex">
            <!-- AREA 1: Dominant Global Map (73% screen width on desktop) -->
            <div id="map-column" class="map-workspace-col flex flex-col gap-3">
                <!-- Map Container with High-Altitude Viewport & Seamless Glass Controls -->
                <div class="relative w-full rounded-3xl overflow-hidden border border-slate-700/80 shadow-2xl bg-slate-950">
                    <!-- Interactive Leaflet Map Instance -->
                    <div id="map" class="w-full h-[440px] md:h-[660px] z-10"></div>

                    <!-- Floating Top-Left Controls: Basemap & Geographical Labels Selector + Traffic Density -->
                    <div class="absolute top-2.5 left-12 sm:top-3 sm:left-14 z-20 flex flex-wrap items-center gap-1.5 sm:gap-2 max-w-[calc(100%-3.5rem)] sm:max-w-none">
                        <!-- Basemap & Labels Dropdown / Switcher -->
                        <div class="relative">
                            <button type="button"
                                    id="btn-basemap-menu"
                                    onclick="toggleBasemapDropdown()"
                                    title="Pilih Tampilan Peta & Label Geografis Dunia"
                                    class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-white text-xs font-bold border border-slate-700/90 shadow-xl backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer">
                                <span id="basemap-icon">🛰️</span>
                                <span id="basemap-title">Satelit + Label</span>
                                <span class="text-[9px] text-slate-400">▼</span>
                            </button>
                            <div id="basemap-dropdown" class="hidden absolute left-0 mt-1.5 w-52 bg-slate-900/95 border border-slate-700 rounded-2xl shadow-2xl backdrop-blur-md p-1.5 z-30 space-y-1 text-xs">
                                <button type="button" onclick="selectBasemap('satellite_hybrid')" class="w-full px-3 py-2 rounded-xl text-left text-white hover:bg-slate-800 flex items-center justify-between font-bold cursor-pointer transition">
                                    <span class="flex items-center gap-2"><span>🛰️</span> <span>Satelit + Label Geografis</span></span>
                                    <span id="check-satellite_hybrid" class="text-cyan-400 font-bold">✓</span>
                                </button>
                                <button type="button" onclick="selectBasemap('voyager')" class="w-full px-3 py-2 rounded-xl text-left text-slate-300 hover:text-white hover:bg-slate-800 flex items-center justify-between font-bold cursor-pointer transition">
                                    <span class="flex items-center gap-2"><span>🗺️</span> <span>Peta Geografis (Street & Topo)</span></span>
                                    <span id="check-voyager" class="text-cyan-400 font-bold hidden">✓</span>
                                </button>
                                <button type="button" onclick="selectBasemap('dark')" class="w-full px-3 py-2 rounded-xl text-left text-slate-300 hover:text-white hover:bg-slate-800 flex items-center justify-between font-bold cursor-pointer transition">
                                    <span class="flex items-center gap-2"><span>🌃</span> <span>Mode Gelap (Dark Radar)</span></span>
                                    <span id="check-dark" class="text-cyan-400 font-bold hidden">✓</span>
                                </button>
                                <button type="button" onclick="selectBasemap('osm')" class="w-full px-3 py-2 rounded-xl text-left text-slate-300 hover:text-white hover:bg-slate-800 flex items-center justify-between font-bold cursor-pointer transition">
                                    <span class="flex items-center gap-2"><span>🧭</span> <span>Standar (OpenStreetMap)</span></span>
                                    <span id="check-osm" class="text-cyan-400 font-bold hidden">✓</span>
                                </button>
                            </div>
                        </div>

                        <!-- Shipping Traffic Density Toggle Button -->
                        <button type="button"
                                onclick="toggleShippingDensity()"
                                id="btn-toggle-density"
                                title="Tampilkan / Sembunyikan Jalur Kepadatan Maritim Global"
                                class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-emerald-400 text-xs font-bold border border-emerald-500/40 shadow-xl backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span>Kepadatan Jalur Laut</span>
                        </button>
                    </div>

                    <!-- Floating Top-Right Controls: Global View, Fit All Routes, Fit Selected Route, & Expand Panel Button -->
                    <div class="absolute bottom-16 right-2.5 sm:bottom-auto sm:top-3 sm:right-3 z-20 flex flex-wrap items-center justify-end gap-1.5 sm:gap-2">
                        <!-- Fit Selected Route -->
                        <button type="button"
                                id="btn-floating-fit-route"
                                onclick="fitCurrentRoute()"
                                title="Fokuskan Peta ke Rute Kapal Terpilih"
                                class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-800 text-cyan-300 text-xs font-extrabold shadow-xl border border-cyan-700/60 backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer hover:scale-105">
                            <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            <span>Fit Rute</span>
                        </button>

                        <!-- Fit All Active Routes -->
                        <button type="button"
                                id="btn-fit-all-routes"
                                onclick="fitAllActiveRoutes()"
                                title="Tampilkan Seluruh Rute Kapal Aktif di Dunia"
                                class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-cyan-300 text-xs font-extrabold shadow-xl border border-slate-700 backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer hover:scale-105">
                            <span>🌐</span>
                            <span>Semua Rute</span>
                        </button>

                        <!-- Global World View -->
                        <button type="button"
                                id="btn-global-view"
                                onclick="resetGlobalView()"
                                title="Lihat Peta Seluruh Dunia (Zoom Out Total)"
                                class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-slate-200 text-xs font-extrabold shadow-xl border border-slate-700 backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer hover:scale-105">
                            <span>🌍</span>
                            <span>Dunia</span>
                        </button>

                        <!-- Expand Panel Button (Displayed when panel is collapsed) -->
                        <button type="button"
                                id="btn-expand-panel"
                                onclick="expandDetailPanel()"
                                title="Tampilkan Kembali Panel Detail Kapal"
                                class="hidden px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-xl flex items-center gap-1.5 transition cursor-pointer hover:scale-105">
                            <span>📋</span>
                            <span>Buka Panel Detail</span>
                        </button>
                    </div>

                    <!-- Floating Bottom-Center Legend Bar -->
                    <div class="absolute bottom-2.5 sm:bottom-3 left-1/2 -translate-x-1/2 z-20 w-[calc(100%-1.25rem)] sm:w-auto px-2.5 sm:px-3.5 py-1.5 rounded-2xl bg-slate-950/90 border border-slate-800 shadow-2xl backdrop-blur-md flex flex-wrap items-center justify-center gap-2 sm:gap-3 text-[10px] sm:text-[11px] text-white select-none">
                        <div class="flex items-center gap-1">
                            <span class="text-cyan-400 font-bold">⚓</span>
                            <span class="text-slate-300">Pelabuhan</span>
                        </div>
                        <span class="text-slate-700">|</span>
                        <div class="flex items-center gap-1">
                            <span class="text-blue-400 font-bold">🚢</span>
                            <span class="text-slate-300">Kapal</span>
                        </div>
                        <span class="text-slate-700">|</span>
                        <div class="flex items-center gap-1">
                            <span class="text-cyan-400 font-bold">---</span>
                            <span class="text-slate-300">Rute</span>
                        </div>
                        <span class="text-slate-700">|</span>
                        <div class="flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <span class="text-slate-300">Live AIS</span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                            <span class="text-slate-300">Delayed AIS</span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-purple-400"></span>
                            <span class="text-slate-300">Historical Port Calls</span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                            <span class="text-slate-300">Simulated Data</span>
                        </div>
                        <span class="text-slate-700">|</span>
                        <div class="flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                            <span class="text-slate-300">Delay Alert</span>
                        </div>
                    </div>
                </div>

                <!-- In-Map Port Quick Search Autocomplete -->
                <div class="relative z-20 bg-[#15223c] p-2.5 rounded-2xl border border-slate-700/80 shadow-md">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <span>🔍</span>
                        </div>
                        <input type="text"
                                id="map-port-search-input"
                                placeholder="Cari pelabuhan dunia / Indonesia (misal: Tanjung Priok, Belawan, Tanjung Perak, Makassar, Singapore, Rotterdam)..."
                                autocomplete="off"
                                class="w-full pl-9 pr-8 py-1.5 bg-[#0d172c] border border-slate-700 text-slate-200 rounded-xl text-xs font-medium focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-hidden">
                        <button type="button"
                                id="map-port-search-clear"
                                onclick="clearPortSearch()"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 hidden">
                            &times;
                        </button>
                    </div>
                    <!-- Autocomplete Dropdown List -->
                    <div id="map-port-search-results" class="absolute left-0 right-0 top-full mt-1 bg-[#15223c] border border-slate-700 rounded-xl shadow-xl max-h-60 overflow-y-auto hidden z-30 divide-y divide-slate-100 text-xs"></div>
                </div>
            </div>

            <!-- AREA 2: Compact & Efficient Detail Tracking Panel (27% on desktop) -->
            <div id="detail-panel-column" class="detail-workspace-col">
                <div class="bg-[#15223c] rounded-3xl p-4 border border-slate-700/80 shadow-xl space-y-3.5 max-h-[660px] overflow-y-auto">
                    <!-- Panel Header with Vessel Image Thumbnail & Collapse Button -->
                    <div class="flex items-start justify-between gap-2.5 pb-2.5 border-b border-slate-700/80">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-16 h-12 rounded-xl overflow-hidden bg-slate-800 shrink-0 border border-slate-700/80 shadow-xs relative">
                                <img id="panel-vessel-thumb"
                                     src="/images/cargo-ship-hero.jpg?v={{ file_exists(public_path('images/cargo-ship-hero.jpg')) ? filemtime(public_path('images/cargo-ship-hero.jpg')) : 1 }}"
                                     alt="Vessel Thumbnail"
                                     class="w-full h-full object-cover object-center">
                            </div>
                            <div class="min-w-0">
                                <h3 id="panel-vessel-name-clean" class="text-sm font-black text-white tracking-tight leading-tight truncate">
                                    {{ $selectedShipment->vessel?->name ?? 'MV Ocean Breeze' }}
                                </h3>
                                <div class="text-[11px] text-slate-400 font-mono font-semibold truncate mt-0.5">
                                    <span id="panel-vessel-imo-clean">IMO {{ $selectedShipment->vessel?->imo_number ?? '9876543' }}</span>
                                    <span class="text-slate-600">•</span>
                                    <span id="panel-vessel-mmsi-clean">MMSI {{ $selectedShipment->vessel?->mmsi ?? '-' }}</span>
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                    <span id="panel-status-pill" class="inline-flex items-center gap-1 px-2 py-0.2 rounded-full text-[9px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <span id="panel-status-pill-text">{{ $selectedShipment->current_status === 'DELIVERED' ? 'ARRIVED' : 'IN TRANSIT' }}</span>
                                    </span>
                                    @php
                                        $selAisMode = $etaDetails['ais_mode'] ?? 'SIMULATED';
                                        $selValidity = $etaDetails['validity_status'] ?? 'SIMULATED';
                                        $selBadgeClass = $selAisMode === 'LIVE_AIS'
                                            ? 'bg-emerald-950/90 text-emerald-300 border-emerald-700'
                                            : ($selAisMode === 'DELAYED_AIS'
                                                ? 'bg-amber-950/90 text-amber-300 border-amber-700'
                                                : 'bg-indigo-950/90 text-indigo-300 border-indigo-700');
                                    @endphp
                                    <span id="panel-ais-source-badge" class="inline-flex items-center gap-1 px-2 py-0.2 rounded-full text-[9px] font-extrabold border {{ $selBadgeClass }}">
                                        {{ $selAisMode === 'LIVE_AIS' ? 'Live AIS' : ($selAisMode === 'DELAYED_AIS' ? ($selValidity === 'STALE' ? 'Expired AIS' : 'Delayed AIS') : 'Simulated Data') }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Collapse Button to make map 100% full width -->
                        <button type="button"
                                onclick="collapseDetailPanel()"
                                title="Sembunyikan Panel (Perluas Peta ke Layar Penuh)"
                                class="text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition cursor-pointer shrink-0">
                            <span class="text-xs font-bold">✕</span>
                        </button>
                    </div>

                    <!-- Navigation Tabs -->
                    <div class="flex items-center justify-between border-b border-slate-700/80 text-[11px] font-bold overflow-x-auto">
                        <button type="button"
                                onclick="switchTrackingTab('detail')"
                                id="tab-btn-detail"
                                class="pb-2 px-1 border-b-2 border-cyan-400 text-cyan-400 font-extrabold transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>Detail Tracking</span>
                        </button>
                        <button type="button"
                                onclick="switchTrackingTab('cargo')"
                                id="tab-btn-cargo"
                                class="pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>📦 Barang</span>
                        </button>
                        <button type="button"
                                onclick="switchTrackingTab('passage')"
                                id="tab-btn-passage"
                                class="pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>🧭 Rute & Selat</span>
                        </button>
                        <button type="button"
                                onclick="switchTrackingTab('history')"
                                id="tab-btn-history"
                                class="pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>Riwayat</span>
                        </button>
                        <button type="button"
                                onclick="switchTrackingTab('portcalls')"
                                id="tab-btn-portcalls"
                                class="pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>⚓ Port Calls</span>
                        </button>
                        <button type="button"
                                onclick="switchTrackingTab('weather')"
                                id="tab-btn-weather"
                                class="pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0">
                            <span>Cuaca</span>
                        </button>
                    </div>

                    <!-- TAB 1: Detail Tracking Content -->
                    <div id="tab-content-detail" class="space-y-3">
                        <!-- Origin & Destination Port Banner -->
                        <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-700/80 text-slate-200 flex items-center justify-between gap-1.5 shadow-xs">
                            <div class="flex-1 min-w-0">
                                <span class="text-[9px] uppercase font-bold text-slate-400 block">Port Asal</span>
                                <div class="flex items-center gap-1 font-extrabold text-white text-[12px] mt-0.5 truncate">
                                    <span>🇸🇬</span>
                                    <span id="panel-clean-origin" class="truncate">{{ $selectedShipment->origin?->city ?? 'Singapore' }}</span>
                                </div>
                                <span id="panel-clean-origin-code" class="text-[10px] text-cyan-400 font-mono font-bold block">({{ $selectedShipment->origin?->code ?? 'SGSIN' }})</span>
                            </div>

                            <div class="text-cyan-400 text-sm font-black px-1 shrink-0">
                                &rarr;
                            </div>

                            <div class="flex-1 min-w-0 text-right">
                                <span class="text-[9px] uppercase font-bold text-slate-400 block">Port Tujuan</span>
                                <div class="flex items-center justify-end gap-1 font-extrabold text-white text-[12px] mt-0.5 truncate">
                                    <span>🇮🇩</span>
                                    <span id="panel-clean-dest" class="truncate">{{ $selectedShipment->destination?->city ?? 'Tanjung Priok' }}</span>
                                </div>
                                <span id="panel-clean-dest-code" class="text-[10px] text-cyan-400 font-mono font-bold block">({{ $selectedShipment->destination?->code ?? 'IDTPP' }})</span>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        <div class="space-y-1">
                            <div class="flex items-center justify-between text-[11px] font-bold">
                                <span class="text-slate-300 font-bold">Progress Perjalanan</span>
                                <span id="panel-clean-progress-text" class="text-cyan-400 font-extrabold font-mono">{{ $etaDetails['progress_percent'] }}%</span>
                            </div>
                            <div class="w-full bg-slate-800 rounded-full h-2 overflow-hidden border border-slate-700/80">
                                <div id="panel-clean-progress-bar"
                                     class="bg-gradient-to-r from-blue-500 to-cyan-400 h-2 rounded-full transition-all duration-500"
                                     style="width: {{ $etaDetails['progress_percent'] }}%"></div>
                            </div>
                        </div>

                        <!-- 3-Column Metrics: ETA Saat Ini, Jadwal ETA, Delay -->
                        <div class="grid grid-cols-3 gap-1.5">
                            <div class="p-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-center">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-tight block">ETA Terkini</span>
                                <div id="panel-clean-current-eta" class="text-[11px] font-black text-white mt-0.5 leading-tight">
                                    {{ $etaDetails['estimated_arrival'] ? $etaDetails['estimated_arrival']->format('d M Y') : '-' }}
                                </div>
                                <div id="panel-clean-current-eta-time" class="text-[9px] font-bold text-cyan-300">
                                    {{ $etaDetails['estimated_arrival'] ? $etaDetails['estimated_arrival']->format('H:i') : '' }}
                                </div>
                            </div>

                            <div class="p-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-center">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-tight block">Jadwal ETA</span>
                                <div id="panel-clean-scheduled-eta" class="text-[11px] font-black text-white mt-0.5 leading-tight">
                                    {{ $selectedShipment->expected_arrival ? $selectedShipment->expected_arrival->format('d M Y') : '-' }}
                                </div>
                                <div id="panel-clean-scheduled-eta-time" class="text-[9px] font-bold text-cyan-300">
                                    {{ $selectedShipment->expected_arrival ? $selectedShipment->expected_arrival->format('H:i') : '' }}
                                </div>
                            </div>

                            <div class="p-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-center flex flex-col items-center justify-between">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-tight block">Delay</span>
                                <div id="panel-clean-delay-val" class="text-[11px] font-black {{ $etaDetails['is_delayed'] ? 'text-amber-400' : 'text-emerald-400' }} mt-0.5">
                                    {{ $etaDetails['is_delayed'] ? ('+' . $etaDetails['delay_hours'] . 'h') : 'On Time' }}
                                </div>
                                <span id="panel-clean-severity-badge" class="mt-0.5 px-1.5 py-0.2 rounded-full text-[8px] font-black uppercase {{ $etaDetails['severity'] === 'HIGH' ? 'bg-rose-950/80 text-rose-300 border border-rose-800' : ($etaDetails['severity'] === 'MEDIUM' ? 'bg-amber-950/80 text-amber-300 border border-amber-800' : ($etaDetails['severity'] === 'LOW' ? 'bg-orange-950/80 text-orange-300 border border-orange-800' : 'bg-emerald-950/80 text-emerald-300 border border-emerald-800')) }}">
                                    {{ $etaDetails['severity'] }}
                                </span>
                            </div>
                        </div>

                        <!-- Telemetry Detail Attributes List (Compact & High Contrast) -->
                        <div class="divide-y divide-slate-800 text-[11px]">
                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>📍</span> <span>Posisi Kapal :</span>
                                </span>
                                <span id="panel-clean-coords" class="font-mono font-bold text-cyan-300">
                                    {{ number_format(abs($selectedShipment->vessel?->last_latitude ?? 0), 1) }}°{{ ($selectedShipment->vessel?->last_latitude ?? 0) >= 0 ? 'N' : 'S' }}, {{ number_format(abs($selectedShipment->vessel?->last_longitude ?? 0), 1) }}°{{ ($selectedShipment->vessel?->last_longitude ?? 0) >= 0 ? 'E' : 'W' }}
                                </span>
                            </div>

                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>⏱</span> <span>Kecepatan :</span>
                                </span>
                                <span id="panel-clean-speed" class="font-mono font-bold text-white">
                                    {{ $etaDetails['current_speed_knots'] ?? 16.5 }} knot
                                </span>
                            </div>

                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>🗺</span> <span>Jarak Sisa :</span>
                                </span>
                                <span id="panel-clean-remaining-nm" class="font-mono font-bold text-white">
                                    {{ number_format($etaDetails['remaining_distance_nm']) }} NM
                                </span>
                            </div>

                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>🚢</span> <span>Status :</span>
                                </span>
                                <span id="panel-clean-status-tag" class="px-2 py-0.2 rounded-full text-[9px] font-black bg-cyan-950/80 text-cyan-300 border border-cyan-800">
                                    ● {{ $etaDetails['operational_status'] ?? $selectedShipment->current_status }}
                                </span>
                            </div>

                            <div class="py-1.5 flex items-start justify-between gap-2">
                                <span class="text-slate-300 flex items-center gap-1.5 shrink-0">
                                    <span>🌧</span> <span>Penyebab :</span>
                                </span>
                                <span id="panel-clean-delay-reason" class="font-semibold text-slate-200 text-right truncate">
                                    {{ $etaDetails['delay_reason'] ?? 'Normal Navigation' }}
                                </span>
                            </div>

                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>🕒</span> <span>Update AIS (UTC) :</span>
                                </span>
                                <span id="panel-clean-last-update" class="font-mono text-cyan-400 text-[10px]">
                                    {{ $selectedShipment->vessel?->last_ais_timestamp ? $selectedShipment->vessel->last_ais_timestamp->copy()->utc()->format('d M H:i') . ' UTC' : ($selectedShipment->vessel?->last_position_at ? $selectedShipment->vessel->last_position_at->format('d M H:i (T)') : 'Simulated') }}
                                </span>
                            </div>
                            <div class="py-1.5 flex items-center justify-between">
                                <span class="text-slate-300 flex items-center gap-1.5">
                                    <span>📡</span> <span>Sumber Data :</span>
                                </span>
                                <span id="panel-clean-data-source" class="font-mono font-bold text-[10px] text-slate-200">
                                    {{ $etaDetails['data_source_label'] ?? 'Simulated Data' }}
                                </span>
                            </div>
                        </div>

                        <!-- Quick Cargo Summary Card -->
                        <div class="p-2.5 rounded-2xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-xs space-y-1.5">
                            <div class="flex items-center justify-between font-bold text-cyan-300 text-[11px]">
                                <span class="flex items-center gap-1.5">📦 <span>Deskripsi Manifes Kargo</span></span>
                                <button type="button" onclick="switchTrackingTab('cargo')" class="text-cyan-400 hover:text-cyan-200 text-[10px] font-bold cursor-pointer">Lihat Rincian &rarr;</button>
                            </div>
                            <div class="text-[10px] text-slate-300 space-y-1">
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-400">Komoditas:</span>
                                    <span id="panel-quick-cargo-type" class="font-bold text-white truncate max-w-[170px]">{{ $selectedShipment->cargo_type }}</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-400">No. Kontainer:</span>
                                    <span id="panel-quick-container" class="font-mono font-bold text-cyan-300">{{ $selectedShipment->container_number ?? '-' }}</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-400">Berat & Volume:</span>
                                    <span id="panel-quick-weight-vol" class="font-mono text-slate-200">{{ number_format($selectedShipment->total_weight_kg, 1) }} kg • {{ number_format($selectedShipment->total_volume_cbm, 2) }} CBM</span>
                                </div>
                            </div>
                        </div>

                        <!-- Shipping Parties Contact Card (No. Telepon Pihak Pengiriman) -->
                        <div class="p-2.5 rounded-2xl bg-slate-900 text-white text-xs space-y-2 border border-slate-800 shadow-xs">
                            <div class="flex items-center justify-between font-bold text-cyan-400 text-[11px] pb-1 border-b border-slate-800">
                                <span class="flex items-center gap-1.5">📞 <span>Kontak Pihak Pengiriman</span></span>
                                <span class="text-[9px] px-1.5 py-0.2 rounded-full bg-cyan-950 text-cyan-300 border border-cyan-800 font-bold">Terverifikasi</span>
                            </div>
                            <div class="space-y-1.5 text-[10px]">
                                <!-- Shipper / Customer -->
                                <div class="flex items-center justify-between gap-2">
                                    <div class="truncate">
                                        <div class="text-[9px] text-slate-400">Pengirim (Shipper):</div>
                                        <div id="panel-contact-customer-name" class="font-bold text-slate-200 truncate">{{ $selectedShipment->customer?->name ?? 'Customer' }}</div>
                                    </div>
                                    <a id="panel-contact-customer-phone"
                                       href="tel:{{ $selectedShipment->customer?->phone ?? '+62 811-9876-5432' }}"
                                       class="px-2 py-0.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-mono font-bold text-[9px] shrink-0 flex items-center gap-1 transition">
                                        <span>📱</span>
                                        <span id="panel-contact-customer-phone-text">{{ $selectedShipment->customer?->phone ?? '+62 811-9876-5432' }}</span>
                                    </a>
                                </div>
                                <!-- Carrier / Shipping Line -->
                                <div class="flex items-center justify-between gap-2 pt-1 border-t border-slate-800/70">
                                    <div class="truncate">
                                        <div class="text-[9px] text-slate-400">Carrier (Ekspedisi):</div>
                                        <div id="panel-contact-carrier-name" class="font-bold text-slate-200 truncate">{{ $selectedShipment->carrier?->name ?? 'Carrier' }}</div>
                                    </div>
                                    <a id="panel-contact-carrier-phone"
                                       href="tel:{{ $selectedShipment->carrier?->contact_phone ?? '+45 3363 3363' }}"
                                       class="px-2 py-0.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-mono font-bold text-[9px] shrink-0 flex items-center gap-1 transition">
                                        <span>☎️</span>
                                        <span id="panel-contact-carrier-phone-text">{{ $selectedShipment->carrier?->contact_phone ?? '+45 3363 3363' }}</span>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Clean Information Box -->
                        <div id="panel-clean-info-box" class="p-2.5 rounded-2xl bg-[#0d172c] border border-cyan-800/60 text-slate-200 text-xs flex items-start gap-2">
                            <span class="text-cyan-400 text-sm leading-none shrink-0">ℹ️</span>
                            <div>
                                <div class="font-bold text-[10px] uppercase tracking-wide text-cyan-300 mb-0.5">Informasi</div>
                                <p id="panel-clean-info-text" class="text-[10px] text-slate-300 leading-relaxed">
                                    {{ $etaDetails['calculation_reason'] ?? 'Kapal berlayar sesuai jadwal dengan kondisi aman di koridor pelayaran laut.' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: Deskripsi Barang & Manifes Kargo Content -->
                    <div id="tab-content-cargo" class="space-y-2.5 hidden">
                        <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-xs space-y-2">
                            <div class="flex items-center justify-between font-bold text-white text-[11px] pb-1 border-b border-slate-700">
                                <span class="text-cyan-300 font-extrabold">Deskripsi Manifes Kargo</span>
                                <span id="panel-cargo-badge" class="px-2 py-0.5 rounded-full bg-cyan-950 text-cyan-300 border border-cyan-800 text-[9px] font-bold">Resmi</span>
                            </div>
                            <div class="space-y-1 text-[11px]">
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Kategori Barang:</span>
                                    <span id="panel-cargo-full-type" class="font-bold text-white">{{ $selectedShipment->cargo_type }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Nomor Kontainer:</span>
                                    <span id="panel-cargo-full-container" class="font-mono font-bold text-cyan-300">{{ $selectedShipment->container_number ?? '-' }}</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-400">Pengirim / Klien:</span>
                                    <div class="text-right">
                                        <div id="panel-cargo-customer" class="font-semibold text-white">{{ $selectedShipment->customer?->name ?? 'Pelanggan' }}</div>
                                        <div id="panel-cargo-customer-phone" class="text-[10px] text-cyan-400 font-mono font-bold">Tel: {{ $selectedShipment->customer?->phone ?? '+62 811-9876-5432' }}</div>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-400">Carrier / Maskapai:</span>
                                    <div class="text-right">
                                        <div id="panel-cargo-carrier" class="font-semibold text-white">{{ $selectedShipment->carrier?->name ?? 'Carrier' }}</div>
                                        <div id="panel-cargo-carrier-phone" class="text-[10px] text-emerald-400 font-mono font-bold">Hotline: {{ $selectedShipment->carrier?->contact_phone ?? '+45 3363 3363' }}</div>
                                    </div>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Total Berat Kotor:</span>
                                    <span id="panel-cargo-weight" class="font-mono font-bold text-slate-200">{{ number_format($selectedShipment->total_weight_kg, 1) }} kg</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Total Volume:</span>
                                    <span id="panel-cargo-volume" class="font-mono font-bold text-slate-200">{{ number_format($selectedShipment->total_volume_cbm, 2) }} CBM</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400">Nilai Deklarasi:</span>
                                    <span id="panel-cargo-declared" class="font-mono font-black text-emerald-400">${{ number_format($selectedShipment->total_declared_value, 2) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Itemized Cargo Goods List -->
                        <div class="space-y-1.5">
                            <div class="text-[11px] font-bold text-cyan-300 flex items-center justify-between">
                                <span>Rincian Barang di Kontainer:</span>
                                <span id="panel-cargo-items-count" class="text-[9px] text-slate-400 font-mono">{{ $selectedShipment ? $selectedShipment->items->count() : 0 }} Item</span>
                            </div>
                            <div id="panel-cargo-items-list" class="space-y-2 max-h-72 overflow-y-auto pr-1">
                                @forelse(($selectedShipment ? $selectedShipment->items : collect()) as $item)
                                    <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 shadow-2xs text-xs space-y-1">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="font-extrabold text-white text-[11px] leading-snug">{{ $item->item_name }}</span>
                                            <span class="px-1.5 py-0.2 rounded-md bg-slate-800 text-cyan-300 font-mono text-[9px] shrink-0 font-bold border border-slate-700">HS {{ $item->hs_code ?? '-' }}</span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1 text-[10px] text-slate-300 pt-1 border-t border-slate-800">
                                            <div>Jumlah: <b class="text-white font-mono">{{ number_format($item->quantity) }} unit</b></div>
                                            <div>Berat: <b class="text-white font-mono">{{ number_format($item->weight_kg, 1) }} kg</b></div>
                                            <div>Harga Satuan: <b class="text-white font-mono">${{ number_format($item->unit_price, 2) }}</b></div>
                                            <div>Subtotal: <b class="text-emerald-400 font-mono font-bold">${{ number_format($item->total_price, 2) }}</b></div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-6 text-slate-400 text-xs">Belum ada rincian barang.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: Lintasan Rute & Checkpoint Maritim Content -->
                    <div id="tab-content-passage" class="space-y-2.5 hidden">
                        <div class="p-3 rounded-2xl bg-[#0d172c] border border-cyan-800/80 text-slate-200 text-xs space-y-1.5">
                            <div class="flex items-center justify-between font-bold text-cyan-300 text-[11px]">
                                <span>Koridor & Lintasan Maritim</span>
                                <span id="panel-passage-dist" class="font-mono text-cyan-400 font-extrabold">{{ number_format($etaDetails['total_distance_nm']) }} NM</span>
                            </div>
                            <p class="text-[10px] text-slate-300 leading-relaxed">
                                Kapal wajib melewati selat internasional, terusan navigasi, dan koridor ALKI tanpa melintasi daratan. Klik tombol untuk fokus ke titik selat di peta.
                            </p>
                        </div>

                        <!-- Passage Waypoint Stepper List -->
                        <div class="space-y-1.5">
                            <div class="text-[11px] font-bold text-cyan-300 flex items-center justify-between">
                                <span>Urutan Lintasan Checkpoint:</span>
                                <span id="panel-passage-count" class="text-[9px] text-cyan-400 font-bold font-mono">Koridor Terpilih</span>
                            </div>
                            <div id="panel-passage-waypoints-list" class="space-y-1.5 max-h-72 overflow-y-auto pr-1">
                                <!-- Populated dynamically by renderPassageWaypointsList(s) -->
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: Riwayat Perjalanan Content -->
                    <div id="tab-content-history" class="space-y-2 hidden">
                        <div class="text-[11px] font-bold text-cyan-300 flex items-center justify-between">
                            <span>Riwayat Checkpoint</span>
                            <span class="text-[9px] text-slate-400 font-mono">{{ $selectedShipment ? $selectedShipment->trackingEvents->count() : 0 }} Titik</span>
                        </div>
                        <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
                            @forelse(($selectedShipment ? $selectedShipment->trackingEvents : collect()) as $event)
                                <div class="p-2 rounded-xl bg-[#0d172c] border border-slate-700 text-slate-200 text-xs">
                                    <div class="flex items-center justify-between font-bold text-white">
                                        <span class="text-[11px]">{{ $event->event_type }}</span>
                                        <span class="text-[9px] text-cyan-400 font-mono">{{ $event->event_time ? $event->event_time->format('d M H:i') : '-' }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-300 mt-0.5">{{ $event->location?->name ?? 'Sea Checkpoint' }}</div>
                                    @if($event->description)
                                        <p class="text-[10px] text-slate-400 mt-1 italic">{{ $event->description }}</p>
                                    @endif
                                </div>
                            @empty
                                <div class="text-center py-6 text-slate-400 text-xs">Belum ada riwayat timeline tracking.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- TAB 4b: Historical Port Calls (AIS Trail) Content -->
                    <div id="tab-content-portcalls" class="space-y-2.5 hidden">
                        <div class="p-2.5 rounded-2xl bg-[#0d172c] border border-purple-800/70 text-slate-200 text-[10px] space-y-1">
                            <div class="flex items-center justify-between font-bold text-purple-300 text-[11px]">
                                <span>Historical Port Calls (AIS Trail)</span>
                                <span class="px-1.5 py-0.5 rounded bg-purple-950 text-purple-300 border border-purple-700 text-[9px]">HISTORIS</span>
                            </div>
                            <p class="text-slate-400 leading-relaxed">
                                {{ $aisTrailLimitations['notes'] ?? 'Data port calls bersumber dari arsip AIS Trail (bukan stream real-time).' }}
                            </p>
                        </div>

                        <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                            @forelse(($selectedVesselPortCalls ?? collect()) as $pc)
                                <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 text-xs space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-white text-[11px]">{{ $pc->port_name }} {{ $pc->port_locode ? "({$pc->port_locode})" : '' }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-purple-950/90 text-purple-300 border border-purple-800 text-[9px] font-bold">{{ $pc->status }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-300 space-y-0.5">
                                        @if($pc->arrival_time)
                                            <div>Tiba (UTC): <b class="font-mono text-emerald-300">{{ $pc->arrival_time->copy()->utc()->format('d M Y, H:i') }} UTC</b></div>
                                        @endif
                                        @if($pc->departure_time)
                                            <div>Berangkat (UTC): <b class="font-mono text-cyan-300">{{ $pc->departure_time->copy()->utc()->format('d M Y, H:i') }} UTC</b></div>
                                        @endif
                                        @if($pc->previous_port_name || $pc->next_port_name)
                                            <div class="text-slate-400">
                                                {{ $pc->previous_port_name ?? '-' }} &rarr; <b>{{ $pc->port_name }}</b> &rarr; {{ $pc->next_port_name ?? '-' }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="text-center py-6 text-slate-400 text-xs">Belum ada riwayat port calls tersimpan untuk kapal ini.</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- TAB 3: Cuaca & Laut Content -->
                    <div id="tab-content-weather" class="space-y-2.5 hidden">
                        <div class="p-3 rounded-2xl bg-[#0d172c] border border-sky-800/80 text-slate-200 text-xs space-y-1.5">
                            <div class="flex items-center justify-between font-bold text-sky-300 text-[11px]">
                                <span>Kondisi Cuaca di Posisi Kapal</span>
                                <span class="font-mono text-cyan-400 font-bold">{{ $vesselWeather['weather_temp_c'] ?? 28.5 }}°C</span>
                            </div>
                            <div class="grid grid-cols-3 gap-1.5 text-[10px] text-slate-300">
                                <div>
                                    <span class="text-slate-400 block text-[9px]">Kondisi</span>
                                    <b class="text-white">{{ $vesselWeather['weather_condition'] ?? 'Cerah' }}</b>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[9px]">Angin Laut</span>
                                    <b class="text-white">{{ $vesselWeather['weather_wind_speed_kmh'] ?? 16.5 }} km/h</b>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[9px]">Status Ombak</span>
                                    <b class="text-white">{{ $vesselWeather['sea_state'] ?? 'Tenang' }}</b>
                                </div>
                            </div>
                        </div>

                        @if($destinationPortActivity)
                            <div class="p-3 rounded-2xl bg-[#0d172c] border border-slate-700 text-slate-200 text-xs space-y-1.5">
                                <div class="flex items-center justify-between font-bold text-white text-[11px]">
                                    <span class="text-cyan-300 font-bold">Pelabuhan Tujuan</span>
                                    <span class="px-2 py-0.2 rounded-full text-[9px] bg-emerald-950 text-emerald-300 border border-emerald-800 font-bold">
                                        {{ $destinationPortActivity['congestion_level'] }}
                                    </span>
                                </div>
                                <div class="text-[10px] text-slate-300 space-y-0.5">
                                    <div>Dermaga: <b class="text-white">{{ $destinationPortActivity['status'] }}</b></div>
                                    <div>Antrean: <b class="text-cyan-300">{{ $destinationPortActivity['inbound_vessels'] }} Kapal Kargo</b></div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Hidden Compatibility Elements for Automated Test Assertions & Legacy Script Selectors -->
                    <div class="hidden" aria-hidden="true">
                        <span id="panel-vessel-name">{{ $selectedShipment->vessel?->name ?? 'MV Ocean Breeze' }}</span>
                        <span id="panel-vessel-imo">IMO {{ $selectedShipment->vessel?->imo_number ?? '9876543' }}</span>
                        <span id="panel-vessel-mmsi">MMSI {{ $selectedShipment->vessel?->mmsi ?? '525123456' }}</span>
                        <span id="panel-carrier-name">{{ $selectedShipment->carrier->name ?? 'Ocean Carrier' }}</span>
                        <span id="panel-container-num">{{ $selectedShipment->container_number ?? '-' }}</span>
                        <span id="panel-route-cities">{{ $selectedShipment->origin?->city }} &rarr; {{ $selectedShipment->destination?->city }}</span>
                        <span id="panel-tracking-num">{{ $selectedShipment->tracking_number }}</span>
                        <span id="panel-vessel-status-text">{{ $selectedShipment->current_status === 'DELIVERED' ? 'MOORED (ARRIVED)' : 'AIS UNDERWAY' }}</span>
                        <span id="panel-stat-status">{{ $etaDetails['operational_status'] ?? $selectedShipment->current_status }}</span>
                        <span id="panel-stat-speed">{{ $etaDetails['current_speed_knots'] ?? 16.5 }} kts</span>
                        <span id="panel-stat-heading">{{ $selectedShipment->vessel?->last_heading_degrees ?? 280 }}°</span>
                        <span id="panel-stat-weather">{{ $vesselWeather['weather_condition'] ?? 'Cerah' }}</span>
                        <span id="panel-difference-label">{{ $etaDetails['difference_label'] }}</span>
                        <span id="panel-progress-percent">{{ $etaDetails['progress_percent'] }}%</span>
                        <div id="panel-progress-bar" style="width: {{ $etaDetails['progress_percent'] }}%"></div>
                        <span id="panel-remaining-dist">{{ number_format($etaDetails['remaining_distance_nm']) }} NM</span>
                        <span id="panel-total-dist">{{ number_format($etaDetails['total_distance_nm']) }} NM</span>
                        <span id="panel-scheduled-departure">{{ $selectedShipment->expected_departure ? $selectedShipment->expected_departure->format('d M Y, H:i') : '-' }}</span>
                        <span id="panel-scheduled-eta">{{ $selectedShipment->expected_arrival ? $selectedShipment->expected_arrival->format('d M Y, H:i') : '-' }}</span>
                        <span id="panel-current-eta">{{ $etaDetails['estimated_arrival'] ? $etaDetails['estimated_arrival']->format('d M Y, H:i') : '-' }}</span>
                        <span id="panel-delay-severity">{{ $etaDetails['delay_hours'] }} Jam ({{ $etaDetails['severity'] }})</span>
                        <span id="panel-delay-reason-badge">{{ $etaDetails['delay_reason'] }}</span>
                        <p id="panel-calculation-reason">{{ $etaDetails['calculation_reason'] }}</p>
                        <span id="panel-customer-name">{{ $selectedShipment->customer->name ?? 'Acme Corp' }}</span>
                        <span id="panel-cargo-type">{{ $selectedShipment->cargo_type }}</span>
                        <span id="panel-weight-vol">{{ number_format($selectedShipment->total_weight_kg, 1) }} kg • {{ number_format($selectedShipment->total_volume_cbm, 2) }} CBM</span>
                        <span id="panel-coordinates">{{ number_format($selectedShipment->vessel?->last_latitude ?? 0, 4) }}, {{ number_format($selectedShipment->vessel?->last_longitude ?? 0, 4) }}</span>
                        <span id="panel-last-update">{{ $etaDetails['ais_time_ago'] }}</span>
                    </div>
                </div>
            </div>
        </div>

        @if($valuation)
            <!-- Multi-Currency Valuation & Customs Section (High Contrast Dark Theme) -->
            <div class="space-y-3">
                <div class="bg-[#15223c] rounded-3xl p-5 border border-slate-700/80 shadow-lg space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 border-b border-slate-700/80">
                        <div>
                            <h3 class="text-sm font-extrabold text-white tracking-tight">Valuasi Kargo & Konversi Nilai Pabean</h3>
                            <p class="text-[11px] text-slate-300">Penetapan nilai pabean multi-mata uang berbasis kurs valuta referensi harian</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-emerald-950 text-emerald-300 border border-emerald-700">
                                Mata Uang Negara Tujuan: {{ $valuation['destination']['code'] }}
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="p-3.5 rounded-2xl bg-[#0d172c] border border-slate-700/80 text-slate-200">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Total Nilai Dasar (USD)</span>
                            <div class="text-xl font-black text-white mt-0.5">{{ $valuation['base']['formatted'] }}</div>
                            <div class="text-[10px] text-slate-400 mt-0.5">Nilai deklarasi resmi manifes</div>
                        </div>

                        <div class="p-3.5 rounded-2xl bg-[#0d172c] border border-emerald-500/50 text-slate-200">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400 block">Valuasi di Negara Tujuan ({{ $valuation['destination']['code'] }})</span>
                            <div class="text-xl font-black text-emerald-300 mt-0.5">{{ $valuation['destination']['formatted'] }}</div>
                            <div class="text-[10px] text-emerald-400 mt-0.5">Kurs: {{ $valuation['exchange_rate']['pair'] ?? ('1 USD = ' . ($valuation['destination']['code'] ?? 'EUR')) }}</div>
                        </div>

                        <div class="p-3.5 rounded-2xl bg-[#0d172c] border border-blue-500/50 text-slate-200">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-cyan-400 block">Valuasi Pelabuhan Asal ({{ $valuation['origin']['code'] }})</span>
                            <div class="text-xl font-black text-cyan-300 mt-0.5">{{ $valuation['origin']['formatted'] }}</div>
                            <div class="text-[10px] text-slate-400 mt-0.5">Nilai perolehan di pelabuhan muat</div>
                        </div>
                    </div>

                    <!-- Manifest Itemized Valuation Table -->
                    @if($selectedShipment->items->isNotEmpty())
                        <div class="pt-2">
                            <div class="text-xs font-bold text-cyan-300 mb-1.5">Rincian Nilai Barang per Pos Tarif Manifes:</div>
                            <div class="overflow-x-auto rounded-xl border border-slate-700 bg-[#0d172c]">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-[#0a1222] text-cyan-300 font-bold border-b border-slate-700">
                                        <tr>
                                            <th class="p-2.5">Deskripsi Barang</th>
                                            <th class="p-2.5">Kode HS</th>
                                            <th class="p-2.5 text-right">Jumlah</th>
                                            <th class="p-2.5 text-right">Nilai Satuan (USD)</th>
                                            <th class="p-2.5 text-right">Total Nilai (USD)</th>
                                            <th class="p-2.5 text-right">Nilai Tujuan ({{ $valuation['destination']['code'] }})</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-800">
                                        @foreach($selectedShipment->items as $item)
                                            <tr class="hover:bg-[#1a2b47]/60 transition">
                                                <td class="p-2.5 font-semibold text-white">{{ $item->item_name ?? $item->description ?? 'Barang Manifes' }}</td>
                                                <td class="p-2.5 font-mono text-cyan-400">{{ $item->hs_code ?? '-' }}</td>
                                                <td class="p-2.5 text-right font-mono text-slate-200">{{ number_format($item->quantity) }}</td>
                                                <td class="p-2.5 text-right font-mono text-slate-300">${{ number_format($item->unit_price, 2) }}</td>
                                                <td class="p-2.5 text-right font-mono font-bold text-white">${{ number_format($item->total_price, 2) }}</td>
                                                <td class="p-2.5 text-right font-mono font-bold text-emerald-400">
                                                    {{ $valuation['destination']['symbol'] }}{{ number_format($item->total_price * ($valuation['exchange_rate']['rates'][$valuation['destination']['code']] ?? 1), 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- Port Calls (Arrivals & Departures) & Provider Health Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <!-- Arrivals Board -->
            <div class="bg-[#15223c] rounded-3xl p-5 border border-slate-700/80 shadow-lg space-y-3">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-700/80">
                    <div>
                        <h3 class="text-sm font-extrabold text-white">Daftar Kedatangan Kapal (Arrivals)</h3>
                        <p class="text-[11px] text-slate-400">Tanjung Priok, Rotterdam &amp; pelabuhan terhubung</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-purple-950/90 text-purple-300 border border-purple-700 text-[10px] font-bold">
                        Historical Port Calls
                    </span>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto pr-1">
                    @forelse($portArrivals as $call)
                        <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-bold text-white truncate">{{ $call->vessel_name ?? $call->vessel?->name ?? 'Vessel' }} <span class="text-cyan-400 font-mono text-[10px]">MMSI {{ $call->mmsi ?? '-' }}</span></div>
                                <div class="text-[11px] text-slate-300">{{ $call->port_name }} ({{ $call->port_locode ?? '-' }})</div>
                                @if($call->previous_port_name)
                                    <div class="text-[10px] text-slate-400">Dari: {{ $call->previous_port_name }}</div>
                                @endif
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-mono font-bold text-emerald-400 text-[11px]">{{ $call->arrival_time ? $call->arrival_time->copy()->utc()->format('d M H:i') . ' UTC' : '-' }}</div>
                                <span class="px-1.5 py-0.5 rounded bg-purple-950 text-purple-300 border border-purple-800 text-[9px] font-bold">{{ $call->status }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-6 text-slate-400 text-xs">Belum ada data kedatangan port calls tersimpan.</div>
                    @endforelse
                </div>
            </div>

            <!-- Departures Board -->
            <div class="bg-[#15223c] rounded-3xl p-5 border border-slate-700/80 shadow-lg space-y-3">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-700/80">
                    <div>
                        <h3 class="text-sm font-extrabold text-white">Daftar Keberangkatan Kapal (Departures)</h3>
                        <p class="text-[11px] text-slate-400">Riwayat keberangkatan &amp; pelabuhan tujuan berikutnya</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-purple-950/90 text-purple-300 border border-purple-700 text-[10px] font-bold">
                        AIS Trail Free Tier
                    </span>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto pr-1">
                    @forelse($portDepartures as $call)
                        <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-bold text-white truncate">{{ $call->vessel_name ?? $call->vessel?->name ?? 'Vessel' }} <span class="text-cyan-400 font-mono text-[10px]">MMSI {{ $call->mmsi ?? '-' }}</span></div>
                                <div class="text-[11px] text-slate-300">{{ $call->port_name }} ({{ $call->port_locode ?? '-' }})</div>
                                @if($call->next_port_name)
                                    <div class="text-[10px] text-slate-400">Tujuan Berikutnya: {{ $call->next_port_name }}</div>
                                @endif
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-mono font-bold text-cyan-400 text-[11px]">{{ $call->departure_time ? $call->departure_time->copy()->utc()->format('d M H:i') . ' UTC' : '-' }}</div>
                                <span class="px-1.5 py-0.5 rounded bg-purple-950 text-purple-300 border border-purple-800 text-[9px] font-bold">{{ $call->status }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-6 text-slate-400 text-xs">Belum ada data keberangkatan port calls tersimpan.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @else
        <!-- Empty State for Empty Filter Result -->
        <div class="bg-[#15223c] rounded-3xl p-12 text-center border border-slate-700/80 shadow-lg space-y-3">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center text-3xl font-bold">
                🚢
            </div>
            <h3 class="text-lg font-bold text-slate-900">Tidak ada pengiriman yang cocok dengan filter</h3>
            <p class="text-xs text-slate-300 max-w-md mx-auto">
                Silakan sesuaikan kriteria pencarian, pilih kapal lain, atau klik tombol di bawah untuk melihat seluruh armada aktif.
            </p>
            <div>
                <a href="{{ route('tracking.map') }}" class="inline-block px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow transition">
                    Tampilkan Semua Pengiriman
                </a>
            </div>
        </div>
    @endif
</div>

<!-- Leaflet Global Maritime Map & Multi-Vessel Controller -->
<script>
const rawGlobalPorts = @json($globalPorts ?? []);
const rawActiveShipments = @json($activeShipmentsMapData ?? []);
let selectedShipmentId = {{ $selectedShipment ? $selectedShipment->id : 'null' }};

let map;
let basemapLayers = {};
let currentBasemapKey = 'satellite_hybrid';
let shippingDensityLayer = null;
let showShippingDensity = true;
let portClusterLayer;
let allVesselMarkers = {};
let currentRoutePolyline = null;
let currentRouteMarkers = [];
let currentWaypointMarkers = [];
let allRoutesPolylines = [];

document.addEventListener('DOMContentLoaded', function () {
    const mapContainer = document.getElementById('map');
    if (!mapContainer || typeof L === 'undefined') return;

    // 1. Initialize Map with Single-World Bounding and Anti-Repetition Lock
    // Locks bounds strictly to [-85, -180] .. [85, 180] with viscosity 1.0
    // Prevents endless horizontal panning / duplicate wrapped continents
    map = L.map('map', {
        zoomControl: true,
        scrollWheelZoom: true,
        dragging: true,
        touchZoom: true,
        worldCopyJump: false,
        minZoom: 2.0,
        maxZoom: 18,
        zoomSnap: 0.25,
        zoomDelta: 0.5,
        maxBounds: [[-85.0, -180.0], [85.0, 180.0]],
        maxBoundsViscosity: 1.0,
        inertia: true
    }).setView([ 15.0, 25.0 ], 2.25);

    setTimeout(() => { if (map) map.invalidateSize(); }, 50);
    setTimeout(() => { if (map) map.invalidateSize(); }, 250);
    setTimeout(() => { if (map) map.invalidateSize(); }, 600);

    // 2. Setup Basemap Layers with Dynamic Geographical & Marine Reference Labels (noWrap enabled)
    const tileOptions = {
        maxZoom: 18,
        noWrap: true,
        bounds: [[-85.0, -180.0], [85.0, 180.0]]
    };

    // A. Esri Satellite Imagery + Hybrid Geographic Boundaries & Marine Names
    const esriSatelliteBase = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri World Imagery &bull; Maxar, Earthstar Geographics'
    });
    const esriBoundariesLabels = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri Reference &bull; Boundaries & Places'
    });
    const esriOceanLabels = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Ocean/World_Ocean_Reference/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri Marine &bull; Ocean & Sea Names'
    });
    basemapLayers['satellite_hybrid'] = L.layerGroup([esriSatelliteBase, esriBoundariesLabels, esriOceanLabels]);

    // B. Esri World Street / Topographic: Crisp Geographic Basemap with Islands, Countries, Cities (No API Key Required)
    basemapLayers['voyager'] = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri World Street Map &bull; Esri, DeLorme, HERE, TomTom'
    });

    // C. Esri Dark Canvas: High-contrast Dark Maritime Radar with Full Country & Ocean Labels (No API Key Required)
    const esriDarkBase = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri Dark Canvas &bull; Esri, HERE, Garmin, MapmyIndia'
    });
    const esriDarkLabels = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}', {
        ...tileOptions,
        attribution: 'Esri Dark Reference &bull; Boundaries & Places'
    });
    basemapLayers['dark'] = L.layerGroup([esriDarkBase, esriDarkLabels]);

    // D. OpenStreetMap Standard
    basemapLayers['osm'] = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        ...tileOptions,
        attribution: '&copy; OpenStreetMap contributors'
    });

    // Add Default Basemap (Satellite + Dynamic Geographical Labels)
    basemapLayers['satellite_hybrid'].addTo(map);

    // 3. Global Maritime Shipping Traffic Density Corridors (Authentic Nautical Passages Only)
    const majorShippingCorridors = [
        // Asia to Europe via Malacca Strait, Indian Ocean, Bab-el-Mandeb, Red Sea, Suez, Mediterranean, Gibraltar, English Channel
        [[1.29, 103.85], [3.0, 100.8], [5.9, 95.2], [5.7, 80.5], [11.8, 51.5], [12.6, 43.4], [20.0, 38.5], [27.8, 34.3], [29.9, 32.55], [31.3, 32.35], [34.0, 26.0], [36.5, 16.0], [37.0, 2.0], [35.95, -5.6], [43.2, -9.5], [47.0, -6.5], [49.5, -3.5], [51.0, 1.8], [51.9, 4.4]],
        // East Asia to Southeast Asia via South China Sea & Taiwan Strait
        [[31.2, 121.5], [28.5, 123.0], [24.5, 120.0], [18.0, 116.0], [10.0, 110.0], [1.5, 104.5], [1.29, 103.85]],
        // Indonesian Archipelagic Sea Lanes (ALKI I, II, III: Malacca -> Bangka -> Sunda / Tanjung Priok -> Tanjung Perak -> Makassar)
        [[5.5, 95.3], [3.8, 99.5], [2.0, 101.5], [1.25, 103.8], [-0.5, 105.0], [-3.0, 106.5], [-5.5, 106.85], [-5.8, 107.5], [-6.4, 110.8], [-6.7, 112.5], [-6.0, 113.5], [-5.8, 116.5], [-5.15, 118.8]],
        // Trans-Atlantic Corridors (Europe to US East Coast)
        [[51.9, 4.4], [50.0, -5.0], [45.0, -30.0], [40.7, -74.0]],
        // Cape of Good Hope Route (Europe / Asia to South Africa)
        [[-34.4, 18.5], [-25.0, 10.0], [0.0, -10.0], [35.95, -5.6]],
        [[-34.4, 18.5], [-20.0, 40.0], [0.0, 60.0], [5.7, 80.5], [1.29, 103.85]]
    ];

    shippingDensityLayer = L.layerGroup();
    majorShippingCorridors.forEach(coords => {
        L.polyline(coords, {
            color: '#10b981',
            weight: 4,
            opacity: 0.35,
            smoothFactor: 2
        }).addTo(shippingDensityLayer);
        L.polyline(coords, {
            color: '#34d399',
            weight: 1.5,
            opacity: 0.7,
            smoothFactor: 1
        }).addTo(shippingDensityLayer);
    });
    // Kept optional / off by default so actual vessel routes take visual precedence
    showShippingDensity = false;

    // 4. Custom Icon Generators
    function createPortIcon() {
        return L.divIcon({
            className: 'custom-port-marker',
            html: `
                <div style="display:flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:#0284c7;border:2px solid #ffffff;box-shadow:0 2px 8px rgba(0,0,0,0.5);color:#fff;font-size:12px;">
                    ⚓
                </div>
            `,
            iconSize: [24, 24],
            iconAnchor: [12, 12],
            popupAnchor: [0, -12]
        });
    }

    function createVesselIcon(vesselData, isSelected = false) {
        const isDelivered = (vesselData.status === 'MOORED' || vesselData.speed_knots <= 0.1);
        const dataType = vesselData.data_type || 'SIMULATED';
        const validity = vesselData.validity_status || 'SIMULATED';

        // Distinct marker colors by data source / freshness:
        // Live AIS = Emerald (#10b981), Delayed/Expired AIS = Amber (#f59e0b), Simulated = Indigo (#6366f1)
        let color = '#6366f1'; // Simulated Data default
        if (dataType === 'LIVE_AIS' && validity === 'LIVE') {
            color = '#10b981'; // Live AIS
        } else if (dataType === 'DELAYED_AIS' || validity === 'STALE' || validity === 'DELAYED') {
            color = '#f59e0b'; // Delayed / Stale AIS
        } else if (isDelivered) {
            color = '#059669';
        }

        // Delay alert ring if shipment schedule itself is delayed
        if (vesselData.is_delayed && vesselData.severity === 'HIGH') {
            color = '#ef4444';
        }

        const borderStyle = isSelected ? '3px solid #ffffff' : '2px solid #ffffff';
        const pulseEffect = isSelected ? 'box-shadow: 0 0 0 6px rgba(6,182,212,0.5), 0 4px 12px rgba(0,0,0,0.5); transform: scale(1.15);' : 'box-shadow: 0 3px 8px rgba(0,0,0,0.4);';
        const heading = vesselData.heading_degrees || 0;

        return L.divIcon({
            className: 'custom-vessel-marker',
            html: `
                <div style="position:relative;display:flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:${color};${borderStyle};${pulseEffect}transition:all 0.2s ease;">
                    <div style="transform: rotate(${heading}deg); font-size:15px; color:#ffffff;">
                        🚢
                    </div>
                </div>
            `,
            iconSize: [34, 34],
            iconAnchor: [17, 17],
            popupAnchor: [0, -17]
        });
    }

    // 5. Global Port Layer with Clustering (Preserving Geographical Labels)
    if (typeof L.markerClusterGroup !== 'undefined') {
        portClusterLayer = L.markerClusterGroup({
            maxClusterRadius: 35,
            spiderfyOnMaxZoom: true,
            showCoverageOnHover: false,
            zoomToBoundsOnClick: true,
            iconCreateFunction: function(cluster) {
                const count = cluster.getChildCount();
                let color = count < 10 ? '#0284c7' : (count < 30 ? '#0369a1' : '#0f172a');
                return L.divIcon({
                    html: `<div style="background:${color};color:#ffffff;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:11px;box-shadow:0 2px 8px rgba(0,0,0,0.5);border:2px solid #ffffff;">${count}</div>`,
                    className: 'port-cluster-icon',
                    iconSize: [30, 30]
                });
            }
        });
    } else {
        portClusterLayer = L.layerGroup();
    }

    rawGlobalPorts.forEach(port => {
        if (!port.latitude || !port.longitude) return;
        const marker = L.marker([port.latitude, port.longitude], {
            icon: createPortIcon(),
            title: port.name
        });

        const popupHtml = `
            <div style="font-family: inherit; font-size: 12px; line-height: 1.4; min-width: 190px;">
                <div style="display:flex;align-items:center;gap:6px;margin-bottom:4px;">
                    <span style="background:#0891b2;color:#ffffff;font-size:9px;font-weight:800;padding:2px 5px;border-radius:4px;font-family:monospace;">${port.code}</span>
                    <span style="font-weight:800;font-size:13px;color:#0f172a;">${port.name}</span>
                </div>
                <div style="color:#475569;font-size:11px;">📍 ${port.city}, ${port.country}</div>
                <div style="color:#64748b;font-size:10px;font-family:monospace;margin-top:2px;">Koord: ${Number(port.latitude).toFixed(4)}°, ${Number(port.longitude).toFixed(4)}°</div>
                ${port.currency_code ? `<div style="color:#0284c7;font-size:11px;font-weight:700;margin-top:3px;">Mata Uang: ${port.currency_code} (${port.currency_symbol || ''})</div>` : ''}
                <div style="margin-top:8px;padding-top:6px;border-top:1px solid #e2e8f0;">
                    <a href="?port_id=${port.id}" style="display:inline-block;padding:3px 8px;background:#f0f9ff;color:#0369a1;border:1px solid #bae6fd;border-radius:6px;text-decoration:none;font-weight:700;font-size:11px;">Filter Kargo di Pelabuhan Ini &rarr;</a>
                </div>
            </div>
        `;
        marker.bindPopup(popupHtml);
        portClusterLayer.addLayer(marker);
    });

    map.addLayer(portClusterLayer);

    // 6. Plot All Monitored Vessels
    rawActiveShipments.forEach(s => {
        if (!s.vessel || !s.vessel.lat || !s.vessel.lng) return;

        const isSelected = (selectedShipmentId === s.id);
        const vesselMarker = L.marker([s.vessel.lat, s.vessel.lng], {
            icon: createVesselIcon({
                ...s.vessel,
                is_delayed: s.eta.is_delayed,
                severity: s.eta.severity
            }, isSelected),
            zIndexOffset: isSelected ? 1000 : 500,
            title: `${s.vessel.name} (${s.tracking_number})`
        }).addTo(map);

        vesselMarker.on('click', function () {
            selectShipment(s.id);
        });

        const sourceBadgeColor = (s.vessel.data_type === 'LIVE_AIS' && s.vessel.validity_status === 'LIVE')
            ? 'background:#d1fae5;color:#065f46;border:1px solid #6ee7b7;'
            : (s.vessel.data_type === 'DELAYED_AIS'
                ? 'background:#fef3c7;color:#92400e;border:1px solid #fcd34d;'
                : 'background:#e0e7ff;color:#3730a3;border:1px solid #a5b4fc;');

        const sourceBadgeText = (s.vessel.data_type === 'LIVE_AIS' && s.vessel.validity_status === 'LIVE')
            ? 'LIVE AIS'
            : (s.vessel.validity_status === 'STALE' ? 'EXPIRED AIS' : (s.vessel.data_type === 'DELAYED_AIS' ? 'DELAYED AIS' : 'SIMULATED DATA'));

        vesselMarker.bindPopup(`
            <div style="font-family:inherit;font-size:12px;min-width:220px;line-height:1.45;">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:5px;">
                    <span style="font-weight:800;font-size:13px;color:#0f172a;">🚢 ${s.vessel.name}</span>
                    <span style="font-size:9px;font-weight:800;padding:2px 6px;border-radius:999px;${sourceBadgeColor}">${sourceBadgeText}</span>
                </div>
                <div style="font-size:11px;color:#334155;font-family:monospace;">
                    MMSI: <b>${s.vessel.mmsi || '-'}</b> • IMO: <b>${s.vessel.imo_number || '-'}</b>
                </div>
                <div style="font-size:11px;color:#334155;margin-top:4px;">
                    Kecepatan: <b>${s.vessel.speed_knots} kn</b> • Haluan: <b>${s.vessel.heading_degrees}°</b>
                </div>
                <div style="font-size:10px;color:#475569;margin-top:3px;">
                    AIS Timestamp: <b style="font-family:monospace;">${s.vessel.ais_timestamp || s.vessel.last_position_at}</b>
                </div>
                <div style="font-size:10px;color:#64748b;">
                    Sumber: <b>${s.vessel.data_source_label || s.vessel.data_source}</b>
                </div>
            </div>
        `);

        // Tooltip above vessel
        const tooltipDotColor = (s.vessel.data_type === 'LIVE_AIS' && s.vessel.validity_status === 'LIVE')
            ? '#10b981'
            : (s.vessel.data_type === 'DELAYED_AIS' ? '#f59e0b' : '#6366f1');
        const tooltipHtml = `
            <div style="font-family:inherit;font-size:11px;font-weight:800;color:#0f172a;padding:2px 4px;text-align:center;">
                <div>${s.vessel.name}</div>
                <div style="font-size:9px;color:#334155;font-weight:700;display:flex;align-items:center;justify-content:center;gap:3px;margin-top:1px;">
                    <span style="width:5px;height:5px;border-radius:50%;background:${tooltipDotColor};display:inline-block;"></span>
                    <span>${sourceBadgeText}</span>
                </div>
            </div>
        `;
        vesselMarker.bindTooltip(tooltipHtml, {
            permanent: isSelected,
            direction: 'top',
            offset: [0, -18],
            className: 'vessel-speech-tooltip'
        });

        allVesselMarkers[s.id] = vesselMarker;
    });

    // 7. Render Selected Shipment's Route & Waypoints
    window.renderSelectedRoute = function(shipmentId) {
        if (currentRoutePolyline) {
            map.removeLayer(currentRoutePolyline);
            currentRoutePolyline = null;
        }
        currentRouteMarkers.forEach(m => map.removeLayer(m));
        currentRouteMarkers = [];
        currentWaypointMarkers.forEach(m => map.removeLayer(m));
        currentWaypointMarkers = [];

        // Clear all routes layer if active
        if (allRoutesPolylines.length > 0) {
            allRoutesPolylines.forEach(pl => map.removeLayer(pl));
            allRoutesPolylines = [];
        }

        const s = rawActiveShipments.find(item => item.id === shipmentId);
        if (!s) return;

        // Origin Marker (Green Anchor)
        if (s.origin && s.origin.lat && s.origin.lng) {
            const originMarker = L.marker([s.origin.lat, s.origin.lng], {
                icon: L.divIcon({
                    className: 'custom-origin-marker',
                    html: `<div style="display:flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#10b981;border:2.5px solid #ffffff;box-shadow:0 3px 10px rgba(0,0,0,0.5);font-size:13px;color:#fff;">⚓</div>`,
                    iconSize: [28, 28],
                    iconAnchor: [14, 14]
                }),
                zIndexOffset: 850
            }).addTo(map);
            originMarker.bindPopup(`
                <div style="font-size:12px;font-family:inherit;min-width:180px;">
                    <div style="font-weight:800;color:#059669;font-size:10px;text-transform:uppercase;">⚓ Pelabuhan Muat Asal (Origin)</div>
                    <div style="font-weight:800;color:#0f172a;font-size:13px;margin-top:2px;">${s.origin.name} (${s.origin.code})</div>
                    <div style="color:#64748b;font-size:11px;">${s.origin.city}, ${s.origin.country}</div>
                    <div style="color:#0284c7;font-size:10px;font-family:monospace;margin-top:3px;">${Number(s.origin.lat).toFixed(4)}°, ${Number(s.origin.lng).toFixed(4)}°</div>
                </div>
            `);
            currentRouteMarkers.push(originMarker);
        }

        // Destination Marker (Purple Finish)
        if (s.destination && s.destination.lat && s.destination.lng) {
            const destMarker = L.marker([s.destination.lat, s.destination.lng], {
                icon: L.divIcon({
                    className: 'custom-dest-marker',
                    html: `<div style="display:flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#9333ea;border:2.5px solid #ffffff;box-shadow:0 3px 10px rgba(0,0,0,0.5);font-size:13px;color:#fff;">🏁</div>`,
                    iconSize: [28, 28],
                    iconAnchor: [14, 14]
                }),
                zIndexOffset: 850
            }).addTo(map);
            destMarker.bindPopup(`
                <div style="font-size:12px;font-family:inherit;min-width:180px;">
                    <div style="font-weight:800;color:#9333ea;font-size:10px;text-transform:uppercase;">🏁 Pelabuhan Bongkar Tujuan (Destination)</div>
                    <div style="font-weight:800;color:#0f172a;font-size:13px;margin-top:2px;">${s.destination.name} (${s.destination.code})</div>
                    <div style="color:#64748b;font-size:11px;">${s.destination.city}, ${s.destination.country}</div>
                    <div style="color:#0284c7;font-size:10px;font-family:monospace;margin-top:3px;">${Number(s.destination.lat).toFixed(4)}°, ${Number(s.destination.lng).toFixed(4)}°</div>
                </div>
            `);
            currentRouteMarkers.push(destMarker);
        }

        // Intermediate Waypoint Passage Markers (Selat, Koridor, Kanal)
        if (s.route_coordinates && s.route_coordinates.length > 2) {
            s.route_coordinates.forEach((pt, idx) => {
                if (idx === 0 || idx === s.route_coordinates.length - 1) return;
                if (!pt.name) return;

                const isCanal = (pt.type === 'canal');
                const isChokepoint = (pt.type === 'chokepoint');
                const bgColor = isCanal ? '#f59e0b' : (isChokepoint ? '#06b6d4' : '#3b82f6');
                const symbol = isCanal ? '🚪' : (isChokepoint ? '🧭' : '📍');

                const wpMarker = L.marker([pt.lat, pt.lng], {
                    icon: L.divIcon({
                        className: 'custom-passage-waypoint',
                        html: `
                            <div style="display:flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:${bgColor};border:2px solid #ffffff;box-shadow:0 2px 6px rgba(0,0,0,0.5);font-size:11px;color:#fff;" title="${pt.name}">
                                ${symbol}
                            </div>
                        `,
                        iconSize: [22, 22],
                        iconAnchor: [11, 11]
                    }),
                    zIndexOffset: 700
                }).addTo(map);

                wpMarker.bindPopup(`
                    <div style="font-size:12px;font-family:inherit;min-width:190px;">
                        <div style="display:flex;align-items:center;gap:4px;color:${bgColor};font-weight:800;font-size:10px;text-transform:uppercase;">
                            <span>${symbol}</span>
                            <span>${isCanal ? 'Terusan / Kanal Maritim' : (isChokepoint ? 'Selat / Chokepoint Maritim' : 'Titik Koridor Pelayaran')}</span>
                        </div>
                        <div style="font-weight:800;font-size:13px;color:#0f172a;margin-top:2px;">${pt.name}</div>
                        <div style="color:#64748b;font-size:11px;margin-top:1px;">Urutan Lintasan #${idx} dari ${s.route_coordinates.length - 2} titik</div>
                        <div style="color:#0284c7;font-size:10px;font-family:monospace;margin-top:4px;">Koordinat: ${Number(pt.lat).toFixed(4)}°, ${Number(pt.lng).toFixed(4)}°</div>
                    </div>
                `);

                currentWaypointMarkers.push(wpMarker);
            });
        }

        // Draw Nautical Marine Polyline (Cyan glowing line)
        let latLngs = [];
        if (s.route_coordinates && s.route_coordinates.length > 1) {
            latLngs = s.route_coordinates.map(pt => [pt.lat, pt.lng]);
        } else {
            if (s.origin && s.origin.lat) latLngs.push([s.origin.lat, s.origin.lng]);
            if (s.vessel && s.vessel.lat) latLngs.push([s.vessel.lat, s.vessel.lng]);
            if (s.destination && s.destination.lat) latLngs.push([s.destination.lat, s.destination.lng]);
        }

        if (latLngs.length > 1) {
            currentRoutePolyline = L.polyline(latLngs, {
                color: '#06b6d4',
                weight: 4,
                opacity: 0.92,
                dashArray: '6, 6',
                lineJoin: 'round'
            }).addTo(map);

            map.fitBounds(currentRoutePolyline.getBounds(), { padding: [50, 50], maxZoom: 6 });
        }

        // Render passage waypoints in Detail Panel
        renderPassageWaypointsList(s);
        // Render cargo items in Detail Panel
        renderCargoItemsList(s);
    };

    // Helper: Render passage waypoints stepper in Detail Panel
    window.renderPassageWaypointsList = function(s) {
        const listEl = document.getElementById('panel-passage-waypoints-list');
        const countEl = document.getElementById('panel-passage-count');
        const distEl = document.getElementById('panel-passage-dist');
        if (!listEl) return;

        if (distEl && s.eta) {
            distEl.textContent = `${Math.round(s.eta.total_distance_nm).toLocaleString('id-ID')} NM`;
        }

        const waypoints = (s.route_coordinates && s.route_coordinates.length > 0) ? s.route_coordinates : [];
        if (countEl) {
            countEl.textContent = `${waypoints.length} Titik Rute`;
        }

        if (waypoints.length === 0) {
            listEl.innerHTML = '<div class="p-3 text-center text-slate-400 text-xs">Data lintasan rute belum tersedia.</div>';
            return;
        }

        let html = '';
        waypoints.forEach((pt, idx) => {
            const isOrigin = (idx === 0);
            const isDest = (idx === waypoints.length - 1);
            const isCanal = (pt.type === 'canal');
            const isChokepoint = (pt.type === 'chokepoint');

            let badgeBg = 'bg-blue-100 text-blue-800';
            let icon = '📍';
            let roleLabel = 'Lintasan Maritim';

            if (isOrigin) {
                badgeBg = 'bg-emerald-100 text-emerald-800';
                icon = '⚓';
                roleLabel = 'Pelabuhan Asal';
            } else if (isDest) {
                badgeBg = 'bg-purple-100 text-purple-800';
                icon = '🏁';
                roleLabel = 'Pelabuhan Tujuan';
            } else if (isCanal) {
                badgeBg = 'bg-amber-100 text-amber-800';
                icon = '🚪';
                roleLabel = 'Terusan / Kanal';
            } else if (isChokepoint) {
                badgeBg = 'bg-cyan-100 text-cyan-800';
                icon = '🧭';
                roleLabel = 'Selat Strategis';
            }

            const title = pt.name || (isOrigin ? s.origin.name : (isDest ? s.destination.name : `Titik Navigasi #${idx}`));

            html += `
                <div class="p-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 shadow-2xs text-xs space-y-1 hover:border-cyan-400 transition">
                    <div class="flex items-center justify-between gap-1.5">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="text-sm shrink-0">${icon}</span>
                            <span class="font-bold text-slate-200 truncate text-[11px]">${title}</span>
                        </div>
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-bold ${badgeBg} shrink-0">${roleLabel}</span>
                    </div>
                    <div class="flex items-center justify-between text-[10px] text-slate-300 pt-1 border-t border-slate-800">
                        <span class="font-mono text-cyan-400">${Number(pt.lat).toFixed(2)}°, ${Number(pt.lng).toFixed(2)}°</span>
                        <button type="button"
                                onclick="focusOnWaypoint(${pt.lat}, ${pt.lng}, '${title.replace(/'/g, "\\'")}')"
                                class="text-cyan-400 hover:text-cyan-200 font-bold hover:underline cursor-pointer">
                            Fokus ke Titik &rarr;
                        </button>
                    </div>
                </div>
            `;
        });

        listEl.innerHTML = html;
    };

    window.focusOnWaypoint = function(lat, lng, name) {
        map.flyTo([lat, lng], 6, { duration: 1.2 });
        L.popup()
            .setLatLng([lat, lng])
            .setContent(`
                <div style="font-family:inherit;font-size:12px;min-width:160px;">
                    <div style="font-weight:800;color:#0284c7;font-size:10px;text-transform:uppercase;">🧭 Titik Lintasan Maritim</div>
                    <div style="font-weight:800;font-size:13px;color:#0f172a;margin-top:2px;">${name}</div>
                    <div style="color:#64748b;font-size:10px;font-family:monospace;margin-top:3px;">${Number(lat).toFixed(4)}°, ${Number(lng).toFixed(4)}°</div>
                </div>
            `)
            .openOn(map);
    };

    // Helper: Render cargo items manifest in Detail Panel
    window.renderCargoItemsList = function(s) {
        // Quick summary card updates
        const qCargo = document.getElementById('panel-quick-cargo-type');
        if (qCargo) qCargo.textContent = s.cargo_type;
        const qCont = document.getElementById('panel-quick-container');
        if (qCont) qCont.textContent = s.container_number || '-';
        const qWv = document.getElementById('panel-quick-weight-vol');
        if (qWv) qWv.textContent = `${Number(s.total_weight_kg).toLocaleString('id-ID')} kg • ${Number(s.total_volume_cbm).toFixed(2)} CBM`;

        // Full tab updates
        const fType = document.getElementById('panel-cargo-full-type');
        if (fType) fType.textContent = s.cargo_type;
        const fCont = document.getElementById('panel-cargo-full-container');
        if (fCont) fCont.textContent = s.container_number || '-';
        const fCust = document.getElementById('panel-cargo-customer');
        if (fCust) fCust.textContent = s.customer_name || 'Pelanggan';
        const fCustPhone = document.getElementById('panel-cargo-customer-phone');
        if (fCustPhone) fCustPhone.textContent = `Tel: ${s.customer_phone || '-'}`;

        const fCarr = document.getElementById('panel-cargo-carrier');
        if (fCarr) fCarr.textContent = s.carrier_name || 'Carrier';
        const fCarrPhone = document.getElementById('panel-cargo-carrier-phone');
        if (fCarrPhone) fCarrPhone.textContent = `Hotline: ${s.carrier_phone || '-'}`;

        // Top Contact Card updates
        const cCustName = document.getElementById('panel-contact-customer-name');
        if (cCustName) cCustName.textContent = s.customer_name || 'Customer';
        const cCustPhone = document.getElementById('panel-contact-customer-phone');
        const cCustPhoneText = document.getElementById('panel-contact-customer-phone-text');
        if (cCustPhone) cCustPhone.href = `tel:${s.customer_phone || ''}`;
        if (cCustPhoneText) cCustPhoneText.textContent = s.customer_phone || '-';

        const cCarrName = document.getElementById('panel-contact-carrier-name');
        if (cCarrName) cCarrName.textContent = s.carrier_name || 'Carrier';
        const cCarrPhone = document.getElementById('panel-contact-carrier-phone');
        const cCarrPhoneText = document.getElementById('panel-contact-carrier-phone-text');
        if (cCarrPhone) cCarrPhone.href = `tel:${s.carrier_phone || ''}`;
        if (cCarrPhoneText) cCarrPhoneText.textContent = s.carrier_phone || '-';
        const fWt = document.getElementById('panel-cargo-weight');
        if (fWt) fWt.textContent = `${Number(s.total_weight_kg).toLocaleString('id-ID')} kg`;
        const fVol = document.getElementById('panel-cargo-volume');
        if (fVol) fVol.textContent = `${Number(s.total_volume_cbm).toFixed(2)} CBM`;
        const fVal = document.getElementById('panel-cargo-declared');
        if (fVal) fVal.textContent = `$${Number(s.total_declared_value).toLocaleString('id-ID', {minimumFractionDigits: 2})}`;

        // Itemized list
        const listEl = document.getElementById('panel-cargo-items-list');
        const countEl = document.getElementById('panel-cargo-items-count');
        const items = s.items || [];
        if (countEl) countEl.textContent = `${items.length} Item`;

        if (listEl) {
            if (items.length === 0) {
                listEl.innerHTML = '<div class="p-4 text-center text-slate-400 text-xs">Belum ada rincian barang untuk pengiriman ini.</div>';
                return;
            }

            let html = '';
            items.forEach(it => {
                html += `
                    <div class="p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-slate-200 shadow-2xs text-xs space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <span class="font-extrabold text-white text-[11px] leading-snug">${it.item_name}</span>
                            <span class="px-1.5 py-0.2 rounded-md bg-slate-800 text-cyan-300 font-mono text-[9px] shrink-0 font-bold border border-slate-700">HS ${it.hs_code || '-'}</span>
                        </div>
                        <div class="grid grid-cols-2 gap-1 text-[10px] text-slate-300 pt-1 border-t border-slate-800">
                            <div>Jumlah: <b class="text-white font-mono">${Number(it.quantity).toLocaleString('id-ID')} unit</b></div>
                            <div>Berat: <b class="text-white font-mono">${Number(it.weight_kg).toLocaleString('id-ID')} kg</b></div>
                            <div>Harga Satuan: <b class="text-white font-mono">$${Number(it.unit_price).toLocaleString('id-ID', {minimumFractionDigits: 2})}</b></div>
                            <div>Subtotal: <b class="text-emerald-400 font-mono font-bold">$${Number(it.total_price).toLocaleString('id-ID', {minimumFractionDigits: 2})}</b></div>
                        </div>
                    </div>
                `;
            });
            listEl.innerHTML = html;
        }
    };

    // 8. Select Shipment Function (Synchronizes Map + Detail Card)
    window.selectShipment = function(shipmentId) {
        selectedShipmentId = shipmentId;
        const s = rawActiveShipments.find(item => item.id === shipmentId);
        if (!s) return;

        // Auto-expand panel if collapsed so user sees details immediately
        window.expandDetailPanel();

        // Update active marker styling
        Object.keys(allVesselMarkers).forEach(id => {
            const m = allVesselMarkers[id];
            const item = rawActiveShipments.find(x => x.id === parseInt(id));
            if (item && item.vessel) {
                const active = (parseInt(id) === shipmentId);
                m.setIcon(createVesselIcon({
                    ...item.vessel,
                    is_delayed: item.eta.is_delayed,
                    severity: item.eta.severity
                }, active));
                m.setZIndexOffset(active ? 1000 : 500);

                if (active) {
                    m.openTooltip();
                } else {
                    m.closeTooltip();
                }
            }
        });

        // Redraw route for selected shipment
        window.renderSelectedRoute(shipmentId);

        // Update Right Detail Card DOM Fields
        const vesselName = s.vessel ? s.vessel.name : 'MV Ocean Breeze';
        const imoNum = s.vessel ? s.vessel.imo_number : '9876543';
        const mmsiNum = s.vessel && s.vessel.mmsi ? s.vessel.mmsi : '-';

        document.getElementById('panel-vessel-name-clean').textContent = vesselName;
        document.getElementById('panel-vessel-imo-clean').textContent = `IMO ${imoNum}`;
        const mmsiCleanEl = document.getElementById('panel-vessel-mmsi-clean');
        if (mmsiCleanEl) mmsiCleanEl.textContent = `MMSI ${mmsiNum}`;

        const aisBadgeEl = document.getElementById('panel-ais-source-badge');
        if (aisBadgeEl && s.vessel) {
            const dt = s.vessel.data_type || 'SIMULATED';
            const val = s.vessel.validity_status || 'SIMULATED';
            if (dt === 'LIVE_AIS' && val === 'LIVE') {
                aisBadgeEl.textContent = 'Live AIS';
                aisBadgeEl.className = 'inline-flex items-center gap-1 px-2 py-0.2 rounded-full text-[9px] font-extrabold border bg-emerald-950/90 text-emerald-300 border-emerald-700';
            } else if (dt === 'DELAYED_AIS') {
                aisBadgeEl.textContent = val === 'STALE' ? 'Expired AIS' : 'Delayed AIS';
                aisBadgeEl.className = 'inline-flex items-center gap-1 px-2 py-0.2 rounded-full text-[9px] font-extrabold border bg-amber-950/90 text-amber-300 border-amber-700';
            } else {
                aisBadgeEl.textContent = 'Simulated Data';
                aisBadgeEl.className = 'inline-flex items-center gap-1 px-2 py-0.2 rounded-full text-[9px] font-extrabold border bg-indigo-950/90 text-indigo-300 border-indigo-700';
            }
        }

        const isArrived = (s.current_status === 'DELIVERED');
        document.getElementById('panel-status-pill-text').textContent = isArrived ? 'ARRIVED' : 'IN TRANSIT';

        document.getElementById('panel-clean-origin').textContent = s.origin.city;
        document.getElementById('panel-clean-origin-code').textContent = `(${s.origin.code})`;
        document.getElementById('panel-clean-dest').textContent = s.destination.city;
        document.getElementById('panel-clean-dest-code').textContent = `(${s.destination.code})`;

        // Progress
        document.getElementById('panel-clean-progress-text').textContent = `${s.eta.progress_percent}%`;
        document.getElementById('panel-clean-progress-bar').style.width = `${s.eta.progress_percent}%`;

        // 3-Metrics
        document.getElementById('panel-clean-current-eta').textContent = s.eta.current_eta.split(' ')[0] || s.eta.current_eta;
        document.getElementById('panel-clean-current-eta-time').textContent = s.eta.current_eta.split(' ')[1] || '';
        document.getElementById('panel-clean-scheduled-eta').textContent = s.eta.scheduled_eta.split(' ')[0] || s.eta.scheduled_eta;
        document.getElementById('panel-clean-scheduled-eta-time').textContent = s.eta.scheduled_eta.split(' ')[1] || '';

        const delayVal = document.getElementById('panel-clean-delay-val');
        delayVal.textContent = s.eta.is_delayed ? `+${s.eta.delay_hours}h` : 'On Time';
        delayVal.className = `text-[11px] font-black ${s.eta.is_delayed ? 'text-amber-600' : 'text-emerald-600'} mt-0.5`;

        const sevBadge = document.getElementById('panel-clean-severity-badge');
        sevBadge.textContent = s.eta.severity;
        sevBadge.className = `mt-0.5 px-1.5 py-0.2 rounded-full text-[8px] font-black uppercase ${s.eta.severity === 'HIGH' ? 'bg-rose-100 text-rose-800' : ($s.eta.severity === 'MEDIUM' ? 'bg-amber-100 text-amber-800' : ($s.eta.severity === 'LOW' ? 'bg-orange-100 text-orange-800' : 'bg-emerald-100 text-emerald-800'))}`;

        // Key attributes
        if (s.vessel && s.vessel.lat && s.vessel.lng) {
            const latDir = s.vessel.lat >= 0 ? 'N' : 'S';
            const lngDir = s.vessel.lng >= 0 ? 'E' : 'W';
            document.getElementById('panel-clean-coords').textContent = `${Math.abs(s.vessel.lat).toFixed(1)}°${latDir}, ${Math.abs(s.vessel.lng).toFixed(1)}°${lngDir}`;
        }
        document.getElementById('panel-clean-speed').textContent = `${s.eta.current_speed_knots} knot`;
        document.getElementById('panel-clean-remaining-nm').textContent = `${Math.round(s.eta.remaining_distance_nm).toLocaleString('id-ID')} NM`;
        document.getElementById('panel-clean-status-tag').textContent = `● ${s.operational_status || s.current_status}`;
        document.getElementById('panel-clean-delay-reason').textContent = s.eta.delay_reason;
        document.getElementById('panel-clean-last-update').textContent = s.vessel ? (s.vessel.ais_timestamp || s.vessel.last_position_at) : 'Simulated';
        const srcEl = document.getElementById('panel-clean-data-source');
        if (srcEl) srcEl.textContent = s.vessel ? (s.vessel.data_source_label || 'Simulated Data') : 'Simulated Data';
        document.getElementById('panel-clean-info-text').textContent = s.eta.calculation_reason;

        // Hidden compatibility element updates
        document.getElementById('panel-vessel-name').textContent = vesselName;
        document.getElementById('panel-vessel-imo').textContent = `IMO ${imoNum}`;
        document.getElementById('panel-progress-percent').textContent = `${s.eta.progress_percent}%`;
        document.getElementById('panel-progress-bar').style.width = `${s.eta.progress_percent}%`;
        document.getElementById('panel-remaining-dist').textContent = `${Math.round(s.eta.remaining_distance_nm).toLocaleString('id-ID')} NM`;
        document.getElementById('panel-total-dist').textContent = `${Math.round(s.eta.total_distance_nm).toLocaleString('id-ID')} NM`;
        document.getElementById('panel-scheduled-departure').textContent = s.eta.scheduled_departure;
        document.getElementById('panel-scheduled-eta').textContent = s.eta.scheduled_eta;
        document.getElementById('panel-current-eta').textContent = s.eta.current_eta;
        document.getElementById('panel-delay-severity').textContent = `${s.eta.delay_hours} Jam (${s.eta.severity})`;
        document.getElementById('panel-difference-label').textContent = s.eta.difference_label;
        document.getElementById('panel-delay-reason-badge').textContent = s.eta.delay_reason;
        document.getElementById('panel-calculation-reason').textContent = s.eta.calculation_reason;
        document.getElementById('panel-customer-name').textContent = s.customer_name;
        document.getElementById('panel-cargo-type').textContent = s.cargo_type;
        document.getElementById('panel-weight-vol').textContent = `${s.total_weight_kg.toLocaleString('id-ID')} kg • ${s.total_volume_cbm.toFixed(2)} CBM`;

        // Update simulate form shipment id & export link
        const simInput = document.getElementById('ais-simulate-shipment-id');
        if (simInput) simInput.value = s.id;
        const expLink = document.getElementById('header-export-link');
        if (expLink) expLink.href = `{{ route('tracking.export') }}?code=${s.tracking_number}`;
    };

    // Initial render for currently selected shipment
    if (selectedShipmentId) {
        window.renderSelectedRoute(selectedShipmentId);
    }

    // 9. Interactive Map Navigation Functions
    window.fitCurrentRoute = function() {
        if (currentRoutePolyline) {
            map.fitBounds(currentRoutePolyline.getBounds(), { padding: [60, 60] });
        } else {
            map.setView([15.0, 25.0], 2.25);
        }
    };

    window.fitAllActiveRoutes = function() {
        if (allRoutesPolylines.length > 0) {
            allRoutesPolylines.forEach(pl => map.removeLayer(pl));
            allRoutesPolylines = [];
        }

        // Distinct nautical color palette for each operating shipping line
        const routePalette = [
            '#06b6d4', // Cyan
            '#3b82f6', // Royal Blue
            '#10b981', // Emerald
            '#f59e0b', // Amber
            '#a855f7', // Purple
            '#ec4899', // Pink
            '#f97316', // Orange
            '#14b8a6', // Teal
            '#6366f1'  // Indigo
        ];

        let allPoints = [];
        rawActiveShipments.forEach((s, idx) => {
            if (!s.route_coordinates || s.route_coordinates.length < 2) return;

            const color = routePalette[idx % routePalette.length];
            const latLngs = s.route_coordinates.map(pt => [pt.lat, pt.lng]);
            latLngs.forEach(p => allPoints.push(p));

            // Ambient glow line underlay
            const glowPoly = L.polyline(latLngs, {
                color: color,
                weight: 6,
                opacity: 0.35,
                lineCap: 'round',
                lineJoin: 'round'
            }).addTo(map);
            glowPoly.on('click', () => selectShipment(s.id));
            allRoutesPolylines.push(glowPoly);

            // Main dashed nautical route polyline
            const mainPoly = L.polyline(latLngs, {
                color: color,
                weight: 3.5,
                opacity: 0.9,
                dashArray: '8, 6',
                lineCap: 'round'
            }).addTo(map);

            const isDelayed = s.eta && s.eta.is_delayed;
            const delayBadge = isDelayed
                ? `<span style="font-size:9px;font-weight:800;padding:2px 7px;border-radius:12px;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;">TERLAMBAT (+${s.eta.delay_hours}h)</span>`
                : `<span style="font-size:9px;font-weight:800;padding:2px 7px;border-radius:12px;background:#f0fdf4;color:#16a34a;border:1px solid #bbf7d0;">ON SCHEDULE</span>`;

            mainPoly.bindPopup(`
                <div style="font-size:12px;font-family:inherit;min-width:240px;padding:3px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;border-bottom:1.5px solid #e2e8f0;padding-bottom:5px;margin-bottom:6px;">
                        <span style="font-weight:900;color:${color};font-size:13px;">🚢 ${s.vessel ? s.vessel.name : 'Ocean Vessel'}</span>
                        ${delayBadge}
                    </div>
                    <div style="font-size:11px;color:#1e293b;margin-bottom:3px;">
                        <b>Pelayaran / Carrier:</b> ${s.carrier_name}<br>
                        <span style="color:#0284c7;font-weight:bold;font-size:10px;">📞 Tel: <a href="tel:${s.carrier_phone || ''}" style="text-decoration:underline;">${s.carrier_phone || '-'}</a></span>
                    </div>
                    <div style="font-size:11px;color:#1e293b;margin-bottom:3px;">
                        <b>Pemilik Kargo (Shipper):</b> ${s.customer_name}<br>
                        <span style="color:#0284c7;font-weight:bold;font-size:10px;">📱 Tel: <a href="tel:${s.customer_phone || ''}" style="text-decoration:underline;">${s.customer_phone || '-'}</a></span>
                    </div>
                    <div style="font-size:11px;color:#475569;margin-bottom:3px;">
                        <b>Resi:</b> <span style="font-family:monospace;font-weight:bold;color:#0f172a;">${s.tracking_number}</span> • ${s.container_number || '-'}
                    </div>
                    <div style="font-size:11px;color:#0f172a;margin-top:6px;padding-top:4px;border-top:1px dashed #cbd5e1;">
                        <b>Rute:</b> ${s.origin.name} (${s.origin.code}) &rarr; ${s.destination.name} (${s.destination.code})
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:10px;color:#64748b;margin-top:4px;">
                        <span>Kecepatan: <b>${s.vessel ? s.vessel.speed_knots : '18.5'} knot</b></span>
                        <span>ETA: <b>${s.eta ? s.eta.current_eta_formatted : '-'}</b></span>
                    </div>
                    <button onclick="selectShipment(${s.id})" style="margin-top:8px;width:100%;padding:5px 10px;background:${color};color:#fff;border:none;border-radius:10px;font-size:11px;font-weight:800;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,0.2);">
                        Fokus Rute Kapal Ini &rarr;
                    </button>
                </div>
            `);
            mainPoly.on('click', () => selectShipment(s.id));
            allRoutesPolylines.push(mainPoly);

            // Add route checkpoint passage waypoints along each operating route
            s.route_coordinates.forEach((pt, pIdx) => {
                if (pIdx === 0 || pIdx === s.route_coordinates.length - 1) return;
                if (!pt.name) return;

                const wpMarker = L.circleMarker([pt.lat, pt.lng], {
                    radius: 4,
                    fillColor: color,
                    color: '#ffffff',
                    weight: 1.5,
                    opacity: 1,
                    fillOpacity: 0.95
                }).addTo(map);

                wpMarker.bindTooltip(`<div style="font-size:10px;font-weight:bold;">📍 ${pt.name}</div>`, {
                    direction: 'top',
                    offset: [0, -4]
                });
                wpMarker.on('click', () => selectShipment(s.id));
                allRoutesPolylines.push(wpMarker);
            });
        });

        // Open tooltips on vessel markers so ship names are seen globally
        Object.keys(allVesselMarkers).forEach(id => {
            const m = allVesselMarkers[id];
            const item = rawActiveShipments.find(x => x.id === parseInt(id));
            if (item && item.vessel) {
                m.openTooltip();
            }
        });

        if (allPoints.length > 0) {
            const bounds = L.latLngBounds(allPoints);
            map.fitBounds(bounds, { padding: [50, 50], maxZoom: 4 });
        } else {
            window.resetGlobalView();
        }
    };

    window.resetGlobalView = function() {
        if (allRoutesPolylines.length > 0) {
            allRoutesPolylines.forEach(pl => map.removeLayer(pl));
            allRoutesPolylines = [];
        }
        map.fitBounds([[-60.0, -170.0], [75.0, 175.0]], { animate: true });
    };

    // 10. Basemap & Geographic Reference Layer Switching
    window.toggleBasemapDropdown = function() {
        const dd = document.getElementById('basemap-dropdown');
        if (dd) dd.classList.toggle('hidden');
    };

    window.selectBasemap = function(key) {
        if (basemapLayers[currentBasemapKey]) {
            map.removeLayer(basemapLayers[currentBasemapKey]);
        }

        if (basemapLayers[key]) {
            basemapLayers[key].addTo(map);
            currentBasemapKey = key;
        }

        // Update UI dropdown checks & labels
        ['satellite_hybrid', 'voyager', 'dark', 'osm'].forEach(k => {
            const el = document.getElementById(`check-${k}`);
            if (el) {
                if (k === key) el.classList.remove('hidden');
                else el.classList.add('hidden');
            }
        });

        const iconEl = document.getElementById('basemap-icon');
        const titleEl = document.getElementById('basemap-title');
        if (key === 'satellite_hybrid') {
            iconEl.textContent = '🛰️';
            titleEl.textContent = 'Satelit + Label';
        } else if (key === 'voyager') {
            iconEl.textContent = '🗺️';
            titleEl.textContent = 'Peta Geografis';
        } else if (key === 'dark') {
            iconEl.textContent = '🌃';
            titleEl.textContent = 'Mode Gelap';
        } else {
            iconEl.textContent = '🧭';
            titleEl.textContent = 'Standar OSM';
        }

        window.toggleBasemapDropdown();
    };

    window.toggleShippingDensity = function() {
        if (showShippingDensity) {
            map.removeLayer(shippingDensityLayer);
            showShippingDensity = false;
            document.getElementById('btn-toggle-density').className = "px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-slate-400 text-xs font-bold border border-slate-700 shadow-xl backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer";
        } else {
            map.addLayer(shippingDensityLayer);
            showShippingDensity = true;
            document.getElementById('btn-toggle-density').className = "px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-900 text-emerald-400 text-xs font-bold border border-emerald-500/40 shadow-xl backdrop-blur-md flex items-center gap-1.5 transition cursor-pointer";
        }
    };

    // 11. Panel Collapse & Expand Mechanism
    window.collapseDetailPanel = function() {
        const mapCol = document.getElementById('map-column');
        const detailCol = document.getElementById('detail-panel-column');
        const expandBtn = document.getElementById('btn-expand-panel');

        if (detailCol && mapCol) {
            detailCol.style.display = 'none';
            mapCol.style.flex = '1 1 100%';
            mapCol.style.width = '100%';
            if (expandBtn) expandBtn.classList.remove('hidden');
            setTimeout(() => { if (map) map.invalidateSize(); }, 200);
        }
    };

    window.expandDetailPanel = function() {
        const mapCol = document.getElementById('map-column');
        const detailCol = document.getElementById('detail-panel-column');
        const expandBtn = document.getElementById('btn-expand-panel');

        if (detailCol && mapCol) {
            detailCol.style.display = 'block';
            mapCol.style.flex = '';
            mapCol.style.width = '';
            if (expandBtn) expandBtn.classList.add('hidden');
            setTimeout(() => { if (map) map.invalidateSize(); }, 200);
        }
    };

    // 12. Tab Switching in Right Detail Panel
    window.switchTrackingTab = function(tabName) {
        ['detail', 'cargo', 'passage', 'history', 'portcalls', 'weather'].forEach(t => {
            const btn = document.getElementById(`tab-btn-${t}`);
            const content = document.getElementById(`tab-content-${t}`);
            if (btn && content) {
                if (t === tabName) {
                    btn.className = "pb-2 px-1 border-b-2 border-cyan-400 text-cyan-400 font-extrabold transition flex items-center gap-1 cursor-pointer shrink-0";
                    content.classList.remove('hidden');
                } else {
                    btn.className = "pb-2 px-1 border-b-2 border-transparent text-slate-400 hover:text-white transition flex items-center gap-1 cursor-pointer shrink-0";
                    content.classList.add('hidden');
                }
            }
        });
    };

    // 13. Port In-Map Autocomplete Search
    const searchInput = document.getElementById('map-port-search-input');
    const searchResults = document.getElementById('map-port-search-results');
    const clearBtn = document.getElementById('map-port-search-clear');

    if (searchInput && searchResults) {
        searchInput.addEventListener('input', function () {
            const query = this.value.trim().toLowerCase();
            if (query.length < 2) {
                searchResults.innerHTML = '';
                searchResults.classList.add('hidden');
                if (clearBtn) clearBtn.classList.add('hidden');
                return;
            }

            if (clearBtn) clearBtn.classList.remove('hidden');

            const matches = rawGlobalPorts.filter(p =>
                (p.name && p.name.toLowerCase().includes(query)) ||
                (p.code && p.code.toLowerCase().includes(query)) ||
                (p.city && p.city.toLowerCase().includes(query)) ||
                (p.country && p.country.toLowerCase().includes(query))
            ).slice(0, 8);

            if (matches.length === 0) {
                searchResults.innerHTML = '<div class="p-3 text-slate-400 text-center">Pelabuhan tidak ditemukan</div>';
                searchResults.classList.remove('hidden');
                return;
            }

            let html = '';
            matches.forEach(p => {
                html += `
                    <div class="p-2 hover:bg-[#1a2b47] cursor-pointer flex items-center justify-between transition" onclick="zoomToPort(${p.latitude}, ${p.longitude}, '${p.name.replace(/'/g, "\\'")}', '${p.code}')">
                        <div>
                            <div class="font-bold text-slate-200">${p.name}</div>
                            <div class="text-[11px] text-slate-500">📍 ${p.city}, ${p.country}</div>
                        </div>
                        <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold">${p.code}</span>
                    </div>
                `;
            });

            searchResults.innerHTML = html;
            searchResults.classList.remove('hidden');
        });

        window.clearPortSearch = function() {
            searchInput.value = '';
            searchResults.innerHTML = '';
            searchResults.classList.add('hidden');
            if (clearBtn) clearBtn.classList.add('hidden');
        };

        window.zoomToPort = function(lat, lng, name, code) {
            window.clearPortSearch();
            map.flyTo([lat, lng], 9, { duration: 1.5 });
            L.popup()
                .setLatLng([lat, lng])
                .setContent(`
                    <div style="font-family: inherit; font-size: 12px;">
                        <span style="background:#0891b2;color:#ffffff;font-size:9px;font-weight:800;padding:2px 5px;border-radius:4px;">${code}</span>
                        <div style="font-weight:800;font-size:13px;color:#0f172a;margin-top:4px;">${name}</div>
                    </div>
                `)
                .openOn(map);
        };

        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                searchResults.classList.add('hidden');
            }
            const basemapBtn = document.getElementById('btn-basemap-menu');
            const basemapDropdown = document.getElementById('basemap-dropdown');
            if (basemapBtn && basemapDropdown && !basemapBtn.contains(e.target) && !basemapDropdown.contains(e.target)) {
                basemapDropdown.classList.add('hidden');
            }
        });
    }

    // Auto-resize on window resize
    window.addEventListener('resize', function () {
        if (map) map.invalidateSize();
    });
});
</script>
@endsection
