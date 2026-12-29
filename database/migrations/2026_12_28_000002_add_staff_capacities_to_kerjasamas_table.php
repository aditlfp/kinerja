<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kerjasamas', function (Blueprint $table): void {
            $table->unsignedInteger('cleaning_service_capacity')->nullable();
            $table->unsignedInteger('security_capacity')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kerjasamas', function (Blueprint $table): void {
            $table->dropColumn(['cleaning_service_capacity', 'security_capacity']);
        });
    }
};
