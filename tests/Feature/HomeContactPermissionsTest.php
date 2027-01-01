<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireContactPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeContactPermissionsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'affiliates', 'affiliates_withdraw', 'clients', 'configuration',
            'contacts', 'credit', 'currencies', 'host', 'invoice_items', 'invoices', 'news_menu', 'news_type',
            'orders', 'plugin', 'products', 'ticket', 'ticket_department', 'ticket_reply', 'ticket_status', 'user',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'home-contact-fixture'],
            ['setting' => 'nologin_send_ticket', 'value' => '0'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'owner', 'status' => 1, 'credit' => '30.66', 'currency' => 1]);
        DB::table('contacts')->insert([
            ['id' => 40, 'uid' => 7, 'status' => 1, 'permissions' => ''],
            ['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets'],
            ['id' => 42, 'uid' => 7, 'status' => 1, 'permissions' => 'invoices'],
            ['id' => 43, 'uid' => 7, 'status' => 1, 'permissions' => 'affiliates'],
            ['id' => 44, 'uid' => 7, 'status' => 0, 'permissions' => 'invoices,tickets,affiliates'],
            ['id' => 45, 'uid' => 8, 'status' => 1, 'permissions' => 'invoices,tickets,affiliates'],
            ['id' => 46, 'uid' => 7, 'status' => 1, 'permissions' => 'invoices_extra,tickets_extra,affiliates_extra'],
        ]);
        DB::table('invoices')->insert([
            'id' => 926100, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '5.00', 'total' => '5.00', 'type' => 'product',
        ]);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support', 'hidden' => 0]);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open']);
        DB::table('ticket')->insert([
            'id' => 101, 'uid' => 7, 'tid' => 'DEMO-OPEN', 'dptid' => 1, 'status' => 1,
            'title' => 'Owned ticket', 'content' => 'Private message', 'client_unread' => 1,
        ]);
    }

    public function test_empty_permissions_block_reads_and_writes(): void
    {
        $this->assertDeniedWithoutChanges();
    }

    public function test_services_also_protect_calls_without_route_permission_middleware(): void
    {
        $this->withoutMiddleware(RequireContactPermission::class);
        $this->assertDeniedWithoutChanges();
    }

    private function assertDeniedWithoutChanges(): void
    {
        $headers = $this->authorization(40);
        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach ([
            ['GET', '/ticket/list'],
            ['GET', '/ticket/detail?tid=DEMO-OPEN'],
            ['GET', '/get_invoices_detail?id=926100'],
            ['GET', '/accounts_record'],
            ['GET', '/affpage'],
            ['DELETE', '/invoices/926100'],
            ['POST', '/apply_credit', ['invoiceid' => 926100, 'use_credit' => 1]],
        ] as $case) {
            [$method, $path] = $case;
            $input = ['uid' => 8, 'contactid' => 0] + ($case[2] ?? []);
            if ($method === 'GET') {
                $path .= (str_contains($path, '?') ? '&' : '?').http_build_query($input);
                $input = [];
            }
            $this->json($method, $path, $input, $headers)->assertOk()->assertExactJson([
                'status' => 403, 'msg' => 'This contact does not have permission for this action',
            ]);
        }

        $writes = array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query['query']) === 1);
        DB::disableQueryLog();
        $this->assertSame([], $writes);
        $this->assertDatabaseHas('ticket', ['id' => 101, 'client_unread' => 1]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '30.66']);
        $this->assertDatabaseHas('invoices', ['id' => 926100, 'status' => 'Unpaid', 'payment_status' => 'Unpaid']);
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseEmpty('accounts');
    }

    public function test_each_permission_is_scoped_to_the_active_contact_and_account(): void
    {
        foreach ([0, 41, 42, 43, 44, 45, 46, 99] as $id) {
            $headers = $this->authorization($id);
            $this->getJson('/ticket/department', $headers)->assertOk()
                ->assertJsonPath('status', in_array($id, [0, 41], true) ? 200 : 403);
            $this->postJson('/check_order', ['id' => 926100], $headers)->assertOk()
                ->assertJsonPath('status', in_array($id, [0, 42], true) ? 1001 : 403);
            $this->getJson('/affpage', $headers)->assertOk()
                ->assertJsonPath('status', in_array($id, [0, 43], true) ? 200 : 403);
        }
    }

    public function test_dashboard_only_returns_the_sections_granted_to_the_contact(): void
    {
        $this->getJson('/index', $this->authorization(40))->assertOk()->assertJsonPath('status', 403);
        $this->getJson('/index', $this->authorization(41))->assertOk()->assertJsonPath('status', 200)
            ->assertJsonStructure(['data' => ['ticket_count', 'news']])
            ->assertJsonMissingPath('data.client.phonenumber')->assertJsonMissingPath('data.client.credit')
            ->assertJsonMissingPath('data.order_count')->assertJsonMissingPath('data.host')
            ->assertJsonMissingPath('data.intotal')->assertJsonMissingPath('data.invoice_unpaid');
    }

    public function test_permission_changes_apply_to_the_next_request_with_the_same_session(): void
    {
        $headers = $this->authorization(41);
        $this->getJson('/ticket/list', $headers)->assertOk()->assertJsonPath('data.list.0.tid', 'DEMO-OPEN');
        DB::table('contacts')->where('id', 41)->update(['permissions' => '']);
        $this->getJson('/ticket/list', $headers)->assertOk()->assertJsonPath('status', 403);
        DB::table('contacts')->where('id', 41)->update(['permissions' => 'products, tickets']);
        $this->getJson('/ticket/list', $headers)->assertOk()->assertJsonPath('data.list.0.tid', 'DEMO-OPEN');
    }

    public function test_other_account_actions_require_their_own_permission(): void
    {
        $headers = $this->authorization(40);
        foreach ([
            'GET /user_info', 'GET /user_logs', 'GET /sys_messgage_unread', 'GET /contacts/index',
            'GET /credit_limit', 'GET /voucher/voucherlist', 'GET /cart/credit', 'GET /cart/get_shop_data',
            'POST /ticket/create', 'POST /ticket/reply', 'POST /ticket/close', 'POST /start_pay',
            'POST /combine_invoices', 'POST /withdraw', 'POST /cart/clear', 'POST /host/renew',
            'GET /host/list', 'POST /dcim/on', 'POST /uploads',
        ] as $entry) {
            [$method, $path] = explode(' ', $entry);
            $this->json($method, $path, [], $headers)->assertOk()->assertJsonPath('status', 403);
        }
    }

    public function test_effective_routes_include_permission_middleware(): void
    {
        foreach ([
            'tickets' => ['GET /ticket/list', 'GET /ticket/detail', 'POST /ticket/reply', 'POST /viewticket', 'GET /supporttickets'],
            'invoices' => ['GET /get_invoices_detail', 'GET /accounts_record', 'DELETE /invoices/926100',
                'POST /apply_credit', 'POST /pay', 'GET /creditlimit', 'GET /invoicelist', 'GET /cart/credit'],
            'affiliates' => ['GET /affpage', 'GET /affiliates'],
            'profile' => ['GET /user_info', 'GET /user_logs'],
            'products' => ['GET /host/list', 'GET /user_logdcims'],
            'manageproducts' => ['POST /dcim/on', 'POST /provision/custom/1'],
            'orders' => ['POST /cart/add_to_shop', 'POST /host/renew'],
            'tickets,profile' => ['POST /uploads', 'POST /upload_image', 'POST /home/upload_file'],
        ] as $permission => $routes) {
            foreach ($routes as $entry) {
                [$method, $path] = explode(' ', $entry);
                $route = app('router')->getRoutes()->match(Request::create($path, $method));
                $this->assertContains(RequireContactPermission::class.':'.$permission, $route->middleware(), $entry);
            }
        }
    }

    private function authorization(int $contact): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'owner', 'contactid' => $contact])];
    }
}
