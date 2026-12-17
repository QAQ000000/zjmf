<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/** Admin write endpoints must reject a missing required field, never answer 500. */
final class AdminWriteMissingFieldProbeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access',
            'clients', 'clients_track_record', 'clients_track_remark', 'invoices', 'currencies',
            'ticket_department', 'ticket_deliver', 'ticket_deliver_department', 'ticket_deliver_products',
            'products', 'product_config_options', 'product_config_options_sub', 'product_config_options_links',
            'admin_log', 'activity_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'name' => 'Super admin', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        $this->withoutMiddleware(\App\Http\Middleware\PreventBrowserRequestForgery::class);
    }

    public static function missingFieldWrites(): iterable
    {
        yield 'recharge invoice without amount' => ['POST', '/admin/add_recharge_invoice/1', []];
        yield 'manual invoice without uid' => ['POST', '/admin/add_user_invoice', []];
        yield 'track record without uid' => ['POST', '/admin/add_record_log', []];
        yield 'track remark without id' => ['POST', '/admin/add_remark_log', []];
        yield 'ticket delivery without departments' => ['POST', '/admin/add_ticket_deliver', []];
        yield 'advanced option condition without config' => ['POST', '/admin/advanced_options/addcondition', []];
        yield 'advanced option result without id' => ['POST', '/admin/advanced_options/addresult', []];
        // Deleting a nonexistent row is a successful no-op in the legacy contract; only 500 is wrong.
        yield 'delete condition without id' => ['DELETE', '/admin/advanced_options/deletecondition', [], [200]];
        yield 'delete result without id' => ['DELETE', '/admin/advanced_options/deleteresult', [], [200]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingFieldWrites')]
    public function test_missing_required_field_returns_a_business_error(string $method, string $url, array $payload, array $business = [400, 406]): void
    {
        $response = $this->json($method, $url, $payload);

        $this->assertNotSame(500, $response->status(), $method.' '.$url.' must not answer 500');
        $body = json_decode($response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertContains((int) ($body['status'] ?? 0), $business, $method.' '.$url.' must not answer 500');
    }
}
