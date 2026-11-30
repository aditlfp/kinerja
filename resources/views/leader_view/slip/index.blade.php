<x-app-layout>
    <div class="min-h-screen max-w-[100vw] overflow-x-hidden bg-slate-50 px-5 py-4 text-slate-800 sm:px-6 sm:py-5">
        <div class="mx-auto w-full max-w-7xl">
            <div class="mb-5 flex items-center justify-between gap-3">
                <a href="{{ route('dashboard.index') }}"><img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-24 sm:w-32"></a>
                <p class="flex items-center gap-2 text-sm font-black text-slate-500 sm:text-lg"><i class="ri-wallet-3-line"></i> Slip Gaji Karyawan</p>
            </div>

            <div class="pt-4">
                <div class="mb-5 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="border-l-4 border-sky-500 pl-3 text-lg font-black uppercase sm:text-xl">List Gaji Karyawan</p>
                    <span class="rounded-lg bg-white px-3 py-2 text-xs font-semibold text-slate-500 shadow-sm ring-1 ring-slate-200 sm:text-sm">{{ $slip->count() }} slip</span>
                </div>

                <div class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                    <form action="{{ Auth::user()->kerjasama_id == 1 ? route('slip-karyawan') : (Auth::user()->jabatan_id == 11 ? route('danru-slip') : route('leader-slip')) }}" method="GET" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                        @if(Auth::user()->kerjasama_id == 1)
                            <div class="min-w-0">
                                <label for="penempatan" class="mb-1 block text-sm font-semibold text-slate-700">Pilih mitra</label>
                                <select name="penempatan" id="penempatan" class="select select-bordered w-full text-sm focus:border-sky-500 focus:outline-none">
                                    <option disabled {{ !$penempatan ? 'selected' : '' }}>~ Pilih Mitra ~</option>
                                    @forelse($mitra as $i)
                                        @if((Auth::user()->devisi_id === 26 && $i->id !== 1) || Auth::user()->devisi_id !== 26)
                                            <option value="{{ $i->id }}" {{ $penempatan == $i->id ? 'selected' : '' }}>{{ $i->client->name }}</option>
                                        @endif
                                    @empty
                                        <option disabled>~ Mitra Kosong ~</option>
                                    @endforelse
                                </select>
                            </div>
                        @endif
                        <div class="min-w-0">
                            <label for="bulan" class="mb-1 block text-sm font-semibold text-slate-700">Periode</label>
                            <input type="month" name="bulan" id="bulan" value="{{ $bulan ?: Carbon\Carbon::now()->subMonth()->format('Y-m') }}" max="{{ Carbon\Carbon::now()->addMonth()->format('Y-m') }}" class="input input-bordered w-full focus:border-sky-500 focus:outline-none">
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-sky-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-sky-600 sm:w-auto"><i class="ri-search-2-line"></i> Tampilkan</button>
                    </form>
                </div>

                @php
                    $slipRows = $slip->map(function ($i) {
                        $income = $i?->gaji_pokok + $i?->gaji_lembur + $i?->tj_jabatan + $i?->tj_kehadiran + $i?->tj_kinerja + $i?->tj_lain;
                        $deduction = $i?->bpjs + $i?->pinjaman + $i?->absen + $i?->lain_lain;
                        $name = $i?->user->kerjasama->client->name ?? '';
                        $words = preg_split('/\s+/', $name);
                        $prefixes = ['PT.', 'CV', 'MTS'];
                        $locations = ['Ponorogo', 'Madiun', 'Lamongan', 'Surabaya', 'babat', 'gresik', '(rusunawa)', 'ngabar', 'ngabar)'];
                        $first = $words[0] ?? '';
                        $last = end($words) ?: '';
                        $hasPrefix = in_array(strtoupper(rtrim($first, '.')), array_map(fn ($p) => rtrim($p, '.'), $prefixes));
                        $hasLocation = in_array(strtolower(rtrim($last, '.')), array_map(fn ($p) => strtolower(rtrim($p, '.')), $locations));
                        $initials = collect($words)->skip($hasPrefix ? 1 : 0)->map(fn ($word) => strtoupper(mb_substr(preg_replace('/[^A-Za-z]/u', '', $word), 0, 1)))->implode('');
                        $closing = collect($words)->take($hasLocation ? count($words) - 1 : 0)->map(fn ($word) => strtoupper(mb_substr(preg_replace('/[^A-Za-z]/u', '', $word), 0, 1)))->implode('');
                        $middle = collect($words)->skip(1)->take(1)->map(fn ($word) => strtoupper(mb_substr(preg_replace('/[^A-Za-z]/u', '', $word), 0, 1)))->implode('');
                        $placement = count($words) > 2 ? ($hasPrefix && $hasLocation ? "$first $middle $last" : ($hasPrefix ? "$first $initials" : ($hasLocation ? "$closing $last" : $initials))) : $name;
                        return compact('i', 'income', 'deduction', 'placement');
                    });
                @endphp

                <div class="space-y-3 sm:hidden">
                    @forelse($slipRows as $row)
                        <article class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                            <div class="mb-3 flex items-start justify-between gap-3">
                                <div><p class="font-bold">{{ \Illuminate\Support\Str::title(Str::lower($row['i']?->karyawan)) }}</p><p class="text-xs text-slate-500">{{ $row['placement'] }}</p></div>
                                <span class="whitespace-nowrap text-xs text-slate-500">{{ Carbon\Carbon::createFromFormat('Y-m', $row['i']?->bulan_tahun)->isoFormat('MMM Y') }}</span>
                            </div>
                            <dl class="grid grid-cols-[1fr_auto] gap-y-2 text-sm">
                                <dt class="text-slate-500">Penghasilan</dt><dd class="font-semibold">{{ toRupiah($row['income']) }}</dd>
                                <dt class="text-slate-500">Potongan</dt><dd class="font-semibold text-red-600">{{ toRupiah($row['deduction']) }}</dd>
                                <dt class="border-t border-slate-100 pt-2 font-bold">Total penerimaan</dt><dd class="border-t border-slate-100 pt-2 font-bold text-sky-600">{{ toRupiah($row['income'] - $row['deduction']) }}</dd>
                            </dl>
                        </article>
                    @empty
                        <div class="rounded-xl bg-white py-10 text-center text-sm text-slate-500 ring-1 ring-slate-200">~ Data Kosong ~</div>
                    @endforelse
                </div>

                <div class="hidden overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 sm:block">
                    <div class="overflow-x-auto">
                        <table class="table w-full text-xs font-semibold table-zebra sm:text-sm">
                            <thead><tr class="bg-slate-100 text-center text-slate-700"><th>#</th><th class="text-start">Nama Lengkap</th><th class="text-start">Penempatan</th><th>Bulan Tahun</th><th>Penghasilan</th><th>Potongan</th><th>Total Penerimaan</th></tr></thead>
                            <tbody>
                                @forelse($slipRows as $index => $row)
                                    <tr class="text-center hover:bg-sky-50/50"><td>{{ $index + 1 }}.</td><td class="text-start">{{ \Illuminate\Support\Str::title(Str::lower($row['i']?->karyawan)) }}</td><td class="text-start">{{ $row['placement'] }}</td><td>{{ Carbon\Carbon::createFromFormat('Y-m', $row['i']?->bulan_tahun)->isoFormat('MMMM Y') }}</td><td>{{ toRupiah($row['income']) }}</td><td>{{ toRupiah($row['deduction']) }}</td><td class="font-bold">{{ toRupiah($row['income'] - $row['deduction']) }}</td></tr>
                                @empty
                                    <tr><td colspan="7" class="py-10 text-center text-slate-500">~ Data Kosong ~</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 flex justify-stretch sm:justify-end"><a href="{{ route('dashboard.index') }}" class="w-full rounded-lg bg-slate-200 px-4 py-2 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-300 sm:w-auto">Kembali</a></div>
            </div>
        </div>
    </div>
</x-app-layout>
