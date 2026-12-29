<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_attendance_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            // Production users can be MyISAM; keep IDs for audit without foreign keys.
            $table->unsignedBigInteger('user_id');
            $table->uuid('client_event_id');
            $table->uuid('local_session_id');
            $table->string('event_type', 24);
            $table->char('payload_hash', 64);
            $table->json('payload');
            $table->string('status', 24)->default('needs_review');
            $table->unsignedBigInteger('attendance_id')->nullable();
            $table->json('response_json')->nullable();
            $table->text('review_reason')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();

            $table->unique(['user_id', 'client_event_id'], 'mobile_attendance_event_user_uuid_unique');
            $table->index(['status', 'received_at'], 'mobile_attendance_event_review_index');
            $table->index(['user_id', 'local_session_id'], 'mobile_attendance_event_session_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_attendance_events');
    }
};
