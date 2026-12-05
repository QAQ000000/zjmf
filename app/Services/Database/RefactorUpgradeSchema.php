<?php

namespace App\Services\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/** Database refactor steps shared by the direct upgrade script and legacy migration adapters. */
final class RefactorUpgradeSchema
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

    public function validateConfiguration(): void
    {
        $preview = app(\App\Services\Settings\ConfigurationNormalization::class)->preview();
        if ($preview['duplicate_keys'] || $preview['oversized_keys']) {
            throw new RuntimeException('Resolve oversized keys and run zjmf:normalize-configuration --apply during maintenance before upgrading the database.');
        }
    }

    public function validateLookups(): void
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
        }
    }

    public function configuration(): void
    {
        $this->validateConfiguration();
        $collation = collect(Schema::getColumns('configuration'))->firstWhere('name', 'setting')['collation'] ?? null;
        Schema::table('configuration', static function (Blueprint $table) use ($collation): void {
            $column = $table->string('setting', 191)->nullable(false);
            if ($collation) {
                $column->collation($collation);
            }
            $column->change();
        });
        foreach (Schema::getIndexes('configuration') as $index) {
            if ($index['unique'] && $index['columns'] === ['setting']) {
                return;
            }
        }
        Schema::table('configuration', static fn (Blueprint $table) => $table->unique('setting', 'configuration_setting_unique'));
    }

    public function permissions(): void
    {
        if (!Schema::hasTable('auth_rule_aliases')) {
            Schema::create('auth_rule_aliases', static function (Blueprint $table): void {
                $table->unsignedInteger('old_rule_id')->primary();
                $table->unsignedInteger('canonical_rule_id')->index();
                $table->json('original_rule');
                $table->unsignedInteger('created_at');
            });
        }
    }

    public function credit(): void
    {
        if (!Schema::hasTable('credit')) {
            return;
        }
        foreach (['operation_type', 'invoice_id'] as $column) {
            if (!Schema::hasColumn('credit', $column)) {
                Schema::table('credit', static function (Blueprint $table) use ($column): void {
                    if ($column === 'operation_type') {
                        $table->string('operation_type', 32)->default('');
                    } else {
                        $table->integer('invoice_id')->default(0);
                    }
                });
            }
        }
        foreach (Schema::getIndexes('credit') as $index) {
            if (array_slice($index['columns'], 0, 2) === ['invoice_id', 'operation_type']) {
                return;
            }
        }
        Schema::table('credit', static fn (Blueprint $table) => $table->index(['invoice_id', 'operation_type', 'id'], 'idx_credit_invoice_operation'));
    }

    public function lookups(): void
    {
        $this->validateLookups();
        if (Schema::hasColumn('invoices', 'status')) {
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

    /** Reversal is retained for isolated compatibility checks; production recovery uses the upgrade backup. */
    public function revert(string $step): void
    {
        switch ($step) {
            case 'configuration':
                $this->revertConfiguration();
                return;
            case 'permissions':
                // Keep ID aliases and archived originals for pre-upgrade forms and audit history.
                return;
            case 'credit':
                $this->revertCredit();
                return;
            case 'lookups':
                $this->revertLookups();
                return;
            default:
                throw new InvalidArgumentException('Unknown database upgrade step.');
        }
    }

    private function revertConfiguration(): void
    {
        foreach (Schema::getIndexes('configuration') as $index) {
            if ($index['name'] === 'configuration_setting_unique') {
                Schema::table('configuration', static fn (Blueprint $table) => $table->dropUnique('configuration_setting_unique'));
            }
        }
        Schema::table('configuration', static fn (Blueprint $table) => $table->text('setting')->change());
    }

    private function revertCredit(): void
    {
        if (!Schema::hasTable('credit')) {
            return;
        }
        foreach (Schema::getIndexes('credit') as $index) {
            if ($index['name'] === 'idx_credit_invoice_operation') {
                Schema::table('credit', static fn (Blueprint $table) => $table->dropIndex('idx_credit_invoice_operation'));
            }
        }
        foreach (['operation_type', 'invoice_id'] as $column) {
            if (Schema::hasColumn('credit', $column)) {
                Schema::table('credit', static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    private function revertLookups(): void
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
}
