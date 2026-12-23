<?php

namespace App\Http\Controllers\Mobile;

use App\Models\CheckPointReportSetting;
use App\Models\User;
use App\Models\SlipGaji;
use App\Services\AttendanceWindows;
use App\Services\CheckPointCalendarService;
use App\Services\CheckPointReportWindow;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReminderController
{
    public function __construct(
        private readonly CheckPointCalendarService $calendar,
        private readonly CheckPointReportWindow $window,
    ) {}

    // Android owns delivery. This endpoint never sends a push.
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $now = now('Asia/Jakarta');
        $expiry = min($now->copy()->addDays(30), $user->currentAccessToken()->expires_at ?? $now->copy()->addDays(30));
        $events = $this->weekly($user, $now, $expiry);
        $entry = $user->absensi()->with('shift')->whereNull('absensi_type_pulang')
            ->where('created_at', '>=', now()->subHours(16))->latest('id')->first();
        $retry = false;
        if ($entry) {
            $entry->setRelation('user', $user);
            $end = min($expiry, $entry->created_at->copy()->addHours(16));
            $checkout = AttendanceWindows::checkout($entry, $user);
            if ($checkout && $checkout[0]->lt($end) && $checkout[1]->gt($now)) {
                $events[] = $this->event(100, 'attendance_checkout', $checkout[0], min($end, $checkout[1]),
                    'Waktunya absen pulang', 'Ketuk Absen pulang di dashboard saat selesai bekerja.');
            }
            if (is_numeric($entry->msk_lat) && is_numeric($entry->msk_long)) {
                for ($day = $now->copy(); $day->lte($end); $day->addDay()->startOfDay()) {
                    try {
                        $windows = AttendanceWindows::prayers($entry->msk_lat, $entry->msk_long, $day);
                    } catch (\Throwable $error) {
                        report($error);
                        $retry = true;
                        continue;
                    }
                    $id = 100;
                    foreach ($windows as $name => [$from, $until]) {
                        ++$id;
                        if ($entry->status_sholat->$name || $from->gte($end) || $until->lte($now)) continue;
                        $until = min($end->copy()->setTimezone($from->timezone), $until);
                        $events[] = $this->event($id, 'attendance_prayer', $from, $until,
                            "Waktunya absen sholat {$name}", 'Catat sholat sebelum '.$until->format('H:i').' waktu setempat.')
                            + ['prayer' => $name];
                    }
                }
            }
        }
        return response()->json([
            'payslip' => SlipGaji::recentPeriod($user, $now),
            'user' => $user->id, 'shift' => $entry?->id, 'events' => $events,
            'retry_prayers' => $retry, 'expires' => $expiry->getTimestampMs(),
        ])->header('Cache-Control', 'no-store');
    }

    public function weekly(User $user, Carbon $now, Carbon $expiry): array
    {
        if ((int) $user->kerjasama_id !== 1 || in_array($user->name, User::PLACEHOLDER_ACCOUNT_NAMES, true)) return [];
        $start = $this->window->weekStart($now);
        $days = $this->calendar->forMonth($user->id, $start, $expiry)->where('total', 0)->pluck('date');
        $events = [];
        for (; $start->lt($expiry); $start->addWeek()) {
            $friday = $start->copy()->addDays(4)->setTime(8, 0);
            $missing = $days->filter(fn (Carbon $day) => $day->betweenIncluded($start, $friday));
            if ($missing->isEmpty()) continue;
            $labels = $missing->map(fn (Carbon $day) =>
                CheckPointReportSetting::DAY_NAMES[$day->dayOfWeekIso].' '.$day->format('d/m'))->implode(', ');
            foreach ([$friday, $friday->copy()->addDay()] as $at) {
                // Keep today's alarm while Android may still be batching its delivery.
                if ($at->copy()->endOfDay()->lte($now) || $at->gte($expiry)) continue;
                $events[] = $this->event((int) $at->format('Ymd'), 'performance_reminder', $at,
                    min($expiry, $at->copy()->endOfDay()),
                    $at->isFriday() ? 'Bukti kinerja belum lengkap' : 'Tenggat bukti kinerja hari ini',
                    'Belum diisi: '.$labels.($at->isFriday() ? '.' : '. Hari ini batas akhir pelaporan.'))
                    + ['missing_dates' => $missing->map->toDateString()->implode(',')];
            }
        }
        return $events;
    }

    private function event(int $id, string $type, Carbon $from, Carbon $end, string $title, string $body): array
    {
        return compact('id', 'type', 'title', 'body') + [
            'at' => $from->getTimestampMs(), 'until' => $end->getTimestampMs(),
        ];
    }
}
