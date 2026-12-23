<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class SpvwTeam
{
    public static function positions(int $supervisorPosition): array
    {
        return match ($supervisorPosition) {
            35 => [8, 11, 16, 17, 18],
            20 => [9, 10, 34, 36],
            default => [],
        };
    }

    public static function members(User $supervisor, bool $local = false): Builder
    {
        $positions = self::positions((int) $supervisor->jabatan_id);
        $team = User::where('role_id', 1)
            ->whereIn('jabatan_id', $positions)
            ->whereHas('divisi', fn (Builder $division) => $division->whereIn('jabatan_id', $positions));

        if (!$supervisor->kerjasama_id) {
            return $team->whereRaw('1 = 0');
        }

        if ($local || blank($supervisor->kerjasama?->client?->kabupaten)) {
            return $team->where('kerjasama_id', $supervisor->kerjasama_id);
        }

        $clients = SpvwRecapAccess::clients($supervisor)->reorder()->select('clients.id');
        return $team->whereHas('kerjasama', fn (Builder $q) => $q->whereIn('client_id', $clients));
    }
}
