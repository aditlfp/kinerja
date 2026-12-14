<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EmployeeMenu;
use App\Models\FinishedTraining;
use App\Models\Jabatan;
use App\Models\KeteranganLanjutan;
use App\Models\Overtime;
use App\Models\PerformanceCuts;
use App\Models\PersonIn;
use App\Models\PersonOut;
use App\Models\RekapDueDateSetting;
use App\Models\User;
use App\Notifications\CuttingSubmitted;
use App\Notifications\FinishedTrainingSubmitted;
use App\Notifications\OvertimeSubmitted;
use App\Notifications\PersonInSubmitted;
use App\Notifications\PersonOutSubmitted;
use App\Services\ApprovalNotificationService;
use Illuminate\Support\Facades\Notification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LeaderCsRekapController extends Controller
{
    private const TYPES = ['lembur', 'personil-keluar', 'personil-masuk', 'potongan', 'lepas-training', 'keterangan-lanjutan'];

    private function leader(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && EmployeeMenu::leaderCs($user), 403);
        return $user;
    }

    private function type(string $type): string
    {
        abort_unless(in_array($type, self::TYPES, true), 404);
        return $type;
    }

    private function locked(): bool
    {
        return RekapDueDateSetting::latest()->first()?->isLockedAt() ?? false;
    }

    private function writable(): void
    {
        abort_if($this->locked(), 403, 'Masa pengajuan rekap bulan ini sudah ditutup.');
    }

    private function staff(User $leader): Builder
    {
        return User::query()->where('kerjasama_id', $leader->kerjasama_id)
            ->whereHas('jabatan', fn (Builder $q) => $q->where('type_jabatan', $leader->jabatan->type_jabatan));
    }

    private function scoped(User $leader, string $type): Builder
    {
        return match ($type) {
            'lembur' => Overtime::query()->with('user:id,nama_lengkap')
                ->whereHas('user', fn (Builder $q) => $this->scopeStaff($q, $leader)),
            'personil-keluar' => PersonOut::query()->with('user:id,nama_lengkap')
                ->whereHas('user', fn (Builder $q) => $this->scopeStaff($q->withTrashed(), $leader)),
            'personil-masuk' => PersonIn::query()->with('jabatan:id,name_jabatan')
                ->where('client_id', $leader->kerjasama->client_id)
                ->whereHas('jabatan', fn (Builder $q) => $q->where('type_jabatan', $leader->jabatan->type_jabatan)),
            'potongan' => PerformanceCuts::query()->with('user:id,nama_lengkap')
                ->whereHas('user', fn (Builder $q) => $this->scopeStaff($q, $leader)),
            'lepas-training' => FinishedTraining::query()->with('user:id,nama_lengkap')
                ->whereHas('user', fn (Builder $q) => $this->scopeStaff($q, $leader)),
            'keterangan-lanjutan' => KeteranganLanjutan::query()->with('user:id,nama_lengkap')
                ->whereHas('user', fn (Builder $q) => $q->where('kerjasama_id', $leader->kerjasama_id)),
        };
    }

    private function scopeStaff(Builder $query, User $leader): void
    {
        $query->where('kerjasama_id', $leader->kerjasama_id)
            ->whereHas('jabatan', fn (Builder $q) => $q->where('type_jabatan', $leader->jabatan->type_jabatan));
    }

    public function overview(Request $request)
    {
        $leader = $this->leader($request);
        $due = RekapDueDateSetting::latest()->first();
        return response()->json([
            'locked' => $this->locked(), 'deadline' => $due?->label(),
            'employees' => $this->staff($leader)->orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
            'positions' => Jabatan::where('type_jabatan', $leader->jabatan->type_jabatan)
                ->orderBy('name_jabatan')->get(['id', 'name_jabatan']),
        ]);
    }

    public function index(Request $request, string $type)
    {
        $leader = $this->leader($request);
        $this->type($type);
        $input = $request->validate(['month' => 'nullable|date_format:Y-m', 'status' => 'nullable|string|max:30',
            'page' => 'nullable|integer|min:1']);
        $query = $this->scoped($leader, $type)->latest('id');
        if (!empty($input['status'])) $query->where('status', $input['status']);
        if (!empty($input['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $input['month']);
            $column = match ($type) {
                'lembur' => 'date_overtime', 'personil-keluar' => 'out_date',
                'personil-masuk', 'lepas-training' => 'date_in',
                'potongan' => 'date_cut', default => 'created_at',
            };
            $query->whereBetween($column, [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);
        }
        $page = $query->paginate(20);
        return response()->json(['items' => $page->items(), 'last_page' => $page->lastPage(),
            'locked' => $this->locked()]);
    }

    public function save(Request $request, string $type, ?int $id = null)
    {
        $leader = $this->leader($request);
        $this->type($type);
        $this->writable();
        $row = $id ? $this->scoped($leader, $type)->findOrFail($id) : null;
        abort_if($id && $type === 'keterangan-lanjutan', 405);
        if ($row && !in_array(strtolower((string) $row->status), ['', 'pending'], true)) {
            abort(409, 'Data yang sudah diajukan tidak dapat diubah.');
        }
        $data = $request->validate(match ($type) {
            'lembur' => ['user_id' => 'required|integer', 'date_overtime' => 'required|date',
                'desc' => 'required|string', 'type_overtime' => ['required', Rule::in(['shift', 'jam', 'lainnya'])],
                'type_overtime_manual' => ['nullable', 'regex:/^\d{1,7}$/',
                    Rule::requiredIf(fn () => in_array($request->input('type_overtime'), ['jam', 'lainnya'], true))],
                'foto_bukti' => 'nullable|image|max:2048'],
            'personil-keluar' => ['user_id' => 'required|integer', 'total_mk' => 'required|string',
                'reason' => 'required|string|max:255', 'reason_manual' => 'nullable|string|max:255',
                'out_date' => 'required|date', 'img' => $row ? 'nullable|image|max:2048' : 'required|image|max:2048'],
            'personil-masuk' => ['fullname' => 'required|string|max:255', 'jabatan_id' => 'required|integer',
                'date_in' => 'required|date', 'total_mk' => 'required|string|max:255',
                'method_salary' => ['required', Rule::in(['transfer', 'cash', 'manual'])],
                'method_salary_manual' => ['nullable', 'string', 'max:255',
                    Rule::requiredIf(fn () => $request->input('method_salary') === 'transfer')],
                'additional_reason' => 'nullable|string|max:255'],
            'potongan' => ['user_id' => 'required|integer', 'date_cut' => 'required|date',
                'type_cut' => ['required', Rule::in(['Alpha', 'Kinerja', 'Lainnya'])],
                'manual_type_cut' => ['nullable', 'string', 'max:255',
                    Rule::requiredIf(fn () => $request->input('type_cut') === 'Lainnya')],
                'desc' => 'required|string'],
            'lepas-training' => ['user_id' => 'required|integer', 'date_in' => 'required|date',
                'date_finish_train' => 'required|date|after_or_equal:date_in', 'desc' => 'required|string'],
            'keterangan-lanjutan' => ['entries' => 'required|array|min:1',
                'entries.*.periode' => 'required|string|max:255', 'entries.*.judul' => 'required|string|max:255',
                'entries.*.keterangan' => 'required|string'],
        });
        if (in_array($type, ['lembur', 'personil-keluar', 'potongan', 'lepas-training'], true)) {
            abort_unless($this->staff($leader)->whereKey($data['user_id'])->exists(), 403);
        }
        if ($type === 'personil-masuk') {
            abort_unless(Jabatan::whereKey($data['jabatan_id'])
                ->where('type_jabatan', $leader->jabatan->type_jabatan)->exists(), 403);
            $person = $this->staff($leader)->where('nama_lengkap', $data['fullname'])->first();
            $data['client_id'] = $person?->kerjasama?->client_id ?? $leader->kerjasama->client_id;
        }
        if ($type === 'personil-keluar' && !$row) {
            abort_if(PersonOut::where('user_id', $data['user_id'])->exists(), 422,
                'Personil ini sudah pernah diajukan. Ubah data sebelumnya.');
        }
        if (in_array($type, ['lembur', 'personil-keluar'], true)) {
            $field = $type === 'lembur' ? 'foto_bukti' : 'img';
            if ($request->hasFile($field)) {
                if ($row && $type === 'lembur' && $row->$field) Storage::disk('public')->delete($row->$field);
                $data[$field] = $request->file($field)->store('rekap/'.$type, 'public');
            }
        }
        if ($type === 'keterangan-lanjutan') {
            $data = ['user_id' => $leader->id, 'keterangan' => $data['entries']];
        }
        $data['created_by_user_id'] = $leader->id;
        if (!$row) $data['status'] = $type === 'keterangan-lanjutan' ? null : 'pending';
        if ($row) $row->update($data);
        else $row = match ($type) {
            'lembur' => Overtime::create($data), 'personil-keluar' => PersonOut::create($data),
            'personil-masuk' => PersonIn::create($data), 'potongan' => PerformanceCuts::create($data),
            'lepas-training' => FinishedTraining::create($data),
            'keterangan-lanjutan' => KeteranganLanjutan::create($data),
        };
        return response()->json(['message' => 'Rekap berhasil disimpan.', 'item' => $row], $id ? 200 : 201);
    }

    public function delete(Request $request, string $type, int $id)
    {
        $leader = $this->leader($request);
        $this->type($type);
        $this->writable();
        $row = $this->scoped($leader, $type)->findOrFail($id);
        abort_if(!in_array(strtolower((string) ($row->status ?? 'pending')), ['', 'pending'], true), 409);
        $row->delete();
        return response()->json(['message' => 'Rekap dihapus.']);
    }

    public function submit(Request $request, string $type, int $id)
    {
        $leader = $this->leader($request);
        $this->type($type);
        $this->writable();
        abort_if($type === 'keterangan-lanjutan', 405);
        $row = $this->scoped($leader, $type)->findOrFail($id);
        abort_if(!in_array(strtolower((string) $row->status), ['', 'pending'], true), 409,
            'Rekap ini sudah diajukan.');
        $row->update(['status' => 'Di Ajukan']);
        if (in_array($type, ['lembur', 'personil-keluar'], true)) {
            $notification = $type === 'lembur'
                ? new OvertimeSubmitted($row)
                : new PersonOutSubmitted($row);
            $approvers = User::whereHas('jabatan', fn (Builder $q) => $q->where('code_jabatan', 'SPV'))->get();
            Notification::send($approvers, $notification);
        } else {
            $notification = match ($type) {
                'personil-masuk' => new PersonInSubmitted($row, (int) $leader->kerjasama_id),
                'potongan' => new CuttingSubmitted($row->fresh('user')),
                'lepas-training' => new FinishedTrainingSubmitted($row->fresh('user')),
            };
            app(ApprovalNotificationService::class)->sendToApprovers(
                'CO-CS', (int) $leader->kerjasama_id,
                match ($type) {
                    'personil-masuk' => 'person_in', 'potongan' => 'cutting',
                    'lepas-training' => 'finished_training',
                },
                $notification,
            );
        }
        return response()->json(['message' => 'Rekap berhasil diajukan.']);
    }
}
