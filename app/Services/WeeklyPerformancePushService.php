<?php

namespace App\Services;

use App\Models\MobilePushToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class WeeklyPerformancePushService
{
    public function __construct(
        private readonly CheckPointCalendarService $calendar,
        private readonly CheckPointReportWindow $window,
        private readonly DiscussionPushService $push,
    ) {}

    /** Send one reminder per recipient and day; no queue or background job. */
    public function send(Carbon $at): int
    {
        if (! $at->isFriday() && ! $at->isSaturday()) return 0;

        $weekStart = $this->window->weekStart($at);
        $friday = $weekStart->copy()->addDays(4);
        $dates = collect(range(0, 4))->map(fn (int $offset) => $weekStart->copy()->addDays($offset));
        $sent = 0;

        $userIds = MobilePushToken::query()->distinct()->pluck('user_id');
        User::query()->whereKey($userIds)->where('kerjasama_id', 1)
            ->whereNotIn('name', User::PLACEHOLDER_ACCOUNT_NAMES)
            ->orderBy('id')->chunkById(100, function ($users) use ($at, $weekStart, $friday, $dates, &$sent): void {
                foreach ($users as $user) {
                    $days = $this->calendar->forMonth($user->id, $weekStart, $friday)
                        ->keyBy(fn (array $day) => $day['date']->toDateString());
                    $missing = $dates->filter(fn (Carbon $date) =>
                        ($days->get($date->toDateString())['total'] ?? 0) === 0);
                    if ($missing->isEmpty()) continue;

                    $key = 'performance-reminder:'.$at->toDateString().':'.$user->id;
                    if (! Cache::add($key, true, $at->copy()->addDays(8))) continue;

                    $labels = $missing->map(fn (Carbon $date) =>
                        \App\Models\CheckPointReportSetting::DAY_NAMES[$date->dayOfWeekIso].' '.$date->format('d/m'))
                        ->implode(', ');
                    $title = $at->isFriday() ? 'Bukti kinerja belum lengkap' : 'Tenggat bukti kinerja hari ini';
                    $body = $at->isFriday()
                        ? 'Belum diisi: '.$labels.'. Lengkapi sebelum batas pelaporan.'
                        : 'Belum diisi: '.$labels.'. Hari ini batas akhir pelaporan pekan ini.';
                    $this->push->sendMessage([$user], $title, $body, [
                        'type' => 'performance_reminder',
                        'week_start' => $weekStart->toDateString(),
                        'missing_dates' => $missing->map->toDateString()->implode(','),
                    ]);
                    $sent++;
                }
            });

        return $sent;
    }
}
