<?php

namespace Tests\Feature;

use App\Services\Database\DatabaseUpgradeFailed;
use App\Services\Database\UpgradeSnapshot;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/** Pure failure reporting and dump argument rules; no database connection is needed. */
final class DatabaseUpgradeFailureReportTest extends TestCase
{
    private const OBJECTS = ['tables' => ['shd_clients'], 'views' => [], 'triggers' => [], 'routines' => [], 'events' => []];

    public function test_a_mariadb_mysqldump_does_not_receive_the_mysql_only_gtid_flag(): void
    {
        $arguments = (new UpgradeSnapshot())->dumpArguments('/usr/bin/mysqldump', '/tmp/.client.cnf', '/tmp/database.sql', 'zjmf', self::OBJECTS, true);

        $this->assertNotContains('--set-gtid-purged=OFF', $arguments);
        $this->assertSame(['/usr/bin/mysqldump', '--defaults-file=/tmp/.client.cnf', '--single-transaction', '--quick',
            '--skip-lock-tables', '--skip-add-locks', '--no-tablespaces', '--hex-blob', '--result-file=/tmp/database.sql', 'zjmf'], $arguments);
    }

    public function test_a_mysql_client_keeps_the_gtid_flag_and_optional_object_groups(): void
    {
        $arguments = (new UpgradeSnapshot())->dumpArguments('/usr/bin/mysqldump', '/tmp/.client.cnf', '/tmp/database.sql', 'zjmf',
            ['routines' => [['name' => 'p', 'type' => 'PROCEDURE']], 'events' => ['e']] + self::OBJECTS, false);

        $this->assertSame(['/usr/bin/mysqldump', '--defaults-file=/tmp/.client.cnf', '--single-transaction', '--quick',
            '--skip-lock-tables', '--skip-add-locks', '--no-tablespaces', '--hex-blob', '--result-file=/tmp/database.sql',
            '--set-gtid-purged=OFF', '--routines', '--events', 'zjmf'], $arguments);
    }

    public function test_the_client_banner_tells_mariadb_from_mysql_and_percona(): void
    {
        $this->assertTrue(UpgradeSnapshot::isMariaDb('mysqldump  Ver 10.19 Distrib 10.11.6-MariaDB, for Linux (x86_64)'));
        $this->assertTrue(UpgradeSnapshot::isMariaDb('mysqldump from 11.4 to 10.5, distributor MariaDB Corporation'));
        $this->assertFalse(UpgradeSnapshot::isMariaDb('mysqldump  Ver 8.0.36 for Linux on x86_64 (MySQL Community Server - GPL)'));
        $this->assertFalse(UpgradeSnapshot::isMariaDb('mysqldump  Ver 8.0.36-28 for Linux on x86_64 (Percona Server (GPL), Release 28)'));
    }

    public function test_the_failure_names_the_phase_the_write_state_and_the_original_cause(): void
    {
        $cause = new RuntimeException("Database snapshot failed (exit 7): /usr/bin/mysqldump: unknown variable 'set-gtid-purged=OFF'");
        $failure = new DatabaseUpgradeFailed('Database upgrade failed at backup (No database upgrade writes were made.)', 'backup', false, null, $cause);

        $this->assertFalse($failure->writesStarted);
        $this->assertSame('backup', $failure->phase);
        $this->assertNull($failure->backupManifest);
        $this->assertSame($cause, $failure->getPrevious());
        $this->assertSame("RuntimeException: Database snapshot failed (exit 7): /usr/bin/mysqldump: unknown variable 'set-gtid-purged=OFF'", $failure->cause());
    }

    public function test_the_reported_cause_is_the_deepest_one_as_a_single_bounded_line(): void
    {
        $failure = new DatabaseUpgradeFailed('wrapper', 'credit_structure', true, '/private/manifest.json',
            new LogicException("intermediate\n\tstep", 0, new RuntimeException('   ALTER TABLE `shd_credit` '.str_repeat('x', 400)."   ")));

        $this->assertTrue($failure->writesStarted);
        $this->assertSame('/private/manifest.json', $failure->backupManifest);
        $this->assertStringStartsWith('RuntimeException: ALTER TABLE `shd_credit` xxx', $failure->cause());
        $this->assertStringEndsWith('…', $failure->cause());
        $this->assertLessThanOrEqual(330, strlen($failure->cause()));
        $this->assertStringNotContainsString("\n", $failure->cause());
        $this->assertSame($failure->cause(), DatabaseUpgradeFailed::describe($failure));
    }
}
