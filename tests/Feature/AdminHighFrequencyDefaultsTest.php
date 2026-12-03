<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigServersController;
use App\Http\Controllers\Admin\LogRecordController;
use App\Http\Controllers\Admin\OauthController;
use App\Http\Controllers\Admin\RunMapController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\UpperReachesController;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminHighFrequencyDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'user', 'configuration', 'run_croning', 'run_maping', 'host', 'products',
            'zjmf_finance_api', 'clients', 'invoices', 'orders', 'invoice_items',
            'system_message', 'servers', 'server_groups', 'upper_reaches_res', 'upper_reaches_ip', 'plugin',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'NumRecordstoDisplay', 'value' => '20'],
            ['setting' => 'domain', 'value' => 'https://fixture.example'],
        ]);

        foreach ([RunMapController::class, SaleController::class, LogRecordController::class,
            ConfigServersController::class, UpperReachesController::class, OauthController::class] as $class) {
            // Exercise actual middleware/routes/actions without unrelated legacy
            // constructor writes or remote plugin update hooks.
            $controller = $class === OauthController::class
                ? new OauthController()
                : ($class === SaleController::class
                    ? new class extends SaleController {
                        public function __construct() {}

                        public function getLaddersaleStatistics($time, $uid, $start_time = 1)
                        {
                            // Sales SQL uses a MySQL-specific alias; this regression
                            // targets optional routing parameters, not that aggregate.
                            return ['ordercount' => 0, 'ordercountun' => 0, 'ordercountsum' => 0, 'total' => 0];
                        }
                    }
                    : (new \ReflectionClass($class))->newInstanceWithoutConstructor());
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    public function test_cron_overview_defaults_to_today_and_zero_for_missing_categories(): void
    {
        DB::table('run_croning')->insert([
            ['datetime' => date('Ymd'), 'cron_type' => 1, 'unique_tab' => 'failed-today', 'status' => 0],
            ['datetime' => date('Ymd'), 'cron_type' => 1, 'unique_tab' => 'succeeded-today', 'status' => 1],
            ['datetime' => date('Ymd', strtotime('-1 day')), 'cron_type' => 2, 'unique_tab' => 'yesterday', 'status' => 0],
        ]);

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/run_cron/list')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.counts', ['all' => 2, 'fail' => 1])
            ->assertJsonPath('data.1.counts', ['all' => 0, 'fail' => 0]);
        $this->assertCount(12, $response->json('data'));
    }

    public function test_task_list_defaults_leave_status_unfiltered_and_keep_explicit_zero(): void
    {
        DB::table('run_maping')->insert([
            ['id' => 1, 'status' => 0, 'description' => 'Failed task'],
            ['id' => 2, 'status' => 1, 'description' => 'Successful task'],
        ]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/run_map/list')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2)
            ->assertJsonCount(2, 'data.list');
        $this->getJson('/admin/run_map/list?query[status]=0')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.list.0.id', 1);
    }

    public function test_sales_statistics_uses_summary_and_default_chart_period_without_optional_parameters(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/sale/sale_statistics')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('today', ['ordercount' => 0, 'ordercountun' => 0, 'ordercountsum' => 0, 'total' => 0])
            ->assertJsonPath('month.total', 0);
        $response = $this->getJson('/admin/sale/sale_statistics?type=2')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertNotEmpty($response->json('array'));
    }

    public function test_mysql_57_sales_route_runs_original_aggregates_without_optional_parameters(): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to run isolated MySQL sales default tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $username = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $username, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_sales_defaults_test_'.bin2hex(random_bytes(8));
        $connection = 'sales_defaults_mysql_test';
        $originalConnection = config('database.default');
        $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                    'username' => $username, 'password' => $password, 'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
                ],
            ]);
            $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
            foreach (['user', 'configuration', 'clients', 'invoices', 'orders', 'invoice_items', 'host', 'accounts'] as $table) {
                $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'` \(.*?^\).*?;/ms', $schema, $definition), $table);
                DB::unprepared($definition[0]);
            }
            foreach (['use_credit_limit', 'invoice_id'] as $column) {
                $this->assertSame(1, preg_match('/^ALTER TABLE `shd_invoices`\s+ADD COLUMN `'.$column.'` .*?;\h*\r?$/m', $schema, $definition), $column);
                DB::unprepared($definition[0]);
            }
            $insert = function (string $table, array $values): void {
                foreach (DB::select('SHOW COLUMNS FROM `shd_'.$table.'`') as $column) {
                    if ($column->Null === 'NO' && $column->Default === null && !str_contains($column->Extra, 'auto_increment')
                        && !array_key_exists($column->Field, $values)) {
                        $values[$column->Field] = preg_match('/^(?:tiny|small|medium|big)?int|^decimal|^float|^double/i', $column->Type)
                            ? 0 : (str_starts_with($column->Type, 'date') ? '2026-01-01' : '');
                    }
                }
                DB::table($table)->insert($values);
            };
            $insert('user', ['id' => 1, 'user_status' => 1]);
            $insert('clients', ['id' => 7, 'sale_id' => 1]);
            $insert('invoices', ['id' => 71, 'uid' => 7, 'status' => 'Paid', 'paid_time' => strtotime(date('Y-m-d').' 12:00:00')]);
            $insert('orders', ['id' => 81, 'invoiceid' => 71]);
            $insert('host', ['id' => 11, 'uid' => 7]);
            $insert('invoice_items', ['id' => 91, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 11, 'type' => 'host', 'amount' => '13.55']);
            $controller = (new \ReflectionClass(SaleController::class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
            $this->app->instance(SaleController::class, $controller);

            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/sale/sale_statistics')
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('today.ordercount', 1)
                ->assertJsonPath('today.total', 13.55)->assertJsonPath('last_month.total', 0);
            $this->assertDatabaseCount('invoice_items', 1);
        } finally {
            DB::purge($connection);
            config(['database.default' => $originalConnection]);
            $mysql->exec('DROP DATABASE `'.$database.'`');
        }
    }

    public static function oauthConfigurations(): iterable
    {
        yield 'empty JSON' => ['', ''];
        yield 'malformed JSON' => ['{', ''];
        yield 'scalar JSON' => ['"scalar"', ''];
        yield 'missing field' => ['{}', ''];
        yield 'zero configuration is preserved' => ['{"app_id":"0"}', '0'];
    }

    #[DataProvider('oauthConfigurations')]
    public function test_oauth_configuration_tolerates_empty_or_partial_json(string $configuration, string $value): void
    {
        if (!class_exists('oauth\\optional_config_oauth\\OptionalConfigOauth', false)) {
            class_alias(OptionalConfigOauthFixture::class, 'oauth\\optional_config_oauth\\OptionalConfigOauth');
        }
        DB::table('plugin')->insert([
            'name' => 'OptionalConfigOauth', 'title' => 'Optional fixture', 'module' => 'oauth', 'config' => $configuration,
        ]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth/config')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.config.0.value', $value);
    }

    public function test_message_log_defaults_include_read_and_unread_and_preserve_filters(): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'fixture-customer']);
        DB::table('system_message')->insert([
            ['id' => 1, 'uid' => 7, 'title' => 'Read notice', 'read_time' => 1],
            ['id' => 2, 'uid' => 7, 'title' => 'Unread notice', 'read_time' => 0],
        ]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/log_record/system_message_log')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2)->assertJsonCount(2, 'data.list');
        $this->getJson('/admin/log_record/system_message_log?read_type=0&keywords=Unread&username=fixture-customer&uid=7')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 1)->assertJsonPath('data.list.0.id', 2);
    }

    public function test_server_list_defaults_keep_pagination_and_filtering(): void
    {
        for ($id = 1; $id <= 22; $id++) {
            DB::table('servers')->insert(['id' => $id, 'name' => 'server-'.$id, 'server_type' => 'normal', 'gid' => $id === 1 ? 7 : 8]);
        }
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/servers_list')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 22)->assertJsonPath('data.0.id', 22);
        $this->assertCount(min(22, (int) config('limit')), $response->json('data'));
        $this->getJson('/admin/servers_list?gid=7&search=server-1&page=1&limit=1')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 1)->assertJsonPath('data.0.id', 1);
    }

    public function test_upstream_resource_list_defaults_allow_unbound_hosts_and_pagination(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'name' => 'fixture-upstream', 'type' => 'manual', 'is_resource' => 0]);
        DB::table('upper_reaches_res')->insert(['id' => 4, 'pid' => 1, 'hid' => 0]);
        foreach (['/admin/upper/upperindex', '/admin/upper/upperindex?type=all'] as $url) {
            $this->withSession(['ADMIN_ID' => 1])->getJson($url)
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', 1)
                ->assertJsonPath('data.0.id', 4)->assertJsonPath('data.0.names', '');
        }
    }
}

class OptionalConfigOauthFixture
{
    public function config(): array
    {
        return [['name' => 'app_id', 'type' => 'text', 'desc' => 'Synthetic application ID']];
    }
}
