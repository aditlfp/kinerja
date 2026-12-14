<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_rejected_notice_opens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('check_point_item_id')->constrained('check_point_items')->cascadeOnDelete();
            $table->string('revision', 64);
            $table->timestamp('opened_at');
            $table->timestamps();
            $table->unique(['user_id', 'check_point_item_id'], 'mobile_rejected_notice_owner_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_rejected_notice_opens');
    }
};
