<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairLegacyFieldsCommand extends Command
{
    protected $signature = 'zjmf:repair-legacy-fields';
    protected $description = 'Repair legacy MySQL defaults and data that contain a single quote';

    public function handle(): int
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            $this->error('Legacy field repair requires a MySQL connection.');

            return self::FAILURE;
        }

        $columns = $connection->select(
            <<<'SQL'
                SELECT c.TABLE_NAME AS table_name, c.COLUMN_NAME AS column_name, c.DATA_TYPE AS data_type
                FROM information_schema.COLUMNS AS c
                JOIN information_schema.TABLES AS t
                    ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                WHERE c.TABLE_SCHEMA = ? AND BINARY c.COLUMN_DEFAULT = ? AND t.TABLE_TYPE = 'BASE TABLE'
                ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION
                SQL,
            [$connection->getDatabaseName(), "'"],
        );
        $prefix = $connection->getTablePrefix();
        $typesWithoutDefaults = ['tinytext', 'text', 'mediumtext', 'longtext', 'tinyblob', 'blob', 'mediumblob', 'longblob'];
        $repaired = 0;

        foreach ($columns as $column) {
            if (!str_starts_with($column->table_name, $prefix)) {
                continue;
            }

            $table = $this->quoteIdentifier($column->table_name);
            $field = $this->quoteIdentifier($column->column_name);
            if (!str_contains($column->table_name, '_log')) {
                // Keep the old default until affected data has been corrected so a failed repair can be retried.
                $connection->affectingStatement("UPDATE {$table} SET {$field} = ? WHERE BINARY {$field} = ?", ['', "'"]);
            }

            $default = in_array($column->data_type, $typesWithoutDefaults, true) ? 'DROP DEFAULT' : "SET DEFAULT ''";
            $connection->statement("ALTER TABLE {$table} ALTER COLUMN {$field} {$default}");
            $repaired++;
        }

        $this->info("Repaired {$repaired} legacy column defaults.");

        return self::SUCCESS;
    }

    private function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }
}
