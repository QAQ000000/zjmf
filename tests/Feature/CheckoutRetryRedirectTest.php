<?php

namespace Tests\Feature;

use App\Services\Cart\Home\CartContents;
use App\Services\Cart\Home\CartConfigurationDetails;
use App\Http\Controllers\Home\ViewCartController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\InvoiceBalance;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CheckoutRetryRedirectTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalCookies;
    private int $constructedPages = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'message_template_type' => []]);
        Queue::fake();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'pricing', 'cart_session', 'host',
            'api_user_product', 'customfields', 'customfieldsvalues', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'orders', 'invoices', 'invoice_items', 'user',
            'plugin', 'certifi_person', 'certifi_company', 'activity_log', 'activity_log_home',
            'admin_log', 'affiliates', 'user_product_bates', 'user_products', 'server_groups',
            'servers', 'nav_group', 'nav_group_user', 'host_config_options', 'accounts', 'credit',
        ]);
        DB::statement('CREATE TABLE options (option_name TEXT, option_value TEXT)');
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        foreach ([
            'domain' => 'http://localhost', 'cookie_clientarea_nmae' => 'checkout-retry-client',
            'shd_allow_email_send_queue' => '1', 'shd_allow_auto_create_queue' => '1',
            'shd_process_paid_invoice' => '1',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Retry buyer', 'currency' => 1, 'status' => 1, 'credit' => '3.25']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Retry plan', 'type' => 'other', 'qty' => 5, 'stock_control' => 1,
            'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '10.00', 'msetupfee' => 0]);
        $this->fillCart();

        // Keep the real base constructor, checkout, order writer and wallet actions.
        // Only final page rendering and unrelated display/account helpers are replaced.
        $this->app->bind(ViewCartController::class, function () {
            $this->constructedPages++;
            return new class extends ViewCartController {
                public function view($tplName, $data = [], $config = [])
                {
                    return response()->json(['template' => $tplName, 'error' => (string) ($data['ErrorMsg'] ?? '')]);
                }

                public function cartGroupTpl(\think\Request $request, $order_frm_tpl = '', $tpl_type = '') {}
            };
        });
        $this->app->bind(CartContents::class, fn () => new class {
            public function getShopDataPage(\think\Request $request) { return ['status' => 200, 'data' => []]; }
        });
        $this->app->bind(CartConfigurationDetails::class, fn () => new class {
            public function setConfToShopData($data, $req) { return $data; }
        });
        $key = str_repeat('checkout-retry-key', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Retry buyer']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withHeader('Authorization', 'Bearer '.$token);
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_a_failed_legacy_request_fingerprint_does_not_block_checkout_after_the_fix(): void
    {
        $parameters = $this->form() + ['action' => 'viewcart', 'statuscart' => 'checkout'];
        $this->withSession(['post' => md5(json_encode($parameters))]);

        $response = $this->checkout();
        $invoice = DB::table('invoices')->sole();
        $response->assertRedirect('http://localhost/viewbilling?id='.$invoice->id.'&wakeup=1');
        $this->assertSame(1, $this->constructedPages);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'Unpaid', 'total' => '6.75']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseEmpty('credit');
        Queue::assertNotPushed(InvoicePaidJob::class);
    }

    public function test_a_rejected_order_can_be_retried_with_the_same_form_after_the_cause_is_corrected(): void
    {
        DB::table('products')->where('id', 11)->update(['is_bind_phone' => 1]);
        $this->checkout()->assertOk()->assertJsonPath('template', 'viewcart');
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');

        DB::table('products')->where('id', 11)->update(['is_bind_phone' => 0]);
        $response = $this->checkout();
        $invoice = DB::table('invoices')->sole();
        $response->assertRedirect('http://localhost/viewbilling?id='.$invoice->id.'&wakeup=1');
        $this->assertSame(2, $this->constructedPages);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 4]);
        $this->assertDatabaseEmpty('credit');
    }

    public static function wallets(): array
    {
        return ['partial balance' => ['3.25', '3.25', 'Unpaid', '6.75', 0],
            'full balance' => ['30.00', '20.00', 'Paid', '0.00', 1]];
    }

    #[DataProvider('wallets')]
    public function test_repeating_a_successful_checkout_returns_the_original_invoice_without_another_order_or_payment(
        string $wallet, string $remaining, string $status, string $total, int $debits
    ): void {
        DB::table('clients')->where('id', 7)->update(['credit' => $wallet]);
        $response = $this->checkout();
        $invoice = DB::table('invoices')->sole();
        $destination = 'http://localhost/viewbilling?id='.$invoice->id.'&wakeup=1';
        $response->assertRedirect($destination);
        $this->checkout()->assertRedirect($destination);

        $this->assertSame(2, $this->constructedPages);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 4]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => $status, 'total' => $total]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => $remaining]);
        $this->assertDatabaseCount('credit', $debits);
        $this->assertDatabaseEmpty('accounts');
        $this->assertDatabaseCount('paid_invoice_dispatches', $debits);
        Queue::assertPushed(InvoicePaidJob::class, $debits);
    }

    public function test_the_same_form_can_purchase_a_new_cart_after_a_previous_success(): void
    {
        $first = $this->checkout();
        $firstId = DB::table('invoices')->sole()->id;
        $first->assertRedirect('http://localhost/viewbilling?id='.$firstId.'&wakeup=1');

        $this->fillCart();
        $second = $this->checkout();
        $secondId = DB::table('invoices')->orderByDesc('id')->value('id');
        $this->assertNotSame($firstId, $secondId);
        $second->assertRedirect('http://localhost/viewbilling?id='.$secondId.'&wakeup=1');
        $this->assertSame(2, $this->constructedPages);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('host', 2);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 3]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseEmpty('credit');
        Queue::assertNotPushed(InvoicePaidJob::class);
    }

    public function test_page_direct_purchase_preserves_saved_cart_and_guest_cookie(): void
    {
        $line = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []];
        foreach ([12, 13] as $id) {
            $product = (array) DB::table('products')->where('id', 11)->first();
            DB::table('products')->insert(array_replace($product, ['id' => $id]));
            DB::table('pricing')->insert(['type' => 'product', 'relid' => $id, 'currency' => 1, 'monthly' => '10.00']);
        }
        DB::table('cart_session')->where('uid', 7)->update(['cart_data' => json_encode(['products' => [$line, array_replace($line, ['pid' => 12])]])]);
        $original = (array) DB::table('cart_session')->sole();
        $cookie = json_encode(['products' => [$line]]);
        $_COOKIE['shop_cookie'] = $cookie;

        $this->checkout(['cart_data' => array_replace($line, ['pid' => 13]), 'pos' => [0]])->assertRedirect();
        $this->assertSame($original, (array) DB::table('cart_session')->sole());
        $this->assertSame($cookie, $_COOKIE['shop_cookie']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('host', ['productid' => 13]);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 5]);
        $this->assertDatabaseHas('products', ['id' => 12, 'qty' => 5]);
        $this->assertDatabaseHas('products', ['id' => 13, 'qty' => 4]);
    }

    public function test_an_exception_after_order_creation_can_be_retried_without_another_order_or_payment(): void
    {
        $this->app->instance(InvoiceBalance::class, Mockery::mock(InvoiceBalance::class)->shouldReceive('unpaidAmount')
            ->once()->andThrow(new \RuntimeException('Synthetic payment interruption'))->getMock());

        $this->checkout()->assertInternalServerError();
        $invoice = DB::table('invoices')->sole();
        $this->checkout()->assertRedirect('http://localhost/viewbilling?id='.$invoice->id.'&wakeup=1');

        $this->assertSame(2, $this->constructedPages);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'Unpaid', 'total' => '10.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
        Queue::assertNotPushed(InvoicePaidJob::class);
    }

    private function form(): array
    {
        return ['terms' => '1', 'paymt' => 'credit', 'notes' => ''];
    }

    private function checkout(array $parameters = []): \Illuminate\Testing\TestResponse
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'cart') {
                $route->flushController();
            }
        }
        $this->withCookie(session()->getName(), session()->getId());
        return $this->post('/cart?action=viewcart&statuscart=checkout', $parameters + $this->form(), ['Referer' => 'http://localhost/cart?action=viewcart']);
    }

    private function fillCart(): void
    {
        $data = ['products' => [['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []]]];
        DB::table('cart_session')->updateOrInsert(['uid' => 7], ['cart_data' => json_encode($data)]);
    }
}
