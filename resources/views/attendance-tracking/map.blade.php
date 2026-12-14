<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Jejak lokasi - {{ $attendance->user?->nama_lengkap }}</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f8f9fc; color: #1f2937; font: 14px system-ui, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 18px; }
        header { display: flex; align-items: center; gap: 14px; margin-bottom: 18px; }
        header a { color: #2f5bff; text-decoration: none; font-weight: 700; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        p { margin: 0; color: #68758a; }
        .card { background: white; border: 1px solid #e5e7eb; border-radius: 22px; padding: 18px; box-shadow: 0 12px 32px #2f5bff12; }
        #map { height: min(65vh, 600px); min-height: 340px; border-radius: 15px; }
        .status { display: inline-flex; align-items: center; gap: 8px; border-radius: 40px; padding: 8px 12px; background: #e8eefd; color: #2f5bff; font-weight: 700; margin: 12px 0; }
        .dot { width: 8px; height: 8px; background: currentColor; border-radius: 50%; }
        .muted { font-size: 12px; margin-top: 10px; }
    </style>
</head>
<body>
<main>
    <header><a href="javascript:history.back()" aria-label="Kembali">← Kembali</a><div>
        <h1>Jejak lokasi karyawan</h1>
        <p>{{ $attendance->user?->nama_lengkap }} · {{ $attendance->tanggal_absen }}</p>
    </div></header>
    <section class="card">
        <p>Jalur yang terekam sepanjang kehadiran. Posisi langsung tampil saat halaman ini dibuka dan karyawan masih bertugas.</p>
        <div id="status" class="status"><span class="dot"></span><span>Memuat lokasi...</span></div>
        <div id="map" role="img" aria-label="Peta jejak perjalanan dan posisi karyawan"></div>
        <p id="updated" class="muted">Belum ada pembaruan posisi.</p>
    </section>
</main>
<script>
const historyUrl = @json(route('attendance.tracking.history', $attendance->id));
const liveUrl = @json(route('attendance.tracking.live', $attendance->id));
const entry = [Number(@json($attendance->msk_lat)), Number(@json($attendance->msk_long))];
const hasEntry = @json($attendance->msk_lat !== null && $attendance->msk_long !== null);
const map = L.map('map').setView((hasEntry && entry.every(Number.isFinite)) ? entry : [-7.86, 111.46], 15);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution: '© OpenStreetMap contributors', maxZoom: 19}).addTo(map);
const outline = L.polyline([], {color: '#fff', weight: 9, lineJoin: 'round'}).addTo(map);
const trail = L.polyline([], {color: '#ff9500', weight: 5, lineJoin: 'round'}).addTo(map);
const path = [];
let cursor = 0, start = null, end = null, liveMarker = null, lastLive = null, timer = null, polling = false;
const status = document.getElementById('status'), updated = document.getElementById('updated');
function label(value) { status.lastElementChild.textContent = value; }
function pin(point, title, startPin = false) {
    return L.marker(point, {icon: L.divIcon({
        className: '', iconSize: [18, 18], iconAnchor: [9, 9],
        html: '<span style="display:block;width:18px;height:18px;background:#ff2d3d;border:4px solid white;border-radius:50%;box-shadow:0 0 0 ' + (startPin ? '14px #ff2d3d33' : '5px #ff2d3d22') + ',0 2px 8px #1f293744"></span>'
    })}).addTo(map).bindPopup(title);
}
function addPoints(points) {
    let changed = false;
    for (const raw of points || []) {
        const id = Number(raw.id), lat = Number(raw.latitude), lng = Number(raw.longitude);
        if (!Number.isFinite(id) || id <= cursor || !Number.isFinite(lat) || !Number.isFinite(lng)) continue;
        cursor = id;
        path.push([lat, lng]);
        changed = true;
    }
    if (!changed) return;
    outline.setLatLngs(path);
    trail.setLatLngs(path);
    if (!start) start = pin(path[0], 'Awal perjalanan', true);
    if (end) end.remove();
    if (path.length > 1) end = pin(path[path.length - 1], 'Titik terakhir');
    updated.textContent = path.length + ' titik perjalanan terekam';
}
function showLive(raw) {
    const lat = Number(raw.latitude), lng = Number(raw.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
    if (!liveMarker) liveMarker = L.circleMarker([lat, lng], {
        radius: 9, color: '#fff', weight: 3, fillColor: '#2f5bff', fillOpacity: 1
    }).addTo(map).bindPopup('Posisi langsung');
    else liveMarker.setLatLng([lat, lng]);
    if (lastLive !== raw.recorded_at) {
        lastLive = raw.recorded_at;
        updated.textContent = 'Posisi langsung: ' + new Date(raw.recorded_at).toLocaleString('id-ID') + ' · ' + path.length + ' titik perjalanan';
    }
}
async function loadHistory() {
    let more = true;
    while (more) {
        const response = await fetch(historyUrl + '?after_id=' + cursor, {credentials: 'same-origin'});
        if (!response.ok) throw Error('Riwayat tidak tersedia.');
        const data = await response.json();
        addPoints(data.points);
        more = data.next_cursor !== null && data.next_cursor !== undefined && (data.points || []).length > 0;
    }
    if (path.length > 1) map.fitBounds(trail.getBounds(), {padding: [35, 35]});
    else if (path.length === 1) map.setView(path[0], 17);
    else if (hasEntry && entry.every(Number.isFinite)) pin(entry, 'Lokasi absen masuk', true);
}
async function poll() {
    if (document.hidden || polling) return;
    polling = true;
    try {
        const response = await fetch(liveUrl + '?after_id=' + cursor, {credentials: 'same-origin', cache: 'no-store'});
        if (!response.ok) throw Error('Pemantauan tidak tersedia.');
        const data = await response.json();
        addPoints(data.points);
        label(data.active ? 'Memantau langsung · ' + path.length + ' titik rute' : 'Shift selesai · ' + path.length + ' titik rute');
        if (data.point) showLive(data.point);
        if (!data.active) { clearInterval(timer); timer = null; await loadHistory(); }
    } catch (error) { label(error.message); }
    finally { polling = false; }
}
function visibility() {
    clearInterval(timer);
    timer = null;
    if (!document.hidden) { poll(); timer = setInterval(poll, 5000); }
}
document.addEventListener('visibilitychange', visibility);
loadHistory().then(visibility).catch(error => { label(error.message); visibility(); });
</script>
</body>
</html>
