<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewCartController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\Shop;
use App\Services\Theme\BladeRenderer;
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
    private string $version;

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
            'servers', 'nav_group', 'nav_group_user', 'host_config_options', 'accounts', 'credit', 'promo_code',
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
        $this->version = (new Shop(7, false))->getCheckoutPageData()['checkout_version'];

        // Keep the real base constructor, checkout, order writer and wallet actions.
        // Render the real cart fragment without the unrelated customer layout.
        $this->app->bind(ViewCartController::class, function () {
            $this->constructedPages++;
            return new class extends ViewCartController {
                public function view($tplName, $data = [], $config = [])
                {
                    $html = app(BladeRenderer::class)->renderBlade('themes.cart.qrccart.viewcart', $data + [
                        'Userinfo' => ['user' => $data['client']], 'ErrorMsg' => '', 'Setting' => [], 'Lang' => [],
                    ], config: ['autoinclude' => false]);

                    return response()->json(['template' => $tplName, 'error' => (string) ($data['ErrorMsg'] ?? ''), 'html' => $html]);
                }

                public function cartGroupTpl(\think\Request $request, $order_frm_tpl = '', $tpl_type = '') {}
            };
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

        $this->checkout(['cart_data' => array_replace($line, ['pid' => 13]), 'pos' => [0], 'terms' => '1', 'paymt' => 'credit'])->assertRedirect();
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

    public function test_old_balance_form_cannot_charge_for_an_added_product_or_changed_quantity_until_reconfirmed(): void
    {
        DB::table('clients')->update(['credit' => '1000.00']);
        DB::table('products')->update(['allow_qty' => 1]);
        DB::table('pricing')->update(['monthly' => '50.00']);
        $other = (array) DB::table('products')->sole();
        DB::table('products')->insert(array_replace($other, ['id' => 12, 'name' => 'Second plan']));
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => '100.00']);
        $line = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly'];
        $this->saveCart([$line]);
        $old = $this->displayedForm($this->get('/cart?action=viewcart'), '50.00');
        $this->assertSame('0', $old['i']);
        $this->assertSame('1', $old['qty']);

        $this->saveCart([$line, array_replace($line, ['pid' => 12])]);
        $this->assertRejected($old);
        $this->saveCart([array_replace($line, ['qty' => 3])]);
        $reconfirmed = $this->displayedForm($this->assertRejected($old), '150.00');
        $this->assertNotSame($old['checkout_version'], $reconfirmed['checkout_version']);
        $this->checkout($reconfirmed)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 3);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'credit' => '150.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '850.00']);
        $this->assertDatabaseCount('credit', 1);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_checkout_checks_the_selected_configured_line_and_actual_discount_even_when_totals_match(): void
    {
        DB::table('clients')->update(['credit' => '1000.00']);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 1, 'option_name' => 'Region', 'option_type' => 1]);
        foreach ([131, 132] as $option) {
            DB::table('product_config_options_sub')->insert(['id' => $option, 'config_id' => 31, 'option_name' => 'Zone '.$option]);
            DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $option, 'currency' => 1, 'monthly' => '2.00', 'msetupfee' => 0]);
        }
        DB::table('promo_code')->insert(['id' => 1, 'code' => 'SAVE', 'type' => 'fixed', 'value' => 1, 'recurring' => 0, 'appliesto' => '', 'cycles' => '']);
        $line = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131]];
        $other = array_replace($line, ['configoptions' => [31 => 132]]);
        $this->saveCart([$line, $other], 'SAVE');
        $form = $this->displayedForm($this->get('/cart?action=viewcart&pos[]=1'), '11.00');
        $this->assertSame(['1'], $form['pos']);
        $this->assertRejected(array_diff_key($form, ['checkout_version' => true]));
        $this->assertRejected(array_replace($form, ['checkout_version' => [$form['checkout_version']]]));
        $forged = substr($form['checkout_version'], 0, 64).str_repeat('0', 64);
        $this->assertRejected(array_replace($form, ['checkout_version' => $forged]));
        $this->assertRejected(array_replace($form, ['pos' => ['0']]));
        $this->assertRejected(array_diff_key($form, ['pos' => true]));
        $this->saveCart([$other, $other], 'SAVE');
        $this->assertRejected($form);
        $this->saveCart([$line, $line], 'SAVE');
        $this->assertRejected($form);
        $this->saveCart([$line, $other], 'SAVE');
        DB::table('product_config_options_sub')->where('id', 132)->update(['hidden' => 1]);
        $this->assertStringContainsString('Zone 131', $this->assertRejected($form)->json('html'));
        DB::table('product_config_options_sub')->where('id', 132)->update(['hidden' => 0]);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '90.00']);
        $this->assertRejected($form);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '9.00', 'msetupfee' => '1.00']);
        $this->assertRejected($form);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '10.00', 'msetupfee' => '0.00']);
        DB::table('promo_code')->update(['recurring' => 1]);
        $this->assertRejected($form);
        DB::table('promo_code')->update(['recurring' => 0, 'value' => 2]);
        $updated = $this->displayedForm($this->assertRejected($form), '10.00');
        $this->assertDatabaseHas('promo_code', ['used' => 0]);
        $this->checkout($updated)->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '990.00']);
        $this->assertDatabaseHas('promo_code', ['used' => 1]);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('host_config_options', ['configid' => 31, 'optionid' => 132]);
        $this->assertSame([$line], json_decode(DB::table('cart_session')->value('cart_data'), true)['products']);
    }

    private function saveCart(array $products, string $promo = ''): void
    {
        DB::table('cart_session')->where('uid', 7)->update(['cart_data' => json_encode(compact('products', 'promo'), JSON_THROW_ON_ERROR)]);
    }

    private function assertRejected(array $form): \Illuminate\Testing\TestResponse
    {
        $before = DB::table('cart_session')->value('cart_data');
        $response = $this->checkout($form)->assertOk()->assertJsonPath('error', '购物车或报价已变更，请重新确认后提交');
        $this->assertSame($before, DB::table('cart_session')->value('cart_data'));
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '1000.00']);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 5]);
        foreach (['orders', 'invoices', 'host', 'credit', 'accounts', 'paid_invoice_dispatches'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        Queue::assertNothingPushed();

        return $response;
    }

    private function displayedForm(\Illuminate\Testing\TestResponse $response, string $total): array
    {
        $document = new \DOMDocument();
        $document->loadHTML($response->assertOk()->json('html'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame($total, $xpath->evaluate('string(//span[@class="price-num"])'));
        $this->assertCount(1, $xpath->query('//form[@id="submit-form"]//input[@name="paymt" and @checked]'));
        $form = ['terms' => '1'];
        foreach ($xpath->query('//form[@id="submit-form"]//input[@name and not(@disabled)]') as $input) {
            $name = $input->getAttribute('name');
            if (in_array($input->getAttribute('type'), ['radio', 'checkbox'], true) && !$input->hasAttribute('checked')) {
                continue;
            }
            if ($name === 'pos[]') {
                $form['pos'][] = $input->getAttribute('value');
            } else {
                $form[$name] = $input->getAttribute('value');
            }
        }
        $this->assertNotEmpty($form['checkout_version']);
        $this->assertSame('credit', $form['paymt']);

        return $form;
    }

    private function form(): array
    {
        return ['terms' => '1', 'paymt' => 'credit', 'notes' => '', 'checkout_version' => $this->version];
    }

    private function checkout(?array $parameters = null): \Illuminate\Testing\TestResponse
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'cart') {
                $route->flushController();
            }
        }
        $this->withCookie(session()->getName(), session()->getId());
        $form = $parameters ?? $this->form();

        return $this->post('/cart?action=viewcart&statuscart=checkout', $form, ['Referer' => 'http://localhost/cart?action=viewcart']);
    }

    private function fillCart(): void
    {
        $data = ['products' => [['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []]]];
        DB::table('cart_session')->updateOrInsert(['uid' => 7], ['cart_data' => json_encode($data)]);
    }
}
