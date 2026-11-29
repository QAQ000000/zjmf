<?php

namespace Tests\Feature;

use app\admin\lib\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;
use ZipArchive;

final class DatabaseBackupMysqlRecoveryTest extends TestCase
{
    public function test_mysql_archive_restores_data_into_a_separate_database(): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to opt in to the isolated MySQL restore test.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $username = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $username, $password);
        $source = 'zjmf_backup_source_'.bin2hex(random_bytes(6));
        $restore = 'zjmf_backup_restore_'.bin2hex(random_bytes(6));
        $directory = sys_get_temp_dir().'/zjmf-recovery-'.bin2hex(random_bytes(8));

        try {
            $mysql->exec('CREATE DATABASE `'.$source.'` CHARACTER SET utf8mb4');
            $mysql->exec('CREATE DATABASE `'.$restore.'` CHARACTER SET utf8mb4');
            config(['database.default' => 'backup_fixture', 'database.connections.backup_fixture' => [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $source, 'username' => $username,
                'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'fixture_',
            ]]);
            DB::statement('CREATE TABLE fixture_server (`id` INT PRIMARY KEY, label VARCHAR(100) NOT NULL) ENGINE=InnoDB');
            DB::statement('CREATE TABLE fixture_asset (`id` INT PRIMARY KEY, server_id INT NOT NULL, bytes BLOB,
                FOREIGN KEY (server_id) REFERENCES fixture_server (id)) ENGINE=InnoDB');
            $label = "备份 'recovery'\nfixture";
            $bytes = "\x00\xFFA\x04";
            DB::table('server')->insert(['id' => 7, 'label' => $label]);
            DB::table('asset')->insert(['id' => 11, 'server_id' => 7, 'bytes' => $bytes]);

            $backup = new Backup($directory, $source);
            $filename = $backup->backupAll();
            $this->assertIsString($filename);
            $path = $backup->pathTo($filename);
            $this->assertSame(0600, fileperms($path) & 0777);
            $this->assertSame([$path], glob($directory.'/*'));
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path));
            $this->assertSame(1, $zip->numFiles);
            $dump = $zip->getFromIndex(0);
            $zip->close();
            $this->assertIsString($dump);

            $target = new PDO('mysql:unix_socket='.$socket.';dbname='.$restore.';charset=utf8mb4', $username, $password);
            $statement = $target->prepare($dump);
            $this->assertTrue($statement->execute());
            while ($statement->nextRowset()) {
                // Drain the SQL export results before reading the restored rows.
            }
            $this->assertSame($label, $target->query('SELECT label FROM fixture_server WHERE id=7')->fetchColumn());
            $this->assertSame($bytes, $target->query('SELECT bytes FROM fixture_asset WHERE id=11 AND server_id=7')->fetchColumn());
            $this->assertSame(1, (int) $target->query('SELECT @@SESSION.foreign_key_checks')->fetchColumn());
            $this->assertSame($label, DB::table('server')->where('id', 7)->value('label'));
        } finally {
            DB::purge('backup_fixture');
            $mysql->exec('DROP DATABASE IF EXISTS `'.$restore.'`');
            $mysql->exec('DROP DATABASE IF EXISTS `'.$source.'`');
            File::deleteDirectory($directory);
        }
    }
}
