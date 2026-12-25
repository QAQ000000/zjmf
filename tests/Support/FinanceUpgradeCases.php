<?php

namespace Tests\Support;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\FinanceUpgradeProgress;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinanceUpgradeCases
{
    public function test_paid_configuration_upgrade_saves_target_and_changes_recurring_amount_once(): void
    {
        (require base_path(self::MIGRATION))->up();
        $this->createProductEditTables(['orders', 'upgrades', 'run_maping', 'user_product_bates', 'user_products']);
        DB::table('host')->where('id', 42)->update(['dcimid' => 70, 'domainstatus' => 'Active', 'amount' => 30]);
        DB::table('orders')->insert(['id' => 73]);
        DB::table('upgrades')->insert(['id' => 74, 'uid' => 7, 'order_id' => 73, 'relid' => 42, 'type' => 'configoptions',
            'original_value' => '11=>12', 'new_value' => '13', 'recurring_change' => 5, 'status' => 'Pending', 'paid' => 'N']);
        DB::table('product_config_options')->insert(['id' => 11, 'option_type' => 1, 'upgrade' => 1, 'upstream_id' => 61]);
        DB::table('product_config_options_sub')->insert(['id' => 13, 'config_id' => 11, 'upstream_id' => 63]);
        $calls = [];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(function ($url, $payload) use (&$calls) {
            $path = basename($url);
            $calls[] = $path;

            return match ($path) {
                'upgrade_config_post' => ['status' => 200],
                'checkout_config_upgrade' => ['status' => 200, 'data' => ['orderid' => 75, 'invoiceid' => 76]],
                'apply_credit' => ['status' => 400, 'msg' => '余额不足'],
                'order_status' => ['status' => 200, 'data' => ['order_id' => 75, 'invoice_id' => 76, 'host_id' => 70, 'payment_state' => 'paid', 'state' => 'completed']],
            };
        });
        $upgrade = new Upgrade;
        $this->assertFalse($upgrade->doUpgrade(74));
        $this->assertFalse($upgrade->doUpgrade(74));
        $saved = json_decode(DB::table('run_maping')->sole()->active_type_param, true)['finance_upgrade'];
        $this->assertSame([61 => 63], $saved['payload']['configoption']);
        DB::table('product_config_options_sub')->where('id', 13)->update(['upstream_id' => 64]);
        $this->assertNotSame(200, $upgrade->completePaidUpgrade(74, 42, true)['status']);
        DB::table('product_config_options_sub')->where('id', 13)->update(['upstream_id' => 63]);
        $operation = json_decode(DB::table('run_maping')->sole()->active_type_param, true);
        $legacy = ['upgrade_id' => 74, 'legacy' => [42, ...$operation['arguments']]];
        $id = DB::table('run_maping')->insertGetId(['user_id' => 7, 'host_id' => 42, 'active_type' => 6, 'status' => 0,
            'active_type_param' => json_encode($legacy)]);
        $this->assertSame(200, $this->retryAdminTask($id));
        $this->assertDatabaseHas('run_maping', ['id' => $id, 'status' => 1]);
        $this->assertTrue($upgrade->doUpgrade(74));
        $this->assertSame(['upgrade_config_post', 'checkout_config_upgrade', 'apply_credit', 'order_status'], $calls);
        $this->assertDatabaseHas('host', ['id' => 42, 'amount' => 35]);
        $this->assertDatabaseCount('host_config_options', 1);
    }

    public static function financeFailures(): array
    {
        return [
            ['alternate', 2, true], ['alternate_wrong', 1, false],
            ['insufficient', 2, true], ['lost', 0, false], ['timeout', 1, false], ['interrupted', 1, true],
            ['paid_pending', 1, true], ['changed', 1, false], ['expired', 1, false], ['wrong_host', 1, false],
            ['wrong_invoice', 1, false], ['failed', 1, false], ['free', 0, true], ['legacy', 0, false],
        ];
    }

