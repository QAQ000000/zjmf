<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'binding_api_type' => ['api_type', 50],
        'binding_zjmf_api_id' => ['zjmf_api_id', 0],
        'binding_upstream_pid' => ['upstream_pid', 0],
        'binding_upper_reaches_id' => ['upper_reaches_id', 0],
        'binding_server_group' => ['server_group', 0],
        'binding_resource_pid' => ['resource_pid', 0],
        'binding_upstream_version' => ['upstream_version', 0],
        'binding_product_type' => ['type', 50],
        'binding_server_type' => ['server_type', 100],
        'binding_config_option1' => ['config_option1', 500],
    ];

    public function up(): void
    {
        // SQLite compatibility fixtures can contain only the tables for the subsystem under test.
        if (DB::connection()->getDriverName() === 'sqlite' && !Schema::hasTable('host')) {
            return;
        }
        $columns = array_diff_key(self::COLUMNS, array_flip(Schema::getColumnListing('host')));
        if ($columns !== []) {
            Schema::table('host', function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column => [, $width]) {
                    if ($width > 0) {
                        $table->string($column, $width)->default('');
                    } else {
                        $table->integer($column)->default(0);
                    }
                }
            });
        }

        DB::table('products')->chunkById(500, function ($products): void {
            foreach ($products as $product) {
                $binding = [];
                foreach (self::COLUMNS as $column => [$field, $width]) {
                    $binding[$column] = $width > 0 ? (string) ($product->{$field} ?? '') : (int) ($product->{$field} ?? 0);
                }
                if (in_array($binding['binding_api_type'], ['', '0'], true)) {
                    $binding['binding_api_type'] = 'normal';
                }
                DB::table('host')->where('productid', $product->id)
                    ->where(fn ($query) => $query->whereIn('binding_api_type', ['', '0'])->orWhereNull('binding_api_type'))
                    ->update($binding);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('host', 'binding_api_type')) {
            return;
        }
        Schema::table('host', function (Blueprint $table): void {
            $table->dropColumn(array_keys(self::COLUMNS));
        });
    }
};
