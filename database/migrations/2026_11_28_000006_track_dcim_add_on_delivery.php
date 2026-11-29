<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite' && !Schema::hasTable('dcim_buy_record')) {
            return;
        }

        Schema::table('dcim_buy_record', function (Blueprint $table): void {
            $table->string('delivery_status', 16)->default('pending');
            $table->string('delivery_driver', 16)->default('');
            $table->unsignedBigInteger('upstream_invoice_id')->default(0);
            $table->unsignedBigInteger('upstream_api_id')->default(0);
            $table->unsignedBigInteger('upstream_host_id')->default(0);
            $table->boolean('stock_reserved')->default(false);
            $table->index('invoiceid', 'dcim_add_on_invoice_idx');
        });

        // Old paid rows have no receipt to establish which remote actions already ran.
        DB::table('dcim_buy_record')->where('status', 1)->update(['delivery_status' => 'delivered']);
    }

    public function down(): void
    {
        if (!Schema::hasColumn('dcim_buy_record', 'delivery_status')) {
            return;
        }

        Schema::table('dcim_buy_record', function (Blueprint $table): void {
            $table->dropIndex('dcim_add_on_invoice_idx');
            $table->dropColumn(['delivery_status', 'delivery_driver', 'upstream_invoice_id', 'upstream_api_id', 'upstream_host_id', 'stock_reserved']);
        });
    }
};
