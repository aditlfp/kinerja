<x-admin-layout :fullWidth="true">
    @section('title', 'BulkUpdate')
    @include('admin.user.bulk-style')
    @php
        $step = !$state ? 1 : (isset($state['items']) ? 3 : 2);
        $steps = ['Pilih Excel', 'Cocokkan kolom', 'Periksa & simpan'];
    @endphp
    <section id="bulk-names" aria-labelledby="bulk-title">
        <a href="{{ route('admin.user.index') }}" class="bn-back">← Data User</a>
        <h1 id="bulk-title">Perbarui nama lengkap dari Excel</h1>
        <p class="bn-note">Gunakan username untuk menemukan akun. Anda bisa memeriksa setiap perubahan sebelum menyimpan.</p>
        <ol class="bn-flow" aria-label="Tahap impor">
            @foreach ($steps as $i => $label)
                <li @if($i + 1 === $step) aria-current="step" @elseif($i + 1 < $step) class="done" @endif>
                    <b>{{ $i + 1 < $step ? '✓' : $i + 1 }}</b> {{ $label }}
                </li>
            @endforeach
        </ol>
        @if ($result = session('bulk_result'))
            <div role="status" class="mt-4 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                <strong>{{ $result['changed'] }} nama berhasil diperbarui.</strong> {{ $result['skipped'] }} baris dilewati.
                @if ($result['stale'])
                    <p>{{ $result['stale'] }} akun berubah atau dihapus setelah pratinjau. Periksa kembali sebelum mengimpor ulang.</p>
                @endif
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif


        @if (!$state)
            <form method="POST" action="{{ route('admin.user.bulkUpdate.upload') }}" enctype="multipart/form-data" class="bn-panel">
                @csrf
                <div class="bn-grid">
                    <label class="bn-drop">
                        <svg width="46" height="48" viewBox="0 0 46 48" fill="none" aria-hidden="true">
                            <path d="M10 3h17l10 10v31H10z" stroke="currentColor" stroke-width="2" fill="white"/>
                            <path d="M27 3v11h10M18 23h13m-13 6h13m-13 6h13" stroke="currentColor" stroke-width="2"/>
                            <rect x="1" y="15" width="21" height="22" rx="3" fill="currentColor"/>
                            <path d="m7 20 9 12m0-12L7 32" stroke="white" stroke-width="2.5"/>
                        </svg>
                        <strong id="bn-filename" aria-live="polite">Pilih atau seret berkas Excel ke sini</strong>
                        <span class="bn-note">.xlsx atau .xls · Maksimal 5 MB</span>
                        <input id="bn-upload" aria-label="Pilih berkas Excel" type="file" name="excel" accept=".xlsx,.xls" required>
                    </label>
                    <div>
                        <h2>Contoh isi Excel</h2>
                        <div class="bn-scroll">
                            <table class="bn-sheet" aria-label="Contoh lembar Excel">
                                <thead><tr><th></th><th>A</th><th>B</th></tr></thead>
                                <tbody>
                                    <tr class="chosen"><td class="bn-row">1</td><td>Username</td><td>Nama Lengkap</td></tr>
                                    <tr><td class="bn-row">2</td><td>SAC001</td><td>Rani Pratiwi</td></tr>
                                    <tr><td class="bn-row">3</td><td>SAC002</td><td>Arif Hidayat</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="bn-note">Nama kolom ditandai hijau. Urutan dan nama kolom di file Anda boleh berbeda.</p>
                    </div>
                </div>
                <div class="bn-line bn-bottom">
                    <p class="bn-note">Hanya lembar pertama yang dibaca, maksimal 5.000 baris data.</p>
                    <button class="bn-button">Baca kolom Excel <span aria-hidden="true">→</span></button>
                </div>
            </form>
            <script>
                document.getElementById('bn-upload').addEventListener('change', function () {
                    document.getElementById('bn-filename').textContent = this.files[0]?.name || 'Pilih atau seret berkas Excel ke sini';
                });
            </script>
        @else
            @php
                $header = $state['header'];
                $sample = array_filter($state['rows'], fn ($n) => $n <= 100, ARRAY_FILTER_USE_KEY);
                $mapping = $state['mapping'] ?? $state['suggested'];
                $initial = array_slice(array_filter($state['rows'], fn ($n) => $n >= $header, ARRAY_FILTER_USE_KEY), 0, 3, true);
                $titles = $state['rows'][$header] ?? [];
            @endphp
            <div class="bn-panel">
                <div class="bn-line">
                    <div class="bn-file">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <rect x="2" y="3" width="20" height="18" rx="3"/><path d="M2 9h20M2 15h20M9 9v12"/>
                        </svg>
                        <div><strong>{{ $state['file'] }}</strong><p class="bn-note">{{ $state['sheet'] }} · {{ count($state['columns']) }} kolom</p></div>
                    </div>
                    <form action="{{ route('admin.user.bulkUpdate.cancel') }}" method="POST">
                        @csrf
                        <input type="hidden" name="token" value="{{ $state['token'] }}">
                        <button class="bn-back">Ganti berkas</button>
                    </form>
                </div>
                @if ($step === 3)
                    <details class="bn-bottom" @if($errors->any()) open @endif>
                        <summary>Ubah pilihan kolom</summary>
                @endif
                    <form action="{{ route('admin.user.bulkUpdate.preview') }}" method="POST" id="bulk-mapping" style="margin-top:18px">
                        @csrf
                        <input type="hidden" name="token" value="{{ $state['token'] }}">
                        <label class="bn-label" for="bn-header">Di baris mana nama kolom berada?</label>
                        <p class="bn-note">Klik baris berisi “Username” dan “Nama Lengkap” pada tabel, atau pilih dari daftar. Jika baris pertama berisi data karyawan, pilih “Tanpa nama kolom”.</p>
                        <select id="bn-header" name="header">
                            <option value="0" @selected(!$header)>Tanpa nama kolom — baca mulai dari data pertama</option>
                            @foreach ($sample as $number => $cells)
                                <option value="{{ $number }}" @selected($header === $number)>Baris {{ $number }} — {{ Str::limit(implode(' · ', array_slice(array_filter($cells), 0, 4)), 95) }}</option>
                            @endforeach
                        </select>
                        <div class="bn-scroll">
                            <table class="bn-sheet" aria-label="Cuplikan Excel Anda">
                                <thead><tr><th scope="col">No.</th>@foreach ($state['columns'] as $letter => $_)<th scope="col">{{ $letter }}</th>@endforeach</tr></thead>
                                <tbody id="bn-sample">
                                    @foreach ($initial as $number => $cells)
                                        <tr @class(['chosen' => $number === $header])>
                                            <td class="bn-row">{{ $number }}</td>
                                            @foreach ($state['columns'] as $letter => $_)<td>{{ $cells[$letter] ?? '' }}</td>@endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="bn-note" id="bn-hint" aria-live="polite"></p>
                        <div class="bn-grid bn-bottom" style="align-items:start">
                            @foreach (['username' => 'Username akun', 'full_name' => 'Nama lengkap baru'] as $field => $label)
                                <label class="bn-label">
                                    {{ $label }}
                                    <select required name="{{ $field }}">
                                        <option value="">Pilih kolom Excel</option>
                                        @foreach ($state['columns'] as $letter => $_)
                                            <option value="{{ $letter }}" @selected(($mapping[$field] ?? '') === $letter)>{{ $letter }} — {{ $titles[$letter] ?? 'Tanpa judul' }}</option>
                                        @endforeach
                                    </select>
                                    <span class="bn-example" id="bn-{{ $field }}"></span>
                                </label>
                            @endforeach
                        </div>
                        <div class="bn-line bn-bottom">
                            <p class="bn-note">Data belum disimpan. Sesi impor berlaku 15 menit.</p>
                            <button class="bn-button">Lihat pratinjau <span aria-hidden="true">→</span></button>
                        </div>
                    </form>
                @if ($step === 3)
                    </details>
                @endif
            </div>
            @include('admin.user.bulk-sample')
            @if (isset($state['items']))
                <section id="bulk-preview" class="bn-panel space-y-4">
                    <h2 class="text-lg font-semibold text-gray-900">Periksa perubahan</h2>
                    <div class="flex flex-wrap gap-2 text-sm font-semibold">
                        <span class="rounded-lg bg-gray-100 px-3 py-2 text-gray-700">{{ count($state['items']) }} baris</span>
                        <span class="rounded-lg bg-green-50 px-3 py-2 text-green-800">{{ $state['ready'] }} siap diperbarui</span>
                        <span class="rounded-lg bg-amber-50 px-3 py-2 text-amber-800">{{ count($state['items']) - $state['ready'] }} dilewati</span>
                    </div>
                    <div class="overflow-auto rounded-xl border border-gray-200" style="max-height: 48vh">
                        <table class="w-full text-left text-sm" style="min-width: 680px; overflow:visible">
                            <thead class="sticky top-0 bg-gray-100 text-gray-700">
                                <tr>
                                    @foreach (['Baris', 'Username', 'Nama saat ini', 'Nama baru', 'Status'] as $heading)
                                        <th class="p-3" scope="col">{{ $heading }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($state['items'] as $item)
                                    <tr class="hover:bg-gray-50">
                                        <td class="p-3 text-gray-500">{{ $item['number'] }}</td>
                                        <td class="break-all p-3">{{ $item['login'] === '' ? '—' : $item['login'] }}</td>
                                        <td class="break-words p-3 text-gray-600">{{ $item['old'] ?? '—' }}</td>
                                        <td class="break-words p-3 font-semibold">{{ $item['new'] === '' ? '—' : $item['new'] }}</td>
                                        <td class="p-3 font-semibold {{ isset($item['id']) ? 'text-green-800' : 'text-amber-800' }}">{{ $item['status'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($state['ready'])
                        <form action="{{ route('admin.user.bulkUpdate.apply') }}" method="POST" class="space-y-4">
                            @csrf
                            <input type="hidden" name="token" value="{{ $state['token'] }}">
                            <p class="text-sm text-gray-600">Periksa ejaan dengan teliti. Kontrak lama dicocokkan berdasarkan nama lengkap dan tidak ikut diubah.</p>
                            <label class="flex items-center gap-2 text-sm text-gray-800">
                                <input type="checkbox" name="confirm" value="1" required class="checkbox checkbox-sm">
                                Saya sudah memeriksa pasangan username dan nama baru.
                            </label>
                            <button class="bn-button">Perbarui {{ $state['ready'] }} nama</button>
                        </form>
                    @else
                        <p class="text-sm text-gray-600">Tidak ada nama yang dapat diperbarui. Periksa pilihan kolom atau ganti berkas Excel.</p>
                    @endif
                </section>
            @endif
        @endif
    </section>
</x-admin-layout>
