<?php

namespace Tests\Feature;

use App\Services\Logic\Currencies;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class SiteMetadataQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    public function test_admin_bootstrap_batches_menu_rules_and_observes_new_grants_and_account_status(): void
    {
        $this->createProductEditTables(['configuration', 'plugin', 'user', 'user_token', 'role', 'role_user', 'auth_access', 'auth_rule']);
        $this->createOptions();
        DB::table('user')->insert([
            'id' => 9, 'user_login' => 'restricted', 'user_status' => 1, 'last_login_time' => time(), 'language' => 'EN',
        ]);
        DB::table('user_token')->insert(['user_id' => 9, 'device_type' => 'web', 'token' => 'session-token']);
        DB::table('role')->insert(['id' => 3, 'status' => 1, 'auth_role' => implode(',', range(1, 22))]);
        DB::table('role_user')->insert(['user_id' => 9, 'role_id' => 3]);
        foreach (range(1, 23) as $id) {
            DB::table('auth_rule')->insert([
                'id' => $id, 'pid' => $id <= 2 ? 0 : ($id === 23 ? 2 : 1),
                'title' => 'Menu '.$id, 'is_display' => 1,
            ]);
            if ($id !== 23) {
                DB::table('auth_access')->insert(['role_id' => 3, 'rule_id' => $id, 'type' => 'admin_url']);
            }
        }

        $this->withSession(['ADMIN_ID' => 9, 'token' => 'session-token']);
        DB::enableQueryLog();
        $first = $this->adminBootstrap()->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.admin', 'restricted')->assertJsonCount(1, 'data.rule')
            ->assertJsonCount(20, 'data.rule.0.list');
        $this->assertSame(range(3, 22), array_column($first->json('data.rule.0.list'), 'id'));
        $this->assertSame(1, $this->queriesFor('user_token'));
        $this->assertSame(1, $this->queriesFor('auth_rule'));
        $this->assertLessThanOrEqual(3, $this->queriesFor('user'));
        $this->assertLessThanOrEqual(14, count(DB::getQueryLog()));

        DB::flushQueryLog();
        $this->adminBootstrap()->assertJsonPath('data.rule', $first->json('data.rule'));
        $this->assertSame(0, $this->queriesFor('auth_rule'));
        $this->assertSame(0, $this->queriesFor('plugin'));

        DB::table('auth_access')->where('role_id', 3)->where('rule_id', 3)->delete();
        DB::table('auth_rule')->where('id', 4)->update(['title' => 'Updated']);
        $this->adminBootstrap()->assertJsonCount(19, 'data.rule.0.list')
            ->assertJsonPath('data.rule.0.list.0.title', 'Updated');

        DB::table('role')->insert(['id' => 4, 'status' => 1, 'auth_role' => '2,23']);
        DB::table('auth_access')->insert([
            ['role_id' => 4, 'rule_id' => 2, 'type' => 'admin_url'],
            ['role_id' => 4, 'rule_id' => 23, 'type' => 'admin_url'],
        ]);
        DB::table('role_user')->where('user_id', 9)->update(['role_id' => 4]);
        $this->adminBootstrap()->assertJsonPath('data.rule.0.id', 2)
            ->assertJsonPath('data.rule.0.list.0.id', 23);

        DB::table('user')->where('id', 9)->update(['user_status' => 0]);
        $this->adminBootstrap()->assertJsonPath('status', 405)->assertSessionMissing('ADMIN_ID');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_customer_lists_reuse_public_dictionaries_and_keep_each_accounts_data_separate(): void
    {
        $tables = ['configuration', 'clients', 'currencies', 'plugin', 'hook_plugin', 'invoices', 'invoice_items',
            'host', 'products', 'ticket', 'ticket_department', 'ticket_status'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        $this->createOptions();
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1], ['id' => 8, 'status' => 1, 'currency' => 2],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'default' => 0],
        ]);
        DB::table('plugin')->insert([
            'name' => 'FixturePay', 'status' => 1, 'module' => 'gateways', 'title' => 'First label',
        ]);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support']);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open']);
        DB::table('invoices')->insert([
            ['id' => 10, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment' => 'FixturePay'],
            ['id' => 11, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment' => 'FixturePay'],
            ['id' => 12, 'uid' => 7, 'type' => 'product', 'status' => 'Cancelled', 'payment' => 'FixturePay'],
            ['id' => 20, 'uid' => 8, 'type' => 'product', 'status' => 'Unpaid', 'payment' => 'FixturePay'],
        ]);
        foreach ([10, 10, 12, 20] as $invoiceId) {
            DB::table('invoice_items')->insert(['invoice_id' => $invoiceId]);
        }
        DB::table('ticket')->insert(['id' => 30, 'uid' => 7, 'dptid' => 1, 'status' => 1, 'token' => 'private']);
        $headers = static fn (int $id): array => ['Authorization' => 'Bearer '.createJwt(['id' => $id])];
        $first = $headers(7);
        $second = $headers(8);

        DB::enableQueryLog();
        $route = '/get_invoices?page=1&limit=20&order=paid_time';
        $this->getJson($route, $first)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.currency.code', 'CNY')
            ->assertJsonCount(1, 'data.invoices')->assertJsonPath('data.invoices.0.id', 10)
            ->assertJsonPath('data.invoices.0.payment_zh', 'First label')
            ->assertContent(json_encode([
                'status' => 200,
                'msg' => '请求成功',
                'data' => [
                    'currency' => ['id' => 1, 'code' => 'CNY', 'prefix' => '', 'suffix' => ''],
                    'total' => 1,
                    'invoices' => [[
                        'id' => 10, 'invoice_num' => null, 'subtotal' => 0, 'type' => 'product',
                        'paid_time' => 0, 'due_time' => 0, 'status' => 'Unpaid', 'use_credit_limit' => 0,
                        'sub' => 0, 'payment' => 'FixturePay', 'status_zh' => ['name' => '未支付', 'color' => '#FF0000'],
                        'payment_zh' => 'First label', 'type_zh' => '产品', 'credit' => 0,
                    ]],
                ],
                'is_aff' => null,
            ], JSON_THROW_ON_ERROR));
        $this->assertSame(1, $this->queriesFor('clients', 'shd_'));
        $this->assertSame(1, $this->queriesFor('currencies', 'shd_'));
        $this->assertSame(1, $this->queriesFor('plugin', 'shd_'));

        $this->getJson('/get_gateways', $first)->assertOk()->assertContent(json_encode([
            'status' => 200,
            'data' => [[
                'id' => 1, 'name' => 'FixturePay', 'title' => 'First label', 'status' => 1,
                'module' => 'gateways', 'url' => 'upload/pay/FixturePay.png', 'author_url' => '',
            ]],
            'msg' => '请求成功',
            'is_aff' => null,
        ], JSON_THROW_ON_ERROR));

        DB::flushQueryLog();
        $this->getJson($route, $second)->assertJsonPath('data.currency.code', 'USD')
            ->assertJsonPath('data.invoices.0.id', 20)->assertJsonCount(1, 'data.invoices');
        $this->assertSame(0, $this->queriesFor('currencies', 'shd_'));
        $this->assertSame(0, $this->queriesFor('plugin', 'shd_'));

        DB::table('plugin')->where('name', 'FixturePay')->update(['title' => 'Changed label']);
        DB::table('currencies')->where('id', 2)->update(['prefix' => '$']);
        $this->getJson($route, $second)->assertJsonPath('data.currency.prefix', '$')
            ->assertJsonPath('data.invoices.0.payment_zh', 'Changed label');

        $ticketRoute = '/ticket/list?page=1&limit=20';
        $this->getJson($ticketRoute, $first)->assertJsonPath('data.list.0.status.title', 'Open')
            ->assertJsonMissingPath('data.list.0.token');
        DB::flushQueryLog();
        $this->getJson($ticketRoute, $second)->assertJsonPath('data.list', []);
        $this->assertSame(0, $this->queriesFor('ticket_status', 'shd_'));

        DB::table('ticket_status')->where('id', 1)->update(['title' => 'Changed status']);
        $this->getJson($ticketRoute, $first)->assertJsonPath('data.list.0.status.title', 'Changed status');
    }

    public function test_currency_projections_preserve_field_order_scalar_types_and_empty_results(): void
    {
        $this->createProductEditTables(['clients', 'currencies']);
        Schema::rename('clients', 'fixture_clients');
        Schema::rename('currencies', 'fixture_currencies');
        DB::connection()->setTablePrefix('fixture_');
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '&#039;', 'rate' => 1],
            ['id' => 2, 'code' => 'USD', 'default' => 0, 'prefix' => '$', 'rate' => 0.14],
        ]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 2]);

        $currencies = app(Currencies::class);
        $this->assertSame([['id' => 1, 'code' => 'CNY']], $currencies->getCurrencies('code, id', 1));
        $this->assertSame([['label' => 'USD', 'id' => 2]], $currencies->getCurrencies(['code' => 'label', 'id'], 2));
        $this->assertSame([], $currencies->getCurrencies('id', 99));
        $this->assertSame("'", $currencies->getAllDecoded()[0]['prefix']);
        $this->assertSame('0.14000', $currencies->getRateByUid(7));
        $this->assertSame(1, $currencies->getRateByUid(99));
        $this->assertSame(['amount' => '14.00', 'rate' => '0.140000000000'], $currencies->gatewayConversion('100', 'CNY', 'USD'));
        $this->assertNull($currencies->gatewayConversion('100', 'CNY', 'JPY'));
        $this->assertSame(14.0, $currencies->convertAmount(100, 1, 2));
        DB::table('currencies')->delete();
        $this->assertNull($currencies->getUserCurrency(7));
        $this->assertSame([], $currencies->getCurrencies());
    }

    private function adminBootstrap(): \Illuminate\Testing\TestResponse
    {
        Route::getRoutes()->match(Request::create('/admin/common'))->flushController();
        return $this->getJson('/admin/common');
    }

    private function createOptions(): void
    {
        Schema::create('options', static function (Blueprint $table): void {
            $table->id();
            $table->string('option_name');
            $table->text('option_value');
        });
    }

    private function queriesFor(string $table, string $prefix = ''): int
    {
        return count(array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^select\b.*\bfrom\s+["`]?'.$prefix.$table.'\b/is', $query['query']) === 1));
    }
}
