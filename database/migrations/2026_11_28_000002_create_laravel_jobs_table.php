<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('laravel_jobs')) {
            Schema::create('laravel_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue');
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }
        if (!Schema::hasIndex('laravel_jobs', ['queue'])) {
            Schema::table('laravel_jobs', static fn (Blueprint $table) => $table->index('queue'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laravel_jobs');
    }
};
