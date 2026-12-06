<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReportsController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AnnualReportsCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        DB::connection()->setTablePrefix('shd_');
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('FROM_UNIXTIME', static function ($timestamp, $format) {
                return date(strtr($format, ['%Y' => 'Y', '%c' => 'n']), (int) $timestamp);
            }, 2);
        } else {
            // The SQLite function used the application timezone; match it with native MySQL dates.
            DB::statement("SET time_zone = '+08:00'");
        }
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);

        // Keep real routes, admin.check, aggregate queries and response helpers.
        // Only unrelated legacy admin constructor hooks are omitted.
        $controller = (new \ReflectionClass(ReportsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ReportsController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_no_currencies_returns_the_empty_table_chart_and_totals_contract(): void
    {
        $this->assertEmptyAnnualReports();
    }

    public function test_currencies_without_a_default_do_not_populate_reports_from_an_arbitrary_currency(): void
    {
        $this->seedCurrencies(0);
        $this->seedAccount('CNY', '2025-01-10', 125, 25);
        $this->seedAccount('USD', '2025-02-10', 9000, 0);

        $this->assertEmptyAnnualReports();
    }

    public function test_default_currency_preserves_monthly_totals_chart_values_and_currency_fields(): void
    {
        $this->seedCurrencies();
        $this->seedAccount('CNY', '2025-01-10', 125, 25);
        $this->seedAccount('CNY', '2025-01-20', 5, 1);
        $this->seedAccount('CNY', '2025-02-10', 50, 10);
        $this->seedAccount('CNY', '2025-02-15', 9999, 0, 1);
        $this->seedAccount('USD', '2025-01-10', 9000, 0);

        $table = $this->getReadOnlyReport('/admin/year_reports?page=1&limit=10')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.year_count_num', 2);
        $this->assertEquals([
            ['date' => '2025年2月', 'income' => 50, 'expenses' => 10, 'last' => 40],
            ['date' => '2025年1月', 'income' => 130, 'expenses' => 26, 'last' => 104],
        ], $table->json('data.year_count'));

        $chart = $this->getReadOnlyReport('/admin/year_reports_chart')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.all.currency_code', 'CNY')
            ->assertJsonPath('data.all.currency_prefix', '¥')
            ->assertJsonPath('data.chart.years', ['2025年']);
        $this->assertEquals([
            'income' => 180, 'expenses' => 36, 'last' => 144,
            'currency_code' => 'CNY', 'currency_prefix' => '¥',
        ], $chart->json('data.all'));
        $this->assertEquals([
            ['year' => '2025', 'data' => [104, 40, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], 'prefix' => '¥'],
        ], $chart->json('data.chart.list'));
    }

    public function test_a_default_currency_with_no_accounts_keeps_its_existing_empty_aggregate_response(): void
    {
        $this->seedCurrencies();
        $this->getReadOnlyReport('/admin/year_reports')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['year_count' => [], 'year_count_num' => 0]);
        $this->getReadOnlyReport('/admin/year_reports_chart')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.all', [
                'income' => null, 'expenses' => null, 'last' => null,
                'currency_code' => 'CNY', 'currency_prefix' => '¥',
            ])
            ->assertJsonPath('data.chart', ['years' => [], 'list' => []]);
    }

    public function test_the_chart_includes_the_entire_last_day_leap_day_and_next_year_boundary(): void
    {
        $this->seedCurrencies();
        $this->seedAccount('CNY', '2024-02-29 00:00:00', 10, 1);
        $this->seedAccount('CNY', '2024-12-31 00:00:00', 20, 2);
        $this->seedAccount('CNY', '2024-12-31 12:00:00', 30, 3);
        $this->seedAccount('CNY', '2024-12-31 23:59:59', 40, 4);
        $this->seedAccount('CNY', '2025-01-01 00:00:00', 50, 5);

        $table = $this->getReadOnlyReport('/admin/year_reports?page=1&limit=50')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.year_count_num', 3);
        $this->assertEquals([
            ['date' => '2025年1月', 'income' => 50, 'expenses' => 5, 'last' => 45],
            ['date' => '2024年12月', 'income' => 90, 'expenses' => 9, 'last' => 81],
            ['date' => '2024年2月', 'income' => 10, 'expenses' => 1, 'last' => 9],
        ], $table->json('data.year_count'));
        $chart = $this->getReadOnlyReport('/admin/year_reports_chart')
            ->assertOk()->assertJsonPath('status', 200);
        $series = array_column($chart->json('data.chart.list'), null, 'year');
        $this->assertCount(2, $series);
        $this->assertEquals([0, 9, 0, 0, 0, 0, 0, 0, 0, 0, 0, 81], $series['2024']['data']);
        $this->assertEquals([45, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $series['2025']['data']);
        $this->assertNetTotalsMatch($table, $chart);
    }

    public function test_chart_years_only_come_from_undeleted_accounts_in_the_selected_currency(): void
    {
        $this->seedCurrencies();
        $this->seedAccount('CNY', '2025-06-10', 20, 5);
        $this->seedAccount('USD', '2010-06-10', 9000, 0);
        $this->seedAccount('CNY', '2011-06-10', 8000, 0, 1);

        $chart = $this->getReadOnlyReport('/admin/year_reports_chart')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.chart.years', ['2025年'])
            ->assertJsonCount(1, 'data.chart.list')
            ->assertJsonPath('data.chart.list.0.year', '2025');
        $this->assertEquals([0, 0, 0, 0, 0, 15, 0, 0, 0, 0, 0, 0], $chart->json('data.chart.list.0.data'));
        $table = $this->getReadOnlyReport('/admin/year_reports')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.year_count_num', 1);
        $this->assertNetTotalsMatch($table, $chart);
    }

    public function test_a_refund_only_year_is_included_and_its_negative_net_matches_the_table_and_totals(): void
    {
        $this->seedCurrencies();
        $this->seedAccount('CNY', '2024-01-10', 100, 10);
        $this->seedAccount('CNY', '2025-01-10', 0, 25, 0, 1);
        $this->seedAccount('CNY', '2026-01-10', 0, 9999, 1, 1);
        $this->seedAccount('USD', '2010-01-10', 0, 9999, 0, 1);

        $table = $this->getReadOnlyReport('/admin/year_reports')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.year_count_num', 2);
        $this->assertEquals([
            ['date' => '2025年1月', 'income' => 0, 'expenses' => 25, 'last' => -25],
            ['date' => '2024年1月', 'income' => 100, 'expenses' => 10, 'last' => 90],
        ], $table->json('data.year_count'));
        $chart = $this->getReadOnlyReport('/admin/year_reports_chart')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonCount(2, 'data.chart.years');
        $series = array_column($chart->json('data.chart.list'), null, 'year');
        $this->assertEquals([-25, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $series['2025']['data']);
        $this->assertNetTotalsMatch($table, $chart);
    }

    public function test_annual_report_routes_still_require_an_authenticated_admin(): void
    {
        foreach (['year_reports', 'year_reports_chart'] as $endpoint) {
            $this->getJson('/admin/'.$endpoint.'?ADMIN_ID=1&admin_id=1&uid=1')
                ->assertOk()->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
        }
    }

    private function assertNetTotalsMatch(TestResponse $table, TestResponse $chart): void
    {
        $seriesNet = array_sum(array_map(
            static fn (array $series) => array_sum($series['data']),
            $chart->json('data.chart.list')
        ));
        $this->assertEquals($chart->json('data.all.last'), $seriesNet);
        $this->assertEquals(array_sum(array_column($table->json('data.year_count'), 'last')), $seriesNet);
    }

    private function assertEmptyAnnualReports(): void
    {
        $this->getReadOnlyReport('/admin/year_reports')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['year_count' => [], 'year_count_num' => 0]);
        $this->getReadOnlyReport('/admin/year_reports_chart')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [
                'all' => ['income' => 0, 'expenses' => 0, 'last' => 0, 'currency_code' => '', 'currency_prefix' => ''],
                'chart' => ['years' => [], 'list' => []],
            ]);
    }

    private function getReadOnlyReport(string $url): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => 1])->getJson($url);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function seedCurrencies(int $default = 1): void
    {
        DB::table('currencies')->insert([
            ['code' => 'CNY', 'prefix' => '¥', 'default' => $default],
            ['code' => 'USD', 'prefix' => '$', 'default' => 0],
        ]);
    }

    private function seedAccount(
        string $currency, string $date, float $income, float $expense, int $deleted = 0, int $refund = 0
    ): void
    {
        DB::table('accounts')->insert([
            'currency' => $currency, 'pay_time' => strtotime($date),
            'amount_in' => $income, 'amount_out' => $expense, 'delete_time' => $deleted, 'refund' => $refund,
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('prefix');
            $table->integer('default')->default(0);
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('currency');
            $table->decimal('amount_in', 14, 4);
            $table->decimal('amount_out', 14, 4);
            $table->integer('pay_time');
            $table->integer('refund')->default(0);
            $table->integer('delete_time')->default(0);
        });
    }
}
