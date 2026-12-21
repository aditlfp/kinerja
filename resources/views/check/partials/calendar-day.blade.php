{{-- Isi satu sel kalender: tanggal + status/ringkasan. Dipakai oleh sel yang
     bisa diklik maupun sel yang dinonaktifkan saat pekan laporan ditutup. --}}
<span class="overflow-hidden text-[11px] leading-none sm:text-xs md:text-sm flex justify-between items-center">
    {{ $date->day }}
    <span class="flex items-center gap-1">
        @if ($item['hasNote'] ?? false)
            <i class="ri-chat-3-fill text-[10px] opacity-90" title="Ada catatan evaluasi"
                aria-label="Ada catatan evaluasi"></i>
        @endif
        @if ($item['hasWorkOrder'] ?? false)
            <i class="ri-clipboard-line text-[10px] text-amber-600" title="Ada perintah kerja"
                aria-label="Ada perintah kerja"></i>
        @endif
        <i class="ri-pushpin-line {{ $date->isToday() ? '' : 'hidden' }}"></i>
    </span>
</span>

@if ($item['hasData'])

    <x-checkpoint-status-row :counts="$item['counts']" :has-data="$item['hasData']" size="md" />

@elseif ($pendingOrder ?? null)
    <span class="text-[10px] font-semibold text-amber-800" title="Menunggu penyelesaian">
        <i class="ri-time-line"></i> <span class="hidden sm:inline">Menunggu penyelesaian</span>
    </span>
@elseif ($item['hasWorkOrder'] ?? false)

    <span class="flex items-center gap-1 text-[9px] font-semibold text-amber-700 sm:text-[10px] md:text-xs">
        <i class="ri-clipboard-line" title="Ada perintah kerja"></i>
        <span class="hidden sm:inline">Perintah kerja</span>
    </span>

@elseif ($date->isWeekend())

    <span
        class="hidden truncate text-[8px] font-semibold uppercase tracking-wide opacity-85 sm:block sm:text-[9px] md:text-[10px]">
        Libur
    </span>

@endif
