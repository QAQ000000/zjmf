<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

trait ProductEditDatabase
{
    protected function createProductEditTables(array $tables): void
    {
        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
            $this->assertStringStartsWith('zjmf_test_', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }

        $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));

        foreach ($tables as $table) {
            $tableName = preg_quote('shd_'.$table, '/');
            $this->assertSame(1, preg_match('/^CREATE TABLE `'.$tableName.'`\s*\(\R(.*?)^\)/ms', $schema, $definition), $table);
            $columns = [];
            foreach (explode("\n", $definition[1]) as $line) {
                if (preg_match('/^\s*`(\w+)`\s*(.+)$/', trim($line), $column)) {
                    $columns[$column[1]] = $column[2];
                }
            }

            preg_match_all('/^ALTER TABLE `'.$tableName.'`\s+(.*?);\h*\r?$/ms', $schema, $alterations);
            foreach ($alterations[1] as $alteration) {
                $clauses = preg_split('/,\s*(?=(?:ADD|MODIFY|CHANGE|DROP)\s)/i', $alteration);
                foreach ($clauses as $clause) {
                    if (preg_match('/^(?:ADD|MODIFY)\s+(?:COLUMN\s+)?`(\w+)`\s*(.+)$/is', $clause, $column)) {
                        $columns[$column[1]] = $column[2];
                    } elseif (preg_match('/^CHANGE\s+(?:COLUMN\s+)?`(\w+)`\s*`(\w+)`\s*(.+)$/is', $clause, $column)) {
                        unset($columns[$column[1]]);
                        $columns[$column[2]] = $column[3];
                    } elseif (preg_match('/^DROP\s+(?:COLUMN\s+)?`(\w+)`/i', $clause, $column)) {
                        unset($columns[$column[1]]);
                    }
                }
            }

            $fields = [];
            foreach ($columns as $name => $type) {
                $type = preg_split('/\s+COMMENT\s+/i', $type, 2)[0];
                if ($mysql) {
                    $type = preg_replace('/\s+(?:AFTER\s+`\w+`|FIRST)\s*,?\s*$/i', '', $type);
                    $fields[] = "`{$name}` ".rtrim(trim($type), ',')
                        .(stripos($type, 'AUTO_INCREMENT') !== false ? ' PRIMARY KEY' : '');
                    continue;
                }
                $affinity = match (true) {
                    preg_match('/^(?:tiny|small|medium|big)?int\b/i', $type) === 1 => 'INTEGER',
                    preg_match('/^(?:decimal|float|double)\b/i', $type) === 1 => 'NUMERIC',
                    default => 'TEXT',
                };
                if (stripos($type, 'AUTO_INCREMENT') !== false) {
                    $fields[] = "`{$name}` INTEGER PRIMARY KEY AUTOINCREMENT";
                    continue;
                }
                $required = stripos($type, 'NOT NULL') !== false ? ' NOT NULL' : '';
                $default = '';
                if (preg_match("/\\bDEFAULT\\s+(NULL|-?[0-9.]+|'(?:[^']|'')*')/i", $type, $match)) {
                    $default = ' DEFAULT '.$match[1];
                } elseif ($required !== '') {
                    // Legacy inserts rely on MySQL's implicit defaults for required fields.
                    $default = $affinity === 'TEXT' ? " DEFAULT ''" : ' DEFAULT 0';
                }
                $fields[] = "`{$name}` {$affinity}{$required}{$default}";
            }
            DB::statement('CREATE TABLE `'.($mysql ? DB::connection()->getTablePrefix() : '').$table.'` ('.implode(', ', $fields).')'
                .($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
        }
    }
}
