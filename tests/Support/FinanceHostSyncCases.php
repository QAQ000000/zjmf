<?php

namespace Tests\Support;

use app\admin\command\Cron;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinanceHostSyncCases
{
    private function financeNotice(array $fields = []): array
    {
        $form = $fields + [
            'id' => '42', 'host_id' => '92', 'type' => 'create', 'domainstatus' => 'Active',
            'domain' => 'finance.example.test', 'username' => '  测试用户  ', 'password' => 'demo&amp;pass',
            'os_url' => 'https://example.test/镜像', 'port' => '2222', 'dedicatedip' => '192.0.2.92',
            'nextduedate' => (string) self::UPSTREAM_DUE, 'signature_version' => '2',
            'timestamp' => (string) now()->timestamp, 'nonce' => bin2hex(random_bytes(16)), 'rand_str' => 'abc123',
        ];
        $canonical = array_map('strval', $form);
        ksort($canonical, SORT_STRING);
        $body = json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $form['signature'] = strtoupper(hash_hmac('sha256', $body, 'synthetic-callback-token'));

        return $form;
    }

    private function expectOneWelcome(): void
    {
        DB::table('products')->where('id', 3)->update(['welcome_email' => 41]);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->once()->andReturn(false);
        $this->mock(Email::class)->shouldReceive('sendEmail')->once()->with(41, 42, \Mockery::any());
    }

    public function test_finance_create_is_bound_and_does_not_shorten_the_paid_term_or_resend_welcome(): void
    {
        $this->expectOneWelcome();
        DB::table('host')->where('id', 42)->update(['nextduedate' => self::LOCAL_DUE]);
        $form = $this->financeNotice();
        $this->post('/api/host/sync', $form)->assertOk()->assertJsonPath('status', 200);
        $this->post('/api/host/sync', $form)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/api/host/sync', $this->financeNotice(['domain' => 'late.example.test']))->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'nextduedate' => self::LOCAL_DUE,
            'domain' => 'finance.example.test', 'username' => '  测试用户  ', 'port' => 2222]);
        $this->assertSame('demo&amp;pass', cmf_decrypt(DB::table('host')->value('password')));
        $this->assertDatabaseCount('run_maping', 1);
    }

    public function test_finance_ordinary_update_consumes_the_nonce_once_and_checks_the_remote_id(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);
        $form = $this->financeNotice(['type' => '', 'port' => 2201]);
        $this->postJson('/api/host/sync', $form)->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'port' => 2201]);
        DB::table('host')->where('id', 42)->update(['port' => 999]);
        $this->postJson('/api/host/sync', $form)->assertJsonPath('msg', '已处理该同步通知');
        $this->postJson('/api/host/sync', $this->financeNotice(['type' => '', 'host_id' => 93]))->assertJsonPath('status', 409);
        $this->assertDatabaseHas('host', ['id' => 42, 'port' => 999]);
    }

    public function test_finance_rejects_invalid_changed_mixed_and_expired_notices(): void
    {
        $notice = $this->financeNotice();
        $partial = $notice;
        unset($partial['os_url']);
        foreach ([
            $partial, $notice + ['extra' => 'changed'], array_replace($notice, ['port' => 1]),
            array_replace($notice, ['nonce' => []]), array_replace($notice, ['password' => 'changed']),
            $this->financeNotice(['nonce' => 'bad']), $this->financeNotice(['signature_version' => '3']),
            $this->financeNotice(['sync_nonce' => $notice['nonce']]),
            $this->financeNotice(['timestamp' => now()->timestamp - 301]),
            $this->financeNotice(['timestamp' => now()->timestamp + 302]),
        ] as $invalid) {
            $this->postJson('/api/host/sync', $invalid)->assertOk()->assertJsonPath('status', 400);
        }
        DB::table('host')->where('id', 42)->update(['dcimid' => 0]);
        $this->postJson('/api/host/sync', $notice)->assertJsonPath('status', 409);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    private function financeProbe(?\Closure $response): void
    {
        DB::table('products')->where('id', 3)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 5, 'upstream_pid' => 31]);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->where('id', 3)->update(['zjmf_api_id' => 6]);
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            $table->string('hostname');
            $table->string('username');
            $table->string('password');
            $table->integer('is_resource')->default(0);
        });
        DB::table('zjmf_finance_api')->insert(['id' => 5, 'hostname' => 'https://supplier.example.invalid',
            'username' => 'fixture', 'password' => aesPasswordEncode('fixture')]);
        Cache::put('zjmf_finance_jwt_5', 'fixture-jwt');
        $http = $this->mock(LegacyHttpClient::class);
        if (! $response) {
            $http->shouldNotReceive('request');

            return;
        }
        $http->shouldReceive('request')->once()->with('https://supplier.example.invalid//host/header',
            ['host_id' => 92], 30, 'GET', ['Authorization: Bearer fixture-jwt'])->andReturnUsing($response);
    }

    public function test_finance_notice_cannot_write_after_instance_supplier_changes(): void
    {
        $this->financeProbe(null);
        $switched = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$switched): void {
            if (! $switched && str_starts_with($sql, 'update ') && str_contains($sql, 'stream_info')) {
                $switched = true;
                DB::table('host')->where('id', 42)->update(['binding_zjmf_api_id' => 8]);
            }
        });
        $this->post('/api/host/sync', $this->financeNotice())->assertJsonPath('status', 200);
        $this->assertTrue($switched);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending', 'binding_zjmf_api_id' => 8]);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public function test_finance_probe_recovers_a_missing_callback_once_without_buying_again(): void
    {
        $this->financeProbe(fn () => ['status' => 200, 'data' => ['host_data' => [
            'domainstatus' => 'Active', 'productid' => '31', 'domain' => 'probed.example.test',
            'assignedips' => ['192.0.2.1', '192.0.2.2'], 'password' => 'probe-pass', 'nextduedate' => self::UPSTREAM_DUE,
        ]]]);
        $this->expectOneWelcome();
        DB::table('host')->where('id', 42)->update(['nextduedate' => self::LOCAL_DUE]);
        (new Cron)->hostInfo();
        (new Cron)->hostInfo();
        $this->postJson('/api/host/sync', $this->financeNotice())->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'nextduedate' => self::LOCAL_DUE,
            'assignedips' => '192.0.2.1,192.0.2.2', 'domain' => 'probed.example.test', 'binding_zjmf_api_id' => 5]);
        $this->assertSame('probe-pass', cmf_decrypt(DB::table('host')->value('password')));
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => 1, 'active_type' => 1]);
    }

    public function test_finance_callback_wins_during_probe_without_duplicate_welcome(): void
    {
        $this->financeProbe(function () {
            $this->post('/api/host/sync', $this->financeNotice())->assertJsonPath('status', 200);

            return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active', 'domain' => 'stale.example.test']]];
        });
        $this->expectOneWelcome();
        (new Cron)->hostInfo();
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'domain' => 'finance.example.test']);
        $this->assertDatabaseCount('run_maping', 1);
    }

    public function test_finance_probe_only_queries_existing_bindings_after_the_grace_period(): void
    {
        $this->financeProbe(null);
        foreach ([['dcimid' => 0], ['binding_zjmf_api_id' => 0], ['binding_api_type' => ''], ['regdate' => time()]] as $change) {
            DB::table('host')->where('id', 42)->update($change + ['dcimid' => 92, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5]);
            (new Cron)->hostInfo();
        }
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending']);
    }

    #[DataProvider('financeProbeFailures')]
    public function test_finance_probe_requires_a_matching_active_instance(array $response, array $changed): void
    {
        $this->financeProbe(function () use ($response, $changed) {
            if ($changed) {
                DB::table('host')->where('id', 42)->update($changed);
            }

            return $response;
        });
        (new Cron)->hostInfo();
        $this->assertDatabaseHas('host', $changed + ['domainstatus' => 'Pending', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public static function financeProbeFailures(): iterable
    {
        $response = fn (array $fields) => ['status' => 200, 'data' => ['host_data' => $fields + ['domainstatus' => 'Active']]];
        yield 'supplier error' => [['status' => 400], []];
        yield 'pending' => [$response(['domainstatus' => 'Pending']), []];
        yield 'other instance' => [$response(['id' => 93]), []];
        yield 'other product' => [$response(['productid' => 99]), []];
        yield 'supplier changed' => [$response([]), ['binding_zjmf_api_id' => 6]];
        yield 'instance changed' => [$response([]), ['dcimid' => 93]];
        yield 'owner changed' => [$response([]), ['uid' => 8]];
        yield 'suspended' => [$response([]), ['domainstatus' => 'Suspended']];
    }
}
