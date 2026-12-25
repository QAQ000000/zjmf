<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AffiliateController as AdminAffiliateController;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AffiliateWithdrawalWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'affiliate_workflow_test_cookie'],
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'affiliate_is_authentication', 'value' => '0'],
            ['setting' => 'affiliate_withdraw', 'value' => '10'],
        ]);
        foreach ([7, 8] as $id) {
            DB::table('clients')->insert(['id' => $id, 'status' => 1, 'username' => 'synthetic-'.$id]);
            DB::table('affiliates')->insert(['uid' => $id, 'balance' => 100, 'withdraw_ing' => 5]);
        }
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin']);
        config(['zjmf.jwt_key' => str_repeat('withdrawal-test', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'synthetic-7'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        $this->withoutExceptionHandling();
    }

    public static function withdrawalEndpoints(): array
    {
        return ['client area' => ['/withdraw'], 'OpenAPI' => ['/openapi/affiliates/withdraw']];
    }

    public static function withdrawalRecordEndpoints(): iterable
    {
        yield 'client area' => ['/withdrawrecord', 'data', 'total'];
        yield 'OpenAPI' => ['/openapi/affiliates/withdraw_record', 'data.record', 'data.total'];
    }

    public function test_openapi_withdrawal_sort_accepts_public_and_qualified_fields_and_defaults_invalid_input(): void
    {
        DB::table('affiliates_withdraw')->insert([
            ['id' => 1, 'uid' => 7, 'num' => 20], ['id' => 2, 'uid' => 7, 'num' => 10], ['id' => 3, 'uid' => 8, 'num' => 30],
        ]);
        foreach ([['num', 'DESC', [1, 2]], ['a.num', 'asc', [2, 1]], ['id', ' ASC ', [1, 2]],
            ['missing', 'desc', [2, 1]], [['num'], ['asc'], [2, 1]], ['a.id', 'invalid', [2, 1]]] as [$order, $sort, $ids]) {
            $response = $this->getJson('/openapi/affiliates/withdraw_record?'.http_build_query(compact('order', 'sort')))
                ->assertOk()->assertJsonPath('data.total', 2);
            $this->assertSame($ids, array_column($response->json('data.record'), 'id'));
        }
    }

    #[DataProvider('withdrawalRecordEndpoints')]
    public function test_withdrawal_record_date_filters_the_list_and_total_by_withdrawal_time(
        string $endpoint,
        string $listPath,
        string $totalPath,
    ): void {
        $dayStart = strtotime('2026-04-20 00:00:00');
        $nextDayStart = strtotime('+1 day', $dayStart);
        DB::table('currencies')->insert(['id' => 1, 'suffix' => ' CNY']);
        DB::table('user')->where('id', 1)->update(['create_time' => $dayStart + 60]);
        DB::table('affiliates_withdraw')->insert([
            ['id' => 1, 'uid' => 7, 'num' => 12, 'admin_id' => 1, 'reason' => 'matching', 'create_time' => $dayStart],
            ['id' => 2, 'uid' => 7, 'num' => 12, 'admin_id' => 1, 'reason' => 'matching', 'create_time' => $nextDayStart],
            ['id' => 3, 'uid' => 8, 'num' => 12, 'admin_id' => 1, 'reason' => 'matching', 'create_time' => $dayStart],
        ]);

        foreach (['search_time', 'time'] as $parameter) {
            $response = $this->getJson($endpoint.'?keywords=matching&'.$parameter.'='.($dayStart + 3600))
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath($totalPath, 1);
            $this->assertSame([1], array_column($response->json($listPath), 'id'));
        }
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_withdrawal_freezes_only_the_authenticated_clients_commission(string $url): void
    {
        $route = Route::getRoutes()->match(\Illuminate\Http\Request::create($url, 'POST'));
        $this->assertContains('zjmf.check', $route->gatherMiddleware());
        $this->postJson($url, ['num' => '25.50', 'uid' => 8, 'admin_id' => 1])->assertOk()
            ->assertJsonPath('status', 200);
        $this->assertBalances(74.5, 30.5);
        $row = DB::table('affiliates_withdraw')->sole();
        $this->assertSame(7, $row->uid);
        $this->assertSame(25.5, (float) $row->num);
        $this->assertSame(1, $row->status);
        $this->assertSame(0, $row->type);
        $this->assertSame(1, DB::table('activity_log')->count());
        $this->assertStringContainsString('User ID:7', DB::table('activity_log')->value('description'));
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_nonpositive_and_missing_amounts_do_not_change_balances(string $url): void
    {
        foreach ([[], ['num' => 0], ['num' => -1], ['num' => 'invalid']] as $input) {
            $this->postJson($url, $input)->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertUnchanged();
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_the_existing_minimum_and_balance_rules_remain_effective(string $url): void
    {
        $this->postJson($url, ['num' => '9.99'])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '提现金额小于最低提现金额');
        $this->postJson($url, ['num' => '100.01'])->assertOk()->assertJsonPath('status', 400);
        $this->assertUnchanged();
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_real_name_requirement_is_checked_before_freezing_money(string $url): void
    {
        DB::table('configuration')->where('setting', 'affiliate_is_authentication')->update(['value' => '1']);
        $this->postJson($url, ['num' => 25])->assertOk()->assertJsonPath('status', 400);
        $this->assertUnchanged();
        DB::table('certifi_person')->insert(['auth_user_id' => 7, 'status' => 1]);
        $this->postJson($url, ['num' => 25])->assertOk()->assertJsonPath('status', 200);
        $this->assertBalances(75, 30);
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_missing_affiliate_account_returns_insufficient_balance_without_a_php_error(string $url): void
    {
        DB::table('affiliates')->where('uid', 7)->delete();
        set_error_handler(function ($severity, $message, $file, $line) {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING);
        try {
            $this->postJson($url, ['num' => 25])->assertOk()->assertJsonPath('status', 400);
        } finally {
            restore_error_handler();
        }
        $this->assertSame(0, DB::table('affiliates_withdraw')->count());
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_anonymous_requests_cannot_use_input_ids_to_withdraw(string $url): void
    {
        $this->withoutHeader('Authorization');
        $this->postJson($url, ['num' => 25, 'uid' => 7, 'admin_id' => 1, 'ADMIN_ID' => 1])->assertOk()
            ->assertJsonPath('status', 405);
        $this->assertUnchanged();
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_database_insert_failure_rolls_back_frozen_money_and_closes_transaction(string $url): void
    {
        $this->failInsert('affiliates_withdraw');
        $this->postJson($url, ['num' => 25])->assertOk()->assertJsonPath('status', 400);
        $this->assertUnchanged();
    }

    #[DataProvider('withdrawalEndpoints')]
    public function test_php_errors_after_the_balance_update_also_roll_back(string $url): void
    {
        DB::connection()->beforeExecuting(function ($query) {
            if (preg_match('/^insert into [`"]affiliates_withdraw[`"]/', $query) === 1) {
                throw new \Error('Synthetic withdrawal PHP failure');
            }
        });
        $this->postJson($url, ['num' => 25])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', 'Synthetic withdrawal PHP failure');
        $this->assertUnchanged();
    }

    public function test_admin_approval_failure_rolls_back_the_withdrawal_and_commission_totals(): void
    {
        $this->bindAdminController();
        DB::table('affiliates')->where('uid', 7)->update(['balance' => 75, 'withdraw_ing' => 30]);
        $id = DB::table('affiliates_withdraw')->insertGetId(['uid' => 7, 'num' => 25, 'status' => 1]);
        $this->failInsert('activity_log');
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/affiwithdrawsh', [
            'id' => $id, 'status' => 2, 'type' => 2,
        ])->assertOk()->assertJsonPath('status', 400);
        $row = DB::table('affiliates_withdraw')->find($id);
        $this->assertSame(1, $row->status);
        $this->assertSame(0, $row->admin_id);
        $this->assertBalances(75, 30);
        $this->assertSame(0.0, (float) DB::table('affiliates')->where('uid', 7)->value('withdrawn'));
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_rejection_restores_the_current_commission_balance_only_once(): void
    {
        $this->bindAdminController();
        DB::table('affiliates')->where('uid', 7)->update(['balance' => 85, 'withdraw_ing' => 30]);
        $id = DB::table('affiliates_withdraw')->insertGetId(['uid' => 7, 'num' => 25, 'status' => 1]);
        $review = ['id' => $id, 'status' => 3, 'reason' => 'Synthetic rejection'];

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/affiwithdrawsh', $review)
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/aff/affiwithdrawsh', $review)->assertOk()->assertJsonPath('status', 400);

        $this->assertBalances(110, 5);
        $this->assertDatabaseHas('affiliates_withdraw', ['id' => $id, 'status' => 3, 'reason' => 'Synthetic rejection']);
        $this->assertDatabaseCount('activity_log', 1);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_commission_edit_targets_the_requested_customer_and_keeps_legacy_conversions(): void
    {
        $this->bindAdminController();
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/useraffi_balance', [
            'uid' => '8', 'balance' => '37.90', 'withdrawn' => '12.75', 'admin_id' => 999,
        ])->assertOk()->assertJsonPath('status', 200);
        $mine = DB::table('affiliates')->where('uid', 7)->sole();
        $other = DB::table('affiliates')->where('uid', 8)->sole();
        $this->assertSame(100.0, (float) $mine->balance);
        $this->assertSame(0.0, (float) $mine->withdrawn);
        $this->assertSame(37.0, (float) $other->balance);
        $this->assertSame(12.75, (float) $other->withdrawn);
        $log = DB::table('activity_log')->sole();
        $this->assertSame(8, $log->uid);
        $this->assertSame(1, $log->activeid);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_commission_edit_accepts_zero_and_preserves_omitted_or_cleared_fields(): void
    {
        $this->bindAdminController();
        DB::table('affiliates')->where('uid', 7)->update(['withdrawn' => 45.5]);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/useraffi_balance', [
            'uid' => 7, 'balance' => '0',
        ])->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('affiliates')->where('uid', 7)->sole();
        $this->assertSame(0.0, (float) $row->balance);
        $this->assertSame(45.5, (float) $row->withdrawn);
        $this->postJson('/admin/aff/useraffi_balance', ['uid' => 7, 'withdrawn' => 0, 'balance' => ''])
            ->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('affiliates')->where('uid', 7)->sole();
        $this->assertSame(0.0, (float) $row->balance);
        $this->assertSame(0.0, (float) $row->withdrawn);
        $this->postJson('/admin/aff/useraffi_balance', ['uid' => 7])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(2, DB::table('activity_log')->count());
        $this->assertSame(100.0, (float) DB::table('affiliates')->where('uid', 8)->value('balance'));
    }

    public function test_admin_commission_edit_rejects_missing_accounts_without_writes(): void
    {
        $this->bindAdminController();
        foreach ([[], ['uid' => 999]] as $input) {
            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/useraffi_balance', $input + ['balance' => 25])
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertUnchanged();
    }

    public function test_admin_commission_edit_rolls_back_a_failed_audit_log(): void
    {
        $this->bindAdminController();
        $this->failInsert('activity_log');
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/useraffi_balance', [
            'uid' => 7, 'balance' => 25, 'withdrawn' => 15,
        ])->assertOk()->assertJsonPath('status', 400);
        $this->assertUnchanged();
    }

    public function test_admin_commission_edit_cannot_be_called_without_admin_login(): void
    {
        $this->bindAdminController();
        $this->postJson('/admin/aff/useraffi_balance', [
            'uid' => 7, 'balance' => 25, 'withdrawn' => 15, 'admin_id' => 1, 'ADMIN_ID' => 1,
        ])->assertOk()->assertJsonPath('status', 405);
        $this->assertUnchanged();
    }

    public function test_admin_withdrawal_labels_keep_customer_text_out_of_markup(): void
    {
        $this->bindAdminController();
        app(AdminAffiliateController::class)->user = ['id' => 1, 'is_sale' => 0];
        DB::table('clients')->where('id', 7)->update(['username' => 'Account <em>sample</em>', 'companyname' => 'A & B']);
        DB::table('affiliates_withdraw')->insert(['uid' => 7, 'num' => 25.50, 'status' => 1]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/aff/affiwithdraw_record', ['page' => 1, 'limit' => 10])
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.username', 'Account &lt;em&gt;sample&lt;/em&gt;(A &amp; B)')
            ->assertJsonPath('data.0.username_label', [
                'text' => 'Account <em>sample</em>(A & B)',
                'to' => ['path' => '/customer-view/promotion_plan', 'query' => ['id' => 7]],
            ]);
    }

    private function bindAdminController(): void
    {
        $this->withoutHeader('Authorization');
        // Preserve the actual route and AdminCheck; omit unrelated admin view hooks.
        $controller = (new \ReflectionClass(AdminAffiliateController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->lang = get_system_langs();
        $this->app->instance(AdminAffiliateController::class, $controller);
    }

    private function failInsert(string $table): void
    {
        $table = DB::getTablePrefix().$table;
        $this->rejectDatabaseWrite('synthetic_withdraw_failure', 'INSERT', $table,
            'Synthetic withdrawal insert failure');
    }

    private function assertBalances(float $balance, float $withdrawing): void
    {
        $mine = DB::table('affiliates')->where('uid', 7)->sole();
        $this->assertSame($balance, (float) $mine->balance);
        $this->assertSame($withdrawing, (float) $mine->withdraw_ing);
        $other = DB::table('affiliates')->where('uid', 8)->sole();
        $this->assertSame(100.0, (float) $other->balance);
        $this->assertSame(5.0, (float) $other->withdraw_ing);
    }

    private function assertUnchanged(): void
    {
        $this->assertBalances(100, 5);
        $this->assertSame(0, DB::table('affiliates_withdraw')->count());
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->string('username');
            $table->string('companyname')->default('');
            $table->integer('currency')->default(1);
            $table->decimal('credit', 12, 2)->default(0);
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('suffix');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            $table->string('user_nickname')->default('');
            $table->integer('create_time')->default(0);
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('affiliates', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            foreach (['balance', 'withdraw_ing', 'withdrawn'] as $field) {
                $table->decimal($field, 12, 2)->default(0);
            }
            $table->integer('updated_time')->default(0);
        });
        Schema::create('affiliates_withdraw', function (Blueprint $table) {
            $table->increments('id');
            foreach (['uid', 'type', 'status', 'admin_id', 'create_time', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->decimal('num', 12, 2);
            $table->string('reason')->default('');
        });
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
