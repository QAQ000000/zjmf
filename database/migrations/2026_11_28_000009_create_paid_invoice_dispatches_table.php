<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paid_invoice_dispatches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedInteger('paid_time');
            $table->boolean('email');
            $table->boolean('is_admin');
            $table->text('domain');
            $table->text('root_url');
            $table->string('status', 16)->default('pending');
            $table->string('dispatch_token', 32)->default('');
            $table->unsignedInteger('next_dispatch_at')->default(0);
            $table->unique(['invoice_id', 'paid_time'], 'paid_invoice_dispatch_payment_unique');
            $table->index(['status', 'next_dispatch_at'], 'paid_invoice_dispatch_recovery_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paid_invoice_dispatches');
    }
};
