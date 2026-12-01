<?php

namespace App\Services;

use App\Models\CheckPoint;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the monthly calendar shown on the checkpoint index (interactive) and
 * history (read-only) pages, plus the per-employee calendar Direksi uses.
 *
 * Every row is
 *
 *   ['date' => Carbon, 'hasData' => bool, 'recordId' => int|null,
 *    'accepted' => bool, 'rejected' => bool, 'hasNote' => bool, 'total' => int,
 *    'counts' => ['accept' => int, 'denied' => int, 'process' => int]]
 *
 * `hasNote` marks a day with a Direksi evaluation note, which stays editable
 * even when the weekly reporting window is closed.
 *
 * The per-day maps are cached per user; the cache key matches the
 * `Cache::forget('checkpoint-calendar:'.$id)` calls made after writes. Typed
 * (Direksi) calendars are queried fresh so their key never needs invalidating.
 */
class CheckPointCalendarService
{
    /** Cache lifetime for the per-user date maps. */
    private const CACHE_TTL_SECONDS = 30;

    /**
     * Build the calendar rows for a single month of one user.
     *
     * @param  string|null  $type  Optional `type_check` filter (Direksi); when
     *                             given the query skips the cache.
     * @return Collection<int, array{date: Carbon, hasData: bool, recordId: int|null, accepted: bool, rejected: bool, hasNote: bool, total: int, counts: array{accept: int, denied: int, process: int}}>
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

    /**
     * Drop the cached date maps for a user (call after create/update/delete).
     */
    public function forget(int $userId): void
    {
        Cache::forget($this->cacheKey($userId, now()->startOfMonth()));
    }

    /**
     * Per-user maps keyed by Y-m-d: which batch owns a day and the per-status
     * item counts for that day.
     *
     * @return array{records: Collection<string, int>, counts: Collection<string, array{accept: int, denied: int, process: int}>, notes: Collection<string, bool>}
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
     * @return array{records: Collection<string, int>, counts: Collection<string, array{accept: int, denied: int, process: int}>, notes: Collection<string, bool>}
     */
    private function queryDateMaps(int $userId, Carbon $start, Carbon $end, ?string $type): array
    {
        $records = collect();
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
            ->where(function ($query) use ($start, $end): void {
                $query->where(function ($emptyBatch) use ($start, $end): void {
                    $emptyBatch
                        ->whereBetween('created_at', [
                            $start->copy()->startOfDay(),
                            $end->copy()->endOfDay(),
                        ])
                        ->whereDoesntHave('items');
                })->orWhereHas('items', function ($items) use ($start, $end): void {
                    $items->whereBetween('tanggal', [
                        $start->toDateString(),
                        $end->toDateString(),
                    ]);
                });
            })
            ->when($type, fn ($query) => $query->where('type_check', $type))
            // Shared batch remains the primary detail target for participants;
            // personal work is stored separately and does not replace it.
            ->orderBy('id')
            ->get()
            ->each(function (CheckPoint $checkPoint) use ($records, $counts, $notes, $userId): void {
                if ($checkPoint->items->isEmpty()) {
                    $date = $checkPoint->created_at->toDateString();
                    if (! $records->has($date)) {
                        $records->put($date, $checkPoint->id);
                    }

                    return;
                }

                $byDate = $checkPoint->items->groupBy(
                    fn ($item) => Carbon::parse($item->tanggal ?? $checkPoint->created_at)->toDateString(),
                );

                foreach ($byDate as $date => $dayItems) {
                    if (! $records->has($date)) {
                        $records->put($date, $checkPoint->id);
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
            'counts' => $counts,
            'notes' => $notes,
            'workOrders' => $workOrders->map->id,
            'completedWorkOrders' => $completedWorkOrders,
        ];
    }

    private function cacheKey(int $userId): string
    {
        return 'checkpoint-calendar:' . $userId;
    }
}
