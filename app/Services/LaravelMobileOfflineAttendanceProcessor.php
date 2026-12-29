<?php

namespace App\Services;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Mobile\AttendanceController;
use App\Models\Absensi;
use App\Models\MobileAttendanceEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LaravelMobileOfflineAttendanceProcessor implements MobileOfflineAttendanceProcessor
{
    public function __construct(
        private readonly AttendanceController $attendance,
        private readonly AbsensiService $absensiService,
        private readonly DashboardController $dashboard,
    ) {}

    public function process(User $user, array $event, ?UploadedFile $photo, bool $adminApproved = false): array
    {
        if (($event['time_confidence'] ?? null) !== 'anchored' && !$adminApproved) {
            return $this->needsReview('Waktu kejadian tidak dapat dipastikan setelah perangkat dimulai ulang.');
        }

        $timestamp = $adminApproved
            ? ($event['occurred_at'] ?? $event['device_time_candidate'] ?? null)
            : ($event['occurred_at'] ?? null);
        if (!$timestamp) return $this->needsReview('Waktu kejadian belum tersedia.');

        try {
            $occurredAt = Carbon::parse($timestamp)->setTimezone(config('app.timezone'));
            if (!$adminApproved) {
                $receivedAt = now();
                if ($occurredAt->greaterThan($receivedAt->copy()->addMinutes(5))) {
                    return $this->needsReview('Waktu kejadian berada di masa depan.');
                }
                if ($occurredAt->lessThan($receivedAt->copy()->subDays(3))) {
                    return $this->needsReview('Event dikirim lebih dari tiga hari setelah waktu kejadian.');
                }
            }

            $fields = $event;
            unset($fields['_photo_sha256'], $fields['private_photo_path'], $fields['photo_field']);
            $fields['lat_user'] = $event['latitude'] ?? null;
            $fields['long_user'] = $event['longitude'] ?? null;
            $request = $this->makeRequest($user, $fields, $photo, $event['type'] === 'prayer' ? 'camera_photo' : 'image');

            if ($event['type'] === 'check_in') {
                $response = $this->attendance->checkIn($request, $this->absensiService, $occurredAt, $adminApproved);
                $body = $response->getData(true);
                return [
                    'status' => 'accepted',
                    'attendance_id' => $body['attendance_id'] ?? null,
                    'message' => $body['message'] ?? 'Absen masuk berhasil disimpan.',
                ];
            }

            $checkIn = MobileAttendanceEvent::query()
                ->where('user_id', $user->id)
                ->where('local_session_id', $event['local_session_id'])
                ->where('event_type', 'check_in')
                ->latest('id')
                ->first();
            if ($checkIn && $checkIn->status !== 'accepted') {
                return $this->needsReview('Absen masuk untuk sesi ini belum disetujui.');
            }
            $attendanceId = $checkIn ? $checkIn->attendance_id : ($event['attendance_id'] ?? null);
            if (!$attendanceId) {
                return $this->needsReview('Absen masuk untuk sesi ini belum disetujui.');
            }
            if (!$checkIn && !Absensi::query()->whereKey($attendanceId)->where('user_id', $user->id)->exists()) {
                return $this->needsReview('Sesi absensi tidak cocok dengan akun karyawan.');
            }

            if ($event['type'] === 'check_out') {
                $response = $this->attendance->checkOut($request, (int) $attendanceId, $occurredAt, $adminApproved);
            } elseif ($event['type'] === 'prayer') {
                $response = $this->attendance->pray($request, (int) $attendanceId, $this->dashboard, $occurredAt, $adminApproved);
            } else {
                return $this->needsReview('Jenis event absensi tidak dikenal.');
            }

            return [
                'status' => 'accepted',
                'attendance_id' => (int) $attendanceId,
                'message' => $response->getData(true)['message'] ?? 'Event absensi berhasil disimpan.',
            ];
        } catch (ModelNotFoundException $exception) {
            return $this->needsReview('Data shift atau sesi absensi tidak tersedia pada waktu kejadian.');
        } catch (ValidationException $exception) {
            return $this->needsReview(collect($exception->errors())->flatten()->implode(' '));
        } catch (HttpResponseException $exception) {
            $status = $exception->getResponse()->getStatusCode();
            if (in_array($status, [409, 422], true)) return $this->needsReview($exception->getResponse()->getContent());
            throw $exception;
        } catch (HttpExceptionInterface $exception) {
            if (in_array($exception->getStatusCode(), [409, 422], true)) {
                return $this->needsReview($exception->getMessage());
            }
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw $exception;
        }
    }

    private function makeRequest(User $user, array $fields, ?UploadedFile $photo, string $photoField): Request
    {
        $files = $photo ? [$photoField => $photo] : [];
        $request = Request::create('/api/mobile/v1/attendance/offline-events', 'POST', $fields, [], $files);
        $request->setUserResolver(static fn () => $user);
        return $request;
    }

    private function needsReview(string $reason): array
    {
        return [
            'status' => 'needs_review',
            'attendance_id' => null,
            'message' => 'Event absensi menunggu pemeriksaan admin.',
            'review_reason' => $reason,
        ];
    }
}
