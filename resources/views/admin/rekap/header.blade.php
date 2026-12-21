@include('admin.rekap.styles')
<header class="recap-panel recap-detail">
    <div class="recap-title">
        <a href="{{ route('admin.rekap.index') }}" class="recap-back">
            <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span> Semua mitra
        </a>
        <h1 id="clientName">{{ $client->name ?? 'Mitra' }}</h1>
        <div class="recap-actions" role="group" aria-label="Ekspor rekap aktif">
            <button class="m3-btn m3-btn--tonal" onclick="exportToExcel()">
                <span class="material-symbols-outlined" aria-hidden="true">table_view</span> Ekspor Excel
            </button>
            <button class="m3-btn m3-btn--outlined" onclick="exportToPDF()">
                <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span> PDF
            </button>
        </div>
    </div>
    @include('admin.rekap.navigation', ['kerjasama' => request()->route('kerjasama'), 'detail' => true])
</header>

<section class="recap-panel recap-stats" aria-label="Ringkasan rekap">
    @foreach ([
        [$totalId, $totalLabel, 'summarize'],
        ['approvedCount', 'Diajukan', 'task_alt'],
        $totalId === 'totalOvertimes' ? ['totalEmployees', 'Total karyawan', 'group'] : ['pendingCount', 'Pending', 'schedule'],
        ['periodDate', 'Periode', 'calendar_month'],
    ] as [$id, $label, $icon])
        <div>
            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
            <div>
                <p>{{ $label }}</p>
                <strong id="{{ $id }}">{{ $id === 'periodDate' ? now()->format('M Y') : 0 }}</strong>
            </div>
        </div>
    @endforeach
</section>
