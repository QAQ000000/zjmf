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
            ['code' => 'CNY', 'prefix' => '￥', 'suffix' => '元'],
            ['code' => 'USD', 'prefix' => '$', 'suffix' => 'USD'],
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
            ->assertJsonPath('data', []);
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
        $this->seedAccount(12, 100.126, 30.122, 'USD');
        $this->seedAccount(12, 20.108, 5.115, 'USD');
        $this->seedAccount(12, 9999, 0, 'USD', 1);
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
        $this->assertSame('$', $first['prefix']);
        $this->assertSame('USD', $first['suffix']);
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

    public function test_an_unauthenticated_request_cannot_forge_admin_identity_in_query_parameters(): void
    {
        $this->getJson('/admin/forward_client?ADMIN_ID=1&admin_id=1&uid=1')
            ->assertOk()->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
    }

    private function getReadOnlyRanking(): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/forward_client');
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
        });
    }
}
