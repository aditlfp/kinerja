<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\WorkOrderNotification;
use Illuminate\Notifications\DatabaseNotification;

final class WorkOrderInbox
{
    public static function pending(User $user)
    {
        $ids = WorkOrder::where('user_id', $user->id)
            ->whereDoesntHave('checkPoints', fn ($q) => $q->where('type_check', 'dikerjakan')->has('items'))
            ->pluck('id')->map(fn ($id) => (string) $id);

        return $user->notifications()->where('type', WorkOrderNotification::class)
            ->whereIn('data->work_order_id', $ids);
    }

    public static function protected(User $user, DatabaseNotification $notice): bool
    {
        return isset($notice->data['work_order_id']) && self::pending($user)->whereKey($notice->id)->exists();
    }

    public static function readAll(User $user): int
    {
        $pending = self::pending($user)->pluck('id');
        $user->unreadNotifications()->whereNotIn('id', $pending)->update(['read_at' => now()]);
        return $pending->count();
    }

    public static function feed(User $user, int $limit)
    {
        $pending = self::pending($user)->get();
        foreach ($pending as $notice) {
            $notice->pending_evidence = true;
        }
        if (!$limit) return $pending;
        return $pending->concat($user->notifications()->limit($limit)->get())->unique('id')->values();
    }
}
