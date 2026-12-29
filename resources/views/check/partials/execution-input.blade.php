@if(isset($item) && $item->exists)
    @include('check.partials.execution-detail')
@else
    <p data-auto-execution class="mt-3 text-xs leading-5 text-slate-500">
        <i class="ri-map-pin-line" aria-hidden="true"></i>
        Jam server (WIB) dan lokasi GPS dicatat saat disimpan. Jika GPS tidak tersedia, lokasi tidak tercatat.
    </p>
@endif
