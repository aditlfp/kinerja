<?php

namespace App\Services;

use App\Http\Middleware\EmployeeMenu;
use App\Models\Kerjasama;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class MarketingAccess
{
    public const DIRECTORY = [8, 11, 16, 17, 18, 21, 23, 30, 35, 36, 37];
    public const EXCLUDED_SLIPS = [289, 387];

    public static function allows(User $user): bool
    {
        return EmployeeMenu::eligible($user)
            && ((int) $user->jabatan_id === 4 || (int) $user->divisi?->jabatan_id === 4);
    }

    public static function placements(User $user, string $menu): Builder
    {
        abort_unless(self::allows($user), 403);
        $query = Kerjasama::with('client:id,name')->whereHas('client');
        if ($menu === 'recap') {
            $own = $user->kerjasama?->client_id;
            abort_unless($own, 403);
            $query->where('client_id', '!=', $own);
        } elseif ($menu === 'slips') {
            $query->where('id', '!=', 1);
        }
        return $query;
    }

    public static function options(User $user, string $menu)
    {
        $rows = self::placements($user, $menu)->get(['id', 'client_id']);
        $names = $rows->countBy(fn ($row) => $row->client->name);
        return $rows->map(fn ($row) => [
            'id' => $row->id,
            'name' => $row->client->name.($names[$row->client->name] > 1 ? ' #'.$row->id : ''),
        ])->sortBy('name')->values();
    }
}
