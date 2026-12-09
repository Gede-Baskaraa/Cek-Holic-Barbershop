@extends('layouts.app')

@section('title', 'Status Antrean #' . $queue->queue_number)

@section('content')
<div class="max-w-2xl mx-auto">

    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-5">
        <a href="{{ route('customer.dashboard') }}" class="flex items-center gap-1 hover:text-gray-900 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Dashboard
        </a>
        <svg class="w-3 h-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        <span class="text-gray-700 font-medium">Status Antrean</span>
    </nav>

    {{-- Header hero (konsisten dgn Riwayat & Ambil Antrean) --}}
    <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-5 md:p-6 text-white mb-6 relative overflow-hidden">
        <div class="absolute top-0 right-0 w-32 h-32 bg-white/5 rounded-full -translate-y-1/2 translate-x-1/4 pointer-events-none"></div>
        <div class="flex items-center gap-4 relative z-10">
            <div class="w-12 h-12 bg-white/10 border border-white/20 rounded-2xl flex items-center justify-center flex-shrink-0 font-black text-lg font-mono">
                {{ $queue->queue_number }}
            </div>
            <div class="min-w-0">
                <p class="text-white/60 text-xs font-medium uppercase tracking-wide mb-0.5">{{ $queue->branch->name }}</p>
                <h1 class="text-lg md:text-xl font-bold truncate">Status Antrean</h1>
                <p class="text-white/60 text-sm mt-0.5">{{ $queue->service->name }} — {{ $queue->status_label }}</p>
            </div>
        </div>
    </div>

    {{-- Main Status Card --}}
    <div class="bg-white rounded-3xl border border-gray-100 shadow-lg overflow-hidden mb-5" id="status-card">

        {{-- Colored Header --}}
        <div class="relative overflow-hidden text-white text-center
            @if($queue->status === 'called')    bg-gradient-to-br from-purple-500 to-slate-700
            @elseif($queue->status === 'active')  bg-gradient-to-br from-slate-800 to-cyan-600
            @elseif($queue->status === 'pending') bg-gradient-to-br from-slate-900 to-gray-800
            @elseif($queue->status === 'completed') bg-gradient-to-br from-green-500 to-emerald-600
            @else bg-gradient-to-br from-gray-400 to-gray-600
            @endif p-6 md:p-8">

            {{-- Decoration --}}
            <div class="absolute top-0 right-0 w-40 h-40 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/4 pointer-events-none"></div>
            <div class="absolute bottom-0 left-0 w-28 h-28 bg-white/10 rounded-full translate-y-1/2 -translate-x-1/4 pointer-events-none"></div>

            <div class="relative z-10">
                <p class="text-white/70 text-xs font-semibold uppercase tracking-widest mb-1">{{ $queue->branch->name }}</p>

                {{-- Queue Number --}}
                <div class="text-6xl md:text-7xl font-black tracking-tight mb-3 font-mono" id="queue-number">
                    {{ $queue->queue_number }}
                </div>

                {{-- Status Badge --}}
                @php
                    $statusConfig = [
                        'called'    => ['icon' => 'M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z', 'label' => 'Anda Dipanggil!', 'animate' => true],
                        'active'    => ['icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z', 'label' => 'Check-in Berhasil — Menunggu Panggilan', 'animate' => false],
                        'pending'   => ['icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'label' => 'Menunggu Check-in', 'animate' => false],
                        'completed' => ['icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z', 'label' => 'Layanan Selesai — Terima Kasih!', 'animate' => false],
                        'skipped'   => ['icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', 'label' => $queue->canRescue() ? 'Antrean Dilewati — Bisa Diselamatkan' : 'Antrean Dilewati', 'animate' => false],
                        'expired'   => ['icon' => 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'label' => $queue->rescue_deadline ? 'Antrean Hangus' : 'Antrean Kedaluwarsa', 'animate' => false],
                        'cancelled' => ['icon' => 'M6 18L18 6M6 6l12 12', 'label' => 'Antrean Dibatalkan', 'animate' => false],
                    ];
                    $cfg = $statusConfig[$queue->status] ?? ['icon' => '', 'label' => $queue->status_label, 'animate' => false];
                @endphp
                <div class="inline-flex items-center gap-2 bg-white/20 backdrop-blur-sm border border-white/30 rounded-full px-4 py-2 text-sm font-semibold {{ $cfg['animate'] ? 'animate-pulse' : '' }}">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $cfg['icon'] }}"/></svg>
                    {{ $cfg['label'] }}
                </div>
            </div>
        </div>

        <div class="p-5 md:p-6 space-y-5">

            {{-- Stats Grid --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @if($queue->isActive_or_Pending())
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        Saat Ini
                    </p>
                    <p class="font-bold text-gray-900 text-sm font-mono truncate" id="current-serving">
                        {{ $currentServing ?? '—' }}
                    </p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
                        Posisi
                    </p>
                    <p class="font-bold text-gray-900 text-sm truncate" id="queue-position">
                        ke-{{ $queue->position_in_queue }}
                    </p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Di Depan
                    </p>
                    <p class="font-bold text-gray-900 text-sm truncate" id="queues-ahead">
                        {{ $queuesAhead + $pendingAhead > 0 ? ($queuesAhead + $pendingAhead).' orang' : 'Hampir!' }}
                    </p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Est. Tunggu
                    </p>
                    <p class="font-bold text-gray-900 text-sm truncate" id="wait-time">
                        @if($waitMinutes > 0)
                            ~{{ $waitMinutes }}m
                        @else
                            Segera!
                        @endif
                    </p>
                </div>
                @endif
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        Barber
                    </p>
                    <p class="font-bold text-gray-900 text-sm">{{ $queue->barber?->name ?? '—' }}</p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-2 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                        Layanan
                    </p>
                    <p class="font-bold text-gray-900 text-sm leading-tight">{{ $queue->service->name }} <span class="text-xs font-normal text-gray-400">({{ $queue->service->duration_minutes }}m)</span></p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg> Biaya</p>
                    <p class="font-bold text-gray-900 text-sm truncate">{{ $queue->service->formatted_price }}</p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-2 sm:col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        Cabang
                    </p>
                    <p class="font-bold text-gray-900 text-sm leading-snug break-words">{{ $queue->branch->name }}</p>
                </div>
                <div class="bg-gray-50 rounded-2xl p-3 sm:p-4 col-span-1 min-w-0">
                    <p class="text-[11px] sm:text-xs text-gray-400 font-medium mb-1 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Tanggal
                    </p>
                    <p class="font-bold text-gray-900 text-sm truncate">{{ $queue->created_at->translatedFormat('d M Y') }}</p>
                </div>
            </div>

            {{-- Check-in Instructions (for pending) --}}
            @if($queue->isPending())
            <div class="bg-gradient-to-br from-gray-50 to-slate-50 border border-gray-200 rounded-2xl p-5">
                <div class="text-center mb-4">
                    <div class="inline-flex items-center gap-2 bg-gray-900 text-white text-xs font-bold px-3 py-1.5 rounded-full mb-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                        Langkah Check-in
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <div class="w-7 h-7 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold flex-shrink-0">1</div>
                        <div>
                            <p class="text-sm font-semibold text-gray-900">Datang ke barbershop</p>
                            <p class="text-xs text-gray-500">{{ $queue->branch->name }}</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <div class="w-7 h-7 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold flex-shrink-0">2</div>
                        <div>
                            <p class="text-sm font-semibold text-gray-900">Scan QR Code di loket</p>
                            <p class="text-xs text-gray-500">Gunakan kamera HP untuk scan QR yang ditampilkan di meja loket</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <div class="w-7 h-7 rounded-full bg-gray-600 text-white flex items-center justify-center text-xs font-bold flex-shrink-0">3</div>
                        <div>
                            <p class="text-sm font-semibold text-gray-900">Selesai! Status berubah otomatis</p>
                            <p class="text-xs text-gray-500">Antrean Anda langsung aktif setelah scan</p>
                        </div>
                    </div>
                </div>

                <button onclick="openQrScanner()" class="w-full mt-5 inline-flex items-center justify-center gap-2 bg-gray-900 text-white font-bold py-3 rounded-2xl hover:bg-gray-800 active:scale-95 transition-all text-sm"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg> Buka Scanner QR Check-in</button>

                @if($queue->expired_at)
                <div class="mt-4 text-center">
                    <p class="text-xs text-gray-700 font-semibold flex items-center justify-center gap-1"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> Berlaku s.d. <span class="local-time" data-utc="{{ $queue->expired_at->toISOString() }}">{{ $queue->expired_at->format('H:i') }}</span> WITA
                    </p>
                </div>
                @endif

                <p class="text-center text-gray-900 font-mono font-black text-2xl tracking-widest mt-4">{{ $queue->queue_number }}</p>
            </div>
            @endif


            {{-- Called alert --}}
            @if($queue->isCalled())
            <div class="bg-gray-900 border-2 border-gray-700 rounded-2xl p-4 animate-pulse">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-white/20 rounded-xl flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20"><path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z"/></svg>
                    </div>
                    <div>
                        <p class="text-white font-bold text-sm">Nomor Anda Dipanggil!</p>
                        <p class="text-gray-300 text-xs">Segera menuju kursi barber <strong>{{ $queue->barber->name }}</strong></p>
                    </div>
                </div>
            </div>
            @endif

            {{-- Antrean dilewati tapi masih dalam masa penyelamatan --}}
            @if($queue->canRescue())
            <div class="bg-amber-50 border-2 border-amber-200 rounded-2xl p-4" data-rescue-card
                 data-rescue-deadline="{{ $queue->rescue_deadline?->toIso8601String() }}">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 bg-amber-100 rounded-xl flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-amber-900 font-bold text-sm">Selamatkan Antrean Anda</p>
                        <p class="text-amber-700 text-xs mt-1">
                            Scan QR di loket <strong>{{ $queue->branch->name }}</strong> sebelum
                            <strong>{{ $queue->rescue_deadline?->translatedFormat('H:i') }}</strong>
                            (<span id="rescue-countdown">{{ $queue->rescue_minutes_left }}</span> menit lagi).
                            Antrean {{ $queue->queue_number }} aktif kembali dan Anda dipanggil lebih dulu
                            (langsung bila kursi kosong). Lewat batas ini antrean hangus.
                            Penyelamatan hanya bisa <strong>1 kali</strong> per antrean.
                        </p>
                        <button type="button" onclick="openQrScanner()"
                                class="mt-3 inline-flex items-center gap-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                            Scan QR Sekarang
                        </button>
                    </div>
                </div>
            </div>
            @endif

            {{-- Near alert: tinggal ≤3 antrean lagi (server kirim push sekali) --}}
            @if($queue->isActive_or_Pending() && ! $queue->isCalled() && ($queue->ahead_count ?? 99) <= 3)
            <div class="bg-amber-50 border-2 border-amber-200 rounded-2xl p-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-amber-100 rounded-xl flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div>
                        <p class="text-amber-800 font-bold text-sm">Sebentar Lagi Giliran Anda!</p>
                        <p class="text-amber-600 text-xs">Tinggal {{ $queue->ahead_count }} antrean lagi — bersiap ke area barber.</p>
                    </div>
                </div>
            </div>
            @endif

            {{-- Timeline --}}
            <div class="border-t border-gray-100 pt-4">
                <p class="text-xs text-gray-400 font-bold uppercase tracking-widest mb-3">Riwayat Status</p>
                <div class="space-y-2.5">
                    @php
                        $timelineItems = [
                            ['dot' => 'bg-gray-900', 'label' => 'Antrean dibuat', 'time' => $queue->created_at],
                            $queue->checked_in_at ? ['dot' => 'bg-gray-600', 'label' => 'Check-in tervalidasi', 'time' => $queue->checked_in_at] : null,
                            $queue->called_at ? ['dot' => 'bg-gray-400', 'label' => 'Dipanggil barber', 'time' => $queue->called_at] : null,
                            $queue->completed_at ? ['dot' => 'bg-emerald-400', 'label' => 'Layanan selesai', 'time' => $queue->completed_at] : null,
                        ];
                    @endphp
                    @foreach(array_filter($timelineItems) as $item)
                    <div class="flex items-center gap-3">
                        <div class="w-2 h-2 rounded-full {{ $item['dot'] }} flex-shrink-0"></div>
                        <span class="text-sm text-gray-500 flex-1">{{ $item['label'] }}</span>
                        <span class="text-sm font-semibold text-gray-800">{{ $item['time']->format('H:i') }}</span>
                    </div>
                    @endforeach
                    @if($queue->isPending() && $queue->expired_at)
                    <div class="flex items-center gap-3">
                        <div class="w-2 h-2 rounded-full bg-red-300 flex-shrink-0"></div>
                        <span class="text-sm text-gray-400 flex-1">Kedaluwarsa pada</span>
                        <span class="text-sm font-semibold text-red-500">{{ $queue->expired_at->format('H:i') }}</span>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Push Notification Subscribe (hidden) --}}
            @if(false){{-- hidden: push notification feature disabled --}}
            @if($queue->isActive_or_Pending())
            <div id="push-banner" class="bg-gray-50 border border-gray-200 rounded-2xl p-4 hidden">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-gray-900" id="push-title">Aktifkan Notifikasi</p>
                        <p class="text-xs text-gray-700" id="push-desc">Dapat notifikasi otomatis saat dipanggil</p>
                    </div>
                    <button id="push-btn" onclick="handlePushSubscription()"
                            class="flex-shrink-0 bg-gray-900 text-white text-xs font-bold px-3 py-2 rounded-xl hover:bg-gray-800 active:scale-95 transition-all">
                        Aktifkan
                    </button>
                </div>
            </div>
            @endif
            @endif

            {{-- Back button: kembali ke asal (riwayat bila dari riwayat) --}}
            <a href="{{ request('from') === 'history' ? route('customer.queue.history') : (url()->previous() !== url()->current() ? url()->previous() : route('customer.dashboard')) }}"
               class="w-full flex items-center justify-center gap-2 bg-gray-100 text-gray-700 font-semibold py-3 rounded-2xl hover:bg-gray-200 transition-colors text-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Kembali
            </a>
        </div>
    </div>

    {{-- Notes --}}
    @if($queue->notes)
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-400 font-bold uppercase tracking-wide mb-1">Catatan</p>
        <p class="text-sm text-gray-700">{{ $queue->notes }}</p>
    </div>
    @endif

