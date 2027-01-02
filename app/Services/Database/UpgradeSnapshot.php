<?php

namespace App\Services\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/** Native, same-database recovery point for the database upgrade command. */
final class UpgradeSnapshot
{
    public const VERSION = 'database-refactor-20261206';
    private const SQL_FILE = 'database.sql';

    /** Check prerequisites without creating backup files, touching the database, or changing maintenance mode. */
    public function preflight(string $root): void
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Enable proc_open for the PHP user that runs database snapshots.');
        }
        $this->binary(null, 'mysql');
        $this->binary(null, 'mysqldump');
        $parent = $root;
        while (!is_dir($parent)) {
            $next = dirname($parent);
            if ($next === $parent || is_link($parent) || file_exists($parent)) {
                throw new RuntimeException('Cannot resolve the private database snapshot directory.');
            }
            $parent = $next;
        }
        $this->requirePrivateRoot($parent);
        if (!is_writable($parent)) {
            throw new RuntimeException('The private database snapshot directory is not writable.');
        }
    }

    public function create(string $root, ?string $mysqlBinary = null, ?string $dumpBinary = null): array
    {
        $connection = $this->connection();
        $this->binary($mysqlBinary, 'mysql');
        $dumpBinary = $this->binary($dumpBinary, 'mysqldump');
        $target = $this->target($connection);
        $objects = $this->objects($connection, $target['database']);
        if ($objects['tables'] === []) {
            throw new RuntimeException('Cannot create an upgrade snapshot of an empty database.');
        }
        $directory = $this->directory($root);
        $sql = $directory.'/'.self::SQL_FILE;
        $manifest = $directory.'/manifest.json';
        $credentials = $directory.'/.mysql-client.cnf';
        try {
            $this->privateFile($sql, '');
            $this->credentials($credentials, $connection);
            $arguments = $this->dumpArguments($dumpBinary, $credentials, $sql, $target['database'], $objects,
                $this->mariaDbClient($dumpBinary, $connection));
            $this->run(new Process($arguments), 'Database snapshot');
            if ($objects !== $this->objects($connection, $target['database'])) {
                throw new RuntimeException('Database objects changed during the snapshot; pause all writers and retry.');
            }
            if (filesize($sql) === 0 || ($sha256 = hash_file('sha256', $sql)) === false) {
                throw new RuntimeException('The database snapshot is empty or unreadable.');
            }
            $this->privateFile($manifest, json_encode([
                'version' => self::VERSION, 'created_at' => date(DATE_ATOM), 'target' => $target,
                'sqlfile' => self::SQL_FILE, 'sha256' => $sha256,
                'tables' => $objects['tables'], 'views' => $objects['views'],
                'triggers' => $objects['triggers'], 'routines' => $objects['routines'], 'events' => $objects['events'],
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);
            return ['directory' => $directory, 'sql' => $sql, 'manifest' => $manifest, 'sha256' => $sha256];
        } catch (Throwable $error) {
            foreach ([$manifest, $sql] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            throw $error;
        } finally {
            if (is_file($credentials)) {
                unlink($credentials);
            }
        }
    }

    public function restore(string $manifestPath, ?string $mysqlBinary = null): void
    {
        $connection = $this->connection();
        $mysqlBinary = $this->binary($mysqlBinary, 'mysql');
        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new RuntimeException('Snapshot manifest is missing or is a symbolic link.');
        }
        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['version'] ?? null) !== self::VERSION || ($manifest['sqlfile'] ?? null) !== self::SQL_FILE
            || ($manifest['target'] ?? null) !== $this->target($connection)) {
            throw new RuntimeException('The snapshot version or database target does not match the current connection.');
        }
        $directory = realpath(dirname($manifestPath));
        $sql = $directory.'/'.self::SQL_FILE;
        if (!is_file($sql) || is_link($sql) || !is_string($manifest['sha256'] ?? null)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $manifest['sha256'])
            || !hash_equals($manifest['sha256'], hash_file('sha256', $sql))) {
            throw new RuntimeException('The snapshot SQL checksum does not match its manifest.');
        }
        foreach (['tables', 'views', 'triggers', 'events', 'routines'] as $type) {
            if (!isset($manifest[$type]) || !is_array($manifest[$type]) || !array_is_list($manifest[$type])) {
                throw new RuntimeException('The snapshot object inventory is invalid.');
            }
            foreach ($manifest[$type] as $object) {
                if ($type === 'routines') {
                    if (!is_array($object) || !is_string($object['name'] ?? null)
                        || !in_array($object['type'] ?? null, ['FUNCTION', 'PROCEDURE'], true)) {
                        throw new RuntimeException('The snapshot routine inventory is invalid.');
                    }
                } elseif (!is_string($object) || $object === '') {
                    throw new RuntimeException('The snapshot object inventory is invalid.');
                }
            }
        }
        if ($manifest['tables'] === []) {
            throw new RuntimeException('The snapshot contains no original business tables.');
        }

        $database = $manifest['target']['database'];
        $current = $this->objects($connection, $database);
        $credentials = $directory.'/.mysql-restore-'.bin2hex(random_bytes(6)).'.cnf';
        $input = null;
        try {
            $this->credentials($credentials, $connection);
            $input = fopen($sql, 'rb');
            if ($input === false) {
                throw new RuntimeException('Cannot open the database snapshot for recovery.');
            }
            // Remove dependent views and scheduled objects before restoring their original definitions.
            foreach ($current['views'] as $view) {
                $connection->statement('DROP VIEW '.$this->qualified($database, $view));
            }
            foreach ($current['events'] as $event) {
                $connection->statement('DROP EVENT '.$this->qualified($database, $event));
            }
            foreach ($current['routines'] as $routine) {
                $connection->statement('DROP '.$routine['type'].' '.$this->qualified($database, $routine['name']));
            }
            $pdo = $connection->getPdo();
            $foreignKeys = (int) $pdo->query('SELECT @@SESSION.foreign_key_checks')->fetchColumn();
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                // Only objects in this exact current database that were absent from the snapshot are removed.
                foreach (array_diff($current['tables'], $manifest['tables']) as $table) {
                    $connection->statement('DROP TABLE '.$this->qualified($database, $table));
                }
            } finally {
                $pdo->exec('SET FOREIGN_KEY_CHECKS='.$foreignKeys);
            }
            $restore = new Process([$mysqlBinary, '--defaults-file='.$credentials, '--binary-mode=1', '--database='.$database]);
            $restore->setInput($input);
            $this->run($restore, 'Database snapshot recovery');
            $expected = array_intersect_key($manifest, $current);
            if ($this->objects($connection, $database) !== $expected) {
                throw new RuntimeException('Recovery finished but its database object inventory does not match the snapshot.');
            }
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_file($credentials)) {
                unlink($credentials);
            }
        }
    }

    private function connection(): Connection
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql' || $connection->transactionLevel() !== 0) {
            throw new RuntimeException('Upgrade snapshots require MySQL with no active Laravel transaction.');
        }

        return $connection;
    }

    /**
     * MariaDB's mysqldump exits with "unknown variable" for the MySQL-only --set-gtid-purged,
     * so that flag is only passed to a MySQL or Percona client.
     *
     * @param array{routines: list<mixed>, events: list<string>} $objects
     * @return list<string>
     */
    public function dumpArguments(string $dumpBinary, string $credentials, string $sql, string $database, array $objects, bool $mariadb): array
    {
        $arguments = [$dumpBinary, '--defaults-file='.$credentials, '--single-transaction', '--quick',
            '--skip-lock-tables', '--skip-add-locks', '--no-tablespaces', '--hex-blob', '--result-file='.$sql];
        if (!$mariadb) {
            $arguments[] = '--set-gtid-purged=OFF';
        }
        if ($objects['routines'] !== []) {
            $arguments[] = '--routines';
        }
        if ($objects['events'] !== []) {
            $arguments[] = '--events';
        }
        // Views and triggers are included by mysqldump's normal database export.
        $arguments[] = $database;

        return $arguments;
    }

    /** MariaDB names itself in the client banner and in VERSION(); MySQL and Percona do not. */
    public static function isMariaDb(string $banner): bool
    {
        return stripos($banner, 'mariadb') !== false;
    }

    private function mariaDbClient(string $dumpBinary, Connection $connection): bool
    {
        $version = new Process([$dumpBinary, '--version']);
        $version->setTimeout(30)->run();
        if ($version->isSuccessful()) {
            return self::isMariaDb($version->getOutput().$version->getErrorOutput());
        }
        // The banner could not be read: fall back to the flavour of the server this client talks to.
        $server = $connection->selectOne('SELECT VERSION() AS version');

        return self::isMariaDb((string) ($server->version ?? ''));
    }

    private function target(Connection $connection): array
    {
        return ['host' => (string) $connection->getConfig('host'), 'port' => (int) ($connection->getConfig('port') ?: 3306),
            'socket' => (string) $connection->getConfig('unix_socket'), 'database' => $connection->getDatabaseName(),
            'prefix' => $connection->getTablePrefix()];
    }

    private function objects(Connection $connection, string $database): array
    {
        $objects = ['tables' => [], 'views' => [], 'triggers' => [], 'routines' => [], 'events' => []];
        foreach ($connection->select('SELECT TABLE_NAME AS name, TABLE_TYPE AS kind FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$database]) as $row) {
            $objects[$row->kind === 'VIEW' ? 'views' : 'tables'][] = $row->name;
        }
        foreach (['triggers' => ['TRIGGERS', 'TRIGGER_SCHEMA', 'TRIGGER_NAME'], 'events' => ['EVENTS', 'EVENT_SCHEMA', 'EVENT_NAME']] as $kind => [$table, $schema, $name]) {
            $objects[$kind] = array_column($connection->select("SELECT $name AS name FROM information_schema.$table WHERE $schema = ? ORDER BY $name", [$database]), 'name');
        }
        foreach ($connection->select('SELECT ROUTINE_NAME AS name, ROUTINE_TYPE AS kind FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_TYPE, ROUTINE_NAME', [$database]) as $row) {
            $objects['routines'][] = ['name' => $row->name, 'type' => $row->kind];
        }
        return $objects;
    }

    private function credentials(string $path, Connection $connection): void
    {
        $target = $this->target($connection);
        $values = $target['socket'] !== ''
            ? ['protocol' => 'SOCKET', 'socket' => $target['socket']]
            : ['protocol' => 'TCP', 'host' => $target['host'], 'port' => $target['port']];
        $values += ['user' => $connection->getConfig('username'), 'password' => $connection->getConfig('password'), 'default-character-set' => 'utf8mb4'];
        $text = "[client]\n";
        foreach ($values as $name => $value) {
            $escaped = strtr((string) $value, ["\\" => "\\\\", '"' => '\\"', "\n" => '\\n', "\r" => '\\r']);
            $text .= $name.'="'.$escaped."\"\n";
        }
        $this->privateFile($path, $text);
    }

    private function directory(string $root): string
    {
        if (!is_dir($root) && !mkdir($root, 0700, true)) {
            throw new RuntimeException('Cannot create the database snapshot root directory.');
        }
        $root = $this->requirePrivateRoot($root);
        $directory = $root.'/database-refactor-'.date('YmdHis').'-'.bin2hex(random_bytes(6));
        if (!mkdir($directory, 0700) || !chmod($directory, 0700)) {
            throw new RuntimeException('Cannot create a private database snapshot directory.');
        }
        return $directory;
    }

    private function requirePrivateRoot(string $root): string
    {
        $root = realpath($root);
        if ($root === false) {
            throw new RuntimeException('Cannot resolve the database snapshot root directory.');
        }
        foreach ([public_path(), config('filesystems.disks.public.root')] as $published) {
            $public = is_string($published) && $published !== '' ? realpath($published) : false;
            if ($public !== false && ($root === $public || str_starts_with($root, $public.DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('Database snapshots must be stored outside public web and public disk directories.');
            }
        }
        return $root;
    }

    private function privateFile(string $path, string $contents): void
    {
        $file = fopen($path, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot create a private database snapshot file.');
        }
        try {
            if (!chmod($path, 0600) || fwrite($file, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot write a private database snapshot file.');
            }
        } finally {
            fclose($file);
        }
    }

    private function binary(?string $path, string $name): string
    {
        $path ??= getenv($name === 'mysql' ? 'ZJMF_MYSQL_BINARY' : 'ZJMF_MYSQLDUMP_BINARY')
            ?: (is_executable('/www/server/mysql/bin/'.$name) ? '/www/server/mysql/bin/'.$name : (new ExecutableFinder())->find($name));
        if (!$path || !is_executable($path)) {
            throw new RuntimeException('Configure an executable '.$name.' binary before upgrading.');
        }
        return $path;
    }

    private function qualified(string $database, string $object): string
    {
        return '`'.str_replace('`', '``', $database).'`.`'.str_replace('`', '``', $object).'`';
    }

    private function run(Process $process, string $operation): void
    {
        $process->setTimeout(3600)->run();
        if (!$process->isSuccessful()) {
            throw new RuntimeException($operation.' failed (exit '.$process->getExitCode().'): '.trim($process->getErrorOutput()));
        }
    }
}
