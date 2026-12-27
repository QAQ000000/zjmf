<?php

namespace Tests\Feature;

use App\Jobs\InvoicePaidJob;
use App\Jobs\LegacyThinkJob;
use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Services\Logic\Sms;
use app\queue\job\AutoCreate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

trait CartFulfillmentCases
{
    public static function provisioningCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable with order provisioning" => [$channel, 'order', 'monthly', false];
            yield "$channel, payable with payment provisioning" => [$channel, 'payment', 'monthly', false];
            yield "$channel, zero invoice with order provisioning" => [$channel, 'order', 'monthly', true];
            yield "$channel, zero invoice with payment provisioning" => [$channel, 'payment', 'monthly', true];
            yield "$channel, free without invoice with payment provisioning" => [$channel, 'payment', 'free', true];
        }
    }

    public static function checkoutNotificationCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, SMS allowed" => [$channel, false];
            yield "$channel, SMS disabled" => [$channel, true];
        }
    }

    #[DataProvider('checkoutNotificationCases')]
    public function test_payable_checkout_queues_native_notifications_after_writing_the_order(string $channel, bool $smsDisabled): void
    {
        $template = array_column(config('message_template_type'), 'id', 'name')['new_order_notice'];
        Schema::create('message_template_link', static function (Blueprint $table): void {
            $table->integer('type');
            $table->integer('range_type');
            $table->string('sms_operator');
            $table->boolean('is_use');
        });
        DB::table('message_template_link')->insert([
            'type' => $template, 'range_type' => 0, 'sms_operator' => 'fixture', 'is_use' => 1,
        ]);
        DB::table('configuration')->insert(['setting' => 'shd_allow_sms_send_queue', 'value' => '1']);
        DB::table('clients')->where('id', 7)->update([
            'phone_code' => '+86', 'phonenumber' => '13800138000', 'send_close' => $smsDisabled,
        ]);
        DB::table('user')->insert(['id' => 8, 'is_receive' => 1]);
        $this->mock(Sms::class)->shouldReceive('getSmsOperator')->with(0)->once()->andReturn('fixture');
        $this->seedCart([$this->boundaryCartLine()]);
        $dispatches = [];
        Queue::afterPushing(static function ($job) use (&$dispatches): void {
            if ($job instanceof SendMailJob || $job instanceof SendSmsJob) {
                $dispatches[] = [DB::transactionLevel(), DB::table('orders')->count()];
            }
        });
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path, [])->assertOk()->assertJsonPath('status', 200);

        $hostId = DB::table('host')->sole()->id;
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(array_fill(0, $smsDisabled ? 3 : 4, [0, 1]), $dispatches);
        Queue::assertPushed(SendMailJob::class, 3);
        Queue::assertPushedOn('mail', SendMailJob::class, static fn (SendMailJob $job): bool =>
            $job->payload['admin'] === true && ($job->payload['adminid'] ?? null) === 8
            && $job->payload['relid'] === $hostId && isset($job->payload['queue_req']['domain']));
        Queue::assertPushedOn('mail', SendMailJob::class, static fn (SendMailJob $job): bool =>
            $job->payload['admin'] === false && $job->payload['relid'] === $hostId);
        if ($smsDisabled) {
            Queue::assertNotPushed(SendSmsJob::class);
        } else {
            Queue::assertPushedOn('sms', SendSmsJob::class, static fn (SendSmsJob $job): bool =>
                $job->payload['type'] === $template
                && $job->payload['phone'] === ($channel === 'home' ? '13800138000' : '+8613800138000')
                && $job->payload['uid'] === 7 && $job->payload['param']['product_name'] === 'Plan Alpha');
        }
        Queue::assertNotPushed(LegacyThinkJob::class);
    }

    #[DataProvider('provisioningCases')]
    public function test_settlement_commits_the_order_before_provisioning_and_paid_invoice_dispatch(
        string $channel, string $autoSetup, string $cycle, bool $zeroTotal
    ): void {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => $autoSetup,
            'pay_type' => json_encode(['pay_type' => $cycle === 'free' ? 'free' : 'recurring']),
        ]);
        if ($zeroTotal) {
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []],
        ]);

        $events = [];
        Queue::afterPushing(function ($job, $data) use (&$events): void {
            if ($job instanceof InvoicePaidJob) {
                $events[] = [InvoicePaidJob::class, DB::transactionLevel(), DB::table('invoices')->value('status'),
                    DB::table('paid_invoice_dispatches')->where('id', $job->payload['dispatch_id'])->value('invoice_id')];
            } elseif ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $events[] = [AutoCreate::class, DB::transactionLevel(), DB::table('invoices')->value('status'), $data['data']['hid']];
            }
        });

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoiceId = (int) DB::table('invoices')->value('id');
        $hostId = DB::table('host')->sole()->id;
        $prePaymentStatus = $cycle === 'free' ? null : ($zeroTotal ? 'Paid' : 'Unpaid');
        $expected = [];
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame(0, DB::transactionLevel());
        if ($autoSetup === 'order') {
            $expected[] = [AutoCreate::class, 0, $prePaymentStatus, $hostId];
        }
        if ($zeroTotal) {
            $expected[] = $cycle === 'free' ? [AutoCreate::class, 0, null, $hostId] : [InvoicePaidJob::class, 0, 'Paid', $invoiceId];
        }
        $this->assertEquals($expected, $events);
    }

    public static function zeroPriceCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, zero invoice" => [$channel, 'monthly'];
            yield "$channel, free without invoice" => [$channel, 'free'];
        }
    }

    #[DataProvider('zeroPriceCases')]
    public function test_zero_price_settlement_records_payment_and_fulfillment_without_plugins(string $channel, string $cycle): void
    {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => 'payment',
            'pay_type' => json_encode(['pay_type' => $cycle === 'free' ? 'free' : 'recurring']),
        ]);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []],
        ]);
        $queued = [];
        Queue::afterPushing(function ($job, $data) use (&$queued): void {
            if ($job instanceof InvoicePaidJob) {
                $queued[] = [InvoicePaidJob::class, DB::table('paid_invoice_dispatches')->where('id', $job->payload['dispatch_id'])->value('invoice_id')];
            } elseif ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $queued[] = [AutoCreate::class, $data['data']['hid']];
            }
        });

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $response = $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $hostId = DB::table('host')->sole()->id;
        $response->assertJsonPath('data.hostid', [$hostId]);
        if ($cycle === 'free') {
            $this->assertDatabaseCount('invoices', 0);
            $this->assertDatabaseHas('run_maping', ['host_id' => $hostId, 'status' => 0, 'from_type' => 300]);
            $this->assertSame([[AutoCreate::class, $hostId]], $queued);
        } else {
            $this->assertDatabaseEmpty('run_maping');
            $invoice = DB::table('invoices')->sole();
            $this->assertSame('Paid', $invoice->status);
            $this->assertSame('Paid', $invoice->payment_status);
            $this->assertGreaterThan(0, $invoice->paid_time);
            $this->assertSame([[InvoicePaidJob::class, $invoice->id]], $queued);
        }
    }

    #[DataProvider('channels')]
    public function test_first_order_provisioning_failure_does_not_skip_remaining_hosts_or_zero_payment(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $attempts = [];
        Queue::beforePushing(function ($job, $data) use (&$attempts): void {
            if ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $attempts[] = $data['data']['hid'];
                if (count($attempts) === 1) {
                    throw new \RuntimeException('synthetic provisioning queue failure');
                }
            }
        });

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $this->assertSame(DB::table('host')->orderBy('id')->pluck('id')->all(), $attempts);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        Queue::assertPushed(InvoicePaidJob::class);
    }

    #[DataProvider('channels')]
    public function test_failed_invoice_dispatch_does_not_undo_zero_invoice_payment(string $channel): void
    {
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $dispatches = 0;
        Queue::beforePushing(function ($job) use (&$dispatches): void {
            if ($job instanceof InvoicePaidJob) {
                $dispatches++;
                throw new \RuntimeException('synthetic paid invoice queue failure');
            }
        });

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => DB::table('invoices')->value('id'), 'status' => 'pending']);
        $this->assertSame(1, $dispatches);
        Queue::assertNothingPushed();
    }

    public static function multiHostNavigationCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable invoice" => [$channel, false];
            yield "$channel, zero-cost invoice" => [$channel, true];
        }
    }

    #[DataProvider('multiHostNavigationCases')]
    public function test_multiple_hosts_use_the_product_navigation_link_for_the_invoice(string $channel, bool $zeroTotal): void
    {
        if ($zeroTotal) {
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([
            ['id' => 71, 'nav_type' => 2, 'relid' => '11'],
        ])]);
        DB::table('nav')->insert(['id' => 71, 'url' => 'service?id=71']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $response = $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoice = DB::table('invoices')->sole();
        $this->assertSame('service?id=71', $invoice->url);
        $hosts = DB::table('host')->where('orderid', DB::table('orders')->sole()->id)->orderBy('id')->pluck('id');
        $this->assertCount(2, $hosts);
        $this->assertSame($hosts->all(), DB::table('invoice_items')->where('invoice_id', $invoice->id)
            ->where('type', 'host')->orderBy('rel_id')->pluck('rel_id')->all());
        if ($zeroTotal) {
            $response->assertJsonPath('data.url', 'service?id=71')->assertJsonPath('data.hostid', $hosts->all());
        } else {
            $response->assertJsonPath('data.invoiceid', $invoice->id);
        }
    }
}
