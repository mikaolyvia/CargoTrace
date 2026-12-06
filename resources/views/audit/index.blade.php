@extends('layouts.app')

@section('title', 'Jejak Audit Sistem (Audit Trail) - CargoTrace')

@section('content')
<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div>
            <div class="flex items-center gap-2">
                <span class="p-2.5 rounded-2xl bg-purple-950/80 text-purple-300 border border-purple-800/80 text-lg">🛡️</span>
                <h1 class="text-xl font-black text-white tracking-tight">Jejak Audit & Kepatuhan Sistem (Regulatory Audit Trail)</h1>
            </div>
            <p class="text-xs text-slate-300 mt-1">
                Catatan riwayat aktivitas pengguna, perubahan status kargo, disposisi armada, serta akses keamanan sistem untuk kepatuhan regulasi logistik maritim.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <span class="px-3.5 py-1.5 rounded-xl bg-purple-950/80 text-purple-300 border border-purple-800/80 text-xs font-bold flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-purple-400 animate-pulse"></span>
                <span>Tamper-Evident Logging</span>
            </span>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="bg-[#15223c] p-5 rounded-3xl border border-slate-700/70 shadow-lg" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <form action="{{ route('audit.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <!-- Search Keyword -->
            <div class="sm:col-span-5">
                <label for="search" class="block text-xs font-bold text-slate-300 mb-1">Cari Aktivitas / IP / Entitas</label>
                <input type="text" id="search" name="search" value="{{ $filters['search'] ?? '' }}"
                       placeholder="Cari aksi (LOGIN, SHIPMENT, EXCEPTION), IP, atau nama pengguna..."
                       class="w-full px-3.5 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white placeholder-slate-400 focus:ring-2 focus:ring-purple-500 focus:bg-[#111e38] outline-none transition">
            </div>

            <!-- Action Filter -->
            <div class="sm:col-span-3">
                <label for="action" class="block text-xs font-bold text-slate-300 mb-1">Jenis Aksi</label>
                <select id="action" name="action" class="w-full px-3.5 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 focus:bg-[#111e38] outline-none transition">
                    <option value="" class="bg-[#0d172c] text-white">Semua Aksi</option>
                    @foreach($actions as $act)
                        <option value="{{ $act }}" class="bg-[#0d172c] text-white" {{ ($filters['action'] ?? '') === $act ? 'selected' : '' }}>
                            {{ $act }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- User Filter -->
            <div class="sm:col-span-2">
                <label for="user_id" class="block text-xs font-bold text-slate-300 mb-1">Pengguna</label>
                <select id="user_id" name="user_id" class="w-full px-3.5 py-2 rounded-xl bg-[#0d172c] border border-slate-700/80 text-xs text-white focus:ring-2 focus:ring-purple-500 focus:bg-[#111e38] outline-none transition">
                    <option value="" class="bg-[#0d172c] text-white">Semua User</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" class="bg-[#0d172c] text-white" {{ ($filters['user_id'] ?? '') == $u->id ? 'selected' : '' }}>
                            {{ $u->name }} ({{ $u->role }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Submit & Reset Buttons -->
            <div class="sm:col-span-2 flex items-center gap-2">
                <button type="submit" class="w-full py-2 px-3 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold transition shadow-md shadow-purple-600/30">
                    Filter
                </button>
                <a href="{{ route('audit.index') }}" class="py-2 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-xs font-bold transition" title="Reset filter">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Audit Logs Table -->
    <div class="bg-[#15223c] rounded-3xl border border-slate-700/70 shadow-lg overflow-hidden" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-[#111c33] border-b border-slate-700/80 text-[10px] uppercase font-bold tracking-wider text-slate-400">
                    <tr>
                        <th class="py-3.5 px-4">Waktu (Timestamp)</th>
                        <th class="py-3.5 px-4">Pengguna & Peran</th>
                        <th class="py-3.5 px-4">Aksi / Event</th>
                        <th class="py-3.5 px-4">Entitas Terkait</th>
                        <th class="py-3.5 px-4">Alamat IP</th>
                        <th class="py-3.5 px-4">Rincian Perubahan (Data)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    @forelse($logs as $log)
                        @php
                            $actionBadge = match($log->action) {
                                'EXCEPTION_REPORTED' => 'bg-amber-950/80 text-amber-300 border-amber-800/80',
                                'EXCEPTION_RESOLVED' => 'bg-emerald-950/80 text-emerald-300 border-emerald-800/80',
                                'STATUS_TRANSITION' => 'bg-blue-950/80 text-blue-300 border-blue-800/80',
                                'SHIPMENT_CREATED' => 'bg-indigo-950/80 text-indigo-300 border-indigo-800/80',
                                'USER_AUTHENTICATED', 'USER_LOGIN' => 'bg-cyan-950/80 text-cyan-300 border-cyan-800/80',
                                'PASSWORD_CHANGED', 'API_TOKEN_CREATED', 'API_TOKEN_REVOKED', 'API_TOKENS_REVOKED_ALL' => 'bg-rose-950/80 text-rose-300 border-rose-800/80',
                                'PROFILE_UPDATED', 'USER_PREFERENCES_UPDATED' => 'bg-teal-950/80 text-teal-300 border-teal-800/80',
                                'SYSTEM_SETTINGS_UPDATED', 'USER_CREATED', 'USER_UPDATED', 'USER_DELETED' => 'bg-purple-950/80 text-purple-300 border-purple-800/80',
                                'AIS_TELEMETRY_SYNC' => 'bg-sky-950/80 text-sky-300 border-sky-800/80',
                                default => 'bg-slate-800/80 text-slate-300 border-slate-700/80',
                            };

                            $roleBadge = match($log->user?->role) {
                                'ADMIN' => 'bg-purple-950/80 text-purple-300 border-purple-800/80',
                                'OPERATOR' => 'bg-cyan-950/80 text-cyan-300 border-cyan-800/80',
                                'CUSTOMER' => 'bg-emerald-950/80 text-emerald-300 border-emerald-800/80',
                                default => 'bg-slate-800 text-slate-400 border-slate-700',
                            };
                        @endphp
                        <tr class="hover:bg-[#1a2b47]/50 transition">
                            <td class="py-3.5 px-4 font-mono text-[11px] text-slate-300 whitespace-nowrap">
                                <div class="font-bold text-white">{{ $log->created_at->format('d M Y, H:i:s') }}</div>
                                <span class="text-[10px] text-slate-400">{{ $log->created_at->diffForHumans() }}</span>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-bold text-white">{{ $log->user?->name ?? 'System Automated' }}</div>
                                <span class="text-[9px] font-extrabold uppercase px-1.5 py-0.2 rounded border {{ $roleBadge }}">
                                    {{ $log->user?->role ?? 'DAEMON' }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold uppercase border {{ $actionBadge }}">
                                    {{ $log->action }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4 text-cyan-300 font-mono text-[11px]">
                                {{ class_basename($log->entity_type) }} #{{ $log->entity_id ?? '-' }}
                            </td>

                            <td class="py-3.5 px-4 font-mono text-[11px] text-slate-400 whitespace-nowrap">
                                {{ $log->ip_address ?? '127.0.0.1' }}
                            </td>

                            <td class="py-3.5 px-4 text-[11px]">
                                @if(!empty($log->new_values))
                                    <div class="max-w-md bg-[#0d172c] p-2.5 rounded-xl border border-slate-700/80 font-mono text-[10px] text-cyan-200 max-h-24 overflow-y-auto space-y-0.5">
                                        @foreach($log->new_values as $k => $v)
                                            <div><b class="text-slate-400">{{ $k }}:</b> <span class="text-white">{{ is_array($v) ? json_encode($v) : $v }}</span></div>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-slate-500 italic">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-12 text-slate-400">
                                Belum ada riwayat aktivitas yang sesuai dengan filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-700/80 bg-[#111c33]">
            {{ $logs->links() }}
        </div>
    </div>
</div>
@endsection
