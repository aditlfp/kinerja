<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\Izin;
use App\Models\PerformanceFinalScore;
use App\Models\CheckPointItem;
use App\Models\User;
use App\Services\DashboardMenus;
use App\Services\PerformanceRecapService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Illuminate\Http\Request;

final class PerformancePdfController extends Controller
{
    public function __construct(private PerformanceRecapService $recap) {}

    public function admin(Request $request)
    {
        abort_unless((int) $request->user()->role_id === 2, 403);
        $input = $request->validate(['employee' => 'required|integer|min:1']);
        return $this->download($request, User::findOrFail($input['employee']));
    }

    public function director(Request $request, int $employee)
    {
        abort_unless(DashboardMenus::isDireksi($request->user()), 403);
        $person = app(DireksiCheckpointController::class)->visibleUsersQuery()->findOrFail($employee);
        return $this->download($request, $person);
    }

    private function download(Request $request, User $employee)
    {
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        [$dates] = $this->recap->workingDates($start, $end);
        $total = $dates->count();
        $active = $dates->flip();
        $period = [$start->toDateString(), $end->toDateString()];
        $items = CheckPointItem::with(['checkPoint', 'pekerjaanCp'])
            ->whereHas('checkPoint', fn ($q) => $q->where('type_check', 'dikerjakan')
                ->where(fn ($q) => $q->where('user_id', $employee->id)
                    ->orWhereHas('participants', fn ($p) => $p->whereKey($employee->id))))
            ->where(fn ($q) => $q->whereBetween('tanggal', $period)
                ->orWhere(fn ($q) => $q->whereNull('tanggal')
                    ->whereHas('checkPoint', fn ($c) => $c->whereBetween('created_at', [$start, $end]))))
            ->orderBy('tanggal')->orderBy('id')->get();

        $rows = [];
        $approved = $revision = 0;
        foreach ($items as $item) {
            $date = $item->tanggal ?? $item->checkPoint->created_at;
            $name = $item->pekerjaanCp?->name ?: ($item->input_manual ?: 'Pekerjaan');
            $status = match ($item->approve_status) {
                'accept' => 'ACC (Disetujui)', 'denied' => 'Perlu revisi', default => 'Menunggu',
            };
            $approved += (int) $item->isApproved();
            $revision += (int) $item->isDenied();
            $detail = implode(' · ', array_filter([
                $item->checkPoint->work_order_id ? 'Perintah #'.$item->checkPoint->work_order_id : '',
                $item->deskripsi, $item->execution_place,
                $item->execution_time ? substr($item->execution_time, 0, 5).' WIB' : '',
            ], fn ($v) => $v !== null && $v !== ''));
            $rows[] = ['name' => $name, 'detail' => $detail, 'date' => $date, 'status' => $status];
        }

        $present = Absensi::where('user_id', $employee->id)->whereBetween('tanggal_absen', $period)
            ->where('absensi_type_masuk', '!=', '')->orderBy('absensi_type_masuk')
            ->get(['tanggal_absen', 'keterangan'])->unique('tanggal_absen')
            ->keyBy('tanggal_absen')->intersectByKeys($active);
        $onTime = $present->where('keterangan', '!=', 'telat')->count();
        $late = $present->count() - $onTime;
        $leave = Izin::where('user_id', $employee->id)->where('approve_status', 'accept')
            ->whereBetween('created_at', [$start, $end])->get(['created_at'])
            ->keyBy(fn ($i) => $i->created_at->toDateString())->intersectByKeys($active)->diffKeys($present);
        $absent = $dates->reject(fn ($d) => $d >= today()->toDateString() || $present->has($d) || $leave->has($d))->count();
        $attendance = [
            ['Hadir Tepat Waktu', $onTime, 'Sesuai jam kerja operasional'],
            ['Izin / Sakit', $leave->count(), 'Izin disetujui atasan'],
            ['Terlambat', $late, 'Masuk setelah jadwal shift'],
            ['Alpa (Tanpa Keterangan)', $absent, 'Tanpa presensi atau izin'],
        ];
        $attended = $present->count();
        $supervisor = PerformanceFinalScore::with('creator')->where('user_id', $employee->id)
            ->where('year', $start->year)->where('month', $start->month)->first()?->creator;
        $city = $employee->kerjasama?->client?->kabupaten;
        if (is_numeric($city)) $city = null;
        $data = compact('employee', 'start', 'total', 'rows', 'approved', 'revision', 'attendance',
            'attended', 'onTime', 'supervisor', 'city');
        $pdf = new Dompdf();
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('check.monthly-pdf', $data)->render(), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(515, 812, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('Helvetica'), 8, [0.34,0.4,0.5]);
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"rekap-{$employee->id}-$month.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