{{-- QR Scanner Modal --}}
@include('components.qr-scanner')
@push('scripts')
<script>
// --- Hitung mundur masa penyelamatan (scan ulang setelah dilewati) -----------
(function () {
    const countdown = document.getElementById('rescue-countdown');
    const card = document.querySelector('[data-rescue-card]');
    if (!countdown || !card) return;

    const deadline = new Date(card.dataset.rescueDeadline).getTime();
    const tick = () => {
        const minutes = Math.max(0, Math.ceil((deadline - Date.now()) / 60000));
        countdown.textContent = minutes;
        if (minutes <= 0) {
            card.innerHTML = '<p class="text-amber-800 text-xs font-semibold">Masa penyelamatan sudah habis — antrean hangus. Silakan ambil antrean baru.</p>';
        }
    };
    tick();
    setInterval(tick, 30000);
})();

// --- Live Polling -------------------------------------------------------------
const pollUrl  = "{{ route('customer.queue.poll', $queue) }}";
let prevStatus = "{{ $queue->status }}";

// --- Notification Sound -------------------------------------------------------
function playCustomerNotifSound() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        [523, 659, 784].forEach((freq, i) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain); gain.connect(ctx.destination);
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.value = 0.25;
            osc.start(ctx.currentTime + i * 0.15);
            osc.stop(ctx.currentTime + i * 0.15 + 0.3);
        });
    } catch(e) {}
}

