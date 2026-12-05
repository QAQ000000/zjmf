<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PDO;

trait MySqlTestEnvironment
{
    protected function assertIsolatedTestDatabase(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
            $this->assertStringStartsWith('zjmf_test_', DB::connection()->getDatabaseName());
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }
    }

    protected function rejectDatabaseWrite(string $name, string $event, string $table, string $message, string $when = ''): void
    {
        $this->assertIsolatedTestDatabase();
        $quotedMessage = DB::connection()->getPdo()->quote($message);
        if (DB::connection()->getDriverName() === 'mysql') {
            if (preg_match('/^UPDATE OF (\w+)$/', $event, $columns) === 1) {
                $event = 'UPDATE';
                $changed = 'NOT (NEW.`'.$columns[1].'` <=> OLD.`'.$columns[1].'`)';
                $when = $when === '' ? $changed : '('.$changed.') AND ('.$when.')';
            }
            $body = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = $quotedMessage";
            if ($when !== '') {
                $body = "BEGIN IF $when THEN $body; END IF; END";
            }
            DB::unprepared("CREATE TRIGGER `$name` BEFORE $event ON `$table` FOR EACH ROW $body");
        } else {
            $condition = $when === '' ? '' : 'WHEN '.$when;
            DB::unprepared("CREATE TRIGGER `$name` BEFORE $event ON `$table` $condition BEGIN SELECT RAISE(ABORT, $quotedMessage); END");
        }
    }

    private function useIsolatedMySql(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            return;
        }

        $host = getenv('ZJMF_TEST_MYSQL_HOST') ?: '127.0.0.1';
        $port = getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357';
        $user = getenv('ZJMF_TEST_MYSQL_USER') ?: 'zjmf_tests';
        $password = getenv('ZJMF_TEST_MYSQL_PASSWORD') ?: 'zjmf-isolated-tests';
        $database = 'zjmf_test_'.bin2hex(random_bytes(12));
        $admin = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $admin->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->beforeApplicationDestroyed(static function () use ($admin, $database): void {
            DB::purge('mysql');
            $admin->exec("DROP DATABASE `$database`");
        });
        config(['database.default' => 'mysql', 'database.connections.mysql' => [
            'driver' => 'mysql', 'host' => $host, 'port' => $port, 'database' => $database,
            'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => false,
        ]]);
        DB::purge('mysql');
    }
}
