<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DireksiCheckpointController;
use App\Http\Controllers\DireksiWorkOrderController;
use App\Http\Requests\StoreWorkOrderRequest;
use App\Models\{Absensi, CheckPointItem, Divisi, Izin, Kerjasama, Kontrak, PerformanceFinalScore, User, WorkOrder};
use App\Services\{DashboardMenus, WorkOrderService};
use Illuminate\Http\Request;

final class DireksiController extends Controller
{
    public function __construct(
        private DireksiCheckpointController $performance,
        private DireksiWorkOrderController $orders,
    ) {
        $this->middleware(function (Request $request, $next) {
            abort_unless(DashboardMenus::isDireksi($request->user()), 403);
            $request->validate([
                'q' => 'nullable|string|max:80', 'month' => $request->isMethod('get') ? 'nullable|date_format:Y-m' : 'sometimes|integer',
                'page' => 'sometimes|integer|min:1', 'mitra' => 'nullable|integer|min:1',
                'division' => 'nullable|integer|min:1',
            ]);

            return $next($request)->header('Cache-Control', 'private, no-store');
        });
    }

    private function period(Request $request)
    {
        $start = now()->parse(($request->month ?: now()->format('Y-m')).'-01')->startOfMonth();
        return [$start, $start->copy()->endOfMonth()];
    }

    private function page($query, callable $map, array $extra = [])
    {
        $rows = $query->paginate(20);
        return response()->json($extra + [
            'items' => $rows->getCollection()->map($map)->values(),
            'total' => $rows->total(), 'last_page' => $rows->lastPage(),
        ]);
    }

    private function contractsFor(int $partner)
    {
        $names = User::where('kerjasama_id', $partner)->pluck('nama_lengkap');
        return Kontrak::whereIn('nama_pk_kda', $names);
    }

