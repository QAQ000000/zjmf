<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paid_invoice_dispatches', function (Blueprint $table) {
            $table->string('operation', 20)->default('');
        });
        Schema::create('paid_invoice_effects', function (Blueprint $table) {
            $table->unsignedBigInteger('dispatch_id');
            $table->unsignedBigInteger('item_id')->default(0);
            $table->string('action', 64);
            $table->string('status', 16)->default('pending');
            $table->string('last_error', 255)->default('');
            $table->unsignedInteger('updated_at')->default(0);
            $table->primary(['dispatch_id', 'item_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paid_invoice_effects');
        Schema::table('paid_invoice_dispatches', function (Blueprint $table) {
            $table->dropColumn('operation');
        });
    }
};
