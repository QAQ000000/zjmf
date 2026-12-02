<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paid_upstream_renewals', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_item_id')->primary();
            $table->unsignedBigInteger('host_id');
            $table->string('binding', 512)->default('');
            $table->string('cycle', 32)->default('');
            $table->unsignedBigInteger('cycle_seconds')->default(0);
            $table->unsignedBigInteger('remote_due_before')->default(0);
            $table->unsignedBigInteger('remote_due_expected')->default(0);
            $table->unsignedBigInteger('remote_due_observed')->default(0);
            $table->unsignedBigInteger('supplier_invoice_id')->default(0);
            $table->string('state', 24)->default('pending');
            $table->string('cost', 32)->default('');
            $table->unsignedInteger('updated_at')->default(0);
            $table->index(['host_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paid_upstream_renewals');
    }
};
