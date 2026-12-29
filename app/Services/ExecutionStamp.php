<?php

namespace App\Services;

use App\Models\Lokasi;
use App\Models\User;

final class ExecutionStamp
{
    public static function capture(?User $user, $lat, $lng): array
    {
        $stamp = ['execution_time' => now('Asia/Jakarta')->format('H:i:s')];
        if (!is_numeric($lat) || !is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) {
            return $stamp;
        }

        $place = sprintf('%.6F, %.6F', $lat, $lng);
        $clientId = $user?->kerjasama?->client_id;
        if ($clientId) {
            foreach (Lokasi::where('client_id', $clientId)->get() as $site) {
                if (!is_numeric($site->latitude) || !is_numeric($site->longtitude) || !is_numeric($site->radius)) {
                    continue;
                }
                $a = sin(deg2rad($site->latitude - $lat) / 2) ** 2
                    + cos(deg2rad($lat)) * cos(deg2rad($site->latitude))
                    * sin(deg2rad($site->longtitude - $lng) / 2) ** 2;
                if (12742000 * asin(min(1, sqrt($a))) <= $site->radius) {
                    $place = $user->kerjasama->client?->name ?: $place;
                    break;
                }
            }
        }

        return $stamp + [
            'latitude' => $lat, 'longtitude' => $lng,
            'execution_place' => mb_substr($place, 0, 200),
        ];
    }
}
