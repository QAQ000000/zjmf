<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RunMapController;
use App\Http\LegacyRequest;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Invoices;
use App\Services\Logic\Renew;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AutomaticRenewalDatabase;
use Tests\TestCase;
use think\Request;

final class RenewalSuspensionTest extends TestCase
{
    use AutomaticRenewalDatabase;

    public static function reasons(): iterable
    {
        foreach (['balance', 'gateway', 'free'] as $entry) {
            foreach (['due-服务已到期', 'flow-超额', 'uncertifi-未实名', 'other-违规', 'self-暂停', 'due-人工冻结', '', 'debt', 'expired', 'disabled'] as $reason) {
                yield $entry.' '.$reason => [$entry, $reason];
            }
        }
    }

    #[DataProvider('reasons')]
    public function test_only_service_expiry_can_be_resumed(string $entry, string $case): void
    {
        if ($case === 'debt') {
            DB::table('orders')->insert(['id' => 61, 'invoiceid' => 91]);
            DB::table('invoices')->insert(['id' => 91, 'uid' => 7, 'type' => 'product', 'invoice_id' => 92, 'status' => 'Paid']);
            DB::table('invoices')->insert(['id' => 92, 'uid' => 7, 'type' => 'credit_limit', 'due_time' => $this->due, 'status' => 'Unpaid']);
        } elseif ($case === 'expired') {
            $this->due = strtotime('-3 months');
        } elseif ($case === 'disabled') {
            DB::table('configuration')->where('setting', 'cron_host_unsuspend')->update(['value' => '0']);
        }
        $reason = in_array($case, ['debt', 'expired', 'disabled'], true) ? 'due-服务已到期' : $case;
        DB::table('host')->update(['domainstatus' => 'Suspended', 'suspendreason' => $reason, 'nextduedate' => $this->due]);
        if ($entry === 'free') {
            $renew = new class extends Renew
            {
                public function free(): bool
                {
                    return $this->renewHandleIn('monthly', 51);
                }
            };
            $renew->is_admin = true;
            $this->assertTrue($renew->free());
        } else {
            $this->bill($entry === 'balance');
            if ($entry === 'balance') {
                $this->assertSame(200, (new Invoices)->useCreditPay(71)['status']);
            } else {
                DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
                (new Renew)->renewHandle(1);
            }
            $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'Y', 'status' => 'Completed']);
        }
        $resume = $case === 'due-服务已到期';
        $this->assertGreaterThan($this->due, DB::table('host')->value('nextduedate'));
        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => $resume ? 'Active' : 'Suspended', 'suspendreason' => $resume ? '' : $reason]);
        $this->assertSame((int) $resume, array_count_values($this->actions)['unsuspend'] ?? 0);
        $this->assertSame((int) $resume, DB::table('run_maping')->where('active_type', 3)->count());
        if ($resume) {
            $this->assertSame('due', json_decode(DB::table('run_maping')->where('active_type', 3)->value('active_type_param'), true)[2]);
        }
    }

    public function test_retry_rechecks_legacy_tasks_and_does_not_overwrite_a_new_restriction(): void
    {
        DB::table('host')->update(['domainstatus' => 'Suspended', 'suspendreason' => 'flow-超额', 'nextduedate' => time() + 86400]);
        $id = DB::table('run_maping')->insertGetId(['host_id' => 51, 'user_id' => 7, 'active_type' => 3, 'status' => 0,
            'description' => '账单支付 - 解除暂停 Host ID:51失败', 'active_type_param' => json_encode([51, 0, '', 0])]);
        $request = LegacyRequest::create('/admin/run_map/repeat_task', 'POST', ['rm_id' => $id]);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor();
        $retry = fn () => $controller->repeatTask(new Request($request))->getData(true)['status'];
        $this->assertSame(400, $retry());
        $this->assertSame([], $this->actions);
        DB::table('host')->update(['suspendreason' => 'due-服务已到期']);
        app(HostDriverDispatcher::class)->register('normal', ['unsuspend'], function ($action): array {
            $this->actions[] = $action;
            DB::table('host')->update(['suspendreason' => 'other-违规']);

            return ['status' => 200, 'msg' => 'OK'];
        });
        $this->assertSame(400, $retry());
        $this->assertSame(['unsuspend'], $this->actions);
        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => 'Suspended', 'suspendreason' => 'other-违规']);
    }
}
