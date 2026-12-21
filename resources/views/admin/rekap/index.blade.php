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

        <section class="recap-panel">
            <div class="recap-heading recap-directory">
                <h2>Daftar mitra <span class="m3-chip m3-chip--info">{{ $client->total() }}</span></h2>
                <form action="{{ route('admin.rekap.index') }}" method="GET" class="recap-actions">
                    <input type="search" id="mitraSearch" name="search" class="m3-field" value="{{ request('search') }}"
                        aria-label="Cari mitra" placeholder="Nama, email, atau telepon">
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

        const searchInput = document.getElementById('mitraSearch');
        let searchTimeout;

        if (searchInput && window.innerWidth >= 640) {
            searchInput.addEventListener('input', function(e) {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    if (e.target.value.length >= 2 || e.target.value.length == 0) {
                        this.form.submit();
                    }
                }, 500);
            });
        }

        // Submit on Enter key for all devices
        if (searchInput) {
            searchInput.addEventListener('keypress', function(e) {
                if (e.key == 'Enter') {
                    clearTimeout(searchTimeout);
                    e.preventDefault();
                    this.form.submit();
                }
            });
        }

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
