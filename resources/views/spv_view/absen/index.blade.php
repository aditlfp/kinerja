<x-app-layout>
    @php
        $now = Carbon\Carbon::now()->format('Y-m');
        $defaultMonth = $filter ?? $now;
        $backRoute = route('dashboard.index');
        $mapRoute = request()->routeIs('manajemen_absensi') ? 'manajemen.absen.map' : 'spv.absen.map';
    @endphp
     <div class="pt-5 bg-transparent ring-0 shadow-none"></div>
    <div class="min-h-screen max-w-[100vw] rounded-md overflow-x-hidden bg-slate-50 px-4 py-5 text-slate-800 sm:px-6">
        <div class="mx-auto w-full max-w-7xl">
            <div class="mb-6 flex items-center justify-between gap-3">
                <a href="{{ $backRoute }}">
                    <img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-24 sm:w-32">
                </a>
                <p class="flex items-center gap-2 text-sm font-black text-slate-500 sm:text-lg">
                    <i class="ri-calendar-check-line"></i> Riwayat Absensi
                </p>
            </div>

            <div class="mb-5 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="border-l-4 border-sky-500 pl-3 text-lg font-black uppercase sm:text-xl">Riwayat Absensi Karyawan</p>
                    <p class="mt-2 pl-4 text-sm text-slate-500">Pantau kehadiran berdasarkan periode dan penempatan.</p>
                </div>
                <span class="rounded-lg bg-white px-3 py-2 text-xs font-semibold text-slate-500 shadow-sm ring-1 ring-slate-200 sm:text-sm">
                    {{ $absen->total() }} data
                </span>
            </div>

          
            <div class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                <form action="{{ url()->current() }}" method="GET"
                    class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">

                    {{-- Penempatan --}}
                    <div class="min-w-0">
                        <label for="mitra"
                            class="mb-1.5 block text-sm font-semibold text-slate-700">
                            Penempatan
                        </label>

                        <select name="mitra" id="mitra"
                            class="select select-bordered h-11 min-h-0 w-full rounded-xl border-slate-200 bg-white px-3 text-sm focus:border-sky-500 focus:outline-none">
                            <option value="">Semua penempatan</option>
                            @forelse($mitra as $item)
                                <option value="{{ $item->id }}" {{ $filterMitra == $item->id ? 'selected' : '' }}>
                                    {{ $item->client->name }}
                                </option>
                            @empty
                                <option disabled>~ Mitra kosong ~</option>
                            @endforelse
                        </select>
                    </div>

                    {{-- Periode --}}
                    <div class="min-w-0">
                        <label for="search"
                            class="mb-1.5 block text-sm font-semibold text-slate-700">
                            Periode
                        </label>

                        <input type="month" name="search" id="search"
                            value="{{ $defaultMonth }}"
                            max="{{ $now }}"
                            class="input input-bordered h-11 min-h-0 w-full rounded-xl border-slate-200 bg-white px-3 text-sm focus:border-sky-500 focus:outline-none">
                    </div>

                    {{-- Button --}}
                    <button type="submit"
                        class="flex h-11 w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-xl bg-sky-500 px-5 text-sm font-semibold text-white transition hover:bg-sky-600 sm:w-auto">
                        <i class="ri-search-2-line"></i>
                        Tampilkan
                    </button>

                </form>
            </div>


            <div class="space-y-3 sm:hidden">
                @forelse($absen as $item)
                    @if($item)
                    <article class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                        <div class="mb-3 flex items-start gap-3">
                            @if ($item->image !== 'no-image.jpg' && Storage::disk('public')->exists('images/' . $item->image))
                                <img src="{{ asset('storage/images/' . $item->image) }}" alt="Foto {{ $item->user->nama_lengkap }}" class="h-12 w-12 rounded-xl object-cover">
                            @else
                                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-slate-100 text-slate-400"><i class="ri-user-line text-xl"></i></div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-bold">{{ ucwords(strtolower($item->user->nama_lengkap)) }}</p>
                                <p class="text-xs text-slate-500">{{ $item->kerjasama->client->panggilan }}</p>
                            </div>
                            <span class="whitespace-nowrap text-xs text-slate-500">{{ Carbon\Carbon::parse($item->tanggal_absen)->format('d M Y') }}</span>
                        </div>
                        <dl class="grid grid-cols-[1fr_auto] gap-y-2 text-sm">
                            <dt class="text-slate-500">Shift</dt>
                            <dd class="text-right font-medium">{{ $item->shift?->shift_name ?? '-' }}<br><span class="text-xs text-slate-500">{{ $item->shift?->jam_start ?? '-' }} - {{ $item->shift?->jam_end ? Carbon\Carbon::parse($item->shift->jam_end)->subHour(1)->format('H:i') : '-' }}</span></dd>
                            <dt class="text-slate-500">Masuk - pulang</dt>
                            <dd class="text-right font-medium">{{ $item->absensi_type_masuk ?? '-' }} - {{ $item->absensi_type_pulang ?? 'Kosong' }}</dd>
                            <dt class="text-slate-500">Keterangan</dt>
                            <dd class="text-right font-semibold {{ $item->keterangan === 'masuk' ? 'text-emerald-600' : ($item->keterangan === 'telat' ? 'text-red-600' : 'text-amber-600') }}">{{ ucfirst($item->keterangan ?? '-') }}</dd>
                        </dl>
                        <a href="{{ route($mapRoute, $item->id) }}" class="mt-4 block rounded-lg bg-sky-50 px-3 py-2 text-center text-sm font-semibold text-sky-600 transition hover:bg-sky-100">Lihat koordinat</a>
                    </article>
                    @else
                    <div class="rounded-xl bg-white py-10 text-center text-sm text-slate-500 ring-1 ring-slate-200">~ Data kosong ~</div>
                    @endif
                @empty
                    <div class="rounded-xl bg-white py-10 text-center text-sm text-slate-500 ring-1 ring-slate-200">~ Data kosong ~</div>
                @endforelse
            </div>

            <div class="hidden overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 sm:block">
                <div class="overflow-x-auto">
                    <table class="table w-full text-xs font-semibold sm:text-sm">
                        <thead><tr class="bg-slate-100 text-center text-slate-700"><th>#</th><th>Foto</th><th class="text-start">Nama</th><th>Shift</th><th>Penempatan</th><th>Tanggal</th><th>Masuk - pulang</th><th>Keterangan</th><th>Lokasi</th></tr></thead>
                        <tbody>
                            @forelse ($absen as $index => $item)
                                <tr class="text-center hover:bg-sky-50/50">
                                    <td>{{ $absen->firstItem() + $index }}.</td>
                                    <td>
                                        @if ($item->image !== 'no-image.jpg' && Storage::disk('public')->exists('images/' . $item->image))
                                            <img loading="lazy" src="{{ asset('storage/images/' . $item->image) }}" alt="Foto {{ $item->user->nama_lengkap }}" class="mx-auto h-12 w-16 rounded-lg object-cover">
                                        @else
                                            <div class="mx-auto flex h-12 w-16 items-center justify-center rounded-lg bg-slate-100 text-slate-400"><i class="ri-user-line text-xl"></i></div>
                                        @endif
                                    </td>
                                    <td class="text-start">{{ ucwords(strtolower($item->user->nama_lengkap)) }}</td>
                                    <td>{{ $item->shift?->shift_name ?? '-' }}<br><span class="text-xs text-slate-500">{{ $item->shift?->jam_start ?? '-' }} - {{ $item->shift?->jam_end ? Carbon\Carbon::parse($item->shift->jam_end)->subHour(1)->format('H:i') : '-' }}</span></td>
                                    <td>{{ $item->kerjasama->client->panggilan }}</td>
                                    <td>{{ Carbon\Carbon::parse($item->tanggal_absen)->format('d M Y') }}</td>
                                    <td>{{ $item->absensi_type_masuk ?? '-' }}<br>-<br>{{ $item->absensi_type_pulang ?? 'Kosong' }}</td>
                                    <td><span class="rounded-full px-2.5 py-1 text-xs {{ $item->keterangan === 'masuk' ? 'bg-emerald-100 text-emerald-700' : ($item->keterangan === 'telat' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700') }}">{{ ucfirst($item->keterangan ?? '-') }}</span></td>
                                    <td><a href="{{ route($mapRoute, $item->id) }}" class="rounded-lg bg-sky-500 px-3 py-2 text-xs font-semibold text-white transition hover:bg-sky-600">Lihat koordinat</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="py-10 text-center text-slate-500">~ Data kosong ~</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-5">{{ $absen->links() }}</div>
            <div class="mt-4 flex justify-stretch sm:justify-end">
                <a href="{{ $backRoute }}" class="w-full rounded-lg bg-slate-200 px-4 py-2 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-300 sm:w-auto">Kembali</a>
            </div>
        </div>
    </div>
</x-app-layout>
