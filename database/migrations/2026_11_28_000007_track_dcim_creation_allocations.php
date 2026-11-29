<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dcim_creation_allocations')) {
            Schema::create('dcim_creation_allocations', function (Blueprint $table): void {
                $table->unsignedBigInteger('host_id')->primary();
                $table->unsignedBigInteger('server_id');
                $table->unsignedBigInteger('remote_id')->default(0);
                $table->string('source_status', 16);
                $table->text('binding');
                $table->unsignedInteger('created_at');
            });
        }
        if (!Schema::hasIndex('dcim_creation_allocations', 'dcim_creation_endpoint')) {
            Schema::table('dcim_creation_allocations', static fn (Blueprint $table) => $table->index(['server_id', 'remote_id'], 'dcim_creation_endpoint'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dcim_creation_allocations');
    }
};
