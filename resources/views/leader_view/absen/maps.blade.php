<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ env('APP_NAME', 'KINERJA SAC-PONOROGO') }}</title>
    <link rel="shortcut icon" href="{{ URL::asset('favicon.ico') }}" type="image/x-icon">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@2.2.0/fonts/remixicon.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>#map { min-height: 420px; } @media (max-width: 640px) { #map { min-height: 320px; } }</style>
</head>
<body class="bg-slate-50 font-sans antialiased text-slate-800">
    @php
        $isManagement = request()->routeIs('manajemen.absen.map');
        $isAdmin = Auth::user()->role_id == 2;
        $lookupRoute = $isAdmin ? 'admin.absen.map' : ($isManagement ? 'manajemen.absen.map' : 'spv.absen.map');
        $backRoute = $isAdmin ? route('admin.index') : route('dashboard.index');
        $employeeName = $absen?->user?->nama_lengkap ?? 'Karyawan tidak ditemukan';
    @endphp

    <div class="min-h-screen px-4 py-5 sm:px-6">
        <div class="mx-auto w-full max-w-7xl">
            <header class="mb-6 flex items-center justify-between gap-3">
                <a href="{{ $backRoute }}">
                    <img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-24 sm:w-32">
                </a>
                <p class="flex items-center gap-2 text-sm font-black text-slate-500 sm:text-lg">
                    <i class="ri-map-pin-line"></i> Detail Koordinat
                </p>
            </header>

            <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="border-l-4 border-sky-500 pl-3 text-lg font-black uppercase sm:text-xl">Lokasi Absensi</p>
                    <p class="mt-2 pl-4 text-sm text-slate-500">Periksa lokasi masuk dan pulang karyawan.</p>
                </div>
            </div>

            <main class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                 <div class="rounded-xl bg-sky-50 mb-4 p-4 text-sm text-sky-800 ring-1 ring-sky-100">
                        <p class="font-bold">{{ $employeeName }}</p>
                        <p class="mt-1">Tanggal: {{ $absen->tanggal_absen ? Carbon\Carbon::parse($absen->tanggal_absen)->format('d M Y') : '-' }}</p>
                    </div>
                @if ($absen?->msk_lat && $absen?->msk_long)
                    <span id="data"
                        data-latitude="{{ $absen->msk_lat }}"
                        data-lat-pulang="{{ $absen->plg_lat }}"
                        data-long-pulang="{{ $absen->plg_long }}"
                        data-longtitude="{{ $absen->msk_long }}"
                        data-user="{{ $employeeName }}"></span>
                    <div id="map" class="overflow-hidden rounded-xl ring-1 ring-slate-200"></div>
                @else
                    <div class="flex min-h-[320px] items-center justify-center rounded-xl bg-slate-50 text-sm font-semibold text-slate-500 ring-1 ring-slate-200">~ Tidak ada koordinat masuk ~</div>
                @endif

                @if ($absen)
                    <div class="mt-4 grid gap-4 md:grid-cols-[1fr_auto] md:items-start">
                        <div class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                            <p class="mb-3 text-sm font-bold text-slate-700">Keterangan peta</p>
                            <div class="grid gap-3 text-sm sm:grid-cols-3 md:grid-cols-1">
                                <div class="flex items-center gap-2"><img src="{{ URL::asset('logo/pin-biru.png') }}" class="h-6 w-6" alt="Pin masuk"><span>Lokasi masuk</span></div>
                                <div class="flex items-center gap-2"><img src="{{ URL::asset('logo/pin-oren.png') }}" class="h-6 w-6" alt="Pin pulang"><span>Lokasi pulang</span></div>
                                <div class="flex items-center gap-2"><i class="ri-ruler-line text-lg text-sky-600"></i><span>Jarak: <strong id="jarak">-</strong></span></div>
                            </div>
                        </div>
                       
                    </div>
                @endif

                @if ($absen)
                    <a href="{{ route('attendance.tracking.map', $absen->id) }}" class="mt-4 inline-flex rounded-xl bg-blue-600 px-4 py-3 text-sm font-bold text-white">Lihat jejak lokasi dan pantau langsung</a>
                @endif
                <div class="mt-5 flex justify-stretch sm:justify-end">
                    <a href="{{ $backRoute }}" class="w-full rounded-lg bg-slate-200 px-4 py-2 text-center text-sm font-semibold text-slate-700 transition hover:bg-slate-300 sm:w-auto">Kembali</a>
                </div>
            </main>
        </div>
    </div>

    @if ($absen?->msk_lat && $absen?->msk_long)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const data = document.getElementById('data');
                const lat = Number(data.dataset.latitude);
                const lng = Number(data.dataset.longtitude);
                const latPulang = Number(data.dataset.latPulang);
                const lngPulang = Number(data.dataset.longPulang);
                const lokMitra = @json($lokMitra);
                const map = L.map('map').setView([lat, lng], 15);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap contributors' }).addTo(map);

                if (lokMitra?.latitude && lokMitra?.longtitude) {
                    L.circle([Number(lokMitra.latitude), Number(lokMitra.longtitude)], {
                        color: '#0ea5e9', fillColor: '#38bdf8', fillOpacity: 0.18, radius: Number(lokMitra.radius || 0)
                    }).addTo(map).bindPopup('Lokasi Mitra');
                }

                const blueIcon = L.icon({ iconUrl: @json(URL::asset('logo/pin-biru.png')), iconSize: [25, 27], iconAnchor: [14, 24] });
                const orangeIcon = L.icon({ iconUrl: @json(URL::asset('logo/pin-oren.png')), iconSize: [25, 27], iconAnchor: [14, 24] });
                const points = [[lat, lng]];
                L.marker([lat, lng], { icon: blueIcon }).addTo(map).bindPopup('Lokasi Masuk');

                if (Number.isFinite(latPulang) && Number.isFinite(lngPulang) && latPulang !== 0 && lngPulang !== 0) {
                    L.marker([latPulang, lngPulang], { icon: orangeIcon }).addTo(map).bindPopup('Lokasi Pulang');
                    points.push([latPulang, lngPulang]);
                    L.polyline(points, { color: '#0284c7', weight: 4, opacity: 0.7 }).addTo(map);
                    const distance = map.distance(points[0], points[1]);
                    document.getElementById('jarak').textContent = distance >= 1000 ? `${(distance / 1000).toFixed(2)} KM` : `${distance.toFixed(2)} meter`;
                    map.fitBounds(L.latLngBounds(points), { padding: [45, 45] });
                }
                @include('attendance-tracking.route-overlay', ['attendance' => $absen])
            });
        </script>
    @endif
</body>
</html>
