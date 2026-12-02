<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'sale_products' => ['idx_sale_products_pid_gid', ['pid', 'gid']],
        'product_config_links' => ['idx_product_config_links_pid_gid', ['pid', 'gid']],
        'host' => ['idx_host_nextduedate_id', ['nextduedate', 'id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => [$name, $columns]) {
            if (!Schema::hasColumns($table, $columns)) {
                continue;
            }

            foreach (Schema::getIndexes($table) as $index) {
                if ($index['name'] === $name || array_slice($index['columns'], 0, count($columns)) === $columns) {
                    continue 2;
                }
            }

            Schema::table($table, fn (Blueprint $schema) => $schema->index($columns, $name));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => [$name, $columns]) {
            foreach (Schema::getIndexes($table) as $index) {
                if ($index['name'] === $name && $index['columns'] === $columns) {
                    Schema::table($table, fn (Blueprint $schema) => $schema->dropIndex($name));
                    break;
                }
            }
        }
    }
};
