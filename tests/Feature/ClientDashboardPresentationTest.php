<?php

namespace Tests\Feature;

use App\Services\Client\AccountReadModel;
use App\Support\SiteDataCache;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientDashboardPresentationTest extends TestCase
{
    use ProductEditDatabase;

    private int $timestamp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', config('app.timezone')));
        $this->timestamp = now()->getTimestamp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'currencies', 'system_message',
            'hook_plugin', 'plugin', 'menu_active', 'menus', 'nav', 'host', 'products', 'ticket', 'invoices',
            'accounts', 'client_groups', 'certifi_person', 'certifi_company']);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'dashboard-presentation-fixture'],
            ['setting' => 'language', 'value' => 'chinese'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('client_groups')->insert(['id' => 3, 'group_name' => 'Owner tier']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'email' => 'owner-private@example.test', 'phonenumber' => '13812345678',
                'status' => 1, 'currency' => 1, 'groupid' => 3, 'credit' => 20, 'create_time' => $this->timestamp - 864000,
                'password' => 'private-password-hash', 'api_password' => 'private-api-key', 'avatar' => '/themes/clientarea/QRuser/assets/images/avatar.svg'],
            ['id' => 8, 'username' => 'Other owner', 'email' => 'foreign-private@example.test', 'phonenumber' => '13999999999',
                'status' => 1, 'currency' => 1, 'groupid' => 3, 'credit' => 9999, 'create_time' => $this->timestamp,
                'password' => 'foreign-password-hash', 'api_password' => 'foreign-api-key', 'avatar' => ''],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'username' => 'Contact', 'status' => 1, 'permissions' => 'products']);
        DB::table('products')->insert([['id' => 11, 'name' => 'Cloud'], ['id' => 12, 'name' => 'SSL'], ['id' => 13, 'name' => 'Legacy']]);
        DB::table('menu_active')->insert(['id' => 1, 'type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'name' => 'Fixture nav', 'type' => 1, 'nav_list' => json_encode($this->navigation())]);
        foreach ([
            [91, 7, 11, 'Active', 3], [92, 7, 12, 'Active', 10], [93, 7, 11, 'Verifiy_Active', 1],
            [94, 7, 12, 'Issue_Active', 2], [95, 7, 11, 'Suspended', 2], [96, 7, 11, 'Cancelled', 1],
            [97, 7, 13, 'Active', 31], [98, 7, 11, 'Active', -1], [81, 8, 11, 'Active', 1],
        ] as [$id, $uid, $product, $status, $days]) {
            DB::table('host')->insert(['id' => $id, 'uid' => $uid, 'productid' => $product, 'domainstatus' => $status,
                'domain' => $uid === 7 ? 'mine-'.$id : 'foreign-host', 'dedicatedip' => $uid === 7 ? '192.0.2.'.$id : '198.51.100.99',
                'create_time' => $this->timestamp - $days * 86400, 'nextduedate' => $this->timestamp + $id,
                'amount' => 24, 'billingcycle' => 'monthly']);
        }
        foreach ([[101, 7, 2, 10], [102, 7, 10, 20], [103, 7, 29, 30], [104, 7, 31, 40], [105, 8, 1, 9999]] as [$id, $uid, $days, $amount]) {
            DB::table('accounts')->insert(['id' => $id, 'uid' => $uid, 'create_time' => $this->timestamp - $days * 86400,
                'amount_in' => $amount, 'amount_out' => 777]);
        }
        foreach ([
            [1, 7, 2, 50, 'Unpaid', 'product', 0, 0], [2, 7, 31, 70, 'Unpaid', 'product', 0, 0],
            [3, 7, 1, 500, 'Unpaid', 'recharge', 0, 0], [4, 7, 1, 600, 'Unpaid', 'product', 1, 0],
            [5, 7, 1, 700, 'Unpaid', 'product', 0, 1], [6, 8, 1, 9999, 'Unpaid', 'product', 0, 0],
            [7, 7, 1, 888, 'Paid', 'product', 0, 0], [8, 7, 1, 30, 'Unpaid', 'renew', 0, 0],
        ] as [$id, $uid, $days, $total, $status, $type, $deleted, $deleteTime]) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => $uid, 'create_time' => $this->timestamp - $days * 86400,
                'total' => $total, 'status' => $status, 'type' => $type, 'is_delete' => $deleted, 'delete_time' => $deleteTime]);
        }
        DB::table('ticket')->insert([['uid' => 7, 'status' => 0], ['uid' => 7, 'status' => 1], ['uid' => 7, 'status' => 4], ['uid' => 8, 'status' => 0]]);
        DB::table('system_message')->insert([['uid' => 7, 'type' => 1, 'read_time' => 0], ['uid' => 8, 'type' => 1, 'read_time' => 0]]);
        DB::table('certifi_person')->insert([
            ['auth_user_id' => 7, 'status' => 3, 'auth_card_number' => 'private-id-card', 'auth_real_name' => 'Private legal name'],
            ['auth_user_id' => 8, 'status' => 1, 'auth_card_number' => 'foreign-id-card', 'auth_real_name' => 'Foreign legal name'],
        ]);
        DB::table('certifi_company')->insert(['auth_user_id' => 7, 'status' => 1, 'company_name' => 'Private Company', 'auth_card_number' => 'private-company-id']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public function test_owner_dashboard_preserves_existing_summaries_and_returns_only_safe_owned_presentation_data(): void
    {
        $response = $this->getJson('/v1/client/dashboard?uid=8&contactid=0')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.account.id', 7)->assertJsonPath('data.account.masked_account', '138****5678')
            ->assertJsonPath('data.account.group_name', 'Owner tier')->assertJsonPath('data.security.verified', true)
            ->assertJsonPath('data.security.phone_bound', true)->assertJsonPath('data.security.password_set', true)
            ->assertJsonPath('data.tickets', 1)->assertJsonPath('data.unpaid.total', 3)->assertJsonPath('data.unread.total', 1)
            ->assertJsonPath('data.currency.code', 'CNY')->assertJsonPath('data.resources.0.id', 91)
            ->assertJsonCount(7, 'data.resources')->assertJsonMissingPath('data.account.password')->assertJsonMissingPath('data.account.email');
        $this->assertSame('20.00', bcadd($response->json('data.balance'), '0', 2));
        $this->assertSame('150.00', bcadd($response->json('data.unpaid.amount'), '0', 2));
        $this->assertSame('80.00', bcadd($response->json('data.unpaid.month_amount'), '0', 2));
        foreach (['private-password-hash', 'private-api-key', 'owner-private@example.test', '13812345678', 'private-id-card',
            'Private legal name', 'Private Company', 'foreign-host', '198.51.100.99', 'foreign-api-key'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_navigation_group_ids_and_counts_follow_the_active_menu_product_csv_and_ssl_states(): void
    {
        $response = $this->getJson('/v1/client/dashboard')->assertOk();
        $this->assertSame([['id' => 71, 'name' => 'Cloud and SSL', 'count' => 5], ['id' => 72, 'name' => 'Legacy only', 'count' => 1]], $response->json('data.groups'));
        $this->getJson('/v1/client/dashboard?language=english')->assertOk()->assertJsonPath('data.groups.0.id', 71)
            ->assertJsonPath('data.groups.0.name', 'Cloud English')->assertJsonPath('data.groups.0.count', 5);
    }

    public function test_activity_windows_are_real_seven_and_thirty_day_creation_and_payment_periods(): void
    {
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.activity.created7', 1)
            ->assertJsonPath('data.activity.created30', 2)->assertJsonPath('data.activity.payments30', '60.00')
            ->assertJsonPath('data.finance.monthly_total', '30.00');
        DB::table('host')->insert([
            ['uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'create_time' => $this->timestamp - 604800],
            ['uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'create_time' => $this->timestamp - 2592000],
            ['uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'create_time' => $this->timestamp - 2592001],
        ]);
        DB::table('accounts')->insert([
            ['uid' => 7, 'amount_in' => 5, 'create_time' => $this->timestamp - 2592000],
            ['uid' => 7, 'amount_in' => 6, 'create_time' => $this->timestamp - 2592001],
            ['uid' => 7, 'amount_in' => 7, 'create_time' => $this->timestamp + 1],
        ]);
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.activity.created7', 2)
            ->assertJsonPath('data.activity.created30', 4)->assertJsonPath('data.activity.payments30', '65.00');
    }

    public function test_product_only_contact_gets_null_private_sections_and_no_owner_account_details(): void
    {
        DB::enableQueryLog();
        $response = $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]))
            ->getJson('/v1/client/dashboard?uid=8&contactid=0')->assertOk()->assertJsonPath('data.resources.0.id', 91)
            ->assertJsonPath('data.balance', null)->assertJsonPath('data.unpaid', null)->assertJsonPath('data.tickets', null)
            ->assertJsonPath('data.security', null)->assertJsonPath('data.finance', null)->assertJsonPath('data.activity.payments30', null)
            ->assertJsonPath('data.account.masked_account', '')->assertJsonPath('data.account.group_name', '')
            ->assertJsonPath('data.account.created_at', null)->assertJsonPath('data.account.avatar', '');
        foreach (['Owner tier', '138****5678', 'owner-private@example.test', 'private-api-key'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        foreach (['accounts', 'invoices', 'certifi_person', 'certifi_company', 'client_groups'] as $table) {
            $this->assertCount(0, $this->queriesFor($table));
        }
    }

    public function test_profile_only_contact_cannot_obtain_host_or_financial_records_and_foreign_certification_does_not_count(): void
    {
        DB::table('contacts')->where('id', 41)->update(['permissions' => 'profile']);
        DB::table('certifi_company')->where('auth_user_id', 7)->update(['status' => 2]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]))
            ->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.security.verified', false)
            ->assertJsonPath('data.hosts', null)->assertJsonPath('data.resources', null)->assertJsonPath('data.groups', null)
            ->assertJsonPath('data.activity', null)->assertJsonPath('data.finance', null)->assertJsonPath('data.unpaid', null);
    }

    public function test_six_and_twenty_hosts_have_a_constant_query_budget_and_one_batched_resource_join(): void
    {
        DB::table('host')->delete();
        $this->addHosts(6);
        DB::enableQueryLog();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonCount(6, 'data.resources');
        $six = $this->readQueries();
        $this->assertCount(2, $this->queriesFor('host'));
        $this->assertCount(1, $this->queriesFor('clients'));
        $this->addHosts(14, 200);
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonCount(10, 'data.resources');
        $this->assertCount(count($six), $this->readQueries());
        $this->assertCount(2, $this->queriesFor('host'));
        $this->assertCount(1, $this->queriesFor('clients'));
        $this->assertCount(1, array_filter($this->queriesFor('host'), static fn ($sql) => str_contains($sql, 'left join')));
        $this->getJson('/v1/client/dashboard?resource_limit=6')->assertOk()->assertJsonCount(6, 'data.resources');
    }

    public function test_writes_are_visible_on_the_next_read_including_menu_client_host_and_finance_changes(): void
    {
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.groups.0.count', 5);
        DB::table('host')->where('id', 91)->update(['uid' => 8]);
        DB::table('clients')->where('id', 7)->update(['credit' => 70, 'username' => 'Updated owner']);
        DB::table('client_groups')->where('id', 3)->update(['group_name' => 'Updated tier']);
        $nav = $this->navigation();
        $nav[0]['relid'] = '12';
        DB::table('menus')->where('id', 1)->update(['nav_list' => json_encode($nav)]);
        DB::table('invoices')->where('id', 1)->update(['status' => 'Paid']);
        DB::table('accounts')->insert(['uid' => 7, 'amount_in' => 25, 'create_time' => $this->timestamp]);
        $response = $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.account.username', 'Updated owner')
            ->assertJsonPath('data.account.group_name', 'Updated tier')->assertJsonPath('data.groups.0.count', 2)
            ->assertJsonPath('data.finance.monthly_total', '55.00')->assertJsonPath('data.activity.payments30', '85.00')
            ->assertJsonMissing(['id' => 91, 'domain' => 'mine-91']);
        $this->assertSame('70.00', bcadd($response->json('data.balance'), '0', 2));
        $this->assertSame('100.00', bcadd($response->json('data.unpaid.amount'), '0', 2));
        $this->assertSame('30.00', bcadd($response->json('data.unpaid.month_amount'), '0', 2));
    }

    public function test_client_request_record_is_invalidated_when_the_client_changes_within_one_request(): void
    {
        $request = Request::create('/v1/client/dashboard');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $read = app(AccountReadModel::class);
        $this->assertSame('20.00', bcadd($read->dashboard($request)['balance'], '0', 2));
        DB::table('clients')->where('id', 7)->update(['credit' => 90]);
        $this->assertSame('90.00', bcadd($read->dashboard($request)['balance'], '0', 2));
    }

    private function navigation(): array
    {
        return [
            ['id' => 71, 'name' => 'Cloud and SSL', 'nav_type' => 2, 'relid' => '11,12', 'lang' => json_encode(['english' => 'Cloud English'])],
            ['id' => 72, 'name' => 'Legacy only', 'nav_type' => 2, 'relid' => '13', 'lang' => ''],
            ['id' => 73, 'name' => 'Not owned', 'nav_type' => 2, 'relid' => '14', 'lang' => ''],
            ['id' => 74, 'name' => 'System link', 'nav_type' => 0, 'relid' => '11', 'lang' => ''],
        ];
    }

    private function addHosts(int $number, int $first = 100): void
    {
        for ($index = 0; $index < $number; $index++) {
            DB::table('host')->insert(['id' => $first + $index, 'uid' => 7, 'productid' => 11,
                'domainstatus' => 'Active', 'create_time' => $this->timestamp, 'nextduedate' => $this->timestamp + $index]);
        }
    }

    private function readQueries(): array
    {
        return array_values(array_filter(DB::getQueryLog(), static fn ($row) => preg_match('/^select\b/i', $row['query'])));
    }

    private function queriesFor(string $table): array
    {
        return array_values(array_map(static fn ($row) => strtolower($row['query']), array_filter($this->readQueries(),
            static fn ($row) => preg_match('/\bfrom ["`]?'.preg_quote(DB::getTablePrefix().$table, '/').'["`]?\b/i', $row['query']))));
    }
}
