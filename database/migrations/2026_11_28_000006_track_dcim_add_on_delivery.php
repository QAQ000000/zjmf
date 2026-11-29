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

        $columns = array_column(Schema::getColumns('dcim_buy_record'), null, 'name');
        Schema::table('dcim_buy_record', static function (Blueprint $table) use ($columns): void {
            if (!isset($columns['delivery_status'])) {
                $table->string('delivery_status', 16)->nullable();
            }
            if (!isset($columns['delivery_driver'])) {
                $table->string('delivery_driver', 16)->default('');
            }
            foreach (['upstream_invoice_id', 'upstream_api_id', 'upstream_host_id'] as $column) {
                if (!isset($columns[$column])) {
                    $table->unsignedBigInteger($column)->default(0);
                }
            }
            if (!isset($columns['stock_reserved'])) {
                $table->boolean('stock_reserved')->default(false);
            }
        });
        if (!Schema::hasIndex('dcim_buy_record', 'dcim_add_on_invoice_idx')) {
            Schema::table('dcim_buy_record', static fn (Blueprint $table) => $table->index('invoiceid', 'dcim_add_on_invoice_idx'));
        }

        if ($columns['delivery_status']['nullable'] ?? true) {
            // A NULL records an unfinished backfill. Preserve all existing delivery states on replay.
            $legacy = DB::table('dcim_buy_record')->whereNull('delivery_status');
            (clone $legacy)->where('status', 1)->update(['delivery_status' => 'delivered']);
            $legacy->update(['delivery_status' => 'pending']);
            Schema::table('dcim_buy_record', static fn (Blueprint $table) => $table->string('delivery_status', 16)->default('pending')->change());
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('dcim_buy_record')) {
            return;
        }

        if (Schema::hasIndex('dcim_buy_record', 'dcim_add_on_invoice_idx')) {
            Schema::table('dcim_buy_record', static fn (Blueprint $table) => $table->dropIndex('dcim_add_on_invoice_idx'));
        }
        $columns = array_intersect(
            Schema::getColumnListing('dcim_buy_record'),
            ['delivery_status', 'delivery_driver', 'upstream_invoice_id', 'upstream_api_id', 'upstream_host_id', 'stock_reserved'],
        );
        if ($columns !== []) {
            Schema::table('dcim_buy_record', static fn (Blueprint $table) => $table->dropColumn(array_values($columns)));
        }
    }
};
