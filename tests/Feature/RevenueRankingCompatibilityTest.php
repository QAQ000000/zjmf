<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReportsController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use think\Request as ThinkRequest;

class RevenueRankingCompatibilityTest extends TestCase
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
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('currencies')->insert([
            ['code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1],
            ['code' => 'USD', 'prefix' => '$', 'suffix' => 'USD', 'default' => 0],
        ]);

        // Keep the real route, admin.check, query bridge and response helper.
        // Only the unrelated legacy admin constructor is omitted.
        $controller = (new \ReflectionClass(ReportsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ReportsController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_an_empty_ranking_returns_an_array_for_the_frontend_length_check(): void
    {
        $this->getReadOnlyRanking()->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [])->assertJsonPath('currency_code', 'CNY')
            ->assertJsonPath('currencies', [
                ['code' => 'CNY', 'prefix' => '￥', 'suffix' => '元'],
                ['code' => 'USD', 'prefix' => '$', 'suffix' => 'USD'],
            ]);
    }

    public function test_inactive_clients_deleted_accounts_and_clients_without_accounts_produce_an_empty_ranking(): void
    {
        $this->seedClient(11, 0);
        $this->seedClient(12);
        $this->seedClient(13);
        $this->seedAccount(11, 100, 0);
        $this->seedAccount(12, 200, 0, 'CNY', 1);

        $this->getReadOnlyRanking()->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', []);
    }

    public function test_valid_accounts_are_aggregated_rounded_and_ranked_by_net_income_with_a_top_ten_limit(): void
    {
        // The largest gross income and expense must not become the first row.
        $this->seedClient(11);
        $this->seedAccount(11, 1000, 995);
        $this->seedClient(12);
        $this->seedAccount(12, 100.126, 30.122);
        $this->seedAccount(12, 20.108, 5.115);
        $this->seedAccount(12, 9999, 0, 'CNY', 1);
        // A huge foreign-currency amount cannot displace a CNY row.
        $this->seedClient(23);
        $this->seedAccount(23, 99999, 0, 'USD');
        for ($id = 13; $id <= 22; $id++) {
            $this->seedClient($id);
            $net = 80 - ($id - 13) * 10;
            $this->seedAccount($id, max(0, $net), max(0, -$net));
        }

        $response = $this->getReadOnlyRanking()->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(10, 'data');
        $rows = $response->json('data');
        $this->assertSame([12, 13, 14, 15, 16, 17, 18, 19, 20, 11], array_column($rows, 'id'));
        $first = $rows[0];
        $this->assertSame('Synthetic client 12', $first['username']);
        $this->assertSame('Synthetic company 12', $first['companyname']);
        $this->assertSame(120.23, $first['income_sum']);
        $this->assertSame(35.24, $first['expense_sum']);
        $this->assertSame(84.99, $first['last']);
        $this->assertSame('￥', $first['prefix']);
        $this->assertSame('元', $first['suffix']);
        $this->assertEquals(5, $rows[9]['last']);
        $this->assertSame('￥', $rows[9]['prefix']);
        $this->assertSame('元', $rows[9]['suffix']);
        foreach ($rows as $row) {
            $this->assertEqualsCanonicalizing(
                ['id', 'username', 'companyname', 'income_sum', 'expense_sum', 'prefix', 'suffix', 'last'],
                array_keys($row)
            );
            foreach (['income_sum', 'expense_sum', 'last'] as $amount) {
                $this->assertTrue(is_int($row[$amount]) || is_float($row[$amount]));
            }
        }
    }

    public function test_currencies_are_never_added_or_ranked_together_for_the_same_client(): void
    {
        $this->seedClient(11);
        $this->seedClient(12);
        $this->seedAccount(11, 100, 10, 'CNY');
        $this->seedAccount(11, 100, 20, 'USD');
        $this->seedAccount(12, 50, 0, 'CNY');
        $this->seedAccount(12, 200, 0, 'USD');

        $cny = $this->getReadOnlyRanking()->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', 'CNY')->assertJsonCount(2, 'data');
        $this->assertSame([11, 12], array_column($cny->json('data'), 'id'));
        $this->assertEquals([90, 50], array_column($cny->json('data'), 'last'));
        $this->assertEquals([100, 50], array_column($cny->json('data'), 'income_sum'));
        $this->assertSame(['￥', '￥'], array_column($cny->json('data'), 'prefix'));

        $usd = $this->getReadOnlyRanking('USD')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', 'USD')->assertJsonCount(2, 'data');
        $this->assertSame([12, 11], array_column($usd->json('data'), 'id'));
        $this->assertEquals([200, 80], array_column($usd->json('data'), 'last'));
        $this->assertEquals([200, 100], array_column($usd->json('data'), 'income_sum'));
        $this->assertSame(['USD', 'USD'], array_column($usd->json('data'), 'suffix'));
    }

    public function test_each_currency_has_its_own_top_ten_and_a_configured_empty_currency_can_be_selected(): void
    {
        for ($id = 11; $id <= 22; $id++) {
            $this->seedClient($id);
            $this->seedAccount($id, 1000 - $id, 0, 'CNY');
            $this->seedAccount($id, $id, 0, 'USD');
        }

        $cny = $this->getReadOnlyRanking('CNY')->assertJsonCount(10, 'data');
        $usd = $this->getReadOnlyRanking('USD')->assertJsonCount(10, 'data');
        $this->assertSame(range(11, 20), array_column($cny->json('data'), 'id'));
        $this->assertSame(range(22, 13), array_column($usd->json('data'), 'id'));

        DB::table('accounts')->where('currency', 'USD')->delete();
        $this->getReadOnlyRanking('USD')->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', 'USD')->assertJsonPath('data', []);
    }

    public function test_without_a_default_the_first_actual_currency_is_selected_and_old_unconfigured_currencies_remain_visible(): void
    {
        DB::table('currencies')->update(['default' => 0]);
        $this->seedClient(11);
        $this->seedClient(12, 0);
        $this->seedAccount(11, 100, 0, 'USD');
        $this->seedAccount(11, 50, 5, 'JPY');
        $this->seedAccount(11, 9999, 0, 'ZZZ', 1);
        $this->seedAccount(12, 9999, 0, 'AAA');

        $this->getReadOnlyRanking()->assertJsonPath('currency_code', 'JPY')
            ->assertJsonPath('data.0.last', 45)->assertJsonPath('data.0.prefix', '')
            ->assertJsonPath('currencies', [
                ['code' => 'CNY', 'prefix' => '￥', 'suffix' => '元'],
                ['code' => 'USD', 'prefix' => '$', 'suffix' => 'USD'],
                ['code' => 'JPY', 'prefix' => '', 'suffix' => ''],
            ]);
        $this->getReadOnlyRanking('USD')->assertJsonPath('data.0.last', 100);

        DB::table('currencies')->delete();
        $this->getReadOnlyRanking('USD')->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', 'USD')->assertJsonPath('data.0.prefix', '')
            ->assertJsonPath('data.0.suffix', '')->assertJsonPath('data.0.last', 100);
    }

    public function test_no_default_or_no_currencies_and_no_accounts_have_explicit_empty_responses(): void
    {
        DB::table('currencies')->update(['default' => 0]);
        $this->getReadOnlyRanking()->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', 'CNY')->assertJsonPath('data', []);

        DB::table('currencies')->delete();
        $this->getReadOnlyRanking()->assertJsonPath('status', 200)
            ->assertJsonPath('currency_code', '')->assertJsonPath('currencies', [])
            ->assertJsonPath('data', []);
    }

    public function test_unknown_or_malformed_currency_is_rejected_instead_of_falling_back_to_mixed_ranking(): void
    {
        $this->seedClient(11);
        $this->seedAccount(11, 100, 0);
        $this->getReadOnlyRanking('EUR')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('data', []);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/forward_client?currency[]=CNY')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data', []);
    }

    public function test_an_unauthenticated_request_cannot_forge_admin_identity_in_query_parameters(): void
    {
        $this->getJson('/admin/forward_client?ADMIN_ID=1&admin_id=1&uid=1')
            ->assertOk()->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
    }

    private function getReadOnlyRanking(?string $currency = null): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $url = '/admin/forward_client'.($currency === null ? '' : '?'.http_build_query(['currency' => $currency]));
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

    private function seedClient(int $id, int $status = 1): void
    {
        DB::table('clients')->insert([
            'id' => $id, 'status' => $status,
            'username' => 'Synthetic client '.$id, 'companyname' => 'Synthetic company '.$id,
        ]);
    }

    private function seedAccount(
        int $uid, float $income, float $expense, string $currency = 'CNY', int $deleted = 0
    ): void {
        DB::table('accounts')->insert([
            'uid' => $uid, 'amount_in' => $income, 'amount_out' => $expense,
            'currency' => $currency, 'delete_time' => $deleted,
        ]);
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('username');
            $table->string('companyname');
            $table->integer('status')->default(1);
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->decimal('amount_in', 14, 4);
            $table->decimal('amount_out', 14, 4);
            $table->string('currency');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('prefix');
            $table->string('suffix');
            $table->integer('default')->default(0);
        });
    }
}
