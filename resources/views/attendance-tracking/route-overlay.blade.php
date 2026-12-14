// Jejak GPS kehadiran pada peta detail yang biasa dipakai admin, SPV, dan mitra.
const routeHistoryUrl = @json(route('attendance.tracking.history', $attendance->id));
const routeLiveUrl = @json(route('attendance.tracking.live', $attendance->id));
const routeOutline = L.polyline([], {color: '#fff', weight: 9, lineJoin: 'round'}).addTo(map);
const routeTrail = L.polyline([], {color: '#ff9500', weight: 5, lineJoin: 'round'}).addTo(map);
const routePath = [];
let routeCursor = 0;
let routeLatest = null;
let routePollBusy = false;
let routeTimer = null;
const routeInfo = document.createElement('p');
routeInfo.style.cssText = 'margin:10px 0 0;color:#475569;font-size:13px;font-weight:600';
routeInfo.textContent = 'Memuat jejak perjalanan...';
map.getContainer().insertAdjacentElement('afterend', routeInfo);
function routeAppend(points) {
    let changed = false;
    for (const sample of points || []) {
        const id = Number(sample.id), latitude = Number(sample.latitude), longitude = Number(sample.longitude);
        if (!Number.isFinite(id) || id <= routeCursor || !Number.isFinite(latitude) || !Number.isFinite(longitude)) continue;
        routeCursor = id;
        routePath.push([latitude, longitude]);
        changed = true;
    }
    if (!changed) return;
    routeOutline.setLatLngs(routePath);
    routeTrail.setLatLngs(routePath);
    const latest = routePath[routePath.length - 1];
    if (!routeLatest) routeLatest = L.circleMarker(latest, {
        radius: 9, color: '#fff', weight: 3, fillColor: '#ff2d3d', fillOpacity: 1
    }).addTo(map).bindPopup('Posisi perjalanan terakhir');
    else routeLatest.setLatLng(latest);
    routeInfo.textContent = routePath.length + ' titik perjalanan terekam';
}
async function routeLoadHistory() {
    let more = true;
    while (more) {
        const response = await fetch(routeHistoryUrl + '?after_id=' + routeCursor, {credentials: 'same-origin'});
        if (!response.ok) throw Error('Riwayat perjalanan tidak dapat dimuat (' + response.status + ').');
        const payload = await response.json();
        routeAppend(payload.points);
        more = payload.next_cursor !== null && payload.next_cursor !== undefined && (payload.points || []).length > 0;
    }
    if (routePath.length > 1) {
        const length = map.distance(routePath[0], routePath[routePath.length - 1]);
        if (length > 25) map.fitBounds(routeTrail.getBounds(), {padding: [35, 35]});
        else map.setView(routePath[routePath.length - 1], 19);
    }
    if (!routePath.length) routeInfo.textContent = 'Belum ada titik perjalanan tersimpan.';
}
async function routePoll() {
    if (document.hidden || routePollBusy) return;
    routePollBusy = true;
    try {
        const response = await fetch(routeLiveUrl + '?after_id=' + routeCursor, {credentials: 'same-origin', cache: 'no-store'});
        if (!response.ok) throw Error('Pembaruan posisi gagal (' + response.status + ').');
        const payload = await response.json();
        routeAppend(payload.points);
        routeInfo.textContent = (payload.active ? 'Memantau langsung' : 'Shift selesai') + ' · ' + routePath.length + ' titik perjalanan';
        if (payload.point) {
            const latitude = Number(payload.point.latitude), longitude = Number(payload.point.longitude);
            if (Number.isFinite(latitude) && Number.isFinite(longitude)) {
                const location = [latitude, longitude];
                if (!routeLatest) routeLatest = L.circleMarker(location, {
                    radius: 9, color: '#fff', weight: 3, fillColor: '#2f5bff', fillOpacity: 1
                }).addTo(map).bindPopup('Posisi langsung');
                else routeLatest.setLatLng(location);
            }
        }
        if (!payload.active) { clearInterval(routeTimer); routeTimer = null; }
    } catch (error) { routeInfo.textContent = error.message; }
    finally { routePollBusy = false; }
}
routeLoadHistory().then(() => {
    routePoll();
    routeTimer = setInterval(routePoll, 5000);
}).catch(error => { routeInfo.textContent = error.message; });
