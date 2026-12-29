<nav aria-label="Filter masa kontrak" class="mb-6 grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3">
    @foreach ([
        'all' => ['Semua', $counts->total, 'ri-building-4-line', 'text-blue-700 bg-blue-50'],
        'active' => ['Masih berlaku', $counts->current_count, 'ri-checkbox-circle-line', 'text-emerald-700 bg-emerald-50'],
        'soon' => ['Berakhir ≤ 30 hari', $counts->soon, 'ri-time-line', 'text-amber-800 bg-amber-50'],
        'expired' => ['Sudah berakhir', $counts->expired, 'ri-calendar-close-line', 'text-rose-700 bg-rose-50'],
    ] as $key => [$label, $number, $icon, $tone])
        <a href="{{ route('direksi.mitra', ['q' => $search, 'status' => $key]) }}"
            @if ($key === $filter) aria-current="true" @endif
            class="flex flex-col items-start rounded-2xl p-3 shadow-xs transition sm:p-4 {{ $key === $filter ? 'bg-blue-600 text-white ring-1 ring-blue-600' : 'bg-white ring-1 ring-slate-200 hover:ring-blue-400' }}">
            <span class="flex w-full items-center justify-between gap-1">
                <span class="text-2xl font-bold tabular-nums">{{ $number }}</span>
                <i aria-hidden="true" class="{{ $icon }} grid size-8 place-items-center rounded-xl text-lg {{ $key === $filter ? 'bg-white/15' : $tone }}"></i>
            </span>
            <span class="mt-1 text-xs font-semibold sm:text-sm">{{ $label }}</span>
        </a>
    @endforeach
</nav>
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <h2 class="font-bold">Daftar mitra <span class="ml-1 font-normal text-slate-500">({{ $contracts->total() }})</span></h2>
    @if ($search !== '' || $filter !== 'all')
        <a class="inline-flex min-h-10 items-center gap-1 text-sm font-semibold text-blue-700" href="{{ route('direksi.mitra') }}">
            <i class="ri-refresh-line"></i> Reset filter
        </a>
    @endif
</div>
@if ($contracts->isEmpty())
    <div class="rounded-2xl bg-white px-5 py-12 text-center ring-1 ring-slate-200">
        <i class="ri-search-eye-line text-3xl text-slate-400"></i>
        <p class="mt-2 font-semibold">Tidak ada kontrak yang cocok</p>
        <p class="mt-1 text-sm text-slate-500">Coba nama mitra lain atau ubah filter masa kontrak.</p>
    </div>
@else
    <table class="block w-full text-left text-sm max-lg:rounded-none max-lg:bg-transparent max-lg:shadow-none max-lg:ring-0 lg:table lg:table-fixed">
        <thead class="hidden text-xs lg:table-header-group">
            <tr>
                <th scope="col" class="w-[30%] px-5 py-4">Nama mitra</th>
                <th scope="col" class="w-[19%] px-4 py-4 text-right">Nilai kontrak</th>
                <th scope="col" class="w-[22%] px-5 py-4">Berakhir pada</th>
                <th scope="col" class="px-4 py-4">Kuota tenaga</th>
            </tr>
        </thead>
        <tbody class="grid gap-3 sm:grid-cols-2 lg:table-row-group lg:divide-y lg:divide-slate-100">
            @foreach ($contracts as $contract)
                @php
                    $days = $contract->days;
                    [$state, $color] = match (true) {
                        $days === null => ['Tanggal belum diatur', 'text-slate-500'],
                        $days < 0 => ['Sudah berakhir', 'text-rose-700'],
                        $days === 0 => ['Berakhir hari ini', 'text-amber-800'],
                        $days <= 30 => ["Sisa $days hari", 'text-amber-800'],
                        default => ['Aktif', 'text-emerald-700'],
                    };
                @endphp
                <tr class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-4 rounded-2xl border border-slate-200 bg-white p-4 lg:table-row lg:rounded-none lg:border-0 lg:hover:bg-sky-50/50">
                    <th scope="row" class="col-span-2 lg:px-5 lg:py-4">
                        <div class="flex items-center gap-3">
                            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-lg text-blue-700"><i class="ri-building-4-line"></i></span>
                            <span class="min-w-0 font-bold leading-5 wrap-anywhere">{{ $contract->name }}</span>
                        </div>
                    </th>
                    <td class="min-w-0 lg:px-4 lg:text-right">
                        <span class="mb-1 block text-xs text-slate-500 lg:hidden">Nilai kontrak</span>
                        <span class="font-bold tabular-nums wrap-anywhere">{{ $contract->value }}</span>
                    </td>
                    <td class="lg:px-5">
                        <span class="mb-1 block text-xs text-slate-500 lg:hidden">Berakhir pada</span>
                        <span class="font-semibold">{{ $contract->expiry }}</span>
                        <span class="mt-1 flex items-center gap-1.5 text-xs font-semibold {{ $color }}">
                            <span aria-hidden="true" class="size-1.5 rounded-full bg-current"></span>{{ $state }}
                        </span>
                    </td>
                    <td class="col-span-2 max-lg:border-t max-lg:border-slate-100 max-lg:pt-3 lg:px-4">
                        @include('admin.kerjasama.capacity-badges', ['agreement' => $contract])
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-4 text-xs leading-5 text-slate-600">Kuota tenaga per kontrak · OCS untuk Cleaning Service, SCR untuk Security.</p>
    <div class="mt-4">{{ $contracts->links() }}</div>
@endif
