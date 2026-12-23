<?php

namespace Tests\Support;

use app\admin\command\Cron;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\HostDriverDispatcher;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinanceTerminationCases
{
    private function prepareFinanceTermination(): void
    {
        $this->createProductEditTables(['dcim_buy_record']);
        DB::table('host')->where('id', 42)->update([
            'domainstatus' => 'Active', 'dcimid' => 70, 'dedicatedip' => '192.0.2.8',
            'username' => 'fixture-user', 'password' => 'fixture-secret', 'nextduedate' => 10000,
        ]);
        DB::table('products')->where('id', 3)->update(['qty' => 2, 'auto_terminate_email' => 1]);
        DB::table('dcim_buy_record')->insert(['hostid' => 42, 'status' => 1, 'show_status' => 0]);
    }

    public function test_finance_cancel_keeps_the_instance_until_deleted_and_cleans_only_once(): void
    {
        $this->prepareFinanceTermination();
        $pending = ['status' => 202, 'pending' => true, 'data' => ['cancel_request_id' => 61, 'domainstatus' => 'Active', 'idempotent' => 0]];
        $repeat = $pending;
        $repeat['data']['idempotent'] = 1;
        $deleted = ['status' => 200, 'completed' => true, 'data' => ['domainstatus' => 'Deleted']];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->times(3)->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/host/cancel')
                && $method === 'POST' && (int) $data['id'] === 70 && $data['type'] === 'Immediate'
        )->andReturn($pending, $repeat, $deleted);
        $this->mock(Email::class)->shouldReceive('sendEmail')->once()->andReturnUsing(function (): void {
            $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Deleted']);
        });
        $service = new Host;
        foreach ([$pending, $repeat] as $reply) {
            $this->assertFalse(HostDriverDispatcher::succeeded($reply));
            $accepted = $service->terminate(42);
            $this->assertSame(202, $accepted['status']);
            $this->assertSame(61, $accepted['cancel_request_id']);
            $this->assertSame(70, $accepted['termination_binding']['remote']);
            $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 70, 'dedicatedip' => '192.0.2.8', 'username' => 'fixture-user',
                'password' => 'fixture-secret', 'domainstatus' => 'Active', 'stream_info' => '{"token":"fixture-token"}']);
            $this->assertDatabaseHas('products', ['id' => 3, 'qty' => 2]);
            $this->assertDatabaseHas('dcim_buy_record', ['hostid' => 42, 'show_status' => 0]);
        }
        $this->assertSame(200, $service->terminate(42)['status']);
        $this->assertSame(200, $service->terminate(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0, 'domainstatus' => 'Deleted', 'dedicatedip' => '', 'password' => '', 'stream_info' => '']);
        $this->assertDatabaseHas('products', ['id' => 3, 'qty' => 3]);
        $this->assertDatabaseHas('dcim_buy_record', ['hostid' => 42, 'show_status' => 1]);
    }

    public function test_finance_cancel_admin_records_pending_and_keeps_binding_internal(): void
    {
        $this->prepareFinanceTermination();
        $this->createProductEditTables(['run_maping', 'user_token']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 202, 'pending' => true, 'data' => ['cancel_request_id' => 61],
        ]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/provision/default', ['id' => 42, 'func' => 'terminate'])
            ->assertOk()->assertJsonPath('status', 202)->assertJsonMissingPath('termination_binding');
        $task = DB::table('run_maping')->where('host_id', 42)->first();
        $arguments = json_decode($task->active_type_param, true);
        $this->assertSame(61, $arguments['cancel_request_id']);
        $this->assertSame(70, $arguments['termination_binding']['remote']);
        $this->assertStringContainsString('待确认', $task->description);
        $this->assertSame(0, (int) $task->status);
    }

    public function test_finance_cancel_signed_deletion_matches_pending_task_and_paid_term(): void
    {
        $this->prepareFinanceTermination();
        $this->createProductEditTables(['run_maping', 'cancel_requests']);
        DB::table('cancel_requests')->insert(['relid' => 42, 'type' => 'Immediate']);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 202, 'pending' => true, 'data' => ['cancel_request_id' => 61],
        ]);
        $this->mock(Email::class)->shouldReceive('sendEmail')->once();
        $notice = function (): array {
            $form = ['id' => '42', 'host_id' => '70', 'domainstatus' => 'Deleted', 'signature_version' => '2',
                'nonce' => bin2hex(random_bytes(16)), 'timestamp' => (string) now()->timestamp, 'rand_str' => 'fixture'];
            ksort($form, SORT_STRING);
            $form['signature'] = hash_hmac('sha256', json_encode($form, JSON_THROW_ON_ERROR), 'fixture-token');

            return $form;
        };
        $early = $notice();
        $this->postJson('/api/host/sync', $early)->assertJsonPath('status', 409);
        $this->postJson('/api/host/sync', $early)->assertJsonPath('status', 409);
        (new Cron)->cancellations();
        $task = DB::table('run_maping')->where('host_id', 42)->first();
        $this->assertSame(61, json_decode($task->active_type_param, true)['cancel_request_id']);
        $this->assertStringContainsString('待确认', $task->description);
        $this->assertDatabaseHas('cancel_requests', ['relid' => 42, 'status' => 0, 'delete_time' => 0]);
        DB::table('host')->where('id', 42)->update(['nextduedate' => 20000]);
        (new Cron)->cancellations();
        $this->postJson('/api/host/sync', $notice())->assertJsonPath('status', 409);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'password' => 'fixture-secret']);
        DB::table('host')->where('id', 42)->update(['nextduedate' => 10000]);
        $this->postJson('/api/host/sync', $notice())->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Deleted', 'password' => '', 'dcimid' => 0]);
        $this->assertDatabaseHas('products', ['id' => 3, 'qty' => 3]);
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => 1]);
        $this->assertDatabaseHas('cancel_requests', ['relid' => 42, 'status' => 1]);
    }

    #[DataProvider('uncertainTerminations')]
    public function test_finance_cancel_cannot_clear_an_unconfirmed_or_changed_instance(?array $reply, array $changed = []): void
    {
        $this->prepareFinanceTermination();
        $this->mock(Email::class)->shouldNotReceive('sendEmail');
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturnUsing(function () use ($reply, $changed) {
            if ($changed) {
                DB::table('host')->where('id', 42)->update($changed);
            }

            return $reply;
        });
        $result = (new Host)->terminate(42);
        $this->assertSame($changed ? 409 : 406, $result['status']);
        $this->assertDatabaseHas('host', $changed + ['id' => 42, 'domainstatus' => 'Active', 'password' => 'fixture-secret', 'dcimid' => 70]);
        $this->assertDatabaseHas('products', ['id' => 3, 'qty' => 2]);
    }

    public static function uncertainTerminations(): array
    {
        $completed = ['status' => 200, 'completed' => true, 'data' => ['domainstatus' => 'Deleted']];

        return [
            'empty response' => [null],
            'pending without request' => [['status' => 202, 'pending' => true]],
            'contradictory pending' => [['pending' => true] + $completed],
            'still active' => [['status' => 200, 'completed' => true, 'data' => ['domainstatus' => 'Active']]],
            'different instance' => [['status' => 200, 'completed' => true, 'data' => ['domainstatus' => 'Deleted', 'host_id' => 71]]],
            'rebound' => [$completed, ['dcimid' => 71]],
            'renewed' => [$completed, ['nextduedate' => 20000]],
        ];
    }
}
