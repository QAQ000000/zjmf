<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\LoginController;
use App\Http\Controllers\Home\PayController;
use App\Http\Controllers\Home\UserController;
use App\Http\Controllers\Home\ViewCartController;
use App\Jobs\InvoicePaidJob;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CheckoutBalanceSelectionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
        Queue::fake();
        $this->createProductEditTables(['configuration', 'clients', 'invoices', 'invoice_items', 'accounts', 'credit', 'cart_session']);
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic checkout client', 'status' => 1, 'credit' => '3.25']);
        DB::table('invoices')->insert([
            'id' => 71, 'uid' => 7, 'subtotal' => '10.00', 'total' => '10.00', 'status' => 'Unpaid', 'type' => 'product',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-checkout-client'],
        ]);

        // Retain the real checkout and payment actions; replace only page setup and cart creation.
        $this->app->instance(ViewCartController::class, new class extends ViewCartController {
            public function __construct()
            {
                $this->ViewModel = (object) ['domain' => 'http://localhost'];
            }
        });
        $pay = (new \ReflectionClass(PayController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($pay, new \think\Request());
        $this->app->instance(PayController::class, $pay);
        $this->app->instance(LoginController::class, Mockery::mock()->shouldNotReceive('emailLogin')->getMock());
        $this->app->instance(UserController::class, Mockery::mock()->shouldReceive('setSaler')->once()->getMock());
        $this->app->instance(CartController::class, Mockery::mock()->shouldReceive('settle')->once()
            ->andReturn(['status' => 200, 'data' => ['invoiceid' => 71]])->getMock());

        $key = 'synthetic-checkout-balance-signing-key';
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic checkout client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_checkout_with_an_insufficient_balance_redirects_to_the_invoice_with_only_a_pending_deduction(): void
    {
        $this->checkout(['paymt' => 'credit'])->assertRedirect('http://localhost/viewbilling?id=71&wakeup=1');

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => 0, 'total' => '6.75']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    public function test_checkout_with_a_sufficient_balance_debits_and_queues_fulfillment_once_before_redirecting(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '30.00']);
        $this->checkout(['paymt' => 'credit'])->assertRedirect('http://localhost/viewbilling?id=71&wakeup=1');

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => '10.00', 'total' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.00']);
        $this->assertDatabaseCount('credit', 1);
        $this->assertEquals(10, DB::table('credit')->sole()->amount);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_checkout_without_a_balance_choice_redirects_without_changing_payment_state(): void
    {
        $this->checkout()->assertRedirect('http://localhost/viewbilling?id=71&wakeup=1');

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => 0, 'total' => '10.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '3.25']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    private function checkout(array $payment = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/cart?action=viewcart', $payment + ['statuscart' => 'checkout', 'terms' => 1]);
    }
}
