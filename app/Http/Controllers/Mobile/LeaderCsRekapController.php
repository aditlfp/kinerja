<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\LocksRekapByDueDate;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeaderCsRekapController extends Controller
{
    use LocksRekapByDueDate;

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

    private function submissionWindow(): array
    {
        $due = RekapDueDateSetting::latest()->first();
        $now = now();
        $locked = $due?->isLockedAt($now) ?? false;
        $next = $due && !$locked ? $due->deadlineFor($now) : $now->copy()->startOfMonth()->addMonth();

        return [
            'locked' => $locked,
            'deadline' => $due?->label(),
            'current_month' => $now->format('Y-m'),
            'refresh_after_seconds' => max(1, $next->timestamp - $now->timestamp),
        ];
    }

    private function writable(): void
    {
        abort_if($this->isSubmissionLockedByDueDate(), 403, $this->rekapLockedMessage());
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
        return response()->json([
            ...$this->submissionWindow(),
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
        $month = $input['month'] ?? null;
        $query = $this->history($leader, $type, $month);
        if (!empty($input['status'])) $query->where('status', $input['status']);
        $page = $query->latest('id')->paginate(20);
        $window = $this->submissionWindow();
        $bulk = null;
        $currentMonth = $window['current_month'];
        if (!$window['locked'] && $type !== 'keterangan-lanjutan' && empty($input['status'])
            && ($month === null || $month === $currentMonth)) {
            $drafts = $this->drafts($leader, $type, $currentMonth)->withoutEagerLoads()->get(['id', 'updated_at']);
            $bulk = [
                'count' => $drafts->count(),
                'month' => $currentMonth,
                'snapshot' => $this->snapshot($drafts),
            ];
        }
        return response()->json(['items' => $page->items(), 'last_page' => $page->lastPage(),
            ...$window, 'bulk' => $bulk]);
    }

    private function history(User $leader, string $type, ?string $month): Builder
    {
        $query = $this->scoped($leader, $type);
        if ($month) {
            $date = Carbon::createFromFormat('!Y-m', $month);
            $column = match ($type) {
                'lembur' => 'date_overtime', 'personil-keluar' => 'out_date',
                'personil-masuk' => 'date_in', 'lepas-training' => 'date_finish_train',
                'potongan' => 'date_cut', default => 'created_at',
            };
            $query->where($column, '>=', $date->toDateString())
                ->where($column, '<', $date->copy()->addMonth()->toDateString());
        }
        return $query;
    }

    private function drafts(User $leader, string $type, string $month): Builder
    {
        abort_if($month !== now()->format('Y-m'), 409, 'Pengajuan massal hanya untuk bulan berjalan.');
        $query = $this->history($leader, $type, $month);
        return $query->where(fn ($q) => $q->whereNull('status')->orWhereRaw("LOWER(status) IN ('pending', '')"))
            ->orderBy('id');
    }

    private function snapshot(Collection $rows): string
    {
        return hash('sha256', json_encode($rows->pluck('updated_at', 'id'), JSON_THROW_ON_ERROR));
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
        DB::transaction(function () use ($leader, $type, $id) {
            $row = $this->scoped($leader, $type)->lockForUpdate()->findOrFail($id);
            abort_if(!in_array(strtolower((string) $row->status), ['', 'pending'], true), 409,
                'Rekap ini sudah diajukan.');
            $row->update(['status' => 'Di Ajukan']);
            $this->notifySubmission($leader, $type, $row->newCollection([$row]));
        });
        return response()->json(['message' => 'Rekap berhasil diajukan.']);
    }

    public function submitAll(Request $request, string $type)
    {
        $leader = $this->leader($request);
        $this->type($type);
        abort_if($type === 'keterangan-lanjutan', 405);
        $this->writable();
        $input = $request->validate([
            'month' => 'required|date_format:Y-m',
            'snapshot' => 'required|string|size:64',
        ]);
        $count = DB::transaction(function () use ($leader, $type, $input) {
            $rows = $this->drafts($leader, $type, $input['month'])->lockForUpdate()->get();
            $this->writable();
            abort_if($input['month'] !== now()->format('Y-m') || $rows->isEmpty() || $this->snapshot($rows) !== $input['snapshot'], 409,
                'Daftar draf berubah. Periksa kembali sebelum mengajukan.');
            // Match the web bulk operation, including PersonOut's status-only update.
            $rows->first()->newQuery()->whereIn('id', $rows->modelKeys())->update(['status' => 'Di Ajukan']);
            foreach ($rows as $row) {
                $row->status = 'Di Ajukan';
            }
            $this->notifySubmission($leader, $type, $rows);
            return $rows->count();
        });
        return response()->json(['submitted' => $count, 'message' => 'Rekap berhasil diajukan.']);
    }

    private function notifySubmission(User $leader, string $type, Collection $rows): void
    {
        if (in_array($type, ['lembur', 'personil-keluar'], true)) {
            $approvers = User::whereHas('jabatan', fn (Builder $q) => $q->where('code_jabatan', 'SPV'))->get();
            foreach ($rows as $row) {
                Notification::send($approvers, $type === 'lembur'
                    ? new OvertimeSubmitted($row) : new PersonOutSubmitted($row));
            }
        } else {
            $row = $rows->first();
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
    }
}
