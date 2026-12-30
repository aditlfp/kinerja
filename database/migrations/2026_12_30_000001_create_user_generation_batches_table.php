<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('user_generation_batches', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('created_by');
            $table->string('mitra')->nullable();
            $table->string('divisi')->nullable();
            $table->string('jabatan')->nullable();
            $table->json('accounts');
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('user_generation_batches');
    }
};
