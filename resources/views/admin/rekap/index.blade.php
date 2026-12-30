<x-admin-layout :fullWidth="true">
    @section('title', 'Rekap bulanan')
    @include('admin.rekap.styles')

    <div class="admin-recap">
        <x-admin-page-header title="Rekap bulanan" icon="summarize"
            description="Pilih mitra untuk melihat rekap atau ekspor data semua mitra.">
            <x-slot:actions>
                <a href="{{ route('admin.rekap.settings') }}" class="m3-btn m3-btn--outlined">
                    <span class="material-symbols-outlined" aria-hidden="true">settings</span> Pengaturan rekap
                </a>
            </x-slot:actions>
        </x-admin-page-header>

        <section class="recap-panel recap-export">
            <h2>Ekspor semua mitra</h2>
            <div class="recap-fields">
                <label>Periode rekap
                    <input id="bulanRekap" type="month" name="bulanRekap" class="m3-field"
                        value="{{ now()->format('Y-m') }}" onchange="bulanRekap = this.value">
                </label>
                <label>Dari
                    <input id="tanggalDariRekap" type="date" class="m3-field" value="{{ now()->subMonth()->format('Y-m-d') }}">
                </label>
                <label>Sampai
                    <input id="tanggalSampaiRekap" type="date" class="m3-field" value="{{ now()->format('Y-m-d') }}">
                </label>
                <div class="recap-actions">
                    <button class="m3-btn m3-btn--filled" onclick="exportGlobalToExcel()">
                        <span class="material-symbols-outlined" aria-hidden="true">table_view</span> Excel
                    </button>
                    <button class="m3-btn m3-btn--outlined" onclick="exportGlobalToPDF()">
                        <span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span> PDF
                    </button>
                </div>
            </div>
        </section>

        <section class="recap-panel" id="mitraDirectory">
            <div class="recap-heading recap-directory">
                <h2>Daftar mitra <span class="m3-chip m3-chip--info">{{ $client->total() }}</span></h2>
                <form action="{{ route('admin.rekap.index') }}" method="GET" class="recap-actions recap-search">
                    <div class="relative">
                        <input type="search" id="mitraSearch" name="search" class="m3-field w-full text-base" value="{{ request('search') }}"
                            aria-label="Cari mitra" placeholder="Nama, email, atau telepon" autocomplete="off">
                        <div id="mitraAutocomplete" class="absolute z-20 hidden w-full mt-1 overflow-y-auto text-sm bg-white border border-gray-200 rounded-lg shadow-lg max-h-56"></div>
                    </div>
                    <button class="m3-btn m3-btn--tonal">Cari</button>
                    @if (request('search'))
                        <a class="m3-btn m3-btn--text" href="{{ route('admin.rekap.index') }}">Reset</a>
                    @endif
                </form>
            </div>
            @if ($client->isNotEmpty())
                <div class="recap-columns" aria-hidden="true">
                    <span>Nama mitra</span><span>Email</span><span>Telepon</span><span>Aksi</span>
                </div>
            @endif
            @forelse ($client as $mitra)
                @php
                    $name = $mitra->client->name ?? 'Nama mitra';
                    $unread = $notifications[$mitra->id] ?? collect();
                @endphp
                <article class="recap-row">
                    <div class="recap-contact">
                        <span class="recap-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                        <h3>{{ $name }}</h3>
                    </div>
                    <p class="recap-email">{{ $mitra->client?->email ?: '—' }}</p>
                    <p class="recap-phone">{{ $mitra->client?->phone ?: '—' }}</p>
                    <div class="recap-actions">
                        @if ($unread->isNotEmpty())
                            <button class="m3-btn m3-btn--tonal" onclick="document.getElementById('notif-{{ $mitra->id }}').showModal()"
                                aria-label="{{ $unread->count() }} notifikasi untuk {{ $name }}">
                                <span class="material-symbols-outlined" aria-hidden="true">notifications</span>{{ $unread->count() }}
                            </button>
                            <dialog class="m3-dialog recap-dialog" id="notif-{{ $mitra->id }}" aria-label="Notifikasi {{ $name }}">
                                <form method="dialog" class="recap-heading">
                                    <h2>Notifikasi &middot; {{ $name }}</h2>
                                    <button class="m3-icon-btn" aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
                                </form>
                                @foreach ($unread as $notif)
                                    <a class="recap-notice" href="{{ route('notifications.redirect', $notif->id) }}">
                                        <strong>{{ $notif->data['title'] }}</strong>
                                        <p>{{ $notif->data['message'] }}</p>
                                        <small>{{ $notif->created_at->diffForHumans() }}</small>
                                    </a>
                                @endforeach
                            </dialog>
                        @endif
                        <button class="m3-btn m3-btn--tonal" onclick="document.getElementById('mitra-{{ $mitra->id }}').showModal()"
                            aria-label="Lihat rekap {{ $name }}">
                            Lihat rekap <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                        </button>
                    </div>
                    <dialog class="m3-dialog recap-dialog" id="mitra-{{ $mitra->id }}" aria-label="Rekap {{ $name }}">
                        <form method="dialog" class="recap-heading">
                            <div>
                                <p>Pilih jenis rekap</p>
                                <h2>{{ $name }}</h2>
                            </div>
                            <button class="m3-icon-btn" aria-label="Tutup"><span class="material-symbols-outlined">close</span></button>
                        </form>
                        @include('admin.rekap.navigation', ['kerjasama' => $mitra->id])
                    </dialog>
                </article>
            @empty
                <div class="m3-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">domain_disabled</span>
                    {{ request('search') ? 'Mitra tidak ditemukan. Coba kata kunci lain.' : 'Belum ada data mitra.' }}
                </div>
            @endforelse
            @if ($client->hasPages())
                <footer class="recap-directory">
                    {{ $client->appends(['search' => request('search')])->links() }}
                </footer>
            @endif
        </section>
    </div>

    <script src="{{ asset('js/rekap-export.js') }}"></script>
    <script>
        document.querySelectorAll('.recap-dialog').forEach(dialog => {
            dialog.addEventListener('click', event => {
                if (event.target !== dialog) return;
                const rect = dialog.getBoundingClientRect();
                if (event.clientX < rect.left || event.clientX > rect.right ||
                    event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
            });
        });

        let listController;
        let suggestionController;
        const listCache = new Map();

        function bindMitraSearch() {
            const searchInput = document.getElementById('mitraSearch');
            const autocomplete = document.getElementById('mitraAutocomplete');
            if (!searchInput) return;

            searchInput.addEventListener('input', async function(e) {
                const term = e.target.value.trim();
                autocomplete.innerHTML = '';
                autocomplete.classList.toggle('hidden', term.length < 2);
                updateMitraList(term);
                if (term.length < 2) return;

                suggestionController?.abort();
                suggestionController = new AbortController();
                const response = await fetch(`{{ route('admin.rekap.search') }}?q=${encodeURIComponent(term)}`, {
                    signal: suggestionController.signal
                }).catch(error => error.name === 'AbortError' ? null : null);
                if (!response?.ok) return;

                if (searchInput.value.trim() !== term) return;

                (await response.json()).forEach(item => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'block w-full px-4 py-3 text-left text-sm hover:bg-gray-50';
                    option.textContent = [item.name, item.email, item.phone].filter(Boolean).join(' · ');
                    option.addEventListener('click', () => {
                        searchInput.value = item.name || item.email || item.phone || '';
                        autocomplete.classList.add('hidden');
                        updateMitraList(searchInput.value.trim());
                    });
                    autocomplete.appendChild(option);
                });

                updateMitraList(term);
            });

            searchInput.form.addEventListener('submit', event => {
                event.preventDefault();
                autocomplete.classList.add('hidden');
                updateMitraList(searchInput.value.trim());
            });

            if (!window.mitraAutocompleteClickBound) {
                document.addEventListener('click', event => {
                    const currentAutocomplete = document.getElementById('mitraAutocomplete');
                    if (currentAutocomplete && !event.target.closest('#mitraSearch, #mitraAutocomplete')) {
                        currentAutocomplete.classList.add('hidden');
                    }
                });
                window.mitraAutocompleteClickBound = true;
            }

            searchInput.form.querySelectorAll('a').forEach(control => {
                control.addEventListener('click', event => {
                    event.preventDefault();
                    updateMitraList('');
                });
            });

            document.querySelectorAll('#mitraDirectory footer a').forEach(link => {
                link.addEventListener('click', event => {
                    event.preventDefault();
                    updateMitraList(new URL(link.href).searchParams.get('search') || '', link.href);
                });
            });
        }

        async function updateMitraList(term, requestUrl = null) {
            const url = requestUrl ? new URL(requestUrl) : new URL(window.location.href);
            if (!requestUrl) term ? url.searchParams.set('search', term) : url.searchParams.delete('search');
            const key = url.toString();
            if (listCache.has(key)) return replaceMitraList(listCache.get(key));

            listController?.abort();
            listController = new AbortController();
            const response = await fetch(url, {
                signal: listController.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(error => error.name === 'AbortError' ? null : null);
            if (!response?.ok) return;

            const html = await response.text();
            listCache.set(key, html);
            replaceMitraList(html);
        }

        function replaceMitraList(html) {
            const nextDirectory = new DOMParser().parseFromString(html, 'text/html').getElementById('mitraDirectory');
            if (!nextDirectory) return;
            document.getElementById('mitraDirectory').replaceWith(nextDirectory);
            bindMitraSearch();
            bindDialogs();
        }

        function bindDialogs() {
            document.querySelectorAll('.recap-dialog').forEach(dialog => {
                dialog.addEventListener('click', event => {
                    if (event.target !== dialog) return;
                    const rect = dialog.getBoundingClientRect();
                    if (event.clientX < rect.left || event.clientX > rect.right ||
                        event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
                });
            });
        }

        bindMitraSearch();

        let bulanRekap = document.getElementById('bulanRekap').value;

        function globalExportParams() {
            const params = new URLSearchParams({ month: bulanRekap });
            const startDate = document.getElementById('tanggalDariRekap')?.value;
            const endDate = document.getElementById('tanggalSampaiRekap')?.value;
            if (startDate && endDate) {
                params.set('start_date', startDate);
                params.set('end_date', endDate);
            }
            return params;
        }

        async function exportGlobalToExcel() {
            try {
                const response = await fetch(`/api/v1/all-rekap-export-global?${globalExportParams()}`);
                if (!response.ok) throw new Error('Failed to fetch data');
                const result = await response.json();

                if (!result.success) throw new Error(result.message);
                const data = result.data;

                const exporter = new RekapExporter(null, bulanRekap);
                exporter.exportGlobalToExcel(data);
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        async function exportGlobalToPDF() {
            try {
                const response = await fetch(`/api/v1/all-rekap-export-global?${globalExportParams()}`);
                if (!response.ok) throw new Error('Failed to fetch data');
                const result = await response.json();

                if (!result.success) throw new Error(result.message);
                const data = result.data;

                const exporter = new RekapExporter(null, bulanRekap);
                exporter.exportGlobalToPDF(data);
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }
    </script>
</x-admin-layout>
