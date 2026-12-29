<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AttendanceWindows
{
    public static function checkout(Absensi $entry, User $user): ?array
    {
        if (!$entry->shift) return null;
        $start = $entry->created_at->copy();
        $expiry = $start->copy()->addHours(16);
        if ((int) $user->devisi_id === 12) {
            return [$start->addMinutes(390), $expiry];
        }
        $end = $start->copy()->setTimeFromTimeString($entry->shift->jam_end);
        if (($entry->shift->is_overnight || $end->hour <= 4) && $end->lt($start)) $end->addDay();
        return [$end->copy()->subMinutes(90), min($expiry, $end->addHours(6))];
    }

    public static function canCheckout(Absensi $entry, User $user, ?Carbon $at = null): bool
    {
        $window = self::checkout($entry, $user);
        return $window && ($at ?? now())->betweenIncluded(...$window);
    }

    public static function prayers(float $lat, float $lng, Carbon $at): array
    {
        $date = $at->format('d-m-Y');
        $key = 'prayer-timings:'.$date.':'.hash('sha256', round($lat, 3).','.round($lng, 3));
        $data = Cache::remember($key, 86400, function () use ($lat, $lng, $date) {
            $data = Http::withHeaders(['Accept-Encoding' => ''])->connectTimeout(2)->timeout(5)
                ->get("https://api.aladhan.com/v1/timings/{$date}", [
                    'latitude' => $lat, 'longitude' => $lng, 'method' => '3',
                    'shafaq' => 'general', 'tune' => '5,3,5,7,9,-1,0,8,-6',
                    'school' => '0', 'midnightMode' => '0', 'timezonestring' => '',
                    'latitudeAdjustmentMethod' => '1', 'calendarMethod' => 'UAQ', 'iso8601' => 'false',
                ])->throw()->json('data');
            if (!isset($data['meta']['timezone'], $data['timings']['Fajr'], $data['timings']['Dhuhr'],
                $data['timings']['Asr'], $data['timings']['Maghrib'], $data['timings']['Isha'])) {
                throw new \RuntimeException('Jadwal sholat tidak tersedia.');
            }
            return $data;
        });
        $local = $at->copy()->setTimezone($data['meta']['timezone']);
        $windows = [];
        foreach (['Subuh' => ['Fajr', 90], 'Zuhur' => ['Dhuhr', 90], 'Ashar' => ['Asr', 90],
            'Maghrib' => ['Maghrib', 45], 'Isya' => ['Isha', 120]] as $name => [$key, $minutes]) {
            $time = $local->copy()->setTimeFromTimeString($data['timings'][$key]);
            $windows[$name] = [$time->copy()->subMinutes(10), $time->addMinutes($minutes)];
        }
        return $windows;
    }
}