const statusMessages = {
    'called':    { title: 'Giliran Anda!',         body: 'Silakan menuju barber Anda sekarang.' },
    'active':    { title: 'Check-in Berhasil',     body: 'Antrean Anda sekarang aktif. Tunggu dipanggil.' },
    'completed': { title: 'Selesai!',              body: 'Layanan selesai. Terima kasih telah berkunjung!' },
    'skipped':   { title: 'Antrean Dilewati',      body: 'Antrean Anda dilewati. Hubungi petugas jika ada kesalahan.' },
    'cancelled': { title: 'Antrean Dibatalkan',    body: 'Antrean Anda dibatalkan oleh petugas.' },
};

let nearLevelNotified = {{ $queue->notified_near_level ?? 'null' }};

function showNearAlert(total) {
    // Banner in-app bertingkat 3 → 2 → 1 (push server jalan terpisah).
    // Sekali per level per sesi; selaraskan dgn level yg sudah dikirim server.
    if (total > 3 || total <= 0) return;
    if (nearLevelNotified !== null && nearLevelNotified <= total) return;
    nearLevelNotified = total;
    playCustomerNotifSound();
    const label = total === 1 ? 'Tinggal 1 antrean lagi!' : 'Tinggal ' + total + ' antrean lagi!';
    if (Notification.permission === 'granted') {
        new Notification('Sebentar Lagi Giliran Anda!', {
            body: label + ' Bersiap ke area barber.',
            icon: '/icons/icon-192.png',
            tag: 'queue-near-{{ $queue->id }}-' + total,
            renotify: true,
        });
    } else {
        alert('Sebentar Lagi Giliran Anda! ' + label);
    }
}

