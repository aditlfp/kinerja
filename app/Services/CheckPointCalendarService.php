<?php

namespace App\Services;

use App\Models\CheckPoint;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds the monthly calendar shown on the checkpoint index (interactive) and
 * history (read-only) pages, plus the per-employee calendar Direksi uses.
 *
 * Every row is
 *
 *   ['date' => Carbon, 'hasData' => bool, 'recordId' => int|null,
 *    'isOwner' => bool, 'accepted' => bool, 'rejected' => bool, 'hasNote' => bool,
 *    'total' => int, 'counts' => ['accept' => int, 'denied' => int, 'process' => int]]
 *
 * `hasNote` marks a day with a Direksi evaluation note, which stays editable
 * even when the weekly reporting window is closed.
 *
 * Calendar maps are queried fresh because shared checkpoints can change the
 * result for every participant.
 */
class CheckPointCalendarService
{
    /** @return Collection<int, array{name: string, dates: Collection<int, Carbon>}> Keyed by user ID. */
    public function missingWeeklyEmployees(User $viewer, Carbon $now): Collection
    {
        if ((int) $viewer->kerjasama_id !== 1 || ! $now->isFriday()) {
            return collect();
        }

        $start = $now->copy()->startOfWeek(Carbon::MONDAY);
        $days = collect();
        for ($day = $start->copy(); $day->lte($now); $day->addDay()) {
            $days->put($day->toDateString(), $day->copy());
        }

        $weekly = fn ($relation) => $relation
            ->select(['check_points.id', 'check_points.user_id', 'check_points.created_at'])
            ->where(fn (Builder $query) => $this->inPeriod($query, $start, $now))
            ->with('items:id,check_point_id,tanggal');
        $titles = ['DIREKTUR', 'DIREKSI'];
        $excluded = [...User::PLACEHOLDER_ACCOUNT_NAMES, ...$titles];
        $management = fn (Builder $query) => $query->whereIn('code_jabatan', $titles)
            ->orWhereIn('name_jabatan', $titles);

        return User::query()
            ->where('kerjasama_id', $viewer->kerjasama_id)
            ->whereNotIn('name', $excluded)
            ->whereNotIn('nama_lengkap', $excluded)
            ->where(fn (Builder $query) => $query->whereNull('jabatan_id')->orWhere('jabatan_id', '!=', 24))
            ->whereDoesntHave('jabatan', $management)
            ->whereDoesntHave('divisi.jabatan', $management)
            ->with(['checkPoint' => $weekly, 'sharedCheckPoints' => $weekly])
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap'])
            ->keyBy('id')
            ->map(function (User $employee) use ($days): array {
                $filled = $employee->checkPoint->merge($employee->sharedCheckPoints)
                    ->flatMap(fn (CheckPoint $batch) => $batch->dates)
                    ->map->toDateString();

                return [
                    'name' => $employee->nama_lengkap,
                    'dates' => $days->except($filled->all())->values(),
                ];
            })
            ->filter(fn (array $employee) => $employee['dates']->isNotEmpty());
    }

    private function inPeriod(Builder $query, Carbon $start, Carbon $end): void
    {
        $query->where(function (Builder $batch) use ($start, $end): void {
            $batch->whereBetween('check_points.created_at', [
                $start->copy()->startOfDay(),
                $end->copy()->endOfDay(),
            ])->whereDoesntHave('items');
        })->orWhereHas('items', fn (Builder $items) => $items->whereBetween('tanggal', [
            $start->toDateString(),
            $end->toDateString(),
        ]));
    }

    /**
     * Build the calendar rows for a single month of one user.
     *
     * @param  string|null  $type  Optional `type_check` filter (Direksi).
     * @return Collection<int, array{date: Carbon, hasData: bool, recordId: int|null, isOwner: bool, accepted: bool, rejected: bool, hasNote: bool, total: int, counts: array{accept: int, denied: int, process: int}}>
     */
    public function forMonth(int $userId, Carbon $start, Carbon $end, ?string $type = null): Collection
    {
        $maps = $this->dateMaps($userId, $start, $end, $type);

        $calendar = collect();

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            $counts = $maps['counts']->get($key, ['accept' => 0, 'denied' => 0, 'process' => 0]);

            $calendar->push([
                'date' => $date->copy(),
                'hasData' => $maps['records']->has($key),
                'recordId' => $maps['records']->get($key),
                'isOwner' => $maps['owners']->get($key, false),
                'hasWorkOrder' => $maps['workOrders']->has($key),
                'workOrderId' => $maps['workOrders']->get($key),
                'workOrderComplete' => $maps['completedWorkOrders']->get($key, false),
                'accepted' => $counts['accept'] > 0,
                'rejected' => $counts['denied'] > 0,
                'hasNote' => $maps['notes']->has($key),
                'total' => array_sum($counts),
                'counts' => $counts,
            ]);
        }

