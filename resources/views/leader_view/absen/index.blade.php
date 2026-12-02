<x-app-layout>
    <div class="min-h-screen w-full bg-slate-50 px-3 py-4 text-slate-800 sm:px-5 lg:px-6">
        <div class="mx-auto w-full max-w-7xl">
            <div class="mb-4 flex items-center justify-between gap-3">
                <img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-28 sm:w-32">
                <a href="{{ route('dashboard.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-white px-3 text-sm font-semibold text-slate-700 shadow-xs ring-1 ring-slate-200 hover:bg-slate-50"><i class="ri-home-4-line"></i> Dashboard</a>
            </div>
            <div class="rounded-2xl bg-white px-3 py-6 shadow-xs ring-1 ring-slate-900/5 sm:px-6 sm:py-10">
                <p class="border-l-4 border-sky-500 px-2 text-center text-lg font-bold uppercase sm:text-2xl">Riwayat Absensi <br>{{ auth()->user()->kerjasama->client_id == 1 ? '' : ', '.auth()->user()->kerjasama->client->name }}</p>
            <div class="my-2 flex w-full flex-col items-center justify-start sm:justify-center">
                <div class="my-5 grid w-full gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,24rem)] lg:items-end">
                    <div class="w-full min-w-0 rounded-md">
                            @php
                                $isMitra = Auth::user()->divisi->jabatan->code_jabatan === 'MITRA';
                                $isCoScr = Auth::user()->divisi->jabatan->code_jabatan === 'CO-SCR';
                                $isDireksi = Auth::user()->devisi_id == 18;
                                $isSpvW = Auth::user()->jabatan->code_jabatan == 'SPV-W';

                                if ($isDireksi) {
                                    $now = Carbon\Carbon::now()->format('Y-m-d');
                                } else {
                                    $now = Carbon\Carbon::now()->format('Y-m');
                                }
                                $defaultMonth = $filter ?? $now;
                            @endphp

                            @if($isMitra)
                                <form action="{{ route('mitra_absensi') }}" method="GET" class="grid w-full gap-2 sm:max-w-xl sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <input type="month" name="search" id="search" value="{{ $defaultMonth }}" max="{{ $now }}" placeholder="pilih bulan..." class="input input-bordered w-full min-w-0" />
                                    <button type="submit" class="btn btn-info w-full sm:w-auto">FILTER</button>
                                </form>

                            @elseif($isCoScr)
                                <form action="{{ route('danru_absensi') }}" method="GET" class="grid w-full gap-2 sm:max-w-xl sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <div class="flex min-w-0 flex-col">
                                        <input type="month" name="search" id="search" value="{{ $defaultMonth }}" max="{{ $now }}" placeholder="pilih bulan..." class="input input-md input-bordered w-full min-w-0 rounded-none" />
                                        @if(Auth::user()->jabatan->code_jabatan == 'SPV-W')
                                            <select name="mitra" class="select select-bordered select-sm w-full rounded-none text-xs text-black">
                                                <option disabled selected>~Pilih Mitra~</option>
                                                @forelse($mitra as $i)
                                                    <option value="{{ $i->id }}" {{ $filterMitra == $i->id ? 'selected' : '' }}>{{ $i->client->name }}</option>
                                                @empty
                                                    <option disabled>~Mitra Kosong~</option>
                                                @endforelse
                                            </select>
                                        @endif
                                    </div>
                                    <button type="submit" class="btn btn-info h-full w-full rounded-none sm:w-auto">FILTER</button>
                                </form>

                            @elseif($isDireksi)
                                <form action="{{ route('direksi_absensi') }}" method="GET" class="grid w-full gap-2 sm:max-w-2xl sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end">
                                    <select name="mitra" class="select select-bordered w-full min-w-0 text-xs text-black">
                                        <option disabled selected>~Pilih Mitra~</option>
                                        @forelse($mitra as $i)
                                            <option value="{{ $i->id }}" {{ $filterMitra == $i->id ? 'selected' : '' }}>{{ $i->client->name }}</option>
                                        @empty
                                            <option disabled>~Mitra Kosong~</option>
                                        @endforelse
                                    </select>
                                    <input type="date" name="search" id="search" value="{{ $defaultMonth }}" max="{{ $now }}" placeholder="pilih tanggal..." class="input input-bordered w-full min-w-0 text-sm" />
                                    <button type="submit" class="btn btn-info h-10 w-full sm:col-span-2 lg:col-span-1 lg:w-auto">FILTER</button>
                                </form>
                            @elseif($isSpvW)
                                <form method="GET" class="grid w-full min-w-0 gap-3 rounded-xl border border-base-200 bg-base-100 p-3 shadow-xs sm:flex sm:items-end sm:p-4">
                                    <div class="form-control w-full min-w-0 sm:w-48 sm:flex-none">
                                        <label class="label pb-1"><span class="label-text text-xs font-semibold">Bulan</span></label>
                                        <input type="month" name="search" id="search" value="{{ $defaultMonth }}" max="{{ $now }}"
                                            class="input input-bordered input-sm !w-full focus:input-primary text-xs" />
                                    </div>

                                    <div class="form-control w-full min-w-0 sm:w-48 sm:flex-none">
                                        <label class="label pb-1"><span class="label-text text-xs font-semibold">Mitra</span></label>
                                        <select name="mitra" class="select select-bordered select-sm !w-full min-w-0 focus:select-primary text-xs">
                                            <option disabled selected>Pilih Mitra</option>
                                            @forelse($mitra as $i)
                                                <option value="{{ $i->id }}" {{ $filterMitra == $i->id ? 'selected' : '' }}>
                                                    {{ ucwords(strtolower($i->client->panggilan ?: $i->client->name)) }}
                                                </option>
                                            @empty
                                                <option disabled>Mitra Kosong</option>
                                            @endforelse
                                        </select>
                                    </div>

                                    <div class="form-control w-full min-w-0 sm:w-48 sm:flex-none">
                                        <label class="label pb-1"><span class="label-text text-xs font-semibold">User</span></label>
                                        <select name="user" id="user" {{ $filterMitra ? '' : 'disabled' }}
                                                class="select select-bordered select-sm !w-full min-w-0 focus:select-primary text-xs">
                                            <option disabled selected>Pilih User</option>
                                            @forelse($users as $u)
                                                <option value="{{ $u->id }}" {{ request('user') == $u->id ? 'selected' : '' }}>
                                                    {{ ucwords(strtolower($u->nama_lengkap)) }}
                                                </option>
                                            @empty
                                                <option disabled>User Kosong</option>
                                            @endforelse
                                        </select>
                                    </div>

                                    <div class="w-full sm:w-auto sm:flex-none">
                                        <button type="submit" class="btn btn-info btn-sm w-full px-8 text-white">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                                            </svg>
                                            FILTER
                                        </button>
                                    </div>
                                </form>
                            @else
                                <form action="{{ url('LEADER/leader-absensi') }}" method="GET" class="grid w-full gap-2 sm:max-w-xl sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <input type="month" name="search" id="search" value="{{ $defaultMonth }}" max="{{ $now }}" placeholder="pilih bulan..." class="input input-bordered w-full min-w-0 text-sm" />
                                    <button type="submit" class="btn btn-info w-full sm:w-auto">FILTER</button>
                                </form>
                            @endif
                        </div>

                        @if (!$isSpvW)
                            <div class="w-full min-w-0 lg:max-w-sm">
                                <x-search class="w-full" />
                            </div>
                        @endif
                    </div>
                </div>

                <div class="table-scroll w-full min-w-0 overflow-x-auto">
                    <table id="searchTable" class="table w-full min-w-[760px] bg-slate-50 text-xs font-semibold table-xs table-zebra sm:min-w-[900px] sm:table-md sm:text-md">
                        <thead>
							<tr class="text-center">
								<th class="p-1 py-2 bg-slate-300 rounded-tl-2xl px-8">Foto</th>
                                <th class="p-1 py-2 bg-slate-300">Nama</th>
								<th class="p-1 py-2 bg-slate-300 px-12">Shift</th>
								@if(auth()->user()->id == 175)
								<th class="p-1 py-2 bg-slate-300">Penempatan</th>
								@endif
								<th class="p-1 py-2 bg-slate-300 px-6">Tanggal</th>
								<th class="p-1 px-5 py-2 bg-slate-300">Masuk - pulang</th>
								@if(Auth::user()->devisi_id == 8)
								    <th class="p-1 py-2 bg-slate-300">Keterangan</th>
								    <th class="p-1 py-2 bg-slate-300 rounded-tr-2xl">Lokasi Absen</th>
								@else
								    <th class="p-1 py-2 bg-slate-300 rounded-tr-2xl">Keterangan</th>
								@endif
							</tr>
						</thead>
                        <tbody>
                            @forelse ($absen as $i)
                            <tr>
                                @if ($i->image == 'no-image.jpg')
									<td>
										<x-no-img />
									</td>
								@elseif(Storage::disk('public')->exists('images/' . $i->image))
									<td><img class="h-16 w-16 rounded-md object-cover lazy lazy-image sm:h-auto sm:w-[120px]" loading="lazy" src="{{ asset('storage/images/' . $i->image) }}" data-src="{{ asset('storage/images/' . $i->image) }}" alt="" srcset=""></td>
								@else
								    <td>
										<x-no-img />
									</td>
								@endif
                                <td class="p-1 wrap-break-word whitespace-pre-wrap line-clamp-3">{{ ucwords(strtolower($i->user->nama_lengkap)) }}</td>
                                <td class="p-1 text-center">{{ $i->shift?->shift_name }}, <br> {{ Carbon\Carbon::parse($i->shift?->jam_start)->format('H:i') }} - {{ Carbon\Carbon::parse($i->shift?->jam_end)->subHour(1)->format('H:i') }}</td>
                                @if(auth()->user()->id == 175)
								<td class="p-1 text-center">
								    {{ $i->kerjasama->client->panggilan ?: $i->kerjasama->client->name }}
								</td>
								@endif
                                <td class="p-1 text-center"><p>{{ $i->tanggal_absen }}</p></td>
                                <td class="p-1 ">
                                    <span class="flex flex-col justify-center text-center">
                                        <span>{{ Carbon\Carbon::parse($i->absensi_type_masuk)->format('H:i') }}</span>
                                        <span> - </span>
                                        @if($i->absensi_type_pulang == null)
                                            <span class="font-semibold text-red-500 capitalize">kosong</span>
                                        @elseif($i->absensi_type_pulang == 'Tidak Absen Pulang')
                                            <span class="font-semibold text-yellow-500 capitalize">{{ Carbon\Carbon::parse($i->absensi_type_pulang)->format('H:i') }}</span>
                                        @else
                                            {{ Carbon\Carbon::parse($i->absensi_type_pulang)->format('H:i') }}
                                        @endif
                                    </span>
                                </td>
                                @php
                                    $jamAbs = $i->absensi_type_masuk ?? '00:00:00';
                                    $jamStr = $i->shift?->jam_start ?? '00:00:00';

                                    // Determine time format
                                    $formatAbs = strlen($jamAbs) === 5 ? 'H:i' : 'H:i:s';
                                    $formatStr = strlen($jamStr) === 5 ? 'H:i' : 'H:i:s';

                                    // Parse times using Carbon
                                    $jAbs = Carbon\Carbon::createFromFormat($formatAbs, $jamAbs);
                                    $jJad = Carbon\Carbon::createFromFormat($formatStr, $jamStr);

                                    // Calculate the difference
                                    $jDiff = $jAbs->diff($jJad);

                                    // Build readable difference
                                    $diffHasil = '';
                                    if ($jDiff->h > 0) {
                                        $diffHasil .= $jDiff->format('%h Jam ');
                                    }
                                    if ($jDiff->i > 0) {
                                        $diffHasil .= $jDiff->format('%i Menit ');
                                    }
                                    if ($jDiff->s > 0) {
                                        $diffHasil .= $jDiff->format('%s Detik');
                                    }

                                    $diffHasil = trim($diffHasil);
                                @endphp

                                @if(Auth::user()->devisi_id == 8)
                                    <td>
                                        <div class="flex items-center justify-center">
                                            @if ($i->keterangan == 'masuk')
                                            <span class="gap-2 overflow-hidden badge badge-success">{{ $i->keterangan }}</span>
                                            @elseif($i->keterangan == 'telat')
                                            <span class="gap-2 overflow-hidden text-xs text-center rounded-md badge badge-error" style="height: 50pt; width: 60pt;">Terlambat,<br>{{ $diffHasil }}</span>
                                            @else
                                            <span class="gap-2 overflow-hidden badge badge-warning">{{ $i->keterangan }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="overflow-hidden">
                                        <a href="{{ route('mitra-lihatMap', $i->id) }}" class="overflow-hidden text-xs btn btn-sm btn-info">Lihat Koordinat</a>
                                    </td>
                                @else
                                <td>
                                    <div class="flex items-center justify-center">
                                        @if ($i->keterangan == 'masuk')
                                        <span class="gap-2 overflow-hidden badge badge-success">{{ $i->keterangan }}</span>
                                        @elseif($i->keterangan == 'telat')
                                        <span class="gap-2 overflow-hidden text-xs text-center rounded-md badge badge-error" style="height: 50pt; width: 60pt;">{{ $i->keterangan }},<br>{{ $diffHasil }}</span>
                                        @else
                                        <span class="gap-2 overflow-hidden badge badge-warning">{{ $i->keterangan }}</span>
                                        @endif
                                    </div>
                                </td>
                                @endif
                            </tr>
                            @empty
                                <tr class="text-center">
                                    <td colspan="7">
                                        ~ Data Kosong ~
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div id="pag-1" class="mx-10 my-2">
                    {{ $absen->links() }}
                </div>
            </div>
            </div>
        </div>
    </div>
</x-app-layout>
