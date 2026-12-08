@php
    $present    = (int) ($present ?? 0);
    $notPresent = (int) ($notPresent ?? 0);
@endphp

@if($present > 0 || $notPresent > 0)
<div class="flex flex-wrap items-center gap-1.5 mt-1.5">
    @if($present > 0)
    <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 flex-shrink-0"></span>
        {{ $present }} di lokasi
    </span>
    @endif
    @if($notPresent > 0)
    <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-orange-50 text-orange-700 border border-orange-200">
        <span class="w-1.5 h-1.5 rounded-full bg-orange-500 flex-shrink-0"></span>
        {{ $notPresent }} belum hadir
    </span>
    @endif
</div>
@endif
