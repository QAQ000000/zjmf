<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        ['pricing', 'pricing_subject_currency_unique', ['type', 'relid', 'currency'], true],
        ['customfieldsvalues', 'customfield_subject_unique', ['fieldid', 'relid'], true],
        ['host_config_options', 'host_configuration_unique', ['relid', 'configid'], true],
        ['orders', 'orders_invoice_lookup', ['invoiceid'], false],
        ['invoice_items', 'invoice_item_subject_lookup', ['rel_id', 'type', 'invoice_id'], false],
        ['ticket_reply', 'ticket_reply_latest_lookup', ['tid', 'id'], false],
        ['invoices', 'invoice_client_status_lookup', ['uid', 'delete_time', 'status', 'id'], false],
    ];

    public function up(): void
    {
        // Validate every affected table before the first MySQL DDL implicit commit.
        foreach (self::INDEXES as [$table, , $columns, $unique]) {
            if ($unique && Schema::hasColumns($table, $columns)
                && DB::table($table)->select($columns)->groupBy(...$columns)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException("Duplicate business keys in $table; resolve them before adding constraints.");
            }
        }
        if (Schema::hasColumn('invoices', 'status')) {
            if (DB::table('invoices')->whereRaw('CHAR_LENGTH(status) > 32')->exists()) {
                throw new RuntimeException('Invoice statuses longer than 32 characters require an explicit mapping.');
            }
            $collation = collect(Schema::getColumns('invoices'))->firstWhere('name', 'status')['collation'] ?? null;
            Schema::table('invoices', static function (Blueprint $table) use ($collation): void {
                $column = $table->string('status', 32)->nullable(false);
                if ($collation) {
                    $column->collation($collation);
                }
                $column->change();
            });
        }
        foreach (self::INDEXES as [$table, $name, $columns, $unique]) {
            if (!Schema::hasColumns($table, $columns)) {
                continue;
            }
            foreach (Schema::getIndexes($table) as $index) {
                if ($unique ? ($index['unique'] && $index['columns'] === $columns)
                    : array_slice($index['columns'], 0, count($columns)) === $columns) {
                    continue 2;
                }
            }
            Schema::table($table, static fn (Blueprint $schema) => $unique ? $schema->unique($columns, $name) : $schema->index($columns, $name));
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES) as [$table, $name, , $unique]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach (Schema::getIndexes($table) as $index) {
                if ($index['name'] === $name) {
                    Schema::table($table, static fn (Blueprint $schema) => $unique ? $schema->dropUnique($name) : $schema->dropIndex($name));
                }
            }
        }
        if (Schema::hasColumn('invoices', 'status')) {
            Schema::table('invoices', static fn (Blueprint $table) => $table->text('status')->change());
        }
    }
};
