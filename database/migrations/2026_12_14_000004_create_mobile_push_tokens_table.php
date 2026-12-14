<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_push_tokens', function (Blueprint $table): void {
            $table->id();
            // Production users is a legacy MyISAM table, so a foreign key is
            // unavailable. The indexed ID is still validated by auth routes.
            $table->unsignedBigInteger('user_id');
            $table->string('installation_id', 255)->unique();
            $table->string('platform', 16);
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_push_tokens');
    }
};
