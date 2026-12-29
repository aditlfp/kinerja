<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\LocksRekapByDueDate;
use App\Http\Middleware\EmployeeMenu;
use App\Models\FinishedTraining;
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
use App\Services\SpvwRecapAccess;
use App\Services\MobileRecapScope;
use App\Services\DashboardMenus;
use App\Services\MarketingAccess;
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

    private function scope(Request $request, bool $overview = false): MobileRecapScope
    {
        $user = $request->user();
        abort_unless($user instanceof User && EmployeeMenu::eligible($user), 403);
        abort_if(MarketingAccess::allows($user), 403);
        if (DashboardMenus::isRecapLead($user)) {
            return new MobileRecapScope($user);
        }
        abort_unless($user->jabatan?->code_jabatan === 'SPV-W' && (int) $user->id !== 7, 403);
        if ($overview && !$request->filled('client_id')) {
            return new MobileRecapScope($user, null, true);
        }
        $input = $request->validate(['client_id' => 'required|integer|min:1']);
        $clientId = (int) $input['client_id'];
        abort_unless(SpvwRecapAccess::clients($user)->whereKey($clientId)->exists(), 403,
            'Mitra tidak tersedia untuk akun ini.');
        return new MobileRecapScope($user, $clientId, true);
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

    private function scoped(MobileRecapScope $scope, string $type): Builder
    {
        if ($type === 'personil-masuk') {
            return PersonIn::query()->with('jabatan:id,name_jabatan')
                ->where('client_id', $scope->clientId ?? $scope->user->kerjasama->client_id)
                ->whereIn('jabatan_id', $scope->positions()->select('id'));
        }
        if ($type === 'keterangan-lanjutan') {
            $query = KeteranganLanjutan::with('user:id,nama_lengkap');
            if ($scope->reviewPlacement) {
                return $query->whereHas('user', fn ($q) => $scope->staff($q)
                    ->whereHas('jabatan', fn ($job) => $job->where('type_jabatan',
                        \App\Models\Jabatan::whereKey(4)->select('type_jabatan'))));
            }
            return $scope->supervisor
                ? $query->where('created_by_user_id', $scope->user->id)
                : $query->whereHas('user', fn ($q) => $scope->staff($q));
        }
        $model = match ($type) {
            'lembur' => Overtime::class,
            'personil-keluar' => PersonOut::class,
            'potongan' => PerformanceCuts::class,
            'lepas-training' => FinishedTraining::class,
        };
        return $model::with('user:id,nama_lengkap')->whereHas('user', function (Builder $query) use ($scope, $type) {
            if ($type === 'personil-keluar') $query->withTrashed();
            $scope->staff($query, $type === 'potongan');
        });
    }

    public function overview(Request $request)
    {
        $user = $request->user();
        if ($user instanceof User && MarketingAccess::allows($user)) {
            $placement = $request->filled('client_id') ? $this->reviewScope($request)->reviewPlacement : null;
            return response()->json(['review' => true, 'clients' => MarketingAccess::options($user, 'recap'),
                'client_id' => $placement]);
        }
        $scope = $this->scope($request, true);
        $data = $this->submissionWindow();
        if ($scope->supervisor) {
            $data['clients'] = SpvwRecapAccess::clients($scope->user)->get();
            $data['client_id'] = $scope->clientId;
            if (!$scope->clientId) return response()->json($data);
        }
        return response()->json([
            ...$data,
            'employees' => $scope->staff()->orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
            'positions' => $scope->positions()->orderBy('name_jabatan')->get(['id', 'name_jabatan']),
        ]);
    }

    private function reviewScope(Request $request): MobileRecapScope
    {
        $user = $request->user();
        abort_unless($user instanceof User && MarketingAccess::allows($user), 403);
        // The shared selector returns the placement key, not the underlying client key.
        $input = $request->validate(['client_id' => 'required|integer|min:1']);
        $placement = MarketingAccess::placements($user, 'recap')->findOrFail($input['client_id']);
        return new MobileRecapScope($user, $placement->client_id, reviewPlacement: $placement->id);
    }

    public function decision(Request $request, string $type, int $id)
    {
        $scope = $this->reviewScope($request);
        abort_if($this->type($type) === 'keterangan-lanjutan', 405);
        $input = $request->validate(['status' => ['required', Rule::in(['Di Setujui', 'Di Tolak'])]]);
        DB::transaction(function () use ($scope, $type, $id, $input) {
            $row = $this->scoped($scope, $type)->whereKey($id)->where('status', 'Di Ajukan')
                ->lockForUpdate()->first();
            abort_unless($row, 409, 'Pengajuan tidak tersedia atau sudah diproses.');
            // Use the model so personnel status changes follow the same hooks as web approval.
            $row->update(['status' => $input['status']]);
        });
        return response()->json(['status' => $input['status']]);
    }

    public function index(Request $request, string $type)
    {
        $scope = $request->user() instanceof User && MarketingAccess::allows($request->user())
            ? $this->reviewScope($request) : $this->scope($request);
        $this->type($type);
        $input = $request->validate(['month' => 'nullable|date_format:Y-m', 'status' => 'nullable|string|max:30',
            'page' => 'nullable|integer|min:1']);
        $month = $input['month'] ?? null;
        $query = $this->history($scope, $type, $month);
        if ($type !== 'keterangan-lanjutan' && !empty($input['status'])) $query->where('status', $input['status']);
        $page = $query->latest('id')->paginate(20);
        if ($scope->reviewPlacement) {
            return response()->json(['review' => true, 'items' => $page->items(), 'last_page' => $page->lastPage()]);
        }
        $window = $this->submissionWindow();
        $bulk = null;
        $currentMonth = $window['current_month'];
        if (!$window['locked'] && $type !== 'keterangan-lanjutan' && empty($input['status'])
            && ($month === null || $month === $currentMonth)) {
            $drafts = $this->drafts($scope, $type, $currentMonth)->withoutEagerLoads()->get(['id', 'updated_at']);
            $bulk = [
                'count' => $drafts->count(),
                'month' => $currentMonth,
                'snapshot' => $this->snapshot($drafts),
            ];
        }
        return response()->json(['items' => $page->items(), 'last_page' => $page->lastPage(),
            ...$window, 'bulk' => $bulk]);
    }

    private function history(MobileRecapScope $scope, string $type, ?string $month): Builder
    {
        $query = $this->scoped($scope, $type);
        if ($scope->reviewPlacement && $type !== 'keterangan-lanjutan') {
            $query->whereIn('status', ['Di Ajukan', 'Di Setujui', 'Di Tolak']);
        }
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

    private function drafts(MobileRecapScope $scope, string $type, string $month): Builder
    {
        abort_if($month !== now()->format('Y-m'), 409, 'Pengajuan massal hanya untuk bulan berjalan.');
        $query = $this->history($scope, $type, $month);
        return $query->where(fn ($q) => $q->whereNull('status')->orWhereRaw("LOWER(status) IN ('pending', '')"))
            ->orderBy('id');
    }

    private function snapshot(Collection $rows): string
    {
        return hash('sha256', json_encode($rows->pluck('updated_at', 'id'), JSON_THROW_ON_ERROR));
    }

    public function save(Request $request, string $type, ?int $id = null)
    {
        $scope = $this->scope($request);
        $this->type($type);
        $this->writable();
        $row = $id ? $this->scoped($scope, $type)->findOrFail($id) : null;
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
            abort_unless($scope->staff()->whereKey($data['user_id'])->exists(), 403);
        }
        if ($type === 'personil-masuk') {
            abort_unless($scope->positions()->whereKey($data['jabatan_id'])->exists(), 403);
            $data['client_id'] = $scope->clientId ?? $scope->user->kerjasama->client_id;
            if ($scope->supervisor && $request->boolean('has_account')) {
                $person = $scope->staff()->whereKey($request->validate(['account_id' => 'required|integer'])['account_id'])->firstOrFail();
                $data['fullname'] = $person->nama_lengkap;
            }
            if ($scope->supervisor && !$row) {
                $row = $this->scoped($scope, $type)->where('fullname', $data['fullname'])->first();
                abort_if($row && !in_array(strtolower((string) $row->status), ['', 'pending'], true), 409,
                    'Personil ini sudah diajukan.');
            }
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
            $data = ['user_id' => $scope->user->id, 'keterangan' => $data['entries']];
        }
        $data['created_by_user_id'] = $scope->user->id;
        if (!$row && $type !== 'keterangan-lanjutan') $data['status'] = 'pending';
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
        $scope = $this->scope($request);
        $this->type($type);
        $this->writable();
        abort_if($scope->supervisor && $type === 'keterangan-lanjutan', 405);
        $row = $this->scoped($scope, $type)->findOrFail($id);
        abort_if(!in_array(strtolower((string) ($row->status ?? 'pending')), ['', 'pending'], true), 409);
        $row->delete();
        return response()->json(['message' => 'Rekap dihapus.']);
    }

    public function submit(Request $request, string $type, int $id)
    {
        $scope = $this->scope($request);
        $this->type($type);
        $this->writable();
        abort_if($type === 'keterangan-lanjutan', 405);
        DB::transaction(function () use ($scope, $type, $id) {
            $row = $this->scoped($scope, $type)->lockForUpdate()->findOrFail($id);
            abort_if(!in_array(strtolower((string) $row->status), ['', 'pending'], true), 409,
                'Rekap ini sudah diajukan.');
            $row->update(['status' => 'Di Ajukan']);
            $this->notifySubmission($scope, $type, $row->newCollection([$row]));
        });
        return response()->json(['message' => 'Rekap berhasil diajukan.']);
    }

    public function submitAll(Request $request, string $type)
    {
        $scope = $this->scope($request);
        $this->type($type);
        abort_if($type === 'keterangan-lanjutan', 405);
        $this->writable();
        $input = $request->validate([
            'month' => 'required|date_format:Y-m',
            'snapshot' => 'required|string|size:64',
        ]);
        $count = DB::transaction(function () use ($scope, $type, $input) {
            $rows = $this->drafts($scope, $type, $input['month'])->lockForUpdate()->get();
            $this->writable();
            abort_if($input['month'] !== now()->format('Y-m') || $rows->isEmpty() || $this->snapshot($rows) !== $input['snapshot'], 409,
                'Daftar draf berubah. Periksa kembali sebelum mengajukan.');
            // Match the web bulk operation, including PersonOut's status-only update.
            $rows->first()->newQuery()->whereIn('id', $rows->modelKeys())->update(['status' => 'Di Ajukan']);
            foreach ($rows as $row) {
                $row->status = 'Di Ajukan';
            }
            $this->notifySubmission($scope, $type, $rows);
            return $rows->count();
        });
        return response()->json(['submitted' => $count, 'message' => 'Rekap berhasil diajukan.']);
    }

    private function notifySubmission(MobileRecapScope $scope, string $type, Collection $rows): void
    {
        // Web SPV-W submissions have no CO-CS or CO-SCR approver target.
        if ($scope->supervisor) return;
        $source = $scope->user->jabatan->code_jabatan;
        $approval = app(ApprovalNotificationService::class);
        if (in_array($type, ['lembur', 'personil-keluar'], true)) {
            $approvers = $approval->approversFor($source);
            foreach ($rows as $row) {
                Notification::send($approvers, $type === 'lembur'
                    ? new OvertimeSubmitted($row) : new PersonOutSubmitted($row));
            }
        } else {
            $row = $rows->first();
            $notification = match ($type) {
                'personil-masuk' => new PersonInSubmitted($row, (int) $scope->user->kerjasama_id),
                'potongan' => new CuttingSubmitted($row->fresh('user')),
                'lepas-training' => new FinishedTrainingSubmitted($row->fresh('user')),
            };
            $approval->sendToApprovers(
                $source, (int) $scope->user->kerjasama_id,
                match ($type) {
                    'personil-masuk' => 'person_in', 'potongan' => 'cutting',
                    'lepas-training' => 'finished_training',
                },
                $notification,
            );
        }
    }
}
