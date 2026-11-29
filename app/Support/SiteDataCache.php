<?php

namespace App\Support;

use App\Http\LegacyRequest;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEvent;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use WeakMap;

final class SiteDataCache
{
    public const DEBUG_HITS_ATTRIBUTE = 'zjmf.debug.request_cache_hits';

    private const TABLE_GROUPS = [
        'configuration' => ['configuration'],
        'hook_plugin' => ['hooks'],
        'plugin' => ['hooks', 'menus'],
        'menu_active' => ['menus'],
        'menus' => ['menus'],
        'nav' => ['menus'],
        'clients' => ['clients'],
    ];

    private WeakMap $requestValues;

    public function __construct()
    {
        $this->requestValues = new WeakMap();
    }

    public function remember(string $key, Closure $load): mixed
    {
        $connection = DB::connection();
        $group = explode(':', $key, 2)[0];
        $namespace = $this->namespace($connection);
        if ($connection->transactionLevel() > 0) {
            // Transactional data must neither read from nor populate shared cache.
            return $this->rememberForRequest($namespace.':transaction', $group, $key, $load);
        }

        return $this->rememberForRequest($namespace, $group, $key, function () use ($namespace, $group, $key, $load) {
            $cache = Cache::store();
            $generation = $cache->get("$namespace:generation:$group", '0');

            // A reader racing a write can only populate the old generation.
            $entry = $cache->remember("$namespace:$generation:$key", 300, static fn () => ['value' => $load()]);

            return $entry['value'];
        });
    }

    public function client(int $uid): ?array
    {
        $load = static fn () => ThinkDbBridge::name('clients')->where('id', $uid)->find();
        $connection = DB::connection();
        if ((int) $this->request()?->attributes->get('uid') !== $uid || $connection->transactionLevel() > 0) {
            return $load();
        }

        return $this->rememberForRequest($this->namespace($connection), 'clients', (string) $uid, $load);
    }

    public function clear(): void
    {
        $this->invalidate(DB::connection(), ['configuration', 'hooks', 'menus']);
    }

    public function onQuery(QueryExecuted $event): void
    {
        // Observe mutations from both the legacy bridge and Laravel's query builder.
        if (!preg_match('/^\s*(?:insert(?:\s+(?:ignore|or\s+\w+))?\s+into|replace\s+into|update(?:\s+ignore)?|delete\s+from|truncate(?:\s+table)?|(?:create|drop|alter)\s+table(?:\s+if\s+(?:not\s+)?exists)?)\s+(?:(?:[`"]?[\w-]+[`"]?)\.)?[`"]?(\w+)/i', $event->sql, $match)) {
            return;
        }

        $connection = $event->connection;
        $prefix = strtolower($connection->getTablePrefix());
        $table = strtolower($match[1]);
        if (!str_starts_with($table, $prefix) || $connection->pretending()) {
            return;
        }
        $groups = self::TABLE_GROUPS[substr($table, strlen($prefix))] ?? [];
        if ($groups !== []) {
            $this->invalidate($connection, $groups);
        }
    }

    public function forgetTransactionReads(ConnectionEvent $event): void
    {
        $request = $this->request();
        if ($request !== null && isset($this->requestValues[$request])) {
            $values = $this->requestValues[$request];
            unset($values[$this->namespace($event->connection).':transaction']);
            $this->requestValues[$request] = $values;
        }
    }

    private function invalidate(Connection $connection, array $groups): void
    {
        $namespace = $this->namespace($connection);
        $this->forgetRequestValues($namespace, $groups);
        $this->forgetRequestValues($namespace.':transaction', $groups);
        $sharedGroups = array_diff($groups, ['clients']);
        if ($sharedGroups === []) {
            return;
        }

        $publish = function () use ($namespace, $sharedGroups): void {
            $this->forgetRequestValues($namespace, $sharedGroups);
            $generation = bin2hex(random_bytes(16));
            foreach ($sharedGroups as $group) {
                Cache::forever("$namespace:generation:$group", $generation);
            }
        };

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($publish);
        } else {
            $publish();
        }
    }

    private function rememberForRequest(string $namespace, string $group, string $key, Closure $load): mixed
    {
        $request = $this->request();
        if ($request === null) {
            return $load();
        }

        $this->requestValues[$request] ??= [];
        if (array_key_exists($key, $this->requestValues[$request][$namespace][$group] ?? [])) {
            $hits = $request->attributes->get(self::DEBUG_HITS_ATTRIBUTE);
            if ($hits !== null) {
                $request->attributes->set(self::DEBUG_HITS_ATTRIBUTE, $hits + 1);
            }
            return $this->requestValues[$request][$namespace][$group][$key];
        }

        return $this->requestValues[$request][$namespace][$group][$key] = $load();
    }

    private function forgetRequestValues(string $namespace, array $groups): void
    {
        $request = $this->request();
        if ($request !== null && isset($this->requestValues[$request])) {
            $values = $this->requestValues[$request];
            foreach ($groups as $group) {
                unset($values[$namespace][$group]);
            }
            $this->requestValues[$request] = $values;
        }
    }

    private function request(): ?LegacyRequest
    {
        $request = app()->bound('request') ? request() : null;

        return $request instanceof LegacyRequest ? $request : null;
    }

    private function namespace(Connection $connection): string
    {
        return 'zjmf:site-data:'.sha1(serialize([
            $connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(),
            $connection->getConfig('host'), $connection->getConfig('port'), $connection->getConfig('unix_socket'),
        ]));
    }
}
