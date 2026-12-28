<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PublicController;
use App\Services\Billing\Admin\InvoiceContext;
use App\Services\Billing\Admin\InvoiceRefunds;
use App\Services\Logic\Host;
use App\Services\Logic\PaidInvoiceEffects;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\PendingResourceRetryInput;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaidInvoiceEffectRefundTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Requires the isolated MySQL runner.');
        }
        $this->assertIsolatedTestDatabase();
        require_once __DIR__.'/../Fixtures/pending_resource_retry_effects.php';
        $this->createTables();
        $controller = (new \ReflectionClass(PublicController::class))->newInstanceWithoutConstructor();
        $this->app->instance(PublicController::class, $controller);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'effect-refund-fixture']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'paid_time' => 123]);
        DB::table('invoice_items')->insert(['id' => 21, 'invoice_id' => 71, 'rel_id' => 51, 'type' => 'host']);
        DB::table('accounts')->insert(['id' => 25, 'invoice_id' => 71, 'uid' => 7, 'currency' => 'CNY', 'amount_in' => '25.00']);
        DB::table('host')->insert(['id' => 51, 'domainstatus' => 'Pending']);
        DB::table('paid_invoice_dispatches')->insert([
            'id' => 61, 'invoice_id' => 71, 'paid_time' => 123, 'email' => false, 'is_admin' => false,
            'domain' => '', 'root_url' => '', 'status' => 'running',
        ]);
        (new PaidInvoiceEffects(61))->prepare(21, 'create');
    }

    public function test_inline_invoice_job_restores_null_and_absent_domain_attributes_even_on_failure(): void
    {
        $attributes = request()->attributes;
        $attributes->set('queue_domain', null);
        $seen = [];
        DB::listen(static function ($query) use ($attributes, &$seen) {
            if (str_contains($query->sql, 'invoices')) {
                $seen[] = $attributes->get('queue_domain');
            }
        });
        foreach (['one.test:8080', 'two.test:9000'] as $domain) {
            (new \App\Jobs\InvoicePaidJob(['invoiceid' => 999, 'queue_req' => ['domain' => $domain, 'rootUrl' => '/app']]))->handle();
            $this->assertTrue($attributes->has('queue_domain'));
            $this->assertNull($attributes->get('queue_domain'));
            $this->assertFalse($attributes->has('queue_rootUrl'));
        }
        $this->assertSame(['one.test:8080', 'two.test:9000'], $seen);
        Schema::drop('invoices');
        try {
            (new \App\Jobs\InvoicePaidJob(['invoiceid' => 999, 'queue_req' => ['domain' => 'broken.test']]))->handle();
            $this->fail('Expected invoice read to fail');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue($attributes->has('queue_domain'));
            $this->assertNull($attributes->get('queue_domain'));
        }
    }

    public function test_receiver_rejects_late_provisioning_after_full_refund(): void
    {
        $this->mock(Host::class)->shouldNotReceive('createFinal');

        $this->assertSame(200, $this->refund()['status']);
        $this->receiveProvisioning()->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data.0', false);

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded']);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'refund' => 25, 'amount_out' => '25.00']);
        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => 'Pending']);
        $this->assertDatabaseMissing('paid_invoice_effects', ['dispatch_id' => 61, 'status' => 'completed']);
    }

    public function test_invoice_refund_is_blocked_during_http_provisioning(): void
    {
        $refund = null;
        $this->mock(Host::class)->shouldReceive('createFinal')->once()->with(51, '')->andReturnUsing(function () use (&$refund) {
            $refund = $this->refundOnSeparateConnection();

            return ['skipped' => true];
        });

        $this->receiveProvisioning()->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0', true);
        $this->assertSame(409, $refund['status']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseHas('paid_invoice_effects', ['dispatch_id' => 61, 'status' => 'completed']);
        $this->assertSame(200, $this->refund()['status']);
    }

    public function test_replayed_http_provisioning_does_not_call_the_driver_twice(): void
    {
        $this->mock(Host::class)->shouldReceive('createFinal')->once()->with(51, '')->andReturn(['skipped' => true]);

        $this->receiveProvisioning()->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0', true);
        $this->receiveProvisioning()->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0', true);

        $this->assertDatabaseCount('paid_invoice_effects', 1);
        $this->assertDatabaseHas('paid_invoice_effects', ['dispatch_id' => 61, 'item_id' => 21, 'status' => 'completed']);
    }

    private function receiveProvisioning(): TestResponse
    {
        $tasks = [(new PaidInvoiceEffects(61))->task(21, 'create', ['ip' => ''])];
        $batch = [['url' => 'paid_invoice_effects', 'data' => $tasks]];
        $cacheKey = md5(json_encode($batch, JSON_THROW_ON_ERROR));
        $token = bin2hex(random_bytes(16));
        Cache::put($cacheKey, $token, 60);
        $payload = $batch + ['token' => $token, 'sign' => legacyAsyncPayloadSign($batch)];
        PendingResourceRetryInput::$body = json_encode($payload, JSON_THROW_ON_ERROR);
        $response = $this->postJson('/admin/async_curl_multi', $payload);
        $this->assertFalse(Cache::has($cacheKey));

        return $response;
    }

    private function refundOnSeparateConnection(): array
    {
        $connection = DB::getDefaultConnection();
        config(['database.connections.effect_refund' => config('database.connections.'.$connection)]);
        DB::setDefaultConnection('effect_refund');
        try {
            return $this->refund();
        } finally {
            DB::setDefaultConnection($connection);
            DB::purge('effect_refund');
        }
    }

    private function refund(): array
    {
        $request = new class
        {
            public function param(): array
            {
                return ['id' => 25, 'type' => 'only'];
            }
        };
        $noop = static fn () => null;
        $context = new InvoiceContext(
            static fn () => $request, $noop, $noop, static fn () => ['Invoice_admin_refund' => 'Refund %s %s %s'],
            static fn () => true, static fn () => true, static fn () => false,
            ['time' => time(...), 'active_log_final' => $noop],
        );

        return (new InvoiceRefunds($context))->refund()->getData(true);
    }

    private function createTables(): void
    {
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('user', static fn (Blueprint $table) => $table->id());
        Schema::create('invoices', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('uid');
            $table->string('status');
            $table->string('type');
            $table->unsignedInteger('paid_time');
            $table->unsignedInteger('delete_time')->default(0);
            $table->boolean('is_delete')->default(false);
            $table->boolean('is_aff')->default(false);
            $table->decimal('credit')->default(0);
        });
        Schema::create('invoice_items', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('invoice_id');
            $table->unsignedInteger('uid')->default(7);
            $table->unsignedInteger('rel_id');
            $table->string('type');
            $table->unsignedInteger('delete_time')->default(0);
        });
        Schema::create('accounts', static function (Blueprint $table): void {
            $table->id();
            foreach (['invoice_id', 'uid', 'refund', 'create_time', 'pay_time', 'delete_time'] as $field) {
                $table->unsignedInteger($field)->default(0);
            }
            foreach (['currency', 'description', 'gateway', 'trans_id'] as $field) {
                $table->string($field)->default('');
            }
            $table->decimal('amount_in')->default(0);
            $table->decimal('amount_out')->default(0);
        });
        Schema::create('host', static function (Blueprint $table): void {
            $table->id();
            $table->string('domainstatus');
            $table->unsignedInteger('orderid')->default(0);
        });
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoiceid', 'delete_time'] as $field) {
                $table->unsignedInteger($field)->default(0);
            }
            $table->decimal('amount')->default(0);
        });
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
    }
}
