<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AttendanceTrackingController extends Controller
{
    private function active(Absensi $attendance, User $user): void
    {
        abort_unless((int) $attendance->user_id === (int) $user->id
            && $attendance->absensi_type_pulang === null
            && $attendance->created_at?->gte(now()->subHours(16)), 404);
    }

    private function canView(User $viewer, Absensi $attendance): void
    {
        $code = $viewer->jabatan?->code_jabatan ?? $viewer->divisi?->jabatan?->code_jabatan;
        $allowed = (int) $viewer->role_id === 2
            || in_array($code, ['SPV', 'SPV-W', 'MCS'], true)
            || ($code === 'MITRA' && $viewer->kerjasama?->client_id !== null
                && (int) $viewer->kerjasama->client_id === (int) $attendance->kerjasama?->client_id);
        abort_unless($allowed, 403, 'Anda tidak berwenang melihat lokasi ini.');
    }

    public function upload(Request $request, Absensi $attendance)
    {
        $this->active($attendance, $request->user());
        $input = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy_m' => 'nullable|numeric|between:0,1000',
            'points' => 'sometimes|array|max:60',
            'points.*.latitude' => 'required|numeric|between:-90,90',
            'points.*.longitude' => 'required|numeric|between:-180,180',
            'points.*.accuracy_m' => 'nullable|numeric|between:0,1000',
            'points.*.sampled_at' => 'nullable|date',
        ]);
        $watching = Cache::has('attendance-watch:'.$attendance->id);
        $live = [
            'latitude' => round((float) $input['latitude'], 7),
            'longitude' => round((float) $input['longitude'], 7),
            'accuracy_m' => isset($input['accuracy_m']) ? round((float) $input['accuracy_m']) : null,
            'recorded_at' => now()->toIso8601String(),
        ];
        if ($watching) {
            Cache::put('attendance-live:'.$attendance->id, $live, now()->addSeconds(75));
        } else {
            Cache::forget('attendance-live:'.$attendance->id);
        }

        $points = $input['points'] ?? [[
            'latitude' => $input['latitude'],
            'longitude' => $input['longitude'],
            'accuracy_m' => $input['accuracy_m'] ?? null,
        ]];
        $accepted = DB::transaction(function () use ($attendance, $points) {
            $last = DB::table('attendance_location_points')
                ->where('attendance_id', $attendance->id)->orderByDesc('id')
                ->lockForUpdate()->first();
            $lastRecordedAt = $last
                ? \Carbon\Carbon::parse($last->recorded_at, config('app.timezone')) : null;
            $acceptedRows = [];
            foreach ($points as $point) {
                $latitude = round((float) $point['latitude'], 7);
                $longitude = round((float) $point['longitude'], 7);
                $recorded = isset($point['sampled_at'])
                    ? \Carbon\Carbon::parse($point['sampled_at'])->setTimezone(config('app.timezone')) : now();
                if ($recorded->gt(now()->addMinute())
                    || $recorded->lt($attendance->created_at->copy()->subMinutes(2))) {
                    continue;
                }
                $meters = $last ? $this->meters((float) $last->latitude,
                    (float) $last->longitude, $latitude, $longitude) : INF;
                $seconds = $lastRecordedAt ? $recorded->diffInSeconds($lastRecordedAt) : INF;
                if ($lastRecordedAt && $recorded->lt($lastRecordedAt)) continue;
                if ($last && $meters < 1 && $seconds < 600) continue;
                $acceptedRows[] = [
                    'attendance_id' => $attendance->id,
                    'user_id' => $attendance->user_id,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'accuracy_m' => isset($point['accuracy_m']) ? round((float) $point['accuracy_m']) : null,
                    'recorded_at' => $recorded,
                ];
                $last = (object) ['latitude' => $latitude,
                    'longitude' => $longitude, 'recorded_at' => $recorded];
                $lastRecordedAt = $recorded;
            }
            if ($acceptedRows) DB::table('attendance_location_points')->insert($acceptedRows);
            return count($acceptedRows);
        });
        return response()->json(['watching' => $watching, 'accepted' => $accepted]);
    }

    private function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function map(Request $request, Absensi $attendance)
    {
        $attendance->load(['user', 'kerjasama']);
        $this->canView($request->user(), $attendance);
        return view('attendance-tracking.map', compact('attendance'));
    }

    public function history(Request $request, Absensi $attendance)
    {
        $attendance->load('kerjasama');
        $this->canView($request->user(), $attendance);
        $input = $request->validate(['after_id' => 'nullable|integer|min:0']);
        $after = (int) ($input['after_id'] ?? 0);
        $points = DB::table('attendance_location_points')
            ->where('attendance_id', $attendance->id)->where('id', '>', $after)
            ->orderBy('id')->limit(1000)
            ->get(['id', 'latitude', 'longitude', 'accuracy_m', 'recorded_at']);
        return response()->json([
            'points' => $points,
            'next_cursor' => $points->count() === 1000 ? $points->last()->id : null,
        ]);
    }

    public function live(Request $request, Absensi $attendance)
    {
        $attendance->load('kerjasama');
        $this->canView($request->user(), $attendance);
        $input = $request->validate(['after_id' => 'nullable|integer|min:0']);
        $active = $attendance->absensi_type_pulang === null
            && $attendance->created_at?->gte(now()->subHours(16));
        if ($active) Cache::put('attendance-watch:'.$attendance->id, true, now()->addSeconds(20));
        $points = DB::table('attendance_location_points')
            ->where('attendance_id', $attendance->id)
            ->where('id', '>', (int) ($input['after_id'] ?? 0))
            ->orderBy('id')->limit(200)
            ->get(['id', 'latitude', 'longitude', 'accuracy_m', 'recorded_at']);
        return response()->json([
            'active' => $active,
            'point' => $active ? Cache::get('attendance-live:'.$attendance->id) : null,
            'points' => $points,
            'next_cursor' => $points->last()?->id,
        ]);
    }

}
