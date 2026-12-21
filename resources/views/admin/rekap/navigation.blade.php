@php
    $reports = [
        'overtimes' => ['Lembur', 'more_time'],
        'person-in' => ['Personil masuk', 'person_add'],
        'person-out' => ['Personil keluar', 'person_remove'],
        'cutting' => ['Cutting', 'content_cut'],
        'finished-training' => ['Lepas training', 'school'],
    ];
@endphp
<nav aria-label="Jenis rekap" class="recap-nav">
    @foreach ($reports as $key => [$label, $icon])
        <a href="{{ route('admin.rekap.'.$key, $kerjasama) }}"
            @if (request()->routeIs('admin.rekap.'.$key)) aria-current="page" @endif>
            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
            {{ $label }}
        </a>
    @endforeach
</nav>
@if ($detail ?? false)
    <label class="recap-switch">
        Jenis rekap
        <select class="m3-select" onchange="window.location.assign(this.value)">
            @foreach ($reports as $key => [$label])
                <option value="{{ route('admin.rekap.'.$key, $kerjasama) }}" @selected(request()->routeIs('admin.rekap.'.$key))>
                    {{ $label }}
                </option>
            @endforeach
        </select>
    </label>
@endif
