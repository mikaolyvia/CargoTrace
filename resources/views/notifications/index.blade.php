@extends('layouts.app')

@section('title', 'Pusat Notifikasi Sistem - CargoTrace')

@section('content')
<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-[#15223c] p-6 rounded-3xl border border-slate-700/70 shadow-lg" style="background-color: #15223c !important; border: 1px solid #273854 !important;">
        <div>
            <div class="flex items-center gap-2">
                <span class="p-2.5 rounded-2xl bg-cyan-950/80 text-cyan-300 border border-cyan-800/80 text-lg">🔔</span>
                <h1 class="text-xl font-black text-white tracking-tight">Pusat Notifikasi & Informasi Maritim</h1>
            </div>
            <p class="text-xs text-slate-300 mt-1">
                Pemberitahuan real-time terkait pergerakan kapal, status kontainer, peringatan cuaca, dan kepabeanan.
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if($unreadCount > 0)
                <form action="{{ route('notifications.read_all') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold transition flex items-center gap-2 shadow-md shadow-cyan-600/30">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>Tandai Semua Sudah Dibaca ({{ $unreadCount }})</span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="flex items-center gap-2 border-b border-slate-700/80 pb-3 text-xs font-bold">
        <a href="{{ route('notifications.index', ['filter' => 'all']) }}" 
           class="px-4 py-2 rounded-xl transition border {{ $currentFilter === 'all' ? 'bg-cyan-600 text-white border-cyan-500 shadow-md shadow-cyan-600/30' : 'text-slate-300 bg-[#0d172c] hover:bg-[#15223c] border-slate-700/60' }}">
            Semua Notifikasi ({{ $notifications->total() }})
        </a>
        <a href="{{ route('notifications.index', ['filter' => 'unread']) }}" 
           class="px-4 py-2 rounded-xl transition flex items-center gap-1.5 border {{ $currentFilter === 'unread' ? 'bg-cyan-600 text-white border-cyan-500 shadow-md shadow-cyan-600/30' : 'text-slate-300 bg-[#0d172c] hover:bg-[#15223c] border-slate-700/60' }}">
            <span>Belum Dibaca</span>
            @if($unreadCount > 0)
                <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $currentFilter === 'unread' ? 'bg-white text-cyan-700' : 'bg-rose-500 text-white' }} font-black">
                    {{ $unreadCount }}
                </span>
            @endif
        </a>
    </div>

    <!-- Notifications List -->
    <div class="space-y-3">
        @forelse($notifications as $notif)
            @php
                $isUnread = $notif->read_at === null;
                $badgeInfo = match($notif->type) {
                    'WARNING' => ['bg' => 'bg-amber-950/80', 'border' => 'border-amber-700/80', 'text' => 'text-amber-300', 'icon' => '⚠️', 'label' => 'Peringatan Operasional'],
                    'ERROR' => ['bg' => 'bg-rose-950/80', 'border' => 'border-rose-700/80', 'text' => 'text-rose-300', 'icon' => '🚨', 'label' => 'Insiden / Masalah'],
                    'SUCCESS' => ['bg' => 'bg-emerald-950/80', 'border' => 'border-emerald-700/80', 'text' => 'text-emerald-300', 'icon' => '✅', 'label' => 'Selesai / Terverifikasi'],
                    default => ['bg' => 'bg-blue-950/80', 'border' => 'border-blue-700/80', 'text' => 'text-blue-300', 'icon' => 'ℹ️', 'label' => 'Informasi Pelayaran'],
                };
            @endphp
            <div class="p-4 sm:p-5 rounded-2xl border transition {{ $isUnread ? 'bg-[#1a2b47] border-cyan-500/50 shadow-lg ring-1 ring-cyan-500/20' : 'bg-[#15223c] border-slate-700/70 opacity-90' }}" style="background-color: {{ $isUnread ? '#1a2b47' : '#15223c' }} !important; border: 1px solid {{ $isUnread ? '#06b6d4' : '#273854' }} !important;">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <span class="text-xl shrink-0 mt-0.5">{{ $badgeInfo['icon'] }}</span>
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase border {{ $badgeInfo['bg'] }} {{ $badgeInfo['border'] }} {{ $badgeInfo['text'] }}">
                                    {{ $badgeInfo['label'] }}
                                </span>
                                @if($isUnread)
                                    <span class="px-1.5 py-0.2 rounded-full bg-cyan-500 text-slate-950 text-[9px] font-black uppercase tracking-wider">
                                        Baru
                                    </span>
                                @endif
                                <span class="text-[11px] text-slate-400 font-medium">
                                    {{ $notif->created_at->diffForHumans() }} ({{ $notif->created_at->format('d M Y, H:i') }})
                                </span>
                            </div>

                            <h3 class="text-sm font-bold text-white">{{ $notif->title }}</h3>
                            <p class="text-xs text-slate-300 leading-relaxed">{{ $notif->message }}</p>

                            @if(!empty($notif->data))
                                <div class="mt-2.5 p-2.5 rounded-xl bg-[#0d172c] border border-slate-700/80 text-[11px] text-cyan-200 flex flex-wrap gap-x-4 gap-y-1 font-mono">
                                    @foreach($notif->data as $key => $val)
                                        <span><b class="text-slate-400">{{ strtoupper(str_replace('_', ' ', $key)) }}:</b> <span class="text-white">{{ is_array($val) ? json_encode($val) : $val }}</span></span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($isUnread)
                        <form action="{{ route('notifications.read', $notif->id) }}" method="POST" class="shrink-0">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-cyan-950/80 hover:bg-cyan-900 border border-cyan-700/80 text-cyan-200 text-xs font-bold transition shadow-xs" title="Tandai telah dibaca">
                                Baca
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-16 bg-[#15223c] rounded-3xl border border-slate-700/70 p-8 space-y-2">
                <span class="text-4xl">📭</span>
                <h3 class="text-sm font-bold text-slate-200">Tidak Ada Notifikasi</h3>
                <p class="text-xs text-slate-400">Semua pemberitahuan sistem dan pergerakan kargo telah Anda baca.</p>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="pt-4">
        {{ $notifications->links() }}
    </div>
</div>
@endsection
