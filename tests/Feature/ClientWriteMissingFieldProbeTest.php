<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/** Client-area write endpoints must reject a missing field, never answer 500. */
final class ClientWriteMissingFieldProbeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'clients_track_record', 'clients_track_remark', 'invoices',
            'currencies', 'host', 'host_category', 'products', 'nav_group', 'nav_group_user',
            'affiliate_ladder', 'affiliates', 'affiliates_user', 'knowledge_base', 'voucher_type',
            'zjmf_finance_api', 'product_first_groups', 'product_groups', 'orders', 'invoice_items',
            'user', 'user_token', 'role', 'role_user', 'accounts', 'admin_log', 'activity_log',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Sweep Client', 'email' => 'sweep@example.invalid',
            'currency' => 1, 'status' => 1, 'credit' => '0.00']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        $this->withoutMiddleware(\App\Http\Middleware\PreventBrowserRequestForgery::class);
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Sweep Client'])];
    }

    public static function missingFieldWrites(): iterable
    {
        yield 'nav group show without id' => ['/addindex_post', [400]];
        yield 'nav group hide without id' => ['/addindex_del', [400]];
        yield 'second verify toggle without value' => ['/toggle_second_verify', [400]];
        yield 'host renewal without hostid' => ['/host/renew', [200, 400, 406]];
        yield 'host hour-day renewal without host_id' => ['/host/hourdayrenew', [406]];
        yield 'host transfer category without ids' => ['/host/transfercate', [406]];
        yield 'host downstream without id' => ['/host/setdownstream', [406]];
        yield 'order check without id' => ['/check_order', [400]];
        yield 'voucher info without issue type' => ['/voucher/voucherinfo', [400]];
        // An empty purchase history is a legitimate 200 with no rows;
        // the contract here is only that it must not answer 500.
        yield 'affiliate purchase record without order' => ['/affbuyrecord', [200]];
        yield 'cart product groups without resource' => ['/cart/productsgroups', [200, 400]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingFieldWrites')]
    public function test_missing_required_field_returns_a_business_error(string $url, array $business): void
    {
        $response = $this->postJson($url, [], $this->authorization());

        $this->assertNotSame(500, $response->status(), $url.' must not answer 500');
        $body = json_decode($response->getContent(), true);
        if (is_array($body) && array_key_exists('status', $body)) {
            $this->assertContains((int) $body['status'], $business, $url.' business status');
        }
    }
}
