<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certifi_log', function (Blueprint $table): void {
            $table->unsignedBigInteger('invoice_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('certifi_log', function (Blueprint $table): void {
            $table->dropColumn('invoice_id');
        });
    }
};
