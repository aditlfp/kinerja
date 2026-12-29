<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('check_point_items', function (Blueprint $table) {
            $table->time('execution_time')->nullable();
            $table->string('execution_place', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('check_point_items', fn (Blueprint $table) => $table->dropColumn(['execution_time', 'execution_place']));
    }
};
