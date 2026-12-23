<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checklists', function (Blueprint $table) {
            $table->unsignedBigInteger('kerjasama_id')->nullable();
            $table->unsignedBigInteger('supervisor_position_id')->nullable();
            $table->index(['kerjasama_id', 'supervisor_position_id', 'created_at'], 'checklists_team_date');
        });
    }

    public function down(): void
    {
        Schema::table('checklists', function (Blueprint $table) {
            $table->dropIndex('checklists_team_date');
            $table->dropColumn(['kerjasama_id', 'supervisor_position_id']);
        });
    }
};
