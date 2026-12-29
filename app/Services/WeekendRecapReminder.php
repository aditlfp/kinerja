<?php

namespace App\Services;

use App\Models\RekapDueDateSetting;
use App\Models\User;

final class WeekendRecapReminder
{
    public static function forUser(User $user): ?array
    {
        $now = now('Asia/Jakarta');
        if (!$now->isWeekend() || !DashboardMenus::isRecapLead($user)) {
            return null;
        }

        $setting = RekapDueDateSetting::latest()->first();
        if ($setting?->isLockedAt($now)) {
            return null;
        }

        return [
            'account' => (string) $user->id,
            'date' => $now->toDateString(),
            'period' => $now->locale('id')->translatedFormat('F Y'),
            'deadline' => $setting?->deadlineFor($now)->locale('id')->translatedFormat('d F Y, H:i'),
            'title' => 'Lengkapi rekap minggu ini',
            'message' => 'Catat lembur, perubahan personel, cutting, atau lepas training minggu ini jika ada.',
        ];
    }
}
