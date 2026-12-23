<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class SpvwRecapAccess
{
    public static function targets(int $position): array
    {
        $ids = SpvwTeam::positions($position);
        if ($position > 0) $ids[] = $position;
        return $ids;
    }

    public static function visiblePositions(int $authJabatan): array
    {
        return match ($authJabatan) {
            4, 5, 35 => [8, 11, 17, 18, 35],
            14, 20 => [9, 10, 12, 20, 22, 30],
            default => [],
        };
    }

    public static function clients(User $user): Builder
    {
        $authClientKabupaten = $user->kerjasama?->client?->kabupaten;
        $allowedKabupaten = self::nearbyKabupatenTerms($authClientKabupaten);
        $ownClientId = (int) ($user->kerjasama?->client_id ?? 0);

        return Client::query()
            ->select(['id', 'name'])
            ->when($allowedKabupaten, fn($query) => $query->where(function ($q) use ($allowedKabupaten) {
                foreach ($allowedKabupaten as $kabupaten) {
                    $q->orWhere('kabupaten', 'like', "%{$kabupaten}%");
                }
            }))
            ->when(in_array((int) ($user->jabatan_id ?? 0), [35, 20], true), function ($query) use ($ownClientId, $user) {
                $allowedJabatanIds = SpvwTeam::positions((int) $user->jabatan_id);

                $query->where(function ($visibility) use ($allowedJabatanIds, $ownClientId) {
                    $visibility->whereHas('kerjasama', function ($kerjasamaQuery) use ($allowedJabatanIds) {
                        $kerjasamaQuery->whereIn('id', User::query()
                            ->select('kerjasama_id')
                            ->whereIn('jabatan_id', $allowedJabatanIds)
                            ->whereNotNull('kerjasama_id'));
                    });

                    // A supervisor must always be able to pick the mitra they
                    // are assigned to, even when none of its staff holds a
                    // jabatan they may review yet.
                    if ($ownClientId > 0) {
                        $visibility->orWhere('id', $ownClientId);
                    }
                });
            })
            ->orderBy('name');
    }

    private static function nearbyKabupatenTerms(?string $kabupaten): array
    {
        $kabupaten = strtolower((string) $kabupaten);

        foreach (config('client_area', []) as $terms) {
            foreach ($terms as $term) {
                if (str_contains($kabupaten, $term)) {
                    return $terms;
                }
            }
        }

        return $kabupaten ? [$kabupaten] : [];
    }
}
