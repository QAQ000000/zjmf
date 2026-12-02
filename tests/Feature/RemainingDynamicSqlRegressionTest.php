<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\IndexController;
use App\Http\Controllers\Admin\LogRecordController;
use App\Http\Controllers\Home\RecordLogController;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class RemainingDynamicSqlRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
    }

    public static function globalSearchQueries(): array
    {
        return [
            'clients' => ['searchClients_left', 'cli.username', 1],
            'products' => ['searchProducts_left', 'h.domain', 1],
            'orders' => ['searchOrders_left', 'c.username', 1],
            'invoices' => ['searchInvoice_left', 'c.username', 1],
            'tickets' => ['searchTickets_left', 'a.title', 1],
            'order post page' => ['searchOrderspost_left', 'c.username', 1],
        ];
    }

    #[DataProvider('globalSearchQueries')]
    public function test_global_search_binds_quotes_and_sql_like_text_in_ranking_and_filters(
        string $method, string $field, int $occurrence
    ): void {
        $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
        $controller->getUserCtol = (object) ['user' => ['id' => 1]];
        $value = "O'Reilly'); SELECT 1; --";
        $seen = 0;
        $query = $this->captureQuery(
            fn () => (new \ReflectionMethod($controller, $method))->invoke($controller, $value, [$field], 1, 1, 10),
            static function (string $sql) use (&$seen, $occurrence): bool {
                return str_contains($sql, 'substring_index(') && ++$seen === $occurrence;
            }
        );

        $this->assertStringContainsString('substring_index('.$field.',?,1)', $query['sql']);
        $this->assertStringNotContainsString($value, $query['sql']);
        $this->assertSame($value, $query['bindings'][0]);
        $this->assertContains('%'.$value.'%', $query['bindings']);
    }

    public function test_advanced_order_total_binds_the_same_search_value_as_the_page(): void
    {
        $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
        $controller->getUserCtol = (object) ['user' => ['id' => 1]];
        DB::statement('CREATE TABLE orders (id INTEGER, uid INTEGER, invoiceid INTEGER, amount NUMERIC, delete_time INTEGER, create_time INTEGER)');
        DB::statement('CREATE TABLE clients (id INTEGER, username TEXT, currency INTEGER, sale_id INTEGER)');
        foreach (['currencies', 'user', 'invoices'] as $table) {
            DB::statement('CREATE TABLE '.$table.' (id INTEGER, prefix TEXT, suffix TEXT)');
        }
        DB::connection()->getPdo()->sqliteCreateFunction('substring_index', static fn ($value) => $value, 3);
        $value = "O'Reilly'); SELECT 1; --";
        $query = $this->captureQuery(
            fn () => (new \ReflectionMethod($controller, 'searchOrderspost_left'))
                ->invoke($controller, $value, ['c.username'], 1, 1, 10),
            static fn (string $sql): bool => str_contains($sql, 'SUM(o.amount)')
        );

        $this->assertStringNotContainsString($value, $query['sql']);
        $this->assertSame([0, '%'.$value.'%'], $query['bindings']);
    }

    public function test_bound_projection_keeps_select_and_where_bindings_separate_in_count_queries(): void
    {
        $query = ThinkDbBridge::name('clients')
            ->fieldRaw('LENGTH(substring_index(username,?,1)) as rank', ["O'Reilly"])
            ->where('username', 'like', "%O'Reilly%");
        $this->assertSame(["O'Reilly", "%O'Reilly%"], $query->getBuilder()->getBindings());

        $count = $this->captureQuery(fn () => $query->count(), static fn (string $sql): bool => true);
        $this->assertStringNotContainsString('substring_index', $count['sql']);
        $this->assertSame(["%O'Reilly%"], $count['bindings']);
    }

    public function test_product_multiselect_search_keeps_its_in_filter_and_binds_a_scalar_ranking_value(): void
    {
        $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
        $controller->getUserCtol = (object) ['user' => ['id' => 1]];
        $query = $this->captureQuery(
            fn () => (new \ReflectionMethod($controller, 'searchProducts_left'))
                ->invoke($controller, ['monthly', 'annually'], ['h.billingcycle'], 2, 1, 10),
            static fn (string $sql): bool => str_contains($sql, 'substring_index(')
        );
        $this->assertSame(['monthly,annually', 0, 'Immediate', 'Endofbilling', 0, 2, 'monthly', 'annually'], $query['bindings']);
        $this->assertStringContainsString('in (?, ?)', $query['sql']);
    }

    public function test_mysql_compilation_keeps_projection_values_out_of_sql_without_connecting(): void
    {
        $connection = new \Illuminate\Database\MySqlConnection(static function () {
            throw new \LogicException('This compilation test must never connect to a database.');
        });
        $reflection = new \ReflectionClass(\App\Support\ThinkQueryBuilder::class);
        $query = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('table')->setValue($query, 'clients');
        $reflection->getProperty('query')->setValue($query, $connection->query()->from('clients'));
        $value = "O'Reilly";
        $query->fieldRaw('LENGTH(substring_index(username,?,1)) as order1', [$value])
            ->where('username', 'like', '%'.$value.'%')->order('order1', 'asc');

        $this->assertSame(
            'select LENGTH(substring_index(username,?,1)) as order1 from `clients` where `username` like ? order by `order1` asc',
            $query->getBuilder()->toSql()
        );
        $this->assertSame([$value, '%'.$value.'%'], $query->getBuilder()->getBindings());
    }

    public static function logActions(): array
    {
        return [
            'admin system' => [LogRecordController::class, 'getSystemLog', 'user', 'user', 'id'],
            'admin cron' => [LogRecordController::class, 'getCronSystemLog', 'create_time', 'create_time', 'id'],
            'admin login' => [LogRecordController::class, 'getAdminLog', 'lastvisit', 'lastvisit', 'id'],
            'admin notify' => [LogRecordController::class, 'getNotifyLog', 'type', 'type', 'id'],
            'admin email' => [LogRecordController::class, 'getEmailLog', 'username', 'b.username', 'a.id'],
            'admin sms' => [LogRecordController::class, 'getSmsLog', 'phone', 'a.phone', 'a.id'],
            'admin customer sms' => [LogRecordController::class, 'getSmsLogM', 'phone_code', 'a.phone_code', 'a.id'],
            'admin system message' => [LogRecordController::class, 'getSystemMessageLog', 'title', 'sm.title', 'sm.id'],
            'admin api' => [LogRecordController::class, 'getApiLog', 'username', 'b.username', 'a.id'],
            'home account' => [RecordLogController::class, 'getUserLogs', 'description', 'description', 'id'],
            'home host' => [RecordLogController::class, 'getUserLogDcs', 'create_time', 'create_time', 'id'],
        ];
    }

    #[DataProvider('logActions')]
    public function test_log_actions_allow_published_columns_and_reject_sql_sort_expressions(
        string $class, string $method, string $publicField, string $column, string $default
    ): void {
        foreach ([
            ['orderby' => $publicField, 'sorting' => 'ASC', 'expected' => $column.' asc'],
            ['orderby' => 'id DESC --', 'sorting' => 'DESC, (SELECT 1)', 'expected' => $default.' desc'],
            ['orderby' => ['id'], 'sorting' => ['desc'], 'expected' => $default.' desc'],
        ] as $sort) {
            $requestClass = new class extends Request {
                public int $uid = 7;
            };
            $request = $requestClass::create('/sql-regression', 'GET', $sort + [
                'page' => 1, 'limit' => 10, 'uid' => 7, 'hid' => 41,
                'keywords' => '', 'username' => '',
                'search_time' => $method === 'getSystemMessageLog' ? [0, 0] : 0, 'read_type' => -1,
            ]);
            $request->attributes->set('uid', 7);
            $this->app->instance('request', $request);
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($controller, new ThinkRequest());

            $query = $this->captureQuery(
                fn () => $controller->{$method}(new ThinkRequest()),
                static fn (string $sql): bool => str_contains($sql, 'order by')
            );
            $sql = str_replace(['`', '"'], '', $query['sql']);
            $this->assertStringContainsString('order by '.$sort['expected'], $sql);
            $this->assertStringNotContainsString('--', $sql);
            $this->assertStringNotContainsString('(SELECT 1)', $sql);
        }
    }

    /** Compile the real action's queries in pretend mode; stop before result formatting. */
    private function captureQuery(callable $action, callable $matches): array
    {
        $captured = null;
        $active = true;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, $connection) use ($matches, &$captured, &$active): void {
            if (!$active) {
                return;
            }
            $this->assertTrue($connection->pretending());
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($sql));
            if ($matches($sql)) {
                $captured = ['sql' => $sql, 'bindings' => $bindings];
                throw new \LogicException('sql-regression-query-captured');
            }
        });
        try {
            DB::connection()->pretend(fn () => $action());
        } catch (\LogicException $exception) {
            $this->assertSame('sql-regression-query-captured', $exception->getMessage());
        } finally {
            $active = false;
        }
        $this->assertNotNull($captured, 'The action did not compile the expected query.');

        return $captured;
    }
}
