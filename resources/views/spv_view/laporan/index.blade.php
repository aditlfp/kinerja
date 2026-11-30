<x-app-layout>
    <div class="pt-5 bg-transparent ring-0 shadow-none"></div>
    <div class="min-h-screen max-w-[100vw] overflow-x-hidden bg-slate-50 px-5 py-4 text-slate-800 sm:-mx-10 sm:px-6 sm:py-5">
        <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-3">
            <a href="{{ route('dashboard.index') }}">
                <img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-24 sm:w-32">
            </a>
            <p class="flex items-center gap-2 text-sm font-black text-slate-500 sm:text-lg">
                <i class="ri-file-list-3-line"></i> Data Laporan
            </p>
        </div>

        <div class="mx-auto w-full max-w-7xl px-1 pt-8 sm:px-0">
            <div class="mb-5 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="border-l-4 border-sky-500 pl-3 text-lg font-black uppercase sm:text-xl">Data Laporan</p>
                <span class="rounded-lg bg-white px-3 py-2 text-xs font-semibold text-slate-500 shadow-sm ring-1 ring-slate-200 sm:text-sm">
                    {{ $laporan->total() }} laporan
                </span>
            </div>

            <div class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                <form method="GET" action="{{ url('/Management/spv-laporan') }}" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto] sm:items-end">
                    <div class="w-full min-w-0">
                        <label for="date_from" class="mb-1 block text-sm font-semibold text-slate-700">Tanggal mulai</label>
                        <input type="date" name="date_from" id="date_from" value="{{ $dateFrom }}" class="input input-bordered w-full focus:border-sky-500 focus:outline-none">
                    </div>
                    <div class="w-full min-w-0">
                        <label for="date_end" class="mb-1 block text-sm font-semibold text-slate-700">Tanggal selesai</label>
                        <input type="date" name="date_end" id="date_end" value="{{ $dateEnd }}" class="input input-bordered w-full focus:border-sky-500 focus:outline-none">
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-sky-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-sky-600 sm:w-auto">Filter</button>
                    @if ($dateFrom || $dateEnd)
                        <a href="{{ url('/Management/spv-laporan') }}" class="w-full rounded-lg bg-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-300 sm:w-auto">Reset</a>
                    @endif
                </form>
                @if ($errors->has('date_end'))
                    <p class="mt-2 text-sm font-semibold text-red-500">{{ $errors->first('date_end') }}</p>
                @endif
            </div>

            <div class="space-y-3 p-3 sm:hidden">
                @forelse ($laporan as $item)
                    <article class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                        <div class="mb-3 flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-400">#{{ $laporan->firstItem() + $loop->index }}</span>
                            <span class="text-xs text-slate-500">{{ $item->created_at?->format('Y-m-d') ?? '-' }}</span>
                        </div>
                        <div class="mb-3 flex gap-2 overflow-hidden">
                            @foreach (['image1', 'image2', 'image3', 'image4', 'image5'] as $image)
                                @if ($item->{$image})
                                    <img src="{{ asset('storage/' . $item->{$image}) }}" alt="Foto laporan" class="h-14 w-14 rounded-lg object-cover ring-1 ring-slate-200">
                                @endif
                            @endforeach
                        </div>
                        <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                            <dt class="font-semibold text-slate-500">Keterangan</dt>
                            <dd class="break-words">{{ $item->keterangan ?? '-' }}</dd>
                            <dt class="font-semibold text-slate-500">Nilai</dt>
                            <dd>{{ $item->nilai ?? '-' }}</dd>
                        </dl>
                    </article>
                @empty
                    <div class="rounded-xl bg-white py-10 text-center text-sm text-slate-500 ring-1 ring-slate-200">~ Data Kosong ~</div>
                @endforelse
            </div>

            <div class="mb-3 max-w-full overflow-x-auto p-1 sm:hidden">
                {{ $laporan->links() }}
            </div>

            <div class="hidden overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 sm:block">
                <div class="overflow-x-auto">
                    <table class="table w-full text-xs sm:text-sm" id="searchTable">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700">
                                <th class="w-12">#</th>
                                <th>Foto Laporan</th>
                                <th>Keterangan</th>
                                <th>Nilai</th>
                                <th class="text-center">Tanggal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($laporan as $item)
                                <tr class="hover:bg-sky-50/50">
                                    <td class="font-semibold text-slate-500">{{ $laporan->firstItem() + $loop->index }}</td>
                                    <td>
                                        <div class="flex min-w-[280px] gap-2">
                                            @foreach (['image1', 'image2', 'image3', 'image4', 'image5'] as $image)
                                                @if ($item->{$image})
                                                    <img src="{{ asset('storage/' . $item->{$image}) }}" alt="Foto laporan" class="h-12 w-12 rounded-lg object-cover ring-1 ring-slate-200 sm:h-16 sm:w-16">
                                                @endif
                                            @endforeach
                                            @if (!collect(['image1', 'image2', 'image3', 'image4', 'image5'])->contains(fn ($image) => $item->{$image}))
                                                <span class="text-slate-400">Tidak ada foto</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="min-w-[180px]">{{ $item->keterangan ?? '-' }}</td>
                                    <td>{{ $item->nilai ?? '-' }}</td>
                                    <td class="whitespace-nowrap text-center">{{ $item->created_at?->format('Y-m-d') ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-10 text-center text-slate-500">~ Data Kosong ~</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-col gap-4 border-t border-slate-100 p-3 sm:flex-row sm:items-center sm:justify-between sm:p-4">
                    <div class="text-xs text-slate-500 sm:text-sm">Menampilkan laporan yang tersedia</div>
                    <div class="max-w-full overflow-x-auto">{{ $laporan->links() }}</div>
                </div>
            </div>

            <div class="mt-4 flex justify-stretch sm:justify-end">
                <a href="{{ route('dashboard.index') }}" class="w-full rounded-lg bg-slate-200 px-4 py-2 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-300 sm:w-auto">Kembali</a>
            </div>
        </div>
    </div>
</x-app-layout>
