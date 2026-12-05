<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DatabaseAuditCommand extends Command
{
    protected $signature = 'zjmf:database-audit {--duplicates : Check targeted business-key duplicates} {--json : Print schema metadata as JSON}';
    protected $description = 'Read-only schema, migration and index inventory without customer or configuration values.';

    public function handle(): int
    {
        $tables = ['configuration', 'auth_rule', 'auth_access', 'clients', 'products', 'pricing', 'host',
            'host_config_options', 'customfieldsvalues', 'orders', 'invoices', 'invoice_items', 'accounts', 'credit', 'ticket', 'ticket_reply'];
        $schema = [];
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                $schema[$table] = ['missing' => true];
                continue;
            }
            $schema[$table] = [
                'columns' => array_map(static fn (array $column): array => array_intersect_key($column,
                    array_flip(['name', 'type', 'nullable', 'collation'])), Schema::getColumns($table)),
                'indexes' => Schema::getIndexes($table),
            ];
        }
        $applied = Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->all() : [];
        $known = array_map(static fn (string $path): string => basename($path, '.php'), glob(database_path('migrations/*.php')));
        $result = ['driver' => DB::connection()->getDriverName(), 'prefix' => DB::connection()->getTablePrefix(),
            'pending_migrations' => array_values(array_diff($known, $applied)), 'tables' => $schema];
        if ($result['driver'] === 'mysql') {
            $result['server_version'] = DB::selectOne('SELECT VERSION() AS version')->version;
        }
        if ($this->option('duplicates')) {
            foreach (['configuration' => ['setting'], 'pricing' => ['type', 'relid', 'currency'],
                'customfieldsvalues' => ['fieldid', 'relid'], 'host_config_options' => ['relid', 'configid']] as $table => $columns) {
                if (Schema::hasColumns($table, $columns)) {
                    $groups = DB::table($table)->select($columns)->groupBy(...$columns)->havingRaw('COUNT(*) > 1');
                    $result['duplicate_groups'][$table] = DB::query()->fromSub($groups, 'duplicate_keys')->count();
                }
            }
        }
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        } else {
            $this->table(['Table', 'Columns', 'Indexes'], array_map(static fn ($name, $table): array => [
                $name, isset($table['missing']) ? 'missing' : count($table['columns']), count($table['indexes'] ?? []),
            ], array_keys($schema), $schema));
            $this->line('Pending migrations: '.count($result['pending_migrations']));
            if (isset($result['duplicate_groups'])) {
                $this->line(json_encode($result['duplicate_groups'], JSON_THROW_ON_ERROR));
            }
        }
        return self::SUCCESS;
    }
}
