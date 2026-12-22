<?php

namespace App\Services\Cron;

use App\Support\ThinkQueryBuilder;
use Generator;
use IteratorAggregate;
use PDO;
use RuntimeException;
use Throwable;

/** Freeze one phase before effects; replay its original values and native order. */
final class CandidateSnapshot implements IteratorAggregate
{
    public const BATCH_SIZE = 256;

    private function __construct(private $file) {}

    public static function capture(ThinkQueryBuilder $query, array $fields = []): self
    {
        if ($fields !== []) {
            $query = self::projectKeepingScan($query, $fields);
        }
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Cannot create Cron candidate snapshot.');
        }
        $snapshot = new self($file);
        $connection = $query->getBuilder()->getConnection();
        $pdo = $connection->getReadPdo();
        $mysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $buffered = $mysql ? $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) : null;
        try {
            // Fully consume the same connection/query before any writes or external calls.
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            }
            $rows = $query->cursor();
            foreach ($rows as $row) {
                if ($fields !== []) {
                    $row = array_intersect_key($row, array_flip($fields));
                }
                $data = serialize($row);
                $snapshot->write(pack('N', strlen($data)).$data);
            }
        } catch (Throwable $error) {
            fclose($file);
            throw $error;
        } finally {
            unset($rows);
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            }
        }

        return $snapshot;
    }

    /** Single-table projections must not switch table order to a covering index. */
    private static function projectKeepingScan(ThinkQueryBuilder $query, array $fields): ThinkQueryBuilder
    {
        $original = $query->getBuilder();
        $connection = $original->getConnection();
        $explain = static fn ($builder) => (array) $connection->selectOne('EXPLAIN '.$builder->toSql(), $builder->getBindings());
        $before = $explain($original);
        // MRR/index-merge may reorder row reads independently of their selected key.
        if ($before['type'] === 'index_merge' || str_contains($before['Extra'] ?? '', 'Using MRR')) {
            return $query;
        }
        $narrow = clone $original;
        $narrow->select($fields);
        $sameScan = static fn ($plan) => $plan['type'] === $before['type'] && $plan['key'] === $before['key'];
        if (! $sameScan($explain($narrow))) {
            if ($before['key'] !== null) {
                $narrow->forceIndex($before['key']);
            } else {
                $indexes = $connection->getSchemaBuilder()->getIndexes($original->from);
                if ($indexes !== []) {
                    $narrow->ignoreIndex(implode(',', array_column($indexes, 'name')));
                }
            }
            if (! $sameScan($explain($narrow))) {
                return $query;
            }
        }

        return new ThinkQueryBuilder($original->from, $narrow);
    }

    public function getIterator(): Generator
    {
        foreach ($this->batches() as $batch) {
            foreach ($batch as $row) {
                yield $row;
            }
        }
    }

    public function batches(): Generator
    {
        if (! rewind($this->file)) {
            throw new RuntimeException('Cannot rewind Cron candidate snapshot.');
        }
        do {
            $batch = [];
            $bytes = 0;
            while (count($batch) < self::BATCH_SIZE && $bytes < 1048576) {
                $header = stream_get_contents($this->file, 4);
                if ($header === '') {
                    break;
                }
                if ($header === false || strlen($header) !== 4) {
                    throw new RuntimeException('Cannot read Cron candidate header.');
                }
                $length = unpack('Nlength', $header)['length'];
                $data = stream_get_contents($this->file, $length);
                if ($data === false || strlen($data) !== $length) {
                    throw new RuntimeException('Cannot read Cron candidate row.');
                }
                $batch[] = unserialize($data, ['allowed_classes' => false]);
                $bytes += $length;
            }
            if ($batch !== []) {
                yield $batch;
            }
        } while ($batch !== []);
    }

    private function write(string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = fwrite($this->file, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Cannot write Cron candidate snapshot.');
            }
            $offset += $written;
        }
    }

    public function __destruct()
    {
        if (is_resource($this->file)) {
            fclose($this->file);
        }
    }
}
