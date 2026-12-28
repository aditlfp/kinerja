<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobileAttendanceEvent extends Model
{
    protected $fillable = [
        'user_id',
        'client_event_id',
        'local_session_id',
        'event_type',
        'payload_hash',
        'payload',
        'status',
        'attendance_id',
        'response_json',
        'review_reason',
        'reviewed_by',
        'reviewed_at',
        'received_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'response_json' => 'array',
        'reviewed_at' => 'immutable_datetime',
        'received_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
