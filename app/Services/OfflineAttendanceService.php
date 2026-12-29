<?php

namespace App\Services;

use App\Models\MobileAttendanceEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class OfflineAttendanceService
{
    public function __construct(private readonly MobileOfflineAttendanceProcessor $processor) {}

    public function submit(User $user, array $data, ?UploadedFile $photo = null): array
    {
        $photoHash = $photo ? hash_file('sha256', $photo->getRealPath()) : null;
        $payload = $data;
        if ($photoHash !== null) $payload['_photo_sha256'] = $photoHash;
        $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        try {
            return DB::transaction(function () use ($user, $data, $photo, $payload, $payloadHash): array {
                $event = MobileAttendanceEvent::query()
                    ->where('user_id', $user->id)
                    ->where('client_event_id', $data['client_event_id'])
                    ->lockForUpdate()
                    ->first();

                if ($event) {
                    if (!hash_equals($event->payload_hash, $payloadHash)) {
                        throw new HttpResponseException(response()->json([
                            'message' => 'ID event sudah digunakan dengan isi berbeda.',
                            'client_event_id' => $data['client_event_id'],
                        ], 409));
                    }
                    return $event->response_json ?? $this->response($event);
                }

                $event = MobileAttendanceEvent::create([
                    'user_id' => $user->id,
                    'client_event_id' => $data['client_event_id'],
                    'local_session_id' => $data['local_session_id'],
                    'event_type' => $data['type'],
                    'payload_hash' => $payloadHash,
                    'payload' => $payload,
                    'status' => 'processing',
                    'received_at' => now(),
                ]);

                $outcome = $this->processor->process($user, $data, $photo);
                if (!in_array($outcome['status'] ?? null, ['accepted', 'needs_review', 'rejected'], true)) {
                    throw new RuntimeException('Proses event absensi mengembalikan status tidak valid.');
                }

                if ($outcome['status'] === 'needs_review' && $photo !== null) {
                    $path = 'offline-attendance/'.$event->id.'-'.Str::uuid().'.'.$photo->extension();
                    $bytes = file_get_contents($photo->getRealPath());
                    if ($bytes === false || !Storage::disk('local')->put($path, $bytes)) {
                        throw new RuntimeException('Bukti foto event tidak dapat disimpan.');
                    }
                    $payload['private_photo_path'] = $path;
                    $payload['photo_field'] = $data['type'] === 'prayer' ? 'camera_photo' : 'image';
                    $event->payload = $payload;
                }

                $event->status = $outcome['status'];
                $event->attendance_id = isset($outcome['attendance_id']) ? (int) $outcome['attendance_id'] : null;
                $event->review_reason = $outcome['review_reason'] ?? null;
                $event->response_json = $this->response($event, $outcome);
                $event->save();
                return $event->response_json;
            });
        } catch (QueryException $exception) {
            $existing = MobileAttendanceEvent::query()
                ->where('user_id', $user->id)
                ->where('client_event_id', $data['client_event_id'])
                ->first();
            if (!$existing) throw $exception;
            if (!hash_equals($existing->payload_hash, $payloadHash)) {
                throw new HttpResponseException(response()->json([
                    'message' => 'ID event sudah digunakan dengan isi berbeda.',
                    'client_event_id' => $data['client_event_id'],
                ], 409));
            }
            return $existing->response_json ?? $this->response($existing);
        }
    }

    public function review(MobileAttendanceEvent $event, User $admin, bool $approve, ?string $reason = null): array
    {
        $privatePhotoPath = null;
        $result = DB::transaction(function () use ($event, $admin, $approve, $reason, &$privatePhotoPath): array {
            $locked = MobileAttendanceEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'needs_review') {
                return $locked->response_json ?? $this->response($locked);
            }

            $locked->reviewed_by = $admin->id;
            $locked->reviewed_at = now();
            $payload = $locked->payload ?? [];
            $privatePhotoPath = $payload['private_photo_path'] ?? null;
            if (!$approve) {
                unset($payload['private_photo_path'], $payload['photo_field']);
                $locked->payload = $payload;
                $locked->status = 'rejected';
                $locked->review_reason = $reason ?: $locked->review_reason ?: 'Ditolak admin.';
                $locked->response_json = $this->response($locked, [
                    'status' => 'rejected', 'attendance_id' => $locked->attendance_id,
                    'message' => 'Event absensi ditolak admin.', 'review_reason' => $locked->review_reason,
                ]);
                $locked->save();
                return $locked->response_json;
            }

            $employee = $locked->user;
            if ($employee === null) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Event tidak dapat disetujui karena akun karyawan sudah tidak aktif atau tidak tersedia.',
                ], 422));
            }

            $photo = null;
            if ($privatePhotoPath) {
                if (!str_starts_with($privatePhotoPath, 'offline-attendance/')
                    || !Storage::disk('local')->exists($privatePhotoPath)) {
                    throw new RuntimeException('Bukti foto event tidak ditemukan.');
                }
                $path = Storage::disk('local')->path($privatePhotoPath);
                $photo = new UploadedFile($path, basename($path), mime_content_type($path) ?: 'application/octet-stream', null, true);
            }

            $outcome = $this->processor->process($employee, $payload, $photo, true);
            if (($outcome['status'] ?? null) !== 'accepted') {
                throw new HttpResponseException(response()->json([
                    'message' => $outcome['review_reason'] ?? $outcome['message'] ?? 'Event belum dapat disetujui.',
                ], 422));
            }
            unset($payload['private_photo_path'], $payload['photo_field']);
            $locked->payload = $payload;
            $locked->status = 'accepted';
            $locked->attendance_id = $outcome['attendance_id'] ?? $locked->attendance_id;
            $locked->review_reason = null;
            $locked->response_json = $this->response($locked, $outcome);
            $locked->save();
            return $locked->response_json;
        });

        if ($privatePhotoPath) Storage::disk('local')->delete($privatePhotoPath);
        return $result;
    }

    private function response(MobileAttendanceEvent $event, ?array $outcome = null): array
    {
        return [
            'client_event_id' => $event->client_event_id,
            'status' => $outcome['status'] ?? $event->status,
            'attendance_id' => $outcome['attendance_id'] ?? $event->attendance_id,
            'received_at' => $event->received_at?->toIso8601String(),
            'message' => $outcome['message'] ?? $event->review_reason ?? 'Event absensi tersimpan.',
            'review_reason' => $outcome['review_reason'] ?? $event->review_reason,
        ];
    }
}
