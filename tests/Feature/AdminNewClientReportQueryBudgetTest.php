<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReportsController;
use App\Services\Admin\Reports\NewClientStatistics;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\LegacyNewClientReport;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminNewClientReportQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL database.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'orders', 'invoices', 'ticket', 'cancel_requests',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $controller = $this->controller(ReportsController::class);
        $this->app->instance(ReportsController::class, $controller);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public static function months(): array
    {
        return [
            '28 days' => ['2026', '02', 28],
            '29 days' => ['2024', '2', 29],
            '30 days' => ['2026', '04', 30],
            '31 days' => ['2026', '01', 31],
        ];
    }

    #[DataProvider('months')]
    public function test_month_length_and_record_count_do_not_change_the_query_budget(string $year, string $month, int $days): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            foreach (['clients', 'orders', 'invoices', 'ticket', 'cancel_requests'] as $table) {
                DB::table($table)->delete();
            }
            foreach (range(1, $size) as $id) {
                $time = strtotime($year.'-'.$month.'-'.(($id - 1) % $days + 1).' 12:34:56');
                DB::table('clients')->insert(['id' => $id, 'create_time' => $time, 'status' => 1]);
                DB::table('invoices')->insert(['id' => $id, 'status' => 'Active']);
                DB::table('orders')->insert(['id' => $id, 'invoiceid' => $id, 'create_time' => $time, 'delete_time' => 0]);
                DB::table('ticket')->insert(['id' => $id, 'status' => 2, 'create_time' => $time]);
                DB::table('cancel_requests')->insert(['id' => $id, 'create_time' => $time]);
            }
            [$response, $queries] = $this->measure(['year' => $year, 'month' => $month]);
            $counts[] = count($queries);
            $data = $response['data'];
            $this->assertCount($days, $data['client_data']);
            $this->assertSame($month.'月1日', $data['client_data'][0]['day_string']);
            foreach (['new_clients_count', 'new_order_count', 'complete_order_count', 'new_ticket_count',
                'reply_ticket_count', 'cancel_requests_count'] as $key) {
                $this->assertSame($size, array_sum(array_column($data['client_data'], $key)), $key);
            }
            $this->assertCount(7, $queries);
            $this->assertCount(1, $this->reads($queries, 'orders'));
            $this->assertCount(1, $this->reads($queries, 'ticket'));
            $this->assertSame($this->legacy(), $response);
        }
        $this->assertCount(1, array_unique($counts));
    }

    public function test_status_filters_deleted_records_and_daily_edges_match_the_old_response(): void
    {
        $start = strtotime('2024-02-01 00:00:00');
        $last = strtotime('2024-02-29 23:59:59');
        $times = [$start - 1, $start, $start + 86399, $start + 86400, $last, $last + 1];
        foreach ($times as $index => $time) {
            $id = $index + 1;
            DB::table('clients')->insert(['id' => $id, 'create_time' => $time, 'status' => 1]);
            DB::table('ticket')->insert(['id' => $id, 'create_time' => $time, 'status' => $index % 2 + 1]);
            DB::table('cancel_requests')->insert(['id' => $id, 'create_time' => $time]);
        }
        DB::table('clients')->insert(['id' => 50, 'status' => 0, 'create_time' => $start]);
        DB::table('invoices')->insert([
            ['id' => 1, 'status' => 'Active', 'delete_time' => 1],
            ['id' => 2, 'status' => 'Paid', 'delete_time' => 0],
            ['id' => 3, 'status' => 'Unpaid', 'delete_time' => 0],
        ]);
        DB::table('orders')->insert([
            ['id' => 1, 'invoiceid' => 1, 'create_time' => $start, 'delete_time' => 0],
            ['id' => 2, 'invoiceid' => 2, 'create_time' => $start, 'delete_time' => 0],
            ['id' => 3, 'invoiceid' => 3, 'create_time' => $start, 'delete_time' => 0],
            ['id' => 4, 'invoiceid' => 999, 'create_time' => $start, 'delete_time' => 0],
            ['id' => 5, 'invoiceid' => 1, 'create_time' => $start, 'delete_time' => 1],
            ['id' => 6, 'invoiceid' => 1, 'create_time' => $start - 1, 'delete_time' => 0],
            ['id' => 7, 'invoiceid' => 1, 'create_time' => $last, 'delete_time' => 0],
            ['id' => 8, 'invoiceid' => 1, 'create_time' => $last + 1, 'delete_time' => 0],
        ]);
        [$response] = $this->measure(['year' => '2024', 'month' => '02']);
        $this->assertSame($this->legacy(), $response);
        $rows = $response['data']['client_data'];
        $this->assertSame(['day_string' => '02月1日', 'new_clients_count' => 2, 'new_order_count' => 4,
            'complete_order_count' => 1, 'new_ticket_count' => 2, 'reply_ticket_count' => 1, 'cancel_requests_count' => 2], $rows[0]);
        $this->assertSame(1, $rows[1]['new_clients_count']);
        $this->assertSame(1, $rows[28]['new_clients_count']);
        $this->assertSame(1, $rows[28]['complete_order_count']);
    }

    public function test_php_day_ranges_are_preserved_when_mysql_timezone_differs_including_dst(): void
    {
        DB::statement("SET time_zone = '+00:00'");
        foreach (['Asia/Shanghai' => ['2024', '02', 29], 'America/New_York' => ['2024', '03', 31]] as $timezone => [$year, $month, $days]) {
            date_default_timezone_set($timezone);
            foreach (['clients', 'ticket', 'cancel_requests', 'orders', 'invoices'] as $table) {
                DB::table($table)->delete();
            }
            foreach (range(1, $days) as $day) {
                $time = strtotime($year.'-'.$month.'-'.$day.' 00:00:00');
                DB::table('clients')->insert(['id' => $day, 'status' => 1, 'create_time' => $time]);
                DB::table('ticket')->insert(['id' => $day, 'status' => 2, 'create_time' => $time]);
            }
            [$response] = $this->measure(['year' => $year, 'month' => $month]);
            $this->assertSame($this->legacy(), $response);
            $this->assertSame(array_fill(0, $days, 1), array_column($response['data']['client_data'], 'new_clients_count'));
        }
    }

    public function test_missing_and_zero_month_parameters_keep_current_month_defaults(): void
    {
        DB::table('clients')->insert(['id' => 1, 'status' => 1, 'create_time' => time()]);
        foreach ([[], ['year' => '0', 'month' => '0']] as $params) {
            [$response] = $this->measure($params);
            $this->assertSame($this->legacy(), $response);
            $this->assertSame(date('m').'月1日', $response['data']['client_data'][0]['day_string']);
            $this->assertSame(1, array_sum(array_column($response['data']['client_data'], 'new_clients_count')));
        }
    }

    public function test_empty_history_and_an_unpopulated_month_keep_zero_days_and_year_types(): void
    {
        [$empty] = $this->measure(['year' => '2024', 'month' => '02']);
        $this->assertSame($this->legacy(), $empty);
        $this->assertSame([['label' => date('Y').'年', 'value' => date('Y')]], $empty['data']['new_client_years_group']);
        DB::table('clients')->insert(['id' => 1, 'status' => 1, 'create_time' => strtotime('2024-07-02')]);
        [$response] = $this->measure(['year' => '2024', 'month' => '02']);
        $this->assertSame($this->legacy(), $response);
        $this->assertSame('2024', $response['data']['new_client_years_group'][0]['value']);
        $this->assertSame(array_fill(0, 29, 0), array_column($response['data']['client_data'], 'new_clients_count'));
    }

    public function test_request_identity_fields_cannot_authorize_the_admin_report(): void
    {
        $this->getJson('/admin/new_client?ADMIN_ID=1&admin_id=1&uid=1')->assertOk()
            ->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/new_client')->assertOk()
            ->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
    }

    public function test_core_service_budget_is_five_queries_without_request_metadata(): void
    {
        DB::flushQueryLog(); DB::enableQueryLog();
        $this->measuring = true;
        try {
            $data = app(NewClientStatistics::class)->read(['year' => '2026', 'month' => '01']);
            $this->assertCount(31, $data['client_data']);
            $this->assertCount(5, DB::getQueryLog());
        } finally {
            $this->measuring = false; DB::disableQueryLog();
        }
    }

    private function measure(array $params): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog(); DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/new_client?'.http_build_query($params))
                ->assertOk()->assertJsonPath('status', 200)->json();
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false; DB::disableQueryLog();
        }
    }

    private function legacy(): array
    {
        return json_decode($this->controller(LegacyNewClientReport::class)->getNewClientStatistics()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        return $controller;
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/is', $query['query']) === 1));
    }
}
