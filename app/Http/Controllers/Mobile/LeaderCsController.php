<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EmployeeMenu;
use App\Models\Absensi;
use App\Models\AreaSub;
use App\Models\Checklist;
use App\Models\Finalisasi;
use App\Models\Izin;
use App\Models\Laporan;
use App\Models\Rating;
use App\Models\SlipGaji;
use App\Models\User;
use App\Services\SpvwTeam;
use App\Services\MarketingAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LeaderCsController extends Controller
{
    private const CREW_CODES = ['OCS', 'CO-CS'];
    private const PRAYER_CODES = ['OCS', 'CO-CS', 'TMN', 'TKS', 'SA', 'PBI'];

    private function supervisor(User $user): bool
    {
        return EmployeeMenu::eligible($user) && $user->jabatan?->code_jabatan === 'SPV-W';
    }

    private function leader(Request $request, bool $allowSupervisor = true): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && (EmployeeMenu::leaderCs($user)
            || ($allowSupervisor && $this->supervisor($user))), 403, 'Menu tidak tersedia untuk akun ini.');
        return $user;
    }

    private function crew(User $leader, array $codes = self::CREW_CODES): Builder
    {
        if ($this->supervisor($leader)) {
            return SpvwTeam::members($leader, local: true);
        }
        return User::query()->where('kerjasama_id', $leader->kerjasama_id)
            ->whereHas('divisi.jabatan', fn (Builder $query) =>
                $query->whereIn('code_jabatan', $codes));
    }

    private function crewMember(User $leader, int $id, array $codes = self::CREW_CODES): User
    {
        return $this->crew($leader, $codes)->whereKey($id)->firstOrFail();
    }

    private function attendanceScope(User $leader): Builder
    {
        if ($this->supervisor($leader)) {
            return Absensi::whereIn('user_id', SpvwTeam::members($leader)->select('users.id'))
                ->whereHas('user', fn ($q) => $q->whereColumn('users.kerjasama_id', 'absensis.kerjasama_id'));
        }
        return Absensi::where('kerjasama_id', $leader->kerjasama_id)
            ->whereHas('user.divisi.jabatan', fn ($q) => $q->whereIn('code_jabatan', self::CREW_CODES));
    }

    private function reader(Request $request): User
    {
        $user = $request->user();
        return $user instanceof User && MarketingAccess::allows($user) ? $user : $this->leader($request);
    }

    public function reports(Request $request)
    {
        $user = $request->user();
        abort_unless($user instanceof User && MarketingAccess::allows($user), 403);
        $input = $request->validate(['start' => 'nullable|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d|after_or_equal:start', 'page' => 'nullable|integer|min:1']);
        $page = Laporan::with(['user:id,nama_lengkap', 'client:id,name'])
            ->when($input['start'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', $date))
            ->when($input['end'] ?? null, fn ($q, $date) => $q->where('created_at', '<', Carbon::parse($date)->addDay()))
            ->latest()->latest('id')->paginate(15);
        return response()->json(['items' => $page->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->user?->nama_lengkap, 'placement' => $r->client?->name,
            'date' => $r->created_at?->toDateString(), 'work' => $r->pekerjaan,
            'notes' => $r->keterangan, 'score' => $r->nilai,
            'images' => collect(range(1, 5))->map(fn ($i) => $r->{'image'.$i})->filter()
                ->map(fn ($path) => asset('storage/'.$path))->values(),
        ]), 'last_page' => $page->lastPage()]);
    }

    public function employees(Request $request)
    {
        $leader = $this->reader($request);
        $marketing = MarketingAccess::allows($leader);
        $input = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1']);
        $directory = $marketing
            ? User::whereHas('divisi', fn ($q) => $q->whereIn('jabatan_id', MarketingAccess::DIRECTORY))
                ->whereNotIn('nama_lengkap', ['admin', 'user'])
            : ($this->supervisor($leader) ? SpvwTeam::members($leader) : $this->crew($leader));
        $page = $directory
            ->select(['id', 'nama_lengkap', 'name', 'email', 'devisi_id', 'kerjasama_id'])
            ->with(['divisi:id,name,jabatan_id', 'divisi.jabatan:id,name_jabatan', 'kerjasama:id,client_id', 'kerjasama.client:id,name'])
            ->when($request->filled('q'), fn (Builder $query) =>
                $query->where('nama_lengkap', 'like', '%'.trim($input['q']).'%'))
            ->orderBy('nama_lengkap')->orderBy('id')->paginate(30);
        return response()->json(['items' => $page->getCollection()->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->nama_lengkap,
            'username' => $user->name, 'email' => $user->email,
            'division' => $user->divisi?->name,
            'position' => $user->divisi?->jabatan?->name_jabatan,
            'placement' => $user->kerjasama?->client?->name,
        ])->values(), 'last_page' => $page->lastPage()]);
    }

    public function attendance(Request $request)
    {
        $leader = $this->reader($request);
        $marketing = MarketingAccess::allows($leader);
        $input = $request->validate(['month' => 'nullable|date_format:Y-m',
            'page' => 'nullable|integer|min:1', 'user_id' => 'nullable|integer|min:1']);
        $month = Carbon::createFromFormat('!Y-m', $input['month'] ?? now()->format('Y-m'));
        $placement = $request->validate(['placement' => 'nullable|integer|min:1'])['placement'] ?? null;
        $query = ($marketing ? Absensi::whereHas('user') : $this->attendanceScope($leader))
            ->when($marketing && $placement, fn ($q) => $q->where('kerjasama_id', $placement))
            ->with(['user:id,nama_lengkap', 'shift:id,shift_name'])
            ->whereBetween('tanggal_absen', [$month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString()]);
        if (isset($input['user_id'])) {
            $query->where('user_id', $input['user_id']);
        }
        $page = $query->latest('id')->paginate(31);
        return response()->json(['placements' => $marketing ? MarketingAccess::options($leader, 'attendance') : null,
            'items' => $page->getCollection()->map(fn (Absensi $row) => [
            'id' => $row->id, 'name' => $row->user?->nama_lengkap,
            'date' => substr((string) $row->tanggal_absen, 0, 10),
            'shift' => $row->shift?->shift_name, 'in' => $row->absensi_type_masuk,
            'out' => $row->absensi_type_pulang, 'status' => $row->keterangan,
            'in_lat' => $row->msk_lat, 'in_lng' => $row->msk_long,
            'out_lat' => $row->plg_lat, 'out_lng' => $row->plg_long,
        ])->values(), 'last_page' => $page->lastPage()]);
    }

    public function attendanceRoute(Request $request, Absensi $attendance)
    {
        $leader = $this->leader($request);
        abort_unless($this->attendanceScope($leader)->whereKey($attendance->id)->exists(), 404);
        if (!$this->supervisor($leader)) {
            $this->crewMember($leader, (int) $attendance->user_id);
        }
        $input = $request->validate(['after_id' => 'nullable|integer|min:0']);
        $points = DB::table('attendance_location_points')
            ->where('attendance_id', $attendance->id)
            ->where('user_id', $attendance->user_id)
            ->where('id', '>', (int) ($input['after_id'] ?? 0))
            ->orderBy('id')->limit(1000)
            ->get(['id', 'latitude', 'longitude', 'recorded_at']);
        return response()->json(['points' => $points,
            'next_cursor' => $points->count() === 1000 ? $points->last()->id : null]);
    }

    private function leaveScope(User $leader): Builder
    {
        $query = Izin::where('kerjasama_id', $leader->kerjasama_id);
        if (!$this->supervisor($leader)) {
            return $query->whereHas('user');
        }

        return $query->whereIn('user_id', $this->crew($leader)->select('users.id'));
    }

    public function leaves(Request $request)
    {
        $leader = $this->leader($request);
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = $this->leaveScope($leader)->with(['user:id,nama_lengkap', 'shift:id,shift_name'])
            ->latest('id')->paginate(30);
        return response()->json(['items' => $page->getCollection()->map(fn (Izin $row) => [
            'id' => $row->id, 'name' => $row->user?->nama_lengkap,
            'shift' => $row->shift?->shift_name, 'reason' => $row->alasan_izin,
            'status' => $row->approve_status, 'date' => $row->created_at?->toDateString(),
            'photo' => $row->img && $row->img !== 'no-image.jpg'
                ? asset('storage/images/'.rawurlencode(basename($row->img))) : null,
        ])->values(), 'last_page' => $page->lastPage()]);
    }

    public function decideLeave(Request $request, Izin $leave)
    {
        $leader = $this->leader($request);
        $input = $request->validate(['decision' => ['required', Rule::in(['accept', 'denied'])]]);
        $query = $this->leaveScope($leader)->whereKey($leave->id);
        abort_unless((clone $query)->exists(), 404);
        $updated = $query->where('approve_status', 'process')->update(['approve_status' => $input['decision']]);
        abort_unless($updated, 409, 'Pengajuan ini sudah diputuskan.');
        return response()->json(['status' => $input['decision']]);
    }

    public function prayers(Request $request)
    {
        $leader = $this->leader($request, false);
        $crew = $this->crew($leader, self::PRAYER_CODES)->get(['id', 'nama_lengkap']);
        $rows = Absensi::where('kerjasama_id', $leader->kerjasama_id)
            ->whereDate('tanggal_absen', today())
            ->whereIn('user_id', $crew->pluck('id'))
            ->with('user:id,nama_lengkap')->latest('id')->get();
        return response()->json(['total' => $crew->count(), 'items' => $rows->map(fn (Absensi $row) => [
            'id' => $row->id, 'user_id' => $row->user_id,
            'name' => $row->user?->nama_lengkap,
            'subuh' => (bool) $row->subuh, 'dzuhur' => (bool) $row->dzuhur,
            'asar' => (bool) $row->asar, 'maghrib' => (bool) $row->maghrib,
            'isya' => (bool) $row->isya,
        ])->values()]);
    }

    public function submitPrayer(Request $request)
    {
        $leader = $this->leader($request, false);
        $input = $request->validate(['user_ids' => 'required|array|min:1|max:200',
            'user_ids.*' => 'required|integer|distinct|min:1',
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240']);
        $time = now()->format('H:i:s');
        [$column, $photoColumn] = match (true) {
            $time >= '11:20:00' && $time <= '14:10:00' => ['dzuhur', 'fotoDzuhur'],
            $time >= '17:20:00' && $time <= '18:45:00' => ['maghrib', 'fotoMagrib'],
            default => abort(422, 'Absen salat tersedia pukul 11:20-14:10 atau 17:20-18:45 WIB.'),
        };
        $ids = array_map('intval', $input['user_ids']);
        abort_unless($this->crew($leader, self::PRAYER_CODES)->whereIn('id', $ids)->count()
            === count($ids), 403, 'Karyawan di luar cakupan Leader CS.');
        $path = $request->file('photo')->store('images', 'public');
        $updated = Absensi::where('kerjasama_id', $leader->kerjasama_id)
            ->whereDate('tanggal_absen', today())
            ->whereIn('user_id', $ids)->update([$column => 1, $photoColumn => basename($path)]);
        if (!$updated) {
            Storage::disk('public')->delete($path);
            abort(422, 'Belum ada absensi karyawan yang dipilih hari ini.');
        }
        return response()->json(['updated' => $updated, 'prayer' => $column]);
    }

    public function ratings(Request $request)
    {
        $leader = $this->leader($request);
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = $this->crew($leader)->with('rating')->orderBy('nama_lengkap')->paginate(30);
        return response()->json(['items' => $page->getCollection()->map(function (User $user) {
            $rating = $user->rating->first();
            return ['id' => $user->id, 'name' => $user->nama_lengkap,
                'leader_score' => $rating?->rate_leader,
                'leader_name' => $rating?->leader_name,
                'mitra_score' => $rating?->rate_mitra];
        })->values(), 'last_page' => $page->lastPage()]);
    }

    public function rate(Request $request, int $userId)
    {
        $leader = $this->leader($request);
        $this->crewMember($leader, $userId);
        $input = $request->validate(['score' => 'required|integer|between:1,5']);
        $rating = Rating::firstOrNew(['user_id' => $userId]);
        $rating->leader_name = $leader->nama_lengkap;
        $rating->isLeader = 1;
        $rating->rate_leader = $input['score'];
        $rating->save();
        return response()->json(['leader_score' => (int) $rating->rate_leader]);
    }

    public function ratingHistory(Request $request, int $userId)
    {
        $leader = $this->leader($request);
        $this->crewMember($leader, $userId);
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();
        return response()->json([
            'attendance' => Absensi::where('user_id', $userId)
                ->when($this->supervisor($leader), fn ($q) => $q->where('kerjasama_id', $leader->kerjasama_id))
                ->whereBetween('tanggal_absen', [$start->toDateString(), $end->toDateString()])
                ->latest('id')->limit(100)->get(['tanggal_absen', 'absensi_type_masuk',
                    'absensi_type_pulang', 'keterangan']),
            'reports' => Laporan::where('user_id', $userId)
                ->when($this->supervisor($leader), fn ($q) => $q->where('client_id', $leader->kerjasama->client_id))
                ->whereBetween('created_at', [$start, $end])
                ->latest('id')->limit(100)->get(['id', 'keterangan', 'created_at']),
        ]);
    }

    private function checklistScope(User $leader): Builder
    {
        return Checklist::where(Checklist::team($leader));
    }

    private function checklistAreasQuery(User $leader): Builder
    {
        return AreaSub::whereHas('area', fn ($q) => $q->where('kerjasama_id', $leader->kerjasama_id));
    }

    public function checklists(Request $request)
    {
        $leader = $this->leader($request);
        $input = $request->validate(['start' => 'nullable|date',
            'end' => 'nullable|date|after_or_equal:start', 'page' => 'nullable|integer|min:1']);
        $start = Carbon::parse($input['start'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $end = Carbon::parse($input['end'] ?? today()->toDateString())->endOfDay();
        abort_if($start->diffInDays($end) > 92, 422, 'Rentang maksimal 93 hari.');
        $page = $this->checklistScope($leader)->whereBetween('created_at', [$start, $end])
            ->latest('id')->paginate(30);
        $approved = Finalisasi::whereIn('checklist_id', $page->getCollection()->pluck('id'))
            ->pluck('checklist_id')->all();
        return response()->json(['items' => $page->getCollection()->map(fn (Checklist $row) => [
            'id' => $row->id, 'area' => $row->area, 'sub_area' => $row->sub_area,
            'cleanliness' => $row->tingkat_bersih, 'date' => $row->created_at?->toIso8601String(),
            'approved' => in_array($row->id, $approved),
        ])->values(), 'last_page' => $page->lastPage()]);
    }

    public function checklistAreas(Request $request)
    {
        $leader = $this->leader($request);
        return response()->json(['items' => $this->checklistAreasQuery($leader)->with(['area', 'subarea'])->get()
            ->filter(fn (AreaSub $row) => $row->area && $row->subarea)
            ->map(fn (AreaSub $row) => ['area' => $row->area->nama_area,
                'sub_area' => $row->subarea->name])->unique(fn ($row) =>
                $row['area'].'|'.$row['sub_area'])->values()]);
    }

    private function checklistInput(Request $request, User $leader): array
    {
        $input = $request->validate(['area' => 'required|string|max:255',
            'sub_area' => 'required|string|max:255',
            'cleanliness' => ['required', Rule::in(['bersih', 'cukup', 'kurang'])]]);
        abort_unless($this->checklistAreasQuery($leader)->whereHas('area', fn (Builder $query) =>
            $query->where('nama_area', $input['area']))
            ->whereHas('subarea', fn (Builder $query) =>
                $query->where('name', $input['sub_area']))->exists(), 422,
            'Area dan sub area tidak sesuai.');
        return $input;
    }

    public function createChecklist(Request $request)
    {
        $leader = $this->leader($request);
        $input = $this->checklistInput($request, $leader);
        $row = Checklist::create(Checklist::team($leader) + ['area' => $input['area'], 'sub_area' => $input['sub_area'],
            'tingkat_bersih' => $input['cleanliness']]);
        return response()->json(['id' => $row->id], 201);
    }

    private function ensureChecklistEditable(User $leader, Checklist $checklist): void
    {
        abort_unless($this->checklistScope($leader)->whereKey($checklist->id)->exists(), 404);
        abort_if(Finalisasi::where('checklist_id', $checklist->id)->exists(), 409,
            'Checklist sudah disetujui.');
    }

    public function updateChecklist(Request $request, Checklist $checklist)
    {
        $leader = $this->leader($request);
        $this->ensureChecklistEditable($leader, $checklist);
        $input = $this->checklistInput($request, $leader);
        $checklist->update(['area' => $input['area'], 'sub_area' => $input['sub_area'],
            'tingkat_bersih' => $input['cleanliness']]);
        return response()->json(['updated' => true]);
    }

    public function deleteChecklist(Request $request, Checklist $checklist)
    {
        $leader = $this->leader($request);
        $this->ensureChecklistEditable($leader, $checklist);
        $checklist->delete();
        return response()->json(['deleted' => true]);
    }

    public function approveChecklist(Request $request, Checklist $checklist)
    {
        $leader = $this->leader($request);
        $this->ensureChecklistEditable($leader, $checklist);
        $request->validate(['signature' => 'required|image|mimes:png|max:2048']);
        $path = $request->file('signature')->store('signatures', 'public');
        Finalisasi::create(['checklist_id' => $checklist->id, 'approve' => $path]);
        return response()->json(['approved' => true]);
    }

    public function slips(Request $request)
    {
        $leader = $this->reader($request);
        $marketing = MarketingAccess::allows($leader);
        $input = $request->validate(['month' => 'nullable|date_format:Y-m',
            'page' => 'nullable|integer|min:1']);
        $month = $input['month'] ?? now()->subMonth()->format('Y-m');
        $placement = $request->validate(['placement' => 'nullable|integer|min:1'])['placement'] ?? null;
        $ids = $marketing ? User::where('kerjasama_id', '!=', 1)->whereNotIn('id', MarketingAccess::EXCLUDED_SLIPS)
            ->when($placement, fn ($q) => $q->where('kerjasama_id', $placement))
            : ($this->supervisor($leader)
            ? SpvwTeam::members($leader)
            : User::where('kerjasama_id', $leader->kerjasama_id)->whereIn('jabatan_id', [9, 10]));
        $ids = $ids->pluck('id');
        $page = SlipGaji::whereIn('user_id', $ids)
            ->where('bulan_tahun', $month)->orderBy('karyawan')->paginate(30);
        return response()->json(['placements' => $marketing ? MarketingAccess::options($leader, 'slips') : null,
            'month' => $month,
            'items' => $page->getCollection()->map(fn (SlipGaji $row) => [
                'id' => $row->id, 'name' => $row->karyawan, 'month' => $row->bulan_tahun,
                'base' => $row->gaji_pokok, 'overtime' => $row->gaji_lembur,
                'allowance_position' => $row->tj_jabatan,
                'allowance_attendance' => $row->tj_kehadiran,
                'allowance_performance' => $row->tj_kinerja,
                'allowance_other' => $row->tj_lain,
                'bpjs' => $row->bpjs, 'loan' => $row->pinjaman,
                'absence' => $row->absen, 'other_deduction' => $row->lain_lain,
                'total' => (float) $row->gaji_pokok + (float) $row->gaji_lembur
                    + (float) $row->tj_jabatan + (float) $row->tj_kehadiran
                    + (float) $row->tj_kinerja + (float) $row->tj_lain
                    - (float) $row->bpjs - (float) $row->pinjaman
                    - (float) $row->absen - (float) $row->lain_lain,
            ])->values(), 'last_page' => $page->lastPage()]);
    }
}
