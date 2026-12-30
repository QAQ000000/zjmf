<?php

namespace App\Services\Database;

use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\ManagementSchema;
use App\Services\Billing\Core\GatewayReceiptReviewSchema;
use App\Services\Content\ArticleSeoSchema;
use App\Services\Logic\FinancePurchaseSchema;
use App\Services\Permissions\RuleNormalization;
use App\Services\Settings\ConfigurationNormalization;
use App\Services\System\DriverLifecycleData;
use App\Support\InvoiceRefundRequestSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class DatabaseUpgradeCheck
{
    private const REQUIRED = ['configuration', 'auth_rule', 'auth_access', 'role', 'clients', 'host',
        'orders', 'invoices', 'invoice_items', 'accounts', 'credit', 'pricing', 'customfieldsvalues',
        'host_config_options', 'ticket_reply'];

    private const PROTECTED = ['clients', 'host', 'orders', 'invoices', 'invoice_items', 'accounts', 'credit',
        'pricing', 'customfields', 'customfieldsvalues', 'host_config_options', 'ticket', 'ticket_reply',
        'servers', 'user', 'role_user', 'sessions', 'jobs', 'failed_jobs', 'migrations', 'catalog_publications', 'login_passkeys', 'admin_oauth_bindings',
        'laravel_jobs', 'paid_invoice_dispatches', 'paid_invoice_effects', 'bot_deliveries', 'gateway_receipt_reviews', 'finance_host_purchases',
        'notify_log', 'admin_menu', 'certssl_product', 'certssl_orderinfo', 'certssl_download',
        'news_menu', 'news', ...IntegrationSchema::TABLES, ManagementSchema::OPERATIONS];

    public function inspect(): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql' || $connection->transactionLevel() !== 0) {
            throw new RuntimeException('Run the database upgrade on MySQL outside an existing transaction.');
        }
        foreach (self::REQUIRED as $table) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Required business table is missing: $table.");
            }
        }
        $prefix = $connection->getTablePrefix();
        $engines = DB::table(DB::raw('information_schema.TABLES'))->where('TABLE_SCHEMA', $connection->getDatabaseName())
            ->whereIn('TABLE_NAME', array_map(static fn ($table) => $prefix.$table, self::REQUIRED))->pluck('ENGINE');
        if ($engines->contains(static fn ($engine) => strcasecmp((string) $engine, 'InnoDB') !== 0)) {
            throw new RuntimeException('Business tables must use InnoDB before the upgrade.');
        }
        $configuration = app(ConfigurationNormalization::class)->preview();
        if ($configuration['oversized_keys'] || DB::table('configuration')->select('setting')->groupBy('setting')
            ->havingRaw('COUNT(DISTINCT BINARY setting) > 1')->exists()) {
            throw new RuntimeException('Resolve oversized or collation-equivalent configuration keys before upgrading.');
        }
        app(RefactorUpgradeSchema::class)->validateLookups();
        $rules = app(RuleNormalization::class)->preview();

        return ['database' => $connection->getDatabaseName(), 'prefix' => $prefix,
            'missing_legacy_tables' => app(LegacyContractSchema::class)->missingTables(),
            'server_version' => DB::selectOne('SELECT VERSION() AS version')->version,
            'configuration_duplicate_keys' => $configuration['duplicate_keys'],
            'navigation_layout_review' => app(\App\Services\System\AdminNavigationData::class)->layoutReview(),
            'permission_rules_to_merge' => $rules['merged_rules'], 'version' => BusinessDatabaseUpgrade::VERSION];
    }

    public function capture(): array
    {
        $tables = [];
        foreach (self::PROTECTED as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $columns = Schema::getColumnListing($table);
            if ($table === 'credit') {
                $columns = array_values(array_diff($columns, ['operation_type', 'invoice_id']));
            }
            $defaults = $table === 'clients' ? app(DriverLifecycleData::class)->retiredGatewayDefaults() : [];
            $tables[$table] = $this->fingerprint($table, $columns, $defaults);
        }
        $keys = DB::table('configuration')->pluck('setting')->all();
        $configuration = getConfig($keys);
        ksort($configuration, SORT_STRING);

        return ['tables' => $tables, 'configuration_hash' => hash('sha256', serialize($configuration)),
            'configuration_rows_hash' => $this->configurationRowsHash()];
    }

    public function verify(array $before): void
    {
        $this->verifyData($before);
        $this->verifySchema();
    }

    public function verifyData(array $before, bool $beforeWrite = false): void
    {
        foreach ($before['tables'] as $table => $expected) {
            if (isset($expected['after_cleanup'])) {
                if (!$beforeWrite) {
                    $expected['sha256'] = $expected['after_cleanup'];
                }
                unset($expected['after_cleanup']);
            }
            if ($this->fingerprint($table, $expected['columns']) !== $expected) {
                throw new RuntimeException("Business data verification failed for $table; keep maintenance active and restore the backup.");
            }
        }
        if ($beforeWrite) {
            if (!hash_equals($before['configuration_rows_hash'], $this->configurationRowsHash())) {
                throw new RuntimeException('Configuration changed during the backup; pause all writers and retry.');
            }
            return;
        }
        $configuration = DB::table('configuration')->pluck('value', 'setting')->all();
        ksort($configuration, SORT_STRING);
        if (!hash_equals($before['configuration_hash'], hash('sha256', serialize($configuration)))) {
            throw new RuntimeException('Effective configuration changed; keep maintenance active and restore the backup.');
        }
    }

    public function verifySchema(): void
    {
        foreach ([['configuration', ['setting']], ['pricing', ['type', 'relid', 'currency']],
            ['customfieldsvalues', ['fieldid', 'relid']], ['host_config_options', ['relid', 'configid']],
            ['catalog_publications', ['subject_type', 'subject_id']]] as [$table, $columns]) {
            if (!collect(Schema::getIndexes($table))->contains(static fn ($index) => $index['unique'] && $index['columns'] === $columns)) {
                throw new RuntimeException("Upgrade constraint is missing from $table.");
            }
        }
        if (!Schema::hasColumns('credit', ['operation_type', 'invoice_id']) || !Schema::hasTable('auth_rule_aliases')) {
            throw new RuntimeException('Database upgrade structure is incomplete.');
        }
        if (!InvoiceRefundRequestSchema::isReady() || !InvoiceRefundRequestSchema::isWalletReady()) {
            throw new RuntimeException('Invoice refund request structure is incomplete.');
        }
        if (!Schema::hasColumns('catalog_publications', ['subject_type', 'subject_id', ...\App\Services\Catalog\PublicationSettings::FIELDS, 'created_at', 'updated_at'])) {
            throw new RuntimeException('Catalog publication structure is incomplete.');
        }
        foreach ([['credit', ['invoice_id', 'operation_type']], ['orders', ['invoiceid']],
            ['invoice_items', ['rel_id', 'type', 'invoice_id']], ['ticket_reply', ['tid', 'id']],
            ['invoices', ['uid', 'delete_time', 'status', 'id']],
            ['catalog_publications', ['subject_type', 'publish_mode', 'subject_id']]] as [$table, $columns]) {
            if (!collect(Schema::getIndexes($table))->contains(static fn ($index) => array_slice($index['columns'], 0, count($columns)) === $columns)) {
                throw new RuntimeException("Upgrade lookup index is missing from $table.");
            }
        }
        $status = collect(Schema::getColumns('invoices'))->firstWhere('name', 'status');
        if (strtolower($status['type'] ?? '') !== 'varchar(32)') {
            throw new RuntimeException('Invoice status structure is incomplete.');
        }
        GatewayReceiptReviewSchema::verify();
        FinancePurchaseSchema::verify();
        app(\App\Services\Bots\BotSchema::class)->verify();
        app(\App\Services\Security\AlternativeLoginSchema::class)->verify();
        \App\Services\Security\AdminOAuthSchema::verify();
        app(\App\Services\System\RuntimeStatusMenu::class)->verify();
        app(IntegrationSchema::class)->verify();
        app(ManagementSchema::class)->verify();
        app(ArticleSeoSchema::class)->verify();
        app(LegacyContractSchema::class)->verify();
        app(\App\Services\System\AdminNavigationData::class)->verify();
        app(\App\Services\System\ClientNavigationData::class)->verify();
        app(DriverLifecycleData::class)->verify();
    }

    private function configurationRowsHash(): string
    {
        $rows = DB::table('configuration')->get()->map(static fn ($row) => serialize((array) $row))->all();
        sort($rows, SORT_STRING);
        return hash('sha256', serialize($rows));
    }

    private function fingerprint(string $table, array $columns, array $defaults = []): array
    {
        $primary = collect(Schema::getIndexes($table))->firstWhere('primary', true);
        if (!$primary) {
            throw new RuntimeException("Cannot verify business table without a primary key: $table.");
        }
        $query = DB::table($table)->select($columns);
        foreach ($primary['columns'] as $column) {
            $query->orderBy($column);
        }
        // Hash both projections from the same pre-backup rows, using the database's own collation.
        $after = null;
        if ($defaults) {
            $placeholders = implode(',', array_fill(0, count($defaults), '?'));
            $query->selectRaw("LOWER(defaultgateway) IN ($placeholders) AS clear_gateway_default", $defaults);
            $after = hash_init('sha256');
        }
        $hash = hash_init('sha256');
        $count = 0;
        foreach ($query->cursor() as $row) {
            if ($after !== null) {
                $clear = $row->clear_gateway_default;
                unset($row->clear_gateway_default);
                $projected = (array) $row;
                if ($clear) {
                    $projected['defaultgateway'] = '';
                }
                hash_update($after, serialize($projected));
            }
            hash_update($hash, serialize((array) $row));
            $count++;
        }

        return ['columns' => $columns, 'count' => $count, 'sha256' => hash_final($hash)]
            + ($after === null ? [] : ['after_cleanup' => hash_final($after)]);
    }
}
