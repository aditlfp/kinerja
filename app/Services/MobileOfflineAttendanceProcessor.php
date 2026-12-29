<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;

interface MobileOfflineAttendanceProcessor
{
    /**
     * Apply one offline attendance action or return a durable review outcome.
     *
     * @return array{status: 'accepted'|'needs_review'|'rejected', attendance_id?: int|null, message: string, review_reason?: string|null}
     */
    public function process(User $user, array $event, ?UploadedFile $photo, bool $adminApproved = false): array;
}