    public function index(Request $request, string $menu)
    {
        [$start, $end] = $this->period($request);
        $like = '%'.trim((string) $request->q).'%';
        $byName = fn ($q) => $q->where('nama_lengkap', 'like', $like);
        $partner = $request->integer('mitra');
        $extra = [];
        $actor = $request->user();
        $allSites = (int) $actor->devisi_id === 18;
        if (in_array($menu, ['karyawan', 'kontrak']) || ($menu === 'absensi' && $allSites)) {
            $extra['partners'] = Kerjasama::join('clients', 'clients.id', '=', 'kerjasamas.client_id')
                ->orderBy('clients.name')->get(['kerjasamas.id', 'clients.name']);
        }
        if ($menu === 'kontrak') {
            $extra['partner'] = $partner ?: 3;
            return $this->page($this->contractsFor($extra['partner'])->where('nama_pk_kda', 'like', $like)->latest(),
                fn ($c) => [
                    'id' => $c->id, 'name' => $c->nama_pk_kda, 'detail' => $c->jabatan_pk_kda,
                    'date' => ($c->tgl_mulai_kontrak ?: '—').' – '.($c->tgl_selesai_kontrak ?: '—'),
                    'status' => $c->ttd_atasan !== null ? ($c->ttd_atasan ? 'Disetujui' : 'Ditolak')
                        : ($c->send_to_atasan ? 'Menunggu persetujuan' : 'Belum diajukan'),
                    'pending' => $c->ttd_atasan === null && (int) $c->send_to_atasan === 1,
                ], $extra);
        }
        if ($menu === 'izin') {
            $query = Izin::with(['user', 'shift', 'kerjasama.client'])->whereHas('user', $byName)
                ->when((int) $actor->id !== 175, fn ($q) => $q->where('kerjasama_id', $actor->kerjasama_id));
            return $this->page($query->latest(), fn ($i) => [
                'name' => $i->user->nama_lengkap, 'date' => $i->created_at?->toDateString(),
                'detail' => $i->alasan_izin, 'site' => $i->kerjasama?->client?->name, 'shift' => $i->shift?->shift_name,
                'status' => match ($i->approve_status) {'accept' => 'Disetujui', 'denied' => 'Ditolak', default => 'Menunggu'},
                'files' => $i->img && $i->img !== 'no-image.jpg' ? [asset('storage/images/'.basename($i->img))] : [],
            ]);
        }
        if ($menu === 'absensi') {
            $query = Absensi::with(['user', 'shift', 'kerjasama.client'])->whereHas('user', $byName)
                ->whereBetween('tanggal_absen', [$start->toDateString(), $end->toDateString()])
                ->when(!$allSites || $partner, fn ($q) => $q->where('kerjasama_id', $allSites ? $partner : $actor->kerjasama_id));
            return $this->page($query->latest(), fn ($a) => [
                'name' => $a->user->nama_lengkap, 'date' => $a->tanggal_absen, 'site' => $a->kerjasama?->client?->name,
                'shift' => $a->shift?->shift_name, 'detail' => 'Masuk '.($a->absensi_type_masuk ?: '—').'   ·   Pulang '.($a->absensi_type_pulang ?: '—'),
            ], $extra);
        }
        if ($menu === 'karyawan') {
            $extra['divisions'] = Divisi::orderBy('name')->get(['id', 'name']);
        }
        $users = match ($menu) {
            'kinerja' => $this->performance->visibleUsersQuery(),
            'perintah-kinerja' => $this->orders->visibleUsersQuery(),
            default => User::query()->when($partner, fn ($q) => $q->where('kerjasama_id', $partner))
                ->when($request->division, fn ($q, $id) => $q->where('devisi_id', $id)),
        };
        $rows = $users->with(['divisi', 'jabatan', 'kerjasama.client'])->where($byName)->orderBy('nama_lengkap')->orderBy('id')->paginate(20);
        $pending = $menu === 'kinerja' ? $this->performance->pendingReviewCounts($rows->getCollection()->pluck('id'), $start, $end) : [];
        return response()->json($extra + [
            'total' => $rows->total(), 'last_page' => $rows->lastPage(),
            'items' => $rows->getCollection()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->nama_lengkap, 'site' => $u->kerjasama?->client?->name,
                'detail' => collect([$u->jabatan?->name_jabatan, $u->divisi?->name])->filter()->unique()->implode(' · '),
                'status' => isset($pending[$u->id]) ? $pending[$u->id].' perlu dinilai' : null,
            ]),
        ]);
    }

    public function records(Request $request, string $menu, int $employee)
    {
        [$start, $end] = $this->period($request);
        $dates = [$start->toDateString(), $end->toDateString()];
        if ($menu === 'perintah-kinerja') {
            $this->orders->visibleUsersQuery()->withoutEagerLoads()->findOrFail($employee);
            return $this->page(WorkOrder::with(['images', 'checkPoints' => fn ($q) => $q->where('type_check', 'dikerjakan')->with('items')])->where('user_id', $employee)->whereBetween('tanggal', $dates)->latest('tanggal'),
                fn ($o) => ['name' => $o->tanggal->toDateString(), 'detail' => $o->deskripsi,
                    'executions' => $o->checkPoints->flatMap->items->map(fn ($i) => $i->executionDetails())->values(),
                    'status' => $o->has_complete ? 'Selesai' : 'Belum selesai',
                    'files' => $o->images->map(fn ($i) => asset('storage/'.$i->path))]);
        }
        $this->performance->visibleUsersQuery()->withoutEagerLoads()->findOrFail($employee);
        $query = CheckPointItem::with(['images', 'pekerjaanCp', 'checkPoint'])
            ->whereHas('checkPoint', fn ($q) => $q->where('user_id', $employee)->where('type_check', 'dikerjakan'))
            ->where(fn ($q) => $q->whereBetween('tanggal', $dates)->orWhere(fn ($q) => $q->whereNull('tanggal')
                ->whereHas('checkPoint', fn ($c) => $c->whereBetween('created_at', [$start, $end]))));
        $score = PerformanceFinalScore::where(['user_id' => $employee, 'month' => $start->month, 'year' => $start->year])->value('score');
        return $this->page($query->latest('tanggal')->latest('id'), fn ($i) => [
            'id' => $i->id, 'name' => $i->pekerjaanCp?->name ?? $i->input_manual ?? 'Pekerjaan',
            'date' => ($i->tanggal ?? $i->checkPoint->created_at)?->toDateString(), 'detail' => $i->deskripsi,
            ...$i->executionDetails(), 'note' => $i->note, 'status' => match ($i->approve_status) {'accept' => 'Disetujui', 'denied' => 'Ditolak', default => 'Menunggu penilaian'},
            'files' => $i->images->map(fn ($image) => asset('storage/images/'.$image->path)),
        ], ['score' => $score, 'can_export' => true]);
    }

    public function export(Request $request, int $employee)
    {
        return app(\App\Http\Controllers\PerformancePdfController::class)->director($request, $employee);
    }

    public function score(Request $request, int $employee)
    {
        return $this->performance->saveFinalScore($request, $this->performance->visibleUsersQuery()->withoutEagerLoads()->findOrFail($employee));
    }

    public function review(Request $request, int $item)
    {
        $row = CheckPointItem::findOrFail($item);
        $parent = $row->checkPoint()->where('type_check', 'dikerjakan')->firstOrFail();
        $this->performance->visibleUsersQuery()->withoutEagerLoads()->findOrFail($parent->user_id);
        return $this->performance->updateApproval($request, $parent->id);
    }

    public function order(StoreWorkOrderRequest $request, WorkOrderService $service)
    {
        $data = $request->validated();
        $this->orders->visibleUsersQuery()->withoutEagerLoads()->findOrFail($data['user_id']);
        $service->store($data, $request->user());
        return response()->json(['ok' => true]);
    }

    public function contracts(Request $request)
    {
        $data = $request->validate(['mitra' => 'required|integer|min:1', 'ids' => 'required|array|min:1|max:20',
            'ids.*' => 'integer|distinct', 'accept' => 'required|boolean']);
        $count = $this->contractsFor($data['mitra'])->whereIn('id', $data['ids'])
            ->where('send_to_atasan', 1)->whereNull('ttd_atasan')
            ->update(['ttd_atasan' => (int) $data['accept'], 'send_to_atasan' => 0]);
        return response()->json(['processed' => $count]);
    }
}
