<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<style>
@page {margin: 34pt 36pt 47pt}
body {margin:0; color:#142c47; font:9pt/1.3 Helvetica,sans-serif}
table {width:100%; table-layout:fixed; border-collapse:collapse; font-size:9pt}
td,th {padding:0; vertical-align:middle; word-wrap:break-word; text-align:left}
.right {text-align:right}
.center {text-align:center}
.sub {font-size:8pt; color:#51667d}
.eyebrow {font:bold 7.4pt Helvetica; letter-spacing:1.15pt; color:#49617a}
.brand {font:bold 12pt Helvetica; color:#1856cb}
.brand span {color:#00856e}
h1 {font:bold 23pt Helvetica; margin:9pt 0 10pt; letter-spacing:-.65pt}
h2 {font:bold 13pt Helvetica; margin:0}
.identity {border-top:1.5pt solid #163958}
.identity td {padding:9pt 0 12pt; vertical-align:top}
.person {margin-top:3pt; font:bold 10pt Helvetica}
.metrics {background:#f1f6fc}
.metrics td {padding:10pt 11pt 12pt; border-right:1.5pt solid white}
.metric {font:bold 19pt Helvetica; margin:2pt 0 4pt}
.track {background:#d7e2ef; height:4pt; border-radius:2pt}
.track div {height:4pt; border-radius:2pt}
.section {margin:16pt 0 6pt; page-break-after:avoid}
.section span {font:bold 9pt Helvetica; color:#1c61d9; margin-right:7pt}
.data td {border-bottom:.55pt solid #dce5ef; padding:5pt 6pt}
.data th {font:bold 8pt Helvetica; padding:6pt; background:#eaf0f7; color:#334e6c}
.work th {background:#173859; color:#fff}
.work td {font-size:8.6pt; padding:6pt}
.summary td {background:#edf8f5; font-weight:bold; color:#036656; border-bottom:none}
.badge {font:bold 7.8pt Helvetica; padding:3pt 5pt; border-radius:3pt; white-space:nowrap}
.accept {background:#def5ed; color:#006950}
.revise {background:#fff0dc; color:#a34600}
.pending {background:#e9effd; color:#2454a9}
.sign {page-break-inside:avoid; margin-top:18pt}
.sign td {vertical-align:top}
.sign .name {border-top:.65pt solid #98adbf; margin-top:34pt; padding-top:4pt; font-weight:bold}
footer {position:fixed; bottom:-24pt; left:0; right:0; border-top:.6pt solid #cedae6; padding-top:7pt; color:#526a81; font-size:8pt}
</style></head><body>
@php
    $rate = fn ($n, $d) => $d ? 100 * $n / $d : null;
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $presence = $rate($attended, $total);
    $performance = $rate($approved, count($rows));
    $period = $start->locale('id')->translatedFormat('F Y');
    $bars = [
        ['Kehadiran efektif', $presence, '#1746a5'],
        ['Tepat waktu', $rate($onTime, $total), '#1667da'],
        ['Disetujui atasan', $performance, '#007967'],
        ['Perlu revisi', $rate($revision, count($rows)), '#b65209'],
    ];
@endphp
<footer>Kinerja SAC &nbsp; / &nbsp; {{ $period }} &nbsp; / &nbsp; {{ \Illuminate\Support\Str::limit($employee->nama_lengkap, 52) }}</footer>
<table><tr>
<td class="brand">Kinerja<span> SAC</span></td>
<td class="right eyebrow">{{ mb_strtoupper($period) }}</td>
</tr></table>
<h1>Laporan hasil pekerjaan bulanan</h1>
<table class="identity"><tr>
<td style="width:38%"><div class="eyebrow">PEGAWAI</div><div class="person">{{ $employee->nama_lengkap }}</div></td>
<td style="width:34%"><div class="eyebrow">JABATAN / DIVISI</div><div class="person">{{ $employee->jabatan?->name_jabatan ?? '—' }} / {{ $employee->divisi?->name ?? '—' }}</div></td>
<td><div class="eyebrow">ATASAN LANGSUNG</div><div class="person">{{ $supervisor?->nama_lengkap ?? 'Belum tercatat' }}</div></td>
</tr></table>
<table class="metrics"><tr>
@foreach($bars as [$label,$value,$color])
<td>{{ $label }}<div class="metric" style="color:{{ $color }}">{{ $pct($value) }}</div>
<div class="track">@if($value > 0)<div style="background:{{ $color }};width:{{ min(100,$value) }}%"></div>@endif</div></td>
@endforeach
</tr></table>
<table class="section"><tr><td><h2><span>01</span>Kehadiran</h2></td><td class="sub right">{{ $total }} hari kerja efektif · di luar akhir pekan dan libur nasional</td></tr></table>
<table class="data"><thead><tr><th style="width:30%">Komponen</th><th class="center" style="width:13%">Hari</th><th class="right" style="width:17%">Persentase</th><th style="width:40%">Keterangan</th></tr></thead>
@foreach($attendance as [$label, $count, $note])
<tr><td>{{ $label }}</td><td class="center">{{ $count }}</td><td class="right">{{ $pct($rate($count, $total)) }}</td><td class="sub">{{ $count ? $note : '—' }}</td></tr>
@endforeach
<tr class="summary"><td>Kehadiran efektif</td><td class="center">{{ $attended }} / {{ $total }}</td><td class="right">{{ $pct($presence) }}</td><td>{{ $presence === null ? '—' : ($presence >= 80 ? 'Baik' : ($presence >= 60 ? 'Cukup' : 'Kurang')) }}</td></tr>
</table>
<table class="section"><tr><td><h2><span>02</span>Hasil pekerjaan</h2></td><td class="sub right">{{ $approved }} dari {{ count($rows) }} pekerjaan disetujui</td></tr></table>
<table class="data work"><thead><tr>
<th class="center" style="width:6%">No</th>
<th style="width:28%">Nama Pekerjaan</th>
<th style="width:32%">Keterangan Pekerjaan</th>
<th class="center" style="width:17%">Status</th>
<th class="right" style="width:17%">Total Persentase</th>
</tr></thead>
@forelse($rows as $index => $row)
@php
    $names = mb_str_split(preg_replace('/\s+/u', ' ', $row['name']), 240);
    $details = mb_str_split(preg_replace('/\s+/u', ' ', $row['detail']), 340);
    $tone = match($row['status']) { 'ACC (Disetujui)' => 'accept', 'Perlu revisi' => 'revise', default => 'pending' };
    $share = $rate((int) ($row['status'] === 'ACC (Disetujui)'), count($rows));
@endphp
@for($i = 0; $i < max(count($names), count($details)); $i++)
<tr>
<td class="center">{{ $i ? '' : $index+1 }}</td>
<td><b>{{ $names[$i] ?? '(lanjutan)' }}</b></td>
<td>{{ $details[$i] ?? '' }}@if(!$i)<div class="sub">{{ $row['date']->locale('id')->translatedFormat('d M Y') }}</div>@endif</td>
<td class="center">@if(!$i)<span class="badge {{ $tone }}">{{ $tone === 'accept' ? 'Disetujui' : $row['status'] }}</span>@endif</td>
<td class="right"><b>{{ $i ? '' : $pct($share) }}</b></td>
</tr>
@endfor
@empty
<tr><td colspan="5">Belum ada pekerjaan yang dilaporkan.</td></tr>
@endforelse
<tr class="summary"><td colspan="4">Total kinerja bulan ini</td><td class="right">{{ $pct($performance) }}</td></tr>
</table>
<div class="sub" style="margin-top:5pt">Setiap pekerjaan memiliki bobot yang sama. Hanya pekerjaan yang disetujui yang menambah nilai bulanan.</div>
<table class="sign"><tr>
@foreach([$supervisor,$employee] as $person)
@if($loop->last)<td style="width:14%"></td>@endif
<td style="width:43%">
<div class="sub">{{ $loop->first ? 'Mengetahui dan menyetujui' : (($city ? $city.', ' : '').now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y')) }}</div>
<b>{{ $loop->first ? 'Atasan langsung' : 'Pelapor' }}</b>
<div class="name">{{ $person?->nama_lengkap ?: '________________________' }}</div>
<div class="sub">NIP/NIK &nbsp; {{ $person?->nik ?: '________________' }}</div>
</td>
@endforeach
</tr></table>
</body></html>
