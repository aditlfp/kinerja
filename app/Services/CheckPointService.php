<?php

namespace App\Services;

use App\Models\CheckPoint;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckPointService
{
    public function __construct(
        private readonly CheckPointSyncService $syncService,
        private readonly CheckPointReportWindow $window,
    ) {}

    private function prepareOrder(WorkOrder $order, Request $request): void
    {
        $date = $order->tanggal?->toDateString();
        $dates = $request->input('tanggal');
        if (! $order->canComplete() || ! is_array($dates) || ! $dates || ! collect($dates)->every(fn ($value) => $value === $date)) {
            throw ValidationException::withMessages(['work_order_id' => 'Perintah sudah selesai atau tanggal tidak sesuai.']);
        }

        if (! $this->window->requiresOrderOnly($order)) {
            return;
        }

        // The browser uses a stable row index, which need not start at zero.
        $index = array_key_first($dates);
        if (count($dates) !== 1 || ! is_int($index) || $index < 0) {
            throw ValidationException::withMessages(['work_order_id' => 'Hanya satu perintah yang dapat diselesaikan.']);
        }
        $request->validate([
            'work_mode' => 'nullable|in:individual',
            'participant_ids' => 'prohibited',
            'pekerjaan_id' => "sometimes|array:$index",
            'pekerjaan_id.*' => 'nullable|in:manual',
            'input_manual' => "sometimes|array:$index",
            'deskripsi' => "sometimes|array:$index",
            'deskripsi.*' => 'nullable|string',
            'img' => "sometimes|array:$index",
            'img_token' => "sometimes|array:$index",
        ]);
        $request->merge([
            'pekerjaan_id' => [$index => 'manual'],
            'input_manual' => [$index => $order->deskripsi],
            'approve_status' => [$index => 'proccess'],
            'note' => [],
        ]);
    }

    public function store(array $data, Request $request): CheckPoint
    {
        $dates = collect((array) $request->input('tanggal', []))
            ->filter(fn ($date): bool => is_string($date) && $date !== '')
            ->unique()
            ->values();

        if ($dates->count() > 1) {
            throw ValidationException::withMessages([
                'tanggal' => 'Semua pekerjaan harus menggunakan tanggal yang sama.',
            ]);
        }

        return DB::transaction(function () use ($data, $request): CheckPoint {
            $order = null;
            if (isset($data['work_order_id'])) {
                $order = WorkOrder::where('user_id', $request->user()->id)
                    ->lockForUpdate()->findOrFail($data['work_order_id']);
                $this->prepareOrder($order, $request);
                $data['user_id'] = $request->user()->id;
                $data['divisi_id'] = $request->user()->devisi_id;
            }
            $checkpoint = null;
            if (! $order && $request->input('work_mode') === 'shared' && (int) $data['divisi_id'] === 3) {
                $checkpoint = CheckPoint::where('user_id', $data['user_id'])
                    ->whereDate('created_at', now()->toDateString())
                    ->whereHas('participants')
                    ->latest('id')
                    ->first();
            }
            $checkpoint ??= CheckPoint::create([
                'user_id' => $data['user_id'],
                'divisi_id' => $data['divisi_id'],
                'work_order_id' => $data['work_order_id'] ?? null,
                'type_check' => 'dikerjakan',
            ]);

            $this->syncService->syncFromRequest($checkpoint, $request);

            if ($request->input('work_mode') === 'shared' && (int) $data['divisi_id'] === 3) {
                $participants = collect($request->input('participant_ids', []))->push((int) $data['user_id'])->unique();
                $valid = \App\Models\User::query()
                    ->whereIn('id', $participants)
                    ->where(function ($query): void {
                        $query->where('kerjasama_id', 1)
                            ->orWhereHas('divisi', fn ($divisi) => $divisi->where('name', 'SPV-W'));
                    })
                    ->where('name', '!=', 'admin')
                    ->pluck('id');
                $checkpoint->participants()->sync($valid);
            }

            $order?->update(['has_complete' => true]);

            return $checkpoint;
        });
    }

    /**
     * @param  bool  $evaluationRowsOnly  Weekly window is closed: only rows with
     *                                    a Direksi evaluation note may change.
     */
    public function update(CheckPoint $checkpoint, Request $request, bool $evaluationRowsOnly = false): CheckPoint
    {
        return DB::transaction(function () use ($checkpoint, $request, $evaluationRowsOnly): CheckPoint {
            if ($evaluationRowsOnly) {
                $this->syncService->syncEvaluatedRows($checkpoint, $request);
            } else {
                $this->syncService->syncFromRequest($checkpoint, $request);
            }
            $checkpoint->type_check ??= 'dikerjakan';
            $checkpoint->save();
            return $checkpoint;
        });
    }
}