        return $calendar;
    }

    /**
     * Count a set of checkpoint items by approval status.
     *
     * The stored "pending" value is the legacy misspelling `proccess`; anything
     * that is not accept/denied is treated as pending.
     *
     * @return array{accept: int, denied: int, process: int}
     */
    public static function statusCounts(Collection $items): array
    {
        $counts = ['accept' => 0, 'denied' => 0, 'process' => 0];

        foreach ($items as $item) {
            match ($item->approve_status) {
                'accept' => $counts['accept']++,
                'denied' => $counts['denied']++,
                default => $counts['process']++,
            };
        }

        return $counts;
    }

    /** Kept for callers that invalidate the calendar after writes. */
    public function forget(int $userId): void
    {
        // No cache to invalidate: shared checkpoints make it unsafe to cache per user.
    }

    /**
     * Per-user maps keyed by Y-m-d: which batch owns a day and the per-status
     * item counts for that day.
     *
     * @return array{records: Collection<string, int>, owners: Collection<string, bool>, counts: Collection<string, array{accept: int, denied: int, process: int}>, notes: Collection<string, bool>}
     */
    private function dateMaps(int $userId, Carbon $start, Carbon $end, ?string $type): array
    {
        if ($type !== null) {
            return $this->queryDateMaps($userId, $start, $end, $type);
        }

        // Shared checkpoints can be added by another user, so a per-user cache
        // can hide new participant records. Query the small calendar dataset fresh.
        return $this->queryDateMaps($userId, $start, $end, null);
    }

    /**
     * @return array{records: Collection<string, int>, owners: Collection<string, bool>, counts: Collection<string, array{accept: int, denied: int, process: int}>, notes: Collection<string, bool>}
     */
    private function queryDateMaps(int $userId, Carbon $start, Carbon $end, ?string $type): array
    {
        $records = collect();
        $owners = collect();
        $counts = collect();
        $notes = collect();
        $workOrders = WorkOrder::query()
            ->where('user_id', $userId)
            ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->orderBy('id')
            ->get(['id', 'tanggal', 'has_complete'])
            ->keyBy(fn (WorkOrder $order): string => $order->tanggal->toDateString());
        $completedWorkOrders = $workOrders->map(fn (WorkOrder $order): bool => (bool) $order->has_complete);

        // Select only the columns the calendar consumes; items are eager
        // loaded so this stays at two queries no matter how many batches exist.
        CheckPoint::query()
            ->with(['items' => function ($query) use ($start, $end): void {
                $query->select('id', 'check_point_id', 'tanggal', 'approve_status', 'note')
                    ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()]);
            }])
            ->where(function ($query) use ($userId): void {
                $query->where('user_id', $userId)
                    ->orWhereHas('participants', fn ($participants) => $participants->whereKey($userId));
            })
            ->where(fn (Builder $query) => $this->inPeriod($query, $start, $end))
            ->when($type, fn ($query) => $query->where('type_check', $type))
            // Shared batch remains the primary detail target for participants;
            // personal work is stored separately and does not replace it.
            ->orderBy('id')
            ->get()
            ->each(function (CheckPoint $checkPoint) use ($records, $owners, $counts, $notes, $userId): void {
                if ($checkPoint->items->isEmpty()) {
                    $date = $checkPoint->created_at->toDateString();
                    if (! $records->has($date)) {
                        $records->put($date, $checkPoint->id);
                        $owners->put($date, (int) $checkPoint->user_id === $userId);
                    }

                    return;
                }

                $byDate = $checkPoint->items->groupBy(
                    fn ($item) => Carbon::parse($item->tanggal ?? $checkPoint->created_at)->toDateString(),
                );

                foreach ($byDate as $date => $dayItems) {
                    if (! $records->has($date)) {
                        $records->put($date, $checkPoint->id);
                        $owners->put($date, (int) $checkPoint->user_id === $userId);
                    }

                    // A day can span batches, so merge counts instead of overwriting.
                    $dayCounts = self::statusCounts($dayItems);
                    $existing = $counts->get($date, ['accept' => 0, 'denied' => 0, 'process' => 0]);
                    $counts->put($date, [
                        'accept' => $existing['accept'] + $dayCounts['accept'],
                        'denied' => $existing['denied'] + $dayCounts['denied'],
                        'process' => $existing['process'] + $dayCounts['process'],
                    ]);

                    if ($dayItems->contains(fn ($item) => filled($item->note))) {
                        $notes->put($date, true);
                    }
                }
            });

        return [
            'records' => $records,
            'owners' => $owners,
            'counts' => $counts,
            'notes' => $notes,
            'workOrders' => $workOrders->map->id,
            'completedWorkOrders' => $completedWorkOrders,
        ];
    }
}
