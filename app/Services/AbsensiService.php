<?php

namespace App\Services;

use App\Models\Absensi;
use Illuminate\Support\Facades\DB;

class AbsensiService
{
    public function create(array $data): Absensi
    {
        $effectiveCreatedAt = $data['created_at'] ?? null;
        unset($data['created_at']);

        return DB::transaction(function () use ($data, $effectiveCreatedAt): Absensi {
            $attendance = new Absensi($data);
            if ($effectiveCreatedAt !== null) {
                $attendance->created_at = $effectiveCreatedAt;
            }
            $attendance->save();
            return $attendance;
        });
    }
}
