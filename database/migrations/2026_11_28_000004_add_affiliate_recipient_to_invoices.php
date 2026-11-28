<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'aff_commission_affiliate_id')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->unsignedInteger('aff_commission_affiliate_id')->default(0);
            });
        }
        if (! Schema::hasIndex('credit', 'affiliate_credit_invoice_refund_index')) {
            Schema::table('credit', function (Blueprint $table): void {
                $table->index(['relid', 'aff_refund'], 'affiliate_credit_invoice_refund_index');
            });
        }
    }

    public function down(): void
    {
        Schema::table('credit', function (Blueprint $table): void {
            $table->dropIndex('affiliate_credit_invoice_refund_index');
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('aff_commission_affiliate_id');
        });
    }
};