@if($queue->isActive_or_Pending())
async function pollStatus() {
    // Jangan reload halaman saat customer sedang memindai QR
    const qrModal = document.getElementById('qr-modal');
    if (qrModal && !qrModal.classList.contains('hidden')) return;

    try {
        const res  = await fetch(pollUrl);
        const data = await res.json();

        if (data.status !== prevStatus) {
            const newStatus = data.status;
            const msgData = statusMessages[newStatus];
            if (msgData) {
                playCustomerNotifSound();
                if (Notification.permission === 'granted') {
                    new Notification(msgData.title, {
                        body: msgData.body,
                        icon: '/icons/icon-192.png',
                        tag: 'queue-status-{{ $queue->id }}',
                        renotify: true,
                    });
                }
            }
            prevStatus = newStatus;
            if (newStatus === 'called' && navigator.vibrate) {
                navigator.vibrate([300, 100, 300, 100, 300]);
            }
            window.location.reload();
        }

        // Live-update position, queues ahead, and estimated wait time
        const aheadEl    = document.getElementById('queues-ahead');
        const waitEl     = document.getElementById('wait-time');
        const positionEl = document.getElementById('queue-position');
        const servingEl  = document.getElementById('current-serving');

        if (positionEl && data.position !== undefined) {
            positionEl.textContent = data.position > 0 ? 'ke-' + data.position : '—';
        }
        if (aheadEl && data.queues_ahead !== undefined) {
            const total = (data.queues_ahead ?? 0) + (data.pending_ahead ?? 0);
            aheadEl.textContent = total > 0 ? total + ' orang' : 'Hampir!';
            // Peringatan "segera giliran" bertingkat 3 → 2 → 1.
            // Selaraskan dgn level server agar tidak dobel dgn push server.
            if (data.near_level !== undefined && data.near_level !== null) {
                if (nearLevelNotified === null || data.near_level < nearLevelNotified) {
                    nearLevelNotified = data.near_level;
                }
            }
            showNearAlert(total);
        }
        if (waitEl && data.wait_minutes !== undefined) {
            const roundedWait = Math.round(data.wait_minutes);
            waitEl.textContent = roundedWait > 0 ? '~' + roundedWait + 'm' : 'Segera!';
        }
        if (servingEl && data.current_serving !== undefined) {
            servingEl.textContent = data.current_serving ?? '—';
        }
    } catch(e) { /* silent */ }
}
setInterval(pollStatus, 10000);
@endif

// --- Local Time Display -------------------------------------------------------
document.querySelectorAll('.local-time').forEach(el => {
    const utc = el.dataset.utc;
    if (utc) {
        const d = new Date(utc);
        el.textContent = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false });
    }
});
</script>
@endpush
@endsection