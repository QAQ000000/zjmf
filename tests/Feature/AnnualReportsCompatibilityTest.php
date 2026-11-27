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
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        DB::connection()->setTablePrefix('shd_');
        DB::connection()->getPdo()->sqliteCreateFunction('FROM_UNIXTIME', static function ($timestamp, $format) {
            return date(strtr($format, ['%Y' => 'Y', '%c' => 'n']), (int) $timestamp);
        }, 2);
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

    private function seedAccount(string $currency, string $date, float $income, float $expense, int $deleted = 0): void
    {
        DB::table('accounts')->insert([
            'currency' => $currency, 'pay_time' => strtotime($date),
            'amount_in' => $income, 'amount_out' => $expense, 'delete_time' => $deleted,
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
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
