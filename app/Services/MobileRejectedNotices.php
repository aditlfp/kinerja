<?php

namespace App\Services;

use App\Models\CheckPointItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MobileRejectedNotices
{
    public static function revision(CheckPointItem $item): string
    {
        return hash('sha256', $item->id.'|'.$item->updated_at?->toIso8601String().'|'.$item->note);
    }

    public function visible(Collection $rows, int $userId): Collection
    {
        if ($rows->isEmpty()) return collect();

        $opened = DB::table('mobile_rejected_notice_opens')
            ->where('user_id', $userId)
            ->whereIn('check_point_item_id', $rows->pluck('item_id'))
            ->get()
            ->keyBy('check_point_item_id');

        return $rows->map(function ($row) use ($opened) {
            $view = $opened->get($row->item_id);
            $expiresAt = $view && $view->revision === $row->revision
                ? Carbon::parse($view->opened_at)->addDay() : null;
            if ($expiresAt && $expiresAt->lte(now())) return null;

            return [
                'id' => $row->id,
                'item_id' => $row->item_id,
                'date' => $row->date,
                'reason' => $row->reason,
                'expires_at' => $expiresAt?->toIso8601String(),
            ];
        })->filter()->values();
    }

    public function open(User $user, int $itemId): Carbon
    {
        $item = CheckPointItem::query()
            ->whereKey($itemId)
            ->where('approve_status', 'denied')
            ->whereHas('checkPoint', fn ($query) => $query->where('user_id', $user->id))
            ->firstOrFail();

        $revision = self::revision($item);
        return DB::transaction(function () use ($user, $itemId, $revision) {
            $query = DB::table('mobile_rejected_notice_opens')
                ->where('user_id', $user->id)
                ->where('check_point_item_id', $itemId);
            $now = now();
            DB::table('mobile_rejected_notice_opens')->insertOrIgnore([
                'user_id' => $user->id,
                'check_point_item_id' => $itemId,
                'revision' => $revision,
                'opened_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $view = $query->lockForUpdate()->first();
            if ($view->revision !== $revision) {
                $query->update([
                    'revision' => $revision,
                    'opened_at' => $now,
                    'updated_at' => $now,
                ]);
                return $now->copy()->addDay();
            }
            return Carbon::parse($view->opened_at)->addDay();
        });
    }
}