    #[DataProvider('financeFailures')]
    public function test_paid_finance_upgrade_recovers_only_the_original_order(string $case, int $payments, bool $completed): void
    {
        $this->replaceProductBeforeUpgrade(5);
        $this->createProductEditTables(['orders', 'upgrades', 'invoices', 'run_maping']);
        DB::table('upgrades')->insert(['id' => 74, 'uid' => 7, 'order_id' => 73, 'relid' => 42, 'type' => 'product',
            'original_value' => '3', 'new_value' => '4', 'status' => 'Pending', 'paid' => 'Y']);
        $target = (array) DB::table('products')->find(4);
        $host = HostUpstreamBinding::forHost(42);
        $record = ['host_id' => 42, 'paid_operation_id' => 74, 'description' => 'paid upgrade',
            'active_type_param' => [['target_upstream_binding' => $target], 0, 1]];
        if ($case !== 'legacy') {
            $record['finance_upgrade'] = FinanceUpgradeProgress::snapshot($host, $target);
        }
        $this->assertTrue((new RunMap)->saveMap($record, 0, 400, 6));
        $calls = [];
        $retry = false;
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(function ($url, $payload, $timeout, $method) use ($case, &$calls, &$retry) {
            $path = '/'.ltrim(parse_url($url, PHP_URL_PATH), '/');
            $calls[] = $path;
            $progress = json_decode(DB::table('run_maping')->sole()->active_type_param, true)['finance_upgrade'];
            if ($path === '/upgrade/upgrade_product_post') {
                return ['status' => 200];
            }
            if ($path === '/upgrade/checkout_upgrade_product') {
                $this->assertSame('creating', $progress['stage']);

                return match ($case) {
                    'lost' => ['status' => 400, 'uncertain' => true],
                    'free' => ['status' => 1001, 'data' => ['orderid' => 75]],
                    default => ['status' => 200, 'data' => ['orderid' => 75, 'invoiceid' => 76]],
                };
            }
            if ($path === '/apply_credit') {
                $this->assertSame(['paying', 75, 76, 76], [$progress['stage'], $progress['order_id'], $progress['invoice_id'], $payload['invoiceid']]);
                if ($case === 'interrupted') {
                    throw new \RuntimeException('lost response after payment');
                }
                if ($case === 'timeout') {
                    return ['status' => 400, 'uncertain' => true, 'msg' => '余额不足'];
                }

                return $retry || in_array($case, ['paid_pending', 'failed'], true) ? ['status' => 1001] : ['status' => 400, 'msg' => '余额不足'];
            }
            $this->assertSame('GET', $method);
            if ($path === '/get_invoices_detail') {
                $this->assertSame(['id' => 76], $payload);
                if (str_starts_with($case, 'alternate')) {
                    return ['status' => 400, 'http_code' => 400];
                }

                return ['status' => 200, 'data' => ['detail' => ['id' => 76, 'status' => $case === 'expired' ? 'Cancelled' : 'Unpaid']]];
            }
            if ($path === '/invoices/76') {
                $this->assertSame([], $payload);
                return ['status' => 200, 'data' => ['invoices' => ['id' => 76, 'status' => 'Unpaid'],
                    'host' => [98 => [['type' => $case === 'alternate' ? 'upgrade' : 'renew', 'rel_id' => 98]]]]];
            }
            $this->assertSame('/upgrade/order_status', $path);
            $this->assertSame(['orderid' => 75], $payload);
            $paid = in_array($case, ['interrupted', 'paid_pending', 'failed', 'free'], true) || count(array_keys($calls, '/apply_credit')) === 2;

            return ['status' => 200, 'data' => ['order_id' => 75, 'host_id' => $case === 'wrong_host' ? 71 : 70,
                'invoice_id' => $case === 'wrong_invoice' ? 77 : 76, 'payment_state' => $paid ? 'paid' : 'unpaid',
                'state' => $case === 'failed' ? 'failed' : ($paid && $retry ? 'completed' : 'pending')]];
        });
        $upgrade = new Upgrade;
        $this->assertNotSame(200, $upgrade->completePaidUpgrade(74, 42)['status']);
        $this->assertDatabaseHas('upgrades', ['id' => 74, 'status' => 'Pending']);
        if ($case === 'changed') {
            DB::table('host')->where('id', 42)->update(['dcimid' => 72]);
        }
        $retry = true;
        $result = $upgrade->completePaidUpgrade(74, 42, true);
        $this->assertSame($completed, $result['status'] === 200, $result['msg']);
        $this->assertSame($completed, $upgrade->completePaidUpgrade(74, 42, true)['status'] === 200);
        $this->assertSame($payments, count(array_keys($calls, '/apply_credit')));
        foreach (['/upgrade/upgrade_product_post', '/upgrade/checkout_upgrade_product'] as $path) {
            $this->assertSame($case === 'legacy' ? 0 : 1, count(array_keys($calls, $path)));
        }
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_upstream_pid' => $completed ? 32 : 31]);
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => (int) $completed]);
    }
}
