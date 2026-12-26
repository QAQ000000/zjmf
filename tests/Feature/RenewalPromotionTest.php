<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Admin\Promotions\PromotionCodeWriter;
use App\Services\Billing\Home\GatewayPayment;
use App\Services\Billing\Home\HomePaymentContext;
use App\Services\Cart\CheckoutPricingCalculator;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\Renew;
use App\Services\Pricing\PromotionUsage;
use App\Services\Renewals\RenewalInvoiceOffer;
use App\Services\Theme\BladeRenderer;
use App\Services\Theme\Clientarea\HostPages;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\AutomaticRenewalDatabase;
use Tests\TestCase;
use think\Request;

final class RenewalPromotionTest extends TestCase
{
    use AutomaticRenewalDatabase { setUp as setupRenewal; }

    private array $auth;

    protected function setUp(): void
    {
        $this->setupRenewal();
        $this->createProductEditTables(['promo_code', 'currencies', 'user_product_bates', 'user_products', 'nav_group', 'pricing',
            'product_config_groups', 'product_config_links', 'contacts', 'plugin', 'invoicesid_tmp', 'menu_active', 'menus', 'nav']);
        (require database_path('migrations/2026_12_26_000002_add_renewal_promotions.php'))->up();
        DB::table('clients')->update(['currency' => 1, 'status' => 1, 'defaultgateway' => 'fixture']);
        DB::table('products')->update(['pay_method' => 'prepayment']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('pricing')->insert(['relid' => 11, 'type' => 'product', 'currency' => 1, 'monthly' => 10, 'quarterly' => 28]);
        DB::table('promo_code')->insert(['id' => 1, 'promotion_scope' => 2, 'code' => 'AGAIN', 'type' => 'percent',
            'value' => 90, 'appliesto' => '', 'is_discount' => 0, 'max_times' => 1, 'once_per_client' => 1]);
        $key = str_repeat('r', 32);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Fixture', 'contactid' => 0], 'exp' => time() + 60], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 60);
        $this->auth = ['Authorization' => 'Bearer '.$token];
    }

    private function preview(array $ids = [51], array $extra = [], int $status = 200): array
    {
        $response = $this->postJson('/host/batchrenewpage', $extra + ['host_ids' => $ids, 'renew_promo' => 'AGAIN'], $this->auth);
        $this->assertSame($status, $response->json('status'), $response->getContent());

        return $response->json('data') ?? [];
    }

    private function single(string $quote, int $status = 200, array $extra = []): void
    {
        $response = $this->postJson('/host/renew', $extra + ['hostid' => 51, 'billingcycles' => 'monthly', 'renew_promo' => 'AGAIN',
            'renew_quote' => $quote, 'amount' => 1, 'uid' => 8], $this->auth);
        $this->assertSame($status, $response->json('status'), $response->getContent());
    }

    public function test_manual_renewal_charges_once_and_preserves_future_price(): void
    {
        $data = $this->preview();
        $this->assertSame('9.00', $data['total']);
        $this->assertDatabaseEmpty('promo_code_usage');
        $this->single($data['renew_quote']);
        $invoice = (array) DB::table('invoices')->sole();
        $this->assertEquals(9, $invoice['subtotal']);
        $this->assertEquals(9, DB::table('invoice_items')->sum('amount'));
        $this->assertEquals(10, DB::table('renew_cycle')->sole()->new_recurring_amount);
        $this->assertEquals(0, DB::table('promo_code')->value('used'));
        $this->assertTrue(app(InvoiceBalance::class)->pay($invoice, '9.00', '9.00'));
        $this->assertFalse(app(InvoiceBalance::class)->pay($invoice, '9.00', '9.00'));
        app(PaidInvoiceDispatches::class)->record($invoice['id'], false, false);
        $this->assertEquals(1, DB::table('promo_code')->value('used'));
        $this->assertGreaterThan(0, DB::table('promo_code_usage')->sole()->paid_at);
        $this->assertEquals(21, DB::table('clients')->value('credit'));
        $item = DB::table('invoice_items')->where('type', 'renew')->value('id');
        (new Renew)->renewHandle($item);
        (new Renew)->renewHandle($item);
        $host = DB::table('host')->sole();
        $this->assertEquals(10, $host->amount);
        $this->assertEquals(strtotime('+1 month', $this->due), $host->nextduedate);
        $this->preview(status: 400);
    }

    public function test_batch_fixed_amount_is_distributed_once_only_to_matching_hosts(): void
    {
        DB::table('promo_code')->update(['type' => 'fixed', 'value' => '3.01', 'cycles' => 'monthly', 'appliesto' => '11']);
        $row = (array) DB::table('host')->sole();
        DB::table('host')->insert(['id' => 52] + $row);
        DB::table('host')->insert(['id' => 53] + $row);
        $input = ['host_ids' => [53, 51, 52], 'cycles' => [51 => 'monthly', 52 => 'monthly', 53 => 'quarterly'], 'renew_promo' => 'AGAIN'];
        $data = $this->preview(extra: $input);
        $this->assertSame('44.99', $data['total']);
        $this->assertSame([51 => '1.50', 52 => '1.51', 53 => '0.00'], array_column($data['hosts'], 'promo_discount', 'id'));
        $response = $this->postJson('/host/batchrenew', $input + ['renew_quote' => $data['renew_quote']], $this->auth);
        $this->assertSame(200, $response->json('status'), $response->getContent());
        $this->assertEquals('44.99', DB::table('invoices')->sole()->total);
        $this->assertEquals('44.99', DB::table('invoice_items')->sum('amount'));
        $this->assertEquals(48, DB::table('renew_cycle')->sum('new_recurring_amount'));
        $this->assertDatabaseCount('promo_code_usage', 1);
    }

    public function test_reservation_is_replaced_or_released_but_never_duplicated(): void
    {
        DB::table('host')->insert(['id' => 52] + (array) DB::table('host')->sole());
        $quote = $this->preview()['renew_quote'];
        $this->single($quote);
        $this->single($quote, 400);
        $this->preview([52], status: 400);
        $this->single($this->preview()['renew_quote']);
        $this->assertDatabaseCount('invoices', 1);
        $this->preview([52], status: 400);
        DB::table('invoices')->update(['status' => 'Cancelled']);
        $this->preview([52]);
        $this->assertEquals(0, DB::table('promo_code')->value('used'));
    }

    public function test_requote_of_an_automatic_bill_is_bound_to_the_invoice_and_rechecked_under_lock(): void
    {
        $this->bill();
        $this->assertSame([51 => 'monthly'], RenewalInvoiceOffer::cycles(7, 71));
        $this->assertSame([], RenewalInvoiceOffer::cycles(8, 71));
        $query = ['renew_invoice' => 71];
        $quote = $this->preview(extra: $query)['renew_quote'];
        $this->single($quote, 400, ['renew_invoice' => 72]);
        foreach (['credit' => 1, 'payment_status' => 'Pending', 'last_capture_attempt' => time(), 'suffix' => 1, 'total' => 8, 'invoice_id' => 80] as $field => $value) {
            $original = DB::table('invoices')->value($field);
            DB::table('invoices')->update([$field => $value]);
            $this->single($quote, 400, $query);
            DB::table('invoices')->update([$field => $original]);
        }
        DB::table('invoice_items')->update(['amount' => 11]);
        $this->single($quote, 400, $query);
        DB::table('invoice_items')->update(['amount' => 10]);
        DB::table('invoices')->insert(['id' => 80, 'type' => 'combine', 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('invoice_items')->insert(['invoice_id' => 80, 'uid' => 7, 'rel_id' => 71, 'type' => 'combine']);
        $this->single($quote, 400, $query);
        DB::table('invoice_items')->where('invoice_id', 80)->delete();
        DB::table('invoices')->where('id', 80)->delete();
        DB::table('accounts')->insert(['invoice_id' => 71, 'uid' => 7, 'amount_in' => 1]);
        $this->single($quote, 400, $query);
        DB::table('accounts')->delete();
        DB::table('invoicesid_tmp')->insert(['new_invoicesid' => 71, 'total' => 10]);
        $this->single($quote, 400, $query);
        DB::table('invoicesid_tmp')->delete();
        $this->assertDatabaseEmpty('promo_code_usage');
        $this->single($quote, extra: $query);
        $this->assertDatabaseMissing('invoices', ['id' => 71]);
        $this->assertDatabaseHas('invoices', ['type' => 'renew', 'total' => 9, 'is_cron' => 0]);
    }

    public function test_invalid_scope_expiry_price_change_and_zero_due_do_not_create_an_invoice(): void
    {
        $quote = $this->preview()['renew_quote'];
        $this->single($quote, 400, ['renew_promo' => '']);
        foreach (['promotion_scope' => 5, 'expiration_time' => time() - 1, 'cycles' => 'quarterly', 'appliesto' => '12', 'value' => 80, 'used' => 1] as $field => $value) {
            $old = DB::table('promo_code')->value($field);
            DB::table('promo_code')->update([$field => $value]);
            $this->single($quote, 400);
            DB::table('promo_code')->update([$field => $old]);
        }
        DB::table('promo_code')->update(['type' => 'fixed', 'value' => 10]);
        $this->preview(status: 400);
        $this->single($quote, 400);
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('promo_code_usage');
    }

    public function test_admin_scope_and_other_checkout_channels(): void
    {
        $writer = new PromotionCodeWriter;
        $request = ['code' => 'NEW', 'type' => 'fixed', 'value' => 2, 'promotion_scope' => 2];
        $this->assertSame(406, $writer->create(['max_times' => 'invalid'] + $request)->getData(true)['status']);
        $this->assertSame(406, $writer->create(['type' => 'free'] + $request)->getData(true)['status']);
        $this->assertSame(200, $writer->create($request)->getData(true)['status']);
        $promo = DB::table('promo_code')->where('code', 'NEW')->first();
        $this->assertFalse(PromotionUsage::allows((array) $promo, PromotionUsage::UPGRADE));
        $cart = ['products' => [['pid' => 11]], 'promo' => 'NEW'];
        $this->assertSame([], (new CheckoutPricingCalculator)->resolveCartPromo(7, $cart, 0));
        $this->assertSame(200, $writer->update(['id' => $promo->id, 'promotion_scope' => 3] + $request)->getData(true)['status']);
        $this->assertNotEmpty((new CheckoutPricingCalculator)->resolveCartPromo(7, $cart, 0));
    }

    public function test_gateway_renumbering_keeps_the_reservation_and_redemption_linked(): void
    {
        DB::table('promo_code')->update(['promotion_scope' => 3]);
        $cart = ['products' => [['pid' => 11]], 'promo' => 'AGAIN'];
        $pricing = new CheckoutPricingCalculator;
        $this->assertNotEmpty($pricing->resolveCartPromo(7, $cart, 0));
        $this->single($this->preview()['renew_quote']);
        $invoice = (array) DB::table('invoices')->sole();
        $gateway = new GatewayPayment(new HomePaymentContext(null));
        $gateway->recordGatewayInvoice($invoice['id'], $invoice['id'], '10.00');
        $id = DB::transaction(fn () => $gateway->switchGatewayInvoice($invoice, '9.00'));
        $this->assertNotEquals($invoice['id'], $id);
        $this->assertEquals($id, DB::table('promo_code_usage')->sole()->invoice_id);
        $this->assertSame([], $pricing->resolveCartPromo(7, $cart, 0));
        $this->assertSame([], RenewalInvoiceOffer::cycles(7, $id));
        $this->assertTrue(app(InvoiceBalance::class)->pay((array) DB::table('invoices')->sole(), '9.00', '9.00'));
        DB::table('promo_code')->update(['max_times' => 0]);
        $this->assertSame([], $pricing->resolveCartPromo(7, $cart, 0));
        $this->assertEquals(1, DB::table('promo_code')->value('used'));
    }

    public function test_agent_discount_requires_explicit_permission_to_stack(): void
    {
        DB::table('clients')->update(['groupid' => 3]);
        DB::table('user_products')->insert(['gid' => 4, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['user' => 3, 'products' => 4, 'type' => 1, 'bates' => 80]);
        $this->preview(status: 400);
        DB::table('promo_code')->update(['is_discount' => 1]);
        $this->single($this->preview()['renew_quote']);
        $this->assertEquals(9, DB::table('invoices')->sole()->total);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_unpaid_bill_link_restores_the_original_hosts_and_cycles_before_checkout(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->bill();
        DB::table('renew_cycle')->update(['new_cycle' => 'quarterly']);
        $request = LegacyRequest::create('/mulitrenew?renew_invoice=71&host_ids[]=99');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $page = new HostPages(fn ($name, $data) => $data, fn () => null, null, null, fn () => null);
        $data = $page->mulitrenew(new Request($request));
        $this->assertSame(71, $data['RenewInvoice']);
        $this->assertEquals([51 => 'quarterly'], array_column($data['MultiRenew']['hosts'], 'billingcycle', 'id'));
        $this->assertDatabaseEmpty('promo_code_usage');
        $this->assertEquals(10, DB::table('invoices')->sole()->total);
        $post = LegacyRequest::create('/mulitrenew?action=batchrenew', 'POST', [
            'host_ids' => [51], 'cycles' => [51 => 'quarterly'], 'renew_promo' => 'AGAIN', 'renew_quote' => 'stale', 'renew_invoice' => 71,
        ]);
        $post->attributes->set('uid', 7);
        $this->app->instance('request', $post);
        $retry = $page->mulitrenew(new Request($post));
        $this->assertSame('AGAIN', $retry['RenewPromoInput']);
        $this->assertStringContainsString('报价已变化', $retry['ErrorMsg']);
        $this->assertDatabaseEmpty('promo_code_usage');
        $this->assertEquals(71, DB::table('invoices')->sole()->id);
        $this->app->instance('request', $request);
        $request->attributes->set('uid', 8);
        $this->assertSame(url('/billing'), $page->mulitrenew(new Request($request))->getTargetUrl());
    }

    public function test_theme_entries_render(): void
    {
        $renderer = app(BladeRenderer::class);
        foreach (['includes.renew', 'mulitrenew', 'viewbilling'] as $view) {
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$view, ['RenewInvoice' => 71,
                'ViewBilling' => ['detail' => ['status' => 'Unpaid']]], config: ['autoinclude' => false]);
            $this->assertStringContainsString($view === 'viewbilling' ? '/mulitrenew?renew_invoice=71' : 'data-renew-promo', $html);
        }
    }
}
