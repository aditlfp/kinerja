<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('check_point_messages', function (Blueprint $table): void {
            $table->timestamp('management_read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('check_point_messages', function (Blueprint $table): void {
            $table->dropColumn('management_read_at');
        });
    }
};
