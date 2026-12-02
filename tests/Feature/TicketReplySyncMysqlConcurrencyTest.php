<?php

namespace Tests\Feature;

use App\Support\TicketReplySyncSignature;
use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TicketReplySyncMysqlConcurrencyTest extends TestCase
{
    public function test_concurrent_retries_share_one_committed_nonce_and_reply(): void
    {
        $socket = getenv('ZJMF_BILLING_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_BILLING_TEST_MYSQL_SOCKET to run the isolated ticket synchronization test.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));

        $user = getenv('ZJMF_BILLING_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_BILLING_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $database = 'zjmf_ticket_sync_test_'.bin2hex(random_bytes(8));
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $connection = [
            'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database, 'username' => $user,
            'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => 'shd_', 'strict' => false,
        ];
        config(['database.default' => 'ticket_sync_test', 'database.connections.ticket_sync_test' => $connection]);
        $workers = [];

        try {
            foreach ([
                'configuration' => 'setting VARCHAR(64), value TEXT',
                'options' => 'id INT PRIMARY KEY',
                'host' => 'id INT PRIMARY KEY, stream_info TEXT',
                'clients' => 'id INT PRIMARY KEY, username VARCHAR(64), email VARCHAR(128)',
                'ticket' => "id INT PRIMARY KEY, host_id INT, tid VARCHAR(64), upstream_tid VARCHAR(64), uid INT DEFAULT 0,
                    merged_ticket_id INT DEFAULT 0, name VARCHAR(64) DEFAULT '', email VARCHAR(128) DEFAULT '',
                    title VARCHAR(64) DEFAULT '', last_reply_time INT DEFAULT 0, client_unread INT DEFAULT 0, status INT DEFAULT 1",
                'ticket_reply' => 'id INT PRIMARY KEY AUTO_INCREMENT, tid INT, admin_id INT, create_time INT,
                    content TEXT, admin VARCHAR(64), attachment TEXT, is_receive INT, source INT',
                'system_log' => 'id INT PRIMARY KEY AUTO_INCREMENT, create_time INT, description TEXT, user VARCHAR(64),
                    uid INT, user_type INT, ip VARCHAR(64), log_type VARCHAR(64), relid INT',
            ] as $table => $columns) {
                DB::unprepared('CREATE TABLE `shd_'.$table.'` ('.$columns.') ENGINE=InnoDB');
            }
            (require database_path('migrations/2026_11_28_000013_add_upstream_event_key_to_ticket_replies.php'))->up();
            (require database_path('migrations/2026_12_02_000006_create_ticket_reply_sync_nonces_table.php'))->up();
            DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'ticket-sync-fixture']);
            DB::table('host')->insert(['id' => 51, 'stream_info' => json_encode(['token' => 'synthetic-ticket-key'])]);
            DB::table('ticket')->insert(['id' => 41, 'host_id' => 51, 'tid' => 'local-fixture', 'upstream_tid' => 'remote-fixture']);
            $event = TicketReplySyncSignature::sign(['id' => 51, 'tid' => 'remote-fixture', 'content' => 'Shared reply'], 'synthetic-ticket-key');

            DB::transaction(function () use ($mysql, $connection, $event, &$workers): void {
                DB::table('host')->where('id', 51)->lockForUpdate()->first();
                for ($index = 0; $index < 2; $index++) {
                    $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/ticket_sync_mysql_worker.php')], base_path(), [
                        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
                        'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
                    ]);
                    $workers[] = $worker;
                    $worker->setTimeout(20);
                    $worker->setInput(json_encode(['connection' => $connection, 'event' => $event], JSON_THROW_ON_ERROR)."\n");
                    $worker->start();
                    $this->assertTrue($worker->waitUntil(static fn ($type, $output) => $type === Process::OUT && str_contains($output, "\n")));
                    $thread = (int) strtok($worker->getOutput(), "\n");
                    $wait = $mysql->prepare("SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = ?");
                    $deadline = microtime(true) + 6;
                    do {
                        $wait->execute([$thread]);
                        $query = $wait->fetchColumn();
                        $wait->closeCursor();
                        if (is_string($query) && str_contains(strtolower($query), '`shd_host`') && str_contains(strtolower($query), 'for update')) {
                            continue 2;
                        }
                        usleep(25_000);
                    } while ($worker->isRunning() && microtime(true) < $deadline);
                    $this->fail('The ticket worker did not reach the host row lock. '.$worker->getOutput().$worker->getErrorOutput());
                }
            });

            $pushes = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $output = explode("\n", trim($worker->getOutput()));
                $response = json_decode($output[1], true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame(200, $response['status']);
                $pushes[] = $response['pushes'];
            }
            sort($pushes);
            $this->assertSame([0, 1], $pushes);
            $this->assertDatabaseCount('ticket_reply', 1);
            $this->assertDatabaseCount('ticket_reply_sync_nonces', 1);
            $this->assertDatabaseHas('ticket_reply', ['tid' => 41, 'content' => 'Shared reply']);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0.2);
            }
            DB::purge('ticket_sync_test');
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }
}
