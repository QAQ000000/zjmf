<?php

namespace App\Services\Billing\Core;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class GatewayReceiptReviewSchema
{
    public static function ensure(): void
    {
        if (Schema::hasTable('gateway_receipt_reviews')) {
            return;
        }

        Schema::create('gateway_receipt_reviews', static function (Blueprint $table): void {
            $table->id();
            $table->char('transaction_key', 64)->unique();
            $table->text('trans_id');
            $table->unsignedBigInteger('invoice_id')->index();
            $table->unsignedBigInteger('original_invoice_id')->nullable()->index();
            $table->unsignedBigInteger('current_invoice_id')->nullable();
            $table->string('gateway', 80);
            $table->string('currency', 3);
            $table->decimal('amount', 10, 2);
            $table->unsignedInteger('pay_time');
            $table->unsignedInteger('create_time');
            $table->string('status', 16)->default('review')->index();
        });
    }

    public static function verify(): void
    {
        if (! Schema::hasColumns('gateway_receipt_reviews', [
            'id', 'transaction_key', 'trans_id', 'invoice_id', 'original_invoice_id', 'current_invoice_id',
            'gateway', 'currency', 'amount', 'pay_time', 'create_time', 'status',
        ]) || ! Schema::hasIndex('gateway_receipt_reviews', ['transaction_key'], 'unique')) {
            throw new RuntimeException('Gateway receipt review structure is incomplete.');
        }
    }
}
