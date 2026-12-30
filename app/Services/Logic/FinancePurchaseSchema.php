<?php

namespace App\Services\Logic;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class FinancePurchaseSchema
{
    public static function ensure(): void
    {
        if (Schema::hasTable('finance_host_purchases')) {
            return;
        }

        Schema::create('finance_host_purchases', static function (Blueprint $table): void {
            $table->unsignedBigInteger('host_id')->primary();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('supplier_product_id');
            $table->unsignedBigInteger('supplier_host_id');
            $table->unsignedBigInteger('supplier_invoice_id');
            $table->string('state', 24);
            $table->unsignedInteger('next_check');
        });
    }

    public static function verify(): void
    {
        if (! Schema::hasColumns('finance_host_purchases', [
            'host_id', 'user_id', 'order_id', 'product_id', 'supplier_id', 'supplier_product_id',
            'supplier_host_id', 'supplier_invoice_id', 'state', 'next_check',
        ]) || ! Schema::hasIndex('finance_host_purchases', ['host_id'], 'primary')) {
            throw new RuntimeException('Finance host purchase structure is incomplete.');
        }
    }
}
