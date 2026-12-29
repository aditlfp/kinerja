<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\Lembur;
use App\Models\Lokasi;
use App\Models\Izin;
use App\Models\CheckPoint;
use App\Models\Kontrak;
use App\Models\News;
use App\Models\User;
use App\Services\CheckPointCalendarService;
use App\Services\PerformanceRecapService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    public function index(Request $request, PerformanceRecapService $recapService)
    {
        // Simpan waktu sekarang dan user dalam variabel
        $mobile = $request->routeIs('mobile.employee.dashboard');
        $now = Carbon::now();
        $today = $now->toDateString();
        $dayStart = $now->copy()->startOfDay();
        $dayEnd = $now->copy()->endOfDay();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();
        $user = Auth::user()->loadMissing(['divisi.jabatan']);

        $kontrak = Kontrak::where('nama_pk_kda', auth()->user()->nama_lengkap)
            ->latest()
            ->first();

        if (!$user->relationLoaded('jabatan') && $user->divisi?->jabatan && $user->jabatan_id === $user->divisi->jabatan->id) {
            $user->setRelation('jabatan', $user->divisi->jabatan);
        }

        // Hitung news yang masih berlaku dan dipilih pada tanggal hari ini
        $hitungNews = News::query()->tampilPada($now)->get();

        // Ambil data lembur dengan sorting berdasarkan 'jam_selesai'
        // $lembur = Lembur::latest('jam_selesai')->get();

        // Buat dasar query absensi untuk user
        $absenQueryBase = Absensi::query()->where('user_id', $user->id);

        // Ambil data absensi pada rentang waktu dari kemarin hingga hari ini
        // Fix: ambil absen terakhir yang belum pulang dalam 24 jam terakhir
        // Untuk shift overnight, tetap bisa kebaca di esok hari
        $hasRecentAbsensi = (clone $absenQueryBase)->where('created_at', '>=', $now->copy()->subHours(12))->exists();

        $absenP = (clone $absenQueryBase)
            ->with(['shift:id,jam_start,jam_end,is_overnight', 'kerjasama:id,client_id'])
            ->whereNull('absensi_type_pulang')
            ->where('created_at', '>=', $now->copy()->subHours(16))
            ->latest('id')
            ->first();

        // Filter lagi: jika shift overnight dan sudah lewat batas pulang + 2 jam, anggap expired
        if ($absenP && $absenP->shift && $absenP->shift->is_overnight) {
            // Shift overnight tetap valid sampai jam_end + 2 jam di hari berikutnya
        }

        $shouldTrackPulang = $absenP && $absenP->user_id == $user->id && is_null($absenP->absensi_type_pulang);

        $clientIdPulang = $absenP?->kerjasama?->client_id;

        $lokasiMitra =
            !$mobile && $shouldTrackPulang && $clientIdPulang
            ? Lokasi::query()
            ->where('client_id', $clientIdPulang)
            ->get(['id', 'client_id', 'latitude', 'longtitude', 'radius'])
            : collect();

        // Filter absensi untuk mengambil yang memiliki tipe "Tidak Absen Pulang"
        // dan terjadi di bulan berjalan.
        $warn = $mobile ? null : (clone $absenQueryBase)
            ->whereNull('absensi_type_pulang')
            ->whereBetween('tanggal_absen', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get(['id', 'absensi_type_pulang', 'tanggal_absen'])
            ->filter(function ($item) use ($now) {
                return $item->absensi_type_pulang === '' && $item->tanggal_absen->month === $now->month;
            });

        $cekAbsen = $mobile ? null : (clone $absenQueryBase)
            ->whereNull('absensi_type_pulang')
            ->where('tanggal_absen', $today)
            ->get(['id', 'tanggal_absen']);

        // Ambil data izin untuk user terkait
        $izin = Izin::query()
            ->where('user_id', $user->id)
            ->whereBetween('updated_at', [$dayStart, $dayEnd])
            ->latest('id')
            ->first();
        if ($izin) {
            $status = $izin->approve_status;
        } else {
            $status = '';
        }
        $statusClass = $status == 'process' ? 'bg-yellow-500' : ($status == 'accept' ? 'bg-green-500' : 'bg-red-500');
        $statusMessage = $status == 'process' ? 'Izin Masih Dalam Proses !!' : ($status == 'accept' ? 'Izin Sudah Disetujui !!' : 'Izin Anda Ditolak !!');

        // Tentukan rentang tanggal untuk pengecekan CheckPoint
        $awalMinggu = $now->copy()->subWeek()->startOfWeek()->addDays(5);
        $akhirMinggu = $now->copy()->endOfWeek()->subDays(2);

        // Ambil CheckPoint dengan tipe 'rencana'
        $cpQuery = CheckPoint::whereBetween('created_at', [$awalMinggu, $akhirMinggu])->where('user_id', $user->id);

        $cex = $mobile ? null : (clone $cpQuery)->where('type_check', 'rencana')->latest('id')->first();

        // Ambil CheckPoint dengan tipe 'dikerjakan'
        $cex2 = $mobile ? null : (clone $cpQuery)->where('type_check', 'dikerjakan')->latest('id')->first();

        // Ambil CheckPoint tipe 'dikerjakan' untuk bulan berjalan
        $startOfMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();

        $missingCheckpointDates = collect();
        if ($request->routeIs('mobile.employee.dashboard') && $user->kerjasama_id == 1 && $now->isFriday()) {
            $weekStart = $now->copy()->startOfWeek();
            $dates = collect();
            for ($date = $weekStart->copy(); $date->lte($now); $date->addDay()) {
                if ($date->isWeekday()) {
                    $dates->push($date->copy());
                }
            }
            $filledDates = CheckPoint::where('user_id', $user->id)
                ->where(function ($query) use ($weekStart, $now) {
                    $query->whereBetween('created_at', [$weekStart, $now])->orWhereHas('items', fn($q) => $q->whereBetween('tanggal', [$weekStart->toDateString(), $now->toDateString()]));
                })
                ->with('items:id,check_point_id,tanggal')
                ->get(['id', 'created_at'])
                ->flatMap(fn($checkpoint) => $checkpoint->items->pluck('tanggal')->filter()->map(fn($date) => Carbon::parse($date)->toDateString()))
                ->merge(
                    CheckPoint::where('user_id', $user->id)
                        ->whereBetween('created_at', [$weekStart, $now])
                        ->pluck('created_at')
                        ->map->toDateString(),
                )
                ->unique();
            $missingCheckpointDates = $dates->reject(fn($date) => $filledDates->contains($date->toDateString()));
        }

        $isDireksi = !$mobile && $user->jabatan_id === 24;
        $direksiRecapAvailable = $isDireksi && $recapService->isVisible($now);
        $hasUnreadInformation = !$mobile && $user->unreadNotifications()->exists();
        $showSlipNotification = $now->isLastOfMonth() || $now->day === 1;
        $slipNotificationPeriod = $now->day === 1 ? $now->copy()->subMonth()->format('Y-m') : $now->format('Y-m');

        $pendingDireksiCheckpoints = $isDireksi ? $this->pendingDireksiCheckpoints($now->copy()->startOfYear(), $now->copy()->endOfYear()) : collect();

        $rejectedCheckpoints = CheckPoint::whereHas('items', fn ($q) => $q->where('approve_status', 'denied'))
            ->with(['items' => fn ($q) => $q->where('approve_status', 'denied')
                ->select(['id','check_point_id','tanggal','approve_status','note','pekerjaan_cp_id','input_manual','updated_at'])])
            ->where('user_id', $user->id)
            ->latest('id')
            ->get(['id', 'created_at'])
            ->flatMap(function (CheckPoint $checkpoint) {
                return $checkpoint->items->where('approve_status', 'denied')->map(function ($item) use ($checkpoint) {
                    return (object) [
                        'id' => $checkpoint->id,
                        'item_id' => $item->id,
                        'revision' => \App\Services\MobileRejectedNotices::revision($item),
                        'date' => $item->tanggal?->format('Y-m-d') ?? optional($checkpoint->created_at)->format('Y-m-d'),
                        'reason' => $item->note ?? 'Bukti pekerjaan perlu diperbaiki.',
                        'job' => $item->pekerjaan_cp_id ?? $item->input_manual,
                    ];
                });
            });

        $recapReminder = \App\Services\WeekendRecapReminder::forUser($user);
        if ($mobile) {
            $data = compact('recapReminder', 'absenP', 'hasRecentAbsensi', 'user', 'izin', 'hitungNews', 'statusMessage',
                'kontrak', 'missingCheckpointDates', 'rejectedCheckpoints', 'showSlipNotification', 'slipNotificationPeriod');
            return \App\Http\Controllers\Mobile\EmployeeDashboard::response(
                $data + app(\App\Services\DashboardMenus::class)->forUser($user, $kontrak)
            );
        }

        $totcex = CheckPoint::whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->where('type_check', 'dikerjakan')
            ->count();

        $luweh1Dino = false;

        if ($absenP && $absenP->shift) {
            if ($absenP->shift->is_overnight) {
                // Untuk shift lintas hari, hitung dari jam selesai shift kemarin
                $shiftEndTime = Carbon::createFromFormat('Y-m-d H:i', $absenP->created_at->format('Y-m-d') . ' ' . $absenP->shift->jam_end)->addDay(); // Tambah satu hari karena shiftnya lintas hari
                $luweh1Dino = $shiftEndTime->diffInHours(Carbon::now()) <= 4;
            } else {
                // Untuk shift reguler, hitung dari waktu absen dibuat
                $luweh1Dino = Carbon::createFromFormat('Y-m-d, H:i:s', $absenP->created_at->format('Y-m-d, H:i:s'))->diffInHours(Carbon::now()) <= 20;
            }
        }

        // data untuk dashboard mitra
        if (($user->jabatan?->code_jabatan ?? $user->divisi?->jabatan?->code_jabatan) === 'MITRA') {
            return view('mitra_view.index', ['mitra' => $this->mitraDashboardData($user)]);
        } else {
            $data = compact('absenP', 'hasRecentAbsensi', 'user', 'izin', 'hitungNews', 'cekAbsen', 'cex', 'cex2', 'totcex', 'lokasiMitra', 'warn', 'luweh1Dino', 'shouldTrackPulang', 'statusClass', 'statusMessage', 'kontrak', 'missingCheckpointDates', 'rejectedCheckpoints', 'pendingDireksiCheckpoints', 'direksiRecapAvailable', 'hasUnreadInformation', 'showSlipNotification', 'slipNotificationPeriod' ) + app(\App\Services\DashboardMenus::class)->forUser($user, $kontrak);
            $data['recapReminder'] = $recapReminder;
            $data['missingCheckpointEmployees'] = app(CheckPointCalendarService::class)->missingWeeklyEmployees($user, $now);

            return view('dashboard', $data);
        }
    }



    /**
     * Pending Direksi rows, limited in SQL before grouping for the modal.
     */
    private function pendingDireksiCheckpoints(Carbon $start, Carbon $end): Collection
    {
        return CheckPoint::query()
            ->select(['id', 'user_id', 'created_at'])
            ->with(['user:id,nama_lengkap', 'items' => fn($query) => $query->select(['id', 'check_point_id', 'tanggal', 'approve_status', 'pekerjaan_cp_id', 'input_manual'])->where('approve_status', 'proccess')])
            ->where('type_check', 'dikerjakan')
            ->whereBetween('created_at', [$start, $end])
            ->whereHas('items', fn($query) => $query->where('approve_status', 'proccess'))
            ->latest('id')
            ->get()
            ->flatMap(function (CheckPoint $checkpoint) {
                return $checkpoint->items->map(function ($item) use ($checkpoint) {
                    return (object) [
                        'id' => $checkpoint->id,
                        'employee' => $checkpoint->user->nama_lengkap ?? '-',
                        'date' => $item->tanggal?->format('Y-m-d') ?? optional($checkpoint->created_at)->format('Y-m-d'),
                        'job' => $item->pekerjaan_cp_id ?? ($item->input_manual ?? 'Pekerjaan'),
                    ];
                });
            })
            ->groupBy('employee')
            ->map(function ($items) {
                $month = Carbon::parse($items->first()->date)->translatedFormat('F Y');

                return (object) [
                    'id' => $items->first()->id,
                    'employee' => $items->first()->employee,
                    'dates' => $items->map(fn($item) => Carbon::parse($item->date)->day)->unique()->sort()->values()->implode(', '),
                    'month' => $month,
                ];
            })
            ->values();
    }

    /**
     * Ringkasan operasional untuk dashboard mitra, seluruhnya dihitung dari data nyata.
     */
    private function mitraDashboardData(User $user): array
    {
        $now = Carbon::now();
        $kerjasamaId = $user->kerjasama_id;
        $todayStart = $now->copy()->startOfDay();
        $monthStart = $now->copy()->startOfMonth();

        $totalPersonel = User::query()->where('kerjasama_id', $kerjasamaId)->whereNotIn('nama_lengkap', User::PLACEHOLDER_ACCOUNT_NAMES)->count();

        $absensiQuery = Absensi::query()->where('kerjasama_id', $kerjasamaId);

        $hadirIds = (clone $absensiQuery)->where('created_at', '>=', $todayStart)->distinct()->pluck('user_id');
        $hadirHariIni = $hadirIds->count();

        $hadirKemarin = (clone $absensiQuery)
            ->whereBetween('created_at', [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()])
            ->distinct()
            ->count('user_id');

        $persenKehadiran = $totalPersonel > 0 ? round(($hadirHariIni / $totalPersonel) * 100, 1) : 0.0;
        $persenKemarin = $totalPersonel > 0 ? round(($hadirKemarin / $totalPersonel) * 100, 1) : 0.0;
        $deltaKehadiran = round($persenKehadiran - $persenKemarin, 1);

        // Satu query harian dipakai ulang untuk seri harian, mingguan, dan bulanan.
        $dailyAttendance = (clone $absensiQuery)
            ->where('created_at', '>=', $now->copy()->subMonthsNoOverflow(5)->startOfMonth())
            ->selectRaw('DATE(created_at) as tanggal, COUNT(DISTINCT user_id) as jumlah')
            ->groupBy('tanggal')
            ->pluck('jumlah', 'tanggal');

        $rataRataRentang = function (Carbon $start, Carbon $end) use ($dailyAttendance, $now): int {
            $total = 0;
            $hari = 0;

            for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor->addDay()) {
                if ($cursor->greaterThan($now)) {
                    break;
                }

                $total += (int) ($dailyAttendance[$cursor->toDateString()] ?? 0);
                $hari++;
            }

            return $hari > 0 ? (int) round($total / $hari) : 0;
        };

        $harian = [];
        for ($i = 6; $i >= 0; $i--) {
            $tanggal = $now->copy()->subDays($i);
            $harian[] = [
                'label' => $tanggal->locale('id')->isoFormat('ddd'),
                'keterangan' => $tanggal->locale('id')->isoFormat('D MMM'),
                'value' => (int) ($dailyAttendance[$tanggal->toDateString()] ?? 0),
            ];
        }

        $mingguan = [];
        for ($i = 3; $i >= 0; $i--) {
            $awal = $now->copy()->subWeeks($i)->startOfWeek();
            $mingguan[] = [
                'label' => $awal->locale('id')->isoFormat('D MMM'),
                'keterangan' => $awal->locale('id')->isoFormat('D MMM'),
                'value' => $rataRataRentang($awal, $awal->copy()->endOfWeek()),
            ];
        }

        $bulanan = [];
        for ($i = 5; $i >= 0; $i--) {
            $awal = $now->copy()->subMonthsNoOverflow($i)->startOfMonth();
            $bulanan[] = [
                'label' => $awal->locale('id')->isoFormat('MMM'),
                'keterangan' => $awal->locale('id')->isoFormat('MMM Y'),
                'value' => $rataRataRentang($awal, $awal->copy()->endOfMonth()),
            ];
        }

        $seri = [
            'harian' => $this->lengkapiSeriGrafik($harian, $totalPersonel),
            'mingguan' => $this->lengkapiSeriGrafik($mingguan, $totalPersonel),
            'bulanan' => $this->lengkapiSeriGrafik($bulanan, $totalPersonel),
        ];

        $izinMenunggu = Izin::query()->where('kerjasama_id', $kerjasamaId)->where('approve_status', 'process')->count();

        $lemburBerjalan = Lembur::query()->where('kerjasama_id', $kerjasamaId)->whereNull('jam_selesai')->where('created_at', '>=', $todayStart)->count();

        $izinHarian = Izin::query()
            ->where('kerjasama_id', $kerjasamaId)
            ->where('created_at', '>=', $now->copy()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as tanggal, COUNT(*) as jumlah')
            ->groupBy('tanggal')
            ->pluck('jumlah', 'tanggal');

        $seriPengajuan = [];
        for ($i = 6; $i >= 0; $i--) {
            $tanggal = $now->copy()->subDays($i);
            $seriPengajuan[] = (int) ($izinHarian[$tanggal->toDateString()] ?? 0);
        }
        $puncakPengajuan = max(1, max($seriPengajuan));

        $izinHariIni = Izin::query()->where('kerjasama_id', $kerjasamaId)->where('created_at', '>=', $todayStart)->distinct()->count('user_id');

        $terlambatHariIni = (clone $absensiQuery)->where('created_at', '>=', $todayStart)->where('keterangan', 'telat')->distinct()->count('user_id');

        $tepatWaktu = max($hadirHariIni - $terlambatHariIni, 0);
        $belumAbsen = max($totalPersonel - $hadirHariIni - $izinHariIni, 0);
        $basisDistribusi = max($tepatWaktu + $terlambatHariIni + $izinHariIni + $belumAbsen, 1);

        $distribusi = [
            [
                'label' => 'Hadir Tepat Waktu',
                'value' => $tepatWaktu,
                'persen' => round(($tepatWaktu / $basisDistribusi) * 100, 1),
                'warna' => 'var(--mitra-accent)',
            ],
            [
                'label' => 'Terlambat',
                'value' => $terlambatHariIni,
                'persen' => round(($terlambatHariIni / $basisDistribusi) * 100, 1),
                'warna' => 'var(--mitra-warning)',
            ],
            [
                'label' => 'Izin / Cuti',
                'value' => $izinHariIni,
                'persen' => round(($izinHariIni / $basisDistribusi) * 100, 1),
                'warna' => 'var(--mitra-success)',
            ],
            [
                'label' => 'Belum Absen',
                'value' => $belumAbsen,
                'persen' => round(($belumAbsen / $basisDistribusi) * 100, 1),
                'warna' => '#94a3b8',
            ],
        ];

        $personelTerbaru = (clone $absensiQuery)
            ->with('user:id,nama_lengkap')
            ->where('created_at', '>=', $todayStart)
            ->latest('id')
            ->get(['id', 'user_id', 'created_at'])
            ->unique('user_id')
            ->take(5)
            ->map(
                fn(Absensi $absen) => [
                    'nama' => $absen->user?->nama_lengkap ?? '-',
                    'jam' => optional($absen->created_at)->format('H:i'),
                ],
            )
            ->values();

        $totalAbsensiBulanIni = (clone $absensiQuery)->whereBetween('created_at', [$monthStart, $now])->count();
        $telatBulanIni = (clone $absensiQuery)
            ->whereBetween('created_at', [$monthStart, $now])
            ->where('keterangan', 'telat')
            ->count();
        $tingkatDisiplin = $totalAbsensiBulanIni > 0 ? round((1 - $telatBulanIni / $totalAbsensiBulanIni) * 100, 1) : null;

        $menitLembur = Lembur::query()
            ->where('kerjasama_id', $kerjasamaId)
            ->whereNotNull('jam_selesai')
            ->whereBetween('created_at', [$monthStart, $now])
            ->get(['jam_mulai', 'jam_selesai'])
            ->sum(function (Lembur $lembur) {
                if (blank($lembur->jam_mulai) || blank($lembur->jam_selesai)) {
                    return 0;
                }

                $mulai = Carbon::parse($lembur->jam_mulai);
                $selesai = Carbon::parse($lembur->jam_selesai);
                $menit = $selesai->diffInMinutes($mulai, false);

                if ($menit < 0) {
                    $menit += 24 * 60;
                }

                return max($menit, 0);
            });

        $izinBulanIni = Izin::query()
            ->where('kerjasama_id', $kerjasamaId)
            ->whereBetween('created_at', [$monthStart, $now])
            ->count();
        $izinDisetujuiBulanIni = Izin::query()
            ->where('kerjasama_id', $kerjasamaId)
            ->where('approve_status', 'accept')
            ->whereBetween('created_at', [$monthStart, $now])
            ->count();

        return [
            'workspace' => $user->kerjasama?->client?->name,
            'periodeLabel' => $now->locale('id')->isoFormat('D MMMM Y'),
            'namaMitra' => $user->nama_lengkap ?? $user->name,
            'totalPersonel' => $totalPersonel,
            'hadirHariIni' => $hadirHariIni,
            'persenKehadiran' => $persenKehadiran,
            'deltaKehadiran' => $deltaKehadiran,
            'izinMenunggu' => $izinMenunggu,
            'lemburBerjalan' => $lemburBerjalan,
            'izinHariIni' => $izinHariIni,
            'terlambatHariIni' => $terlambatHariIni,
            'seri' => $seri,
            'seriPengajuan' => $seriPengajuan,
            'persenPengajuan' => array_map(fn(int $jumlah) => (int) round(($jumlah / $puncakPengajuan) * 100), $seriPengajuan),
            'distribusi' => $distribusi,
            'personelTerbaru' => $personelTerbaru,
            'ringkasan' => [
                'jamLembur' => round($menitLembur / 60, 1),
                'disiplin' => $tingkatDisiplin,
                'izinDisetujui' => $izinDisetujuiBulanIni,
                'izinBulanIni' => $izinBulanIni,
            ],
        ];
    }

    /**
     * Lengkapi setiap titik seri dengan tinggi relatif dan penanda puncak.
     */
    private function lengkapiSeriGrafik(array $titik, int $totalPersonel): array
    {
        $nilai = array_map(static fn(array $item) => (int) $item['value'], $titik);
        $tertinggi = $nilai === [] ? 0 : max($nilai);
        $skala = max(1, $tertinggi);
        // Hanya satu batang yang diberi badge puncak, meski ada nilai yang seri.
        $indexPuncak = $tertinggi > 0 ? array_search($tertinggi, $nilai, true) : null;

        $hasil = [];

        foreach ($titik as $index => $item) {
            $value = (int) $item['value'];

            $hasil[] = [
                'label' => $item['label'],
                'keterangan' => $item['keterangan'],
                'value' => $value,
                'tinggi' => $value > 0 ? max(6, (int) round(($value / $skala) * 100)) : 0,
                'persenPersonel' => $totalPersonel > 0 ? round(($value / $totalPersonel) * 100, 1) : 0.0,
                'puncak' => $index === $indexPuncak,
            ];
        }

        return $hasil;
    }

    public function sendTestEmail()
    {
        return;
    }

    public function waktuSholat(Request $request, ?Carbon $at = null)
    {
        $lat = $request->input('lat');
        $lon = $request->input('lng');

        $user = $request->user();
        $now = $at?->copy()->setTimezone(config('app.timezone')) ?? Carbon::now();
        $absenQueryBase = Absensi::query()
            ->where('user_id', $user->id)
            ->whereNull('absensi_type_pulang')
            ->where('created_at', '>=', $now->copy()->subHours(24))
            ->latest('id')
            ->first();
        if (!$absenQueryBase) {
            return response()->json(['sholat_sekarang' => 'kosong']);
        }

        $status = $absenQueryBase->status_sholat;
        try {
            $windows = \App\Services\AttendanceWindows::prayers($lat, $lon, $now);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Jadwal sholat belum tersedia. Coba lagi.'], 503);
        }
        $current = 'kosong';
        foreach ($windows as $name => [$from, $until]) {
            if (!$status->$name && $now->betweenIncluded($from, $until)) {
                $current = $name;
                break;
            }
        }
        [$start, $end] = $windows['Zuhur'];
        return response()->json([
            'sholat_sekarang' => $current,
            'zuhur_window' => [
                'start' => $start->format('H:i'), 'end' => $end->format('H:i'),
                'timezone' => $start->timezoneName, 'date' => $start->toDateString(),
                'recorded' => (bool) $status->Zuhur,
            ],
        ]);
    }
}
