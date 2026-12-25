<?php

namespace Tests\Support;

use App\Services\Bots\BotNotifications;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\HostDriverDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

trait AutomaticRenewalDatabase
{
    use ProductEditDatabase;

    private array $actions = [];

    private int $due;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::connection()->setTablePrefix('shd_');
        }
        $this->createProductEditTables([
            'clients', 'host', 'products', 'orders', 'configuration', 'invoices', 'invoice_items', 'renew_cycle',
            'credit', 'accounts', 'upgrades', 'activity_log', 'admin_log', 'run_maping', 'cancel_requests', 'message_template', 'user',
        ]);
        foreach (['2026_11_28_000009_create_paid_invoice_dispatches_table', '2026_12_02_000004_create_paid_invoice_effects_table',
            '2026_12_02_000005_create_paid_upstream_renewals_table', '2026_12_05_000003_add_credit_operation_provenance'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        Queue::fake();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->mock(BotNotifications::class)->shouldIgnoreMissing();
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        DB::table('configuration')->insert([
            ['setting' => 'cron_host_unsuspend', 'value' => '1'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'ar-fixture'],
        ]);
        $this->due = time() - 3600;
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture', 'credit' => 30]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'api_type' => 'normal', 'server_group' => 1,
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'orderid' => 61, 'domainstatus' => 'Active',
            'billingcycle' => 'monthly', 'nextduedate' => $this->due, 'amount' => 10, 'initiative_renew' => 1]);
        app(HostDriverDispatcher::class)->register('normal', ['renew', 'unsuspend'], function ($action): array {
            $this->actions[] = $action;

            return ['status' => 200, 'msg' => 'OK'];
        });
    }

    private function bill(bool $cron = true): void
    {
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid',
            'is_cron' => (int) $cron, 'subtotal' => 10, 'total' => 10, 'due_time' => $this->due]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51, 'amount' => 10]);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'uid' => 7, 'expire_time' => $this->due,
            'new_cycle' => 'monthly', 'new_recurring_amount' => 10, 'status' => 'Pending', 'paid' => 'N']);
    }
}
