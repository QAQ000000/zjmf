<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Models\Host as HostModel;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Host;
use App\Services\Logic\Provision;
use App\Support\Credentials\CredentialCipher;
use App\Support\HostSyncSignature;
use app\admin\command\Cron;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class UpstreamProvisioningStateTest extends TestCase
{
    private const LOCAL_DUE = 1800000000;
    private const UPSTREAM_DUE = 1797321600;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-upstream-user']);
        DB::table('products')->insert(['id' => 3, 'name' => 'Synthetic product', 'type' => 'dcim', 'config_option1' => 'rent']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic owner']);
        DB::table('host')->insert([
            'id' => 42, 'productid' => 3, 'uid' => 7, 'serverid' => 6, 'dcimid' => 92,
            'domainstatus' => 'Pending', 'domain' => 'previous.example.test',
            'stream_info' => json_encode(['token' => 'synthetic-callback-token'], JSON_THROW_ON_ERROR),
        ]);

        $notifications = Mockery::mock(ClientNotifications::class);
        $notifications->shouldReceive('smsRecipient')->andReturn(false);
        $this->app->instance(ClientNotifications::class, $notifications);
    }

    public function test_valid_create_activates_once_and_duplicates_keep_current_data(): void
    {
        DB::table('server_groups')->insert(['id' => 5, 'name' => 'Fixture module']);
        DB::table('servers')->insert(['id' => 6, 'name' => 'Fixture interface']);
        DB::table('products')->where('id', 3)->update(['server_group' => 5]);

        $this->postJson('/api/host/sync', $this->creationNotice('new.example.test'))->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/api/host/sync', $this->creationNotice('stale.example.test', self::LOCAL_DUE))->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'domain' => 'new.example.test',
            'nextduedate' => self::UPSTREAM_DUE]);
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => 1]);
        $this->assertDatabaseCount('run_maping', 1);
        $description = DB::table('activity_log')->where('type_data_id', 42)->value('description');
        $this->assertStringContainsString('服务器模块:Fixture module - 接口:Fixture interface', $description);
    }

    #[DataProvider('ordinaryNoticeDates')]
    public function test_sync_only_advances_the_local_expiry(
        string $currentStatus,
        int $currentDue,
        int $upstreamDue,
        int $expectedDue,
    ): void {
        DB::table('host')->where('id', 42)->update([
            'domainstatus' => $currentStatus, 'nextduedate' => $currentDue, 'nextinvoicedate' => $currentDue,
        ]);
        $notice = HostSyncSignature::sign([
            'id' => 42, 'host_id' => 92, 'domainstatus' => 'Active', 'nextduedate' => $upstreamDue,
            'domain' => 'updated.example.test', 'dedicatedip' => '192.0.2.42', 'port' => 2222,
        ], 'synthetic-callback-token');

        $this->postJson('/api/host/sync', $notice)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', [
            'id' => 42, 'domainstatus' => 'Active', 'nextduedate' => $expectedDue, 'nextinvoicedate' => $currentDue,
            'domain' => 'updated.example.test', 'dedicatedip' => '192.0.2.42', 'port' => 2222,
        ]);
    }

    public static function ordinaryNoticeDates(): array
    {
        return [
            'active with an earlier upstream date' => ['Active', self::LOCAL_DUE, self::UPSTREAM_DUE, self::LOCAL_DUE],
            'active with a later upstream date' => ['Active', self::UPSTREAM_DUE, self::LOCAL_DUE, self::LOCAL_DUE],
            'suspended with an earlier upstream date' => ['Suspended', self::LOCAL_DUE, self::UPSTREAM_DUE, self::LOCAL_DUE],
            'suspended with a later upstream date' => ['Suspended', self::UPSTREAM_DUE, self::LOCAL_DUE, self::LOCAL_DUE],
            'pending with a local paid date' => ['Pending', self::LOCAL_DUE, self::UPSTREAM_DUE, self::LOCAL_DUE],
            'pending with a later upstream date' => ['Pending', self::UPSTREAM_DUE, self::LOCAL_DUE, self::LOCAL_DUE],
            'active without a local date' => ['Active', 0, self::UPSTREAM_DUE, self::UPSTREAM_DUE],
            'invalid upstream date' => ['Active', self::LOCAL_DUE, 0, self::LOCAL_DUE],
        ];
    }

    public function test_repeated_notices_cannot_shorten_expiry_after_changing_status_to_pending(): void
    {
        DB::table('host')->where('id', 42)->update([
            'domainstatus' => 'Active', 'nextduedate' => self::LOCAL_DUE, 'nextinvoicedate' => self::LOCAL_DUE,
        ]);
        foreach ([
            ['domainstatus' => 'Pending'],
            ['domainstatus' => 'Pending', 'nextduedate' => self::UPSTREAM_DUE],
            ['domainstatus' => 'Active', 'nextduedate' => self::UPSTREAM_DUE, 'type' => 'create'],
        ] as $fields) {
            $notice = HostSyncSignature::sign(['id' => 42, 'host_id' => 92] + $fields, 'synthetic-callback-token');
            $this->postJson('/api/host/sync', $notice)->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('host', [
                'id' => 42, 'domainstatus' => $fields['domainstatus'],
                'nextduedate' => self::LOCAL_DUE, 'nextinvoicedate' => self::LOCAL_DUE,
            ]);
        }
    }

    public function test_local_create_welcome_sms_includes_the_persisted_connection_port(): void
    {
        Queue::fake([SendSmsJob::class]);
        DB::table('configuration')->insert([
            ['setting' => 'shd_allow_sms_send', 'value' => '1'],
            ['setting' => 'shd_allow_sms_send_queue', 'value' => '1'],
        ]);
        DB::table('products')->where('id', 3)->update(['type' => 'other', 'server_group' => 5]);
        DB::table('host')->where('id', 42)->update(['dedicatedip' => '192.0.2.42', 'port' => 2222]);
        $this->app->instance(Provision::class, new class extends Provision
        {
            public function getParams($hostid = 0)
            {
                return [];
            }

            public function createAccount($hostid)
            {
                return ['status' => 200, 'msg' => ''];
            }
        });

        $notifications = Mockery::mock(ClientNotifications::class);
        $notifications->shouldReceive('smsRecipient')->once()->andReturn([
            'phone_code' => '86', 'phonenumber' => '13800000000',
        ]);
        $this->app->instance(ClientNotifications::class, $notifications);

        $this->assertSame(200, (new Host())->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active']);
        Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job): bool =>
            $job->payload['param']['product_mainip'] === '192.0.2.42:2222'
        );
        Queue::assertPushed(SendSmsJob::class, 1);
    }

    public function test_create_rechecks_pending_state_at_the_write_boundary(): void
    {
        $switched = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$switched): void {
            if (!$switched && str_starts_with($sql, 'update "host"') && str_contains($sql, '"stream_info"')) {
                $switched = true;
                DB::table('host')->where('id', 42)->update(['domainstatus' => 'Suspended']);
            }
        });

        $this->postJson('/api/host/sync', $this->creationNotice('stale.example.test'))->assertOk()->assertJsonPath('status', 200);

        $this->assertTrue($switched);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Suspended', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public function test_sync_rejects_state_without_the_current_signature_and_accepts_identity_only_legacy_notices(): void
    {
        $legacy = ['id' => '42'] + createSign(['id' => '42'], 'synthetic-callback-token');
        $this->postJson('/api/host/sync', $legacy)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/api/host/sync', $legacy + ['domain' => 'notice.example.test'])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public function test_sync_accepts_a_signed_form_notice_and_consumes_each_nonce_once(): void
    {
        $signed = $this->creationNotice('notice.example.test');
        $form = array_map(static fn ($value): string => (string) $value, $signed);
        $this->post('/api/host/sync', $form)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'domain' => 'notice.example.test']);

        $payload = ['id' => '42', 'username' => '  synthetic owner  '];
        $signedUpdate = HostSyncSignature::sign($payload, 'synthetic-callback-token');
        $this->postJson('/api/host/sync', $signedUpdate)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'username' => '  synthetic owner  ']);
        DB::table('host')->where('id', 42)->update(['username' => 'newer owner']);
        $this->postJson('/api/host/sync', $signedUpdate)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'username' => 'newer owner']);
    }

    public function test_sync_rejects_expired_and_incomplete_signed_notices(): void
    {
        $stale = $this->creationNotice('notice.example.test');
        $this->travel(301)->seconds();
        $this->postJson('/api/host/sync', $stale)->assertOk()->assertJsonPath('status', 400);

        $missing = $this->creationNotice('notice.example.test');
        unset($missing['signed_at']);
        $this->postJson('/api/host/sync', $missing)->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public function test_sync_signature_covers_all_routing_and_state_fields(): void
    {
        $token = 'synthetic-callback-token';
        $state = [
            'id' => '42', 'host_id' => '92', 'type' => 'create', 'domain' => 'notice.example.test',
            'domainstatus' => 'Active', 'username' => 'synthetic owner', 'password' => 'synthetic password',
            'os' => 'Fixture OS', 'os_url' => 'fixture-local', 'dedicatedip' => '192.0.2.42',
            'assignedips' => '192.0.2.43', 'port' => '22', 'nextduedate' => '1812345678',
            'suspendreason' => '', 'ippassword' => 'synthetic panel password',
        ];
        $notice = HostSyncSignature::sign($state, $token);
        $verified = HostSyncSignature::verify($notice, $token);
        $this->assertNotNull($verified);
        ksort($state);
        ksort($verified);
        $this->assertSame($state, $verified);

        foreach ($state as $field => $value) {
            $this->assertNull(HostSyncSignature::verify(array_replace($notice, [$field => $value . '1']), $token), $field);
            $missing = $notice;
            unset($missing[$field]);
            $this->assertNull(HostSyncSignature::verify($missing, $token), $field);
        }
    }

    public function test_sync_releases_its_claim_when_the_database_rejects_the_write(): void
    {
        $notice = HostSyncSignature::sign(['id' => '42', 'domain' => 'notice.example.test'], 'synthetic-callback-token');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fixture_reject_host_update BEFORE UPDATE ON host
            BEGIN
                SELECT RAISE(ABORT, 'fixture write unavailable');
            END;
            SQL);
        $this->postJson('/api/host/sync', $notice)->assertStatus(500);
        $this->assertDatabaseHas('host', ['id' => 42, 'domain' => 'previous.example.test']);
        DB::unprepared('DROP TRIGGER fixture_reject_host_update');

        $this->postJson('/api/host/sync', $notice)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 42, 'domain' => 'notice.example.test']);
    }

    public function test_cron_updates_the_retry_record_by_its_own_id_and_attempt_number(): void
    {
        foreach ([[9, 42, 2], [42, 9, 3], [18, 42, 5]] as [$id, $host, $attempts]) {
            DB::table('zjmf_pushhost')->insert([
                'id' => $id, 'host_id' => $host, 'num' => $attempts,
                'url' => 'https://callback.example.invalid/'.$id, 'post_data' => '{"id":'.$host.'}',
            ]);
        }
        $http = Mockery::mock(LegacyHttpClient::class);
        $http->shouldReceive('downstreamRequest')->with('https://callback.example.invalid/9', ['id' => 42])->once()
            ->andReturn(['status' => 200]);
        $http->shouldReceive('downstreamRequest')->with('https://callback.example.invalid/42', ['id' => 9])->once()
            ->andReturn(null);
        $this->app->instance(LegacyHttpClient::class, $http);

        (new Cron())->hostInfo();

        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 9, 'num' => 3, 'status' => 1]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 42, 'num' => 4, 'status' => 0]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 18, 'num' => 5, 'status' => 0]);
    }

    public function test_cron_skips_unreadable_push_payloads_without_updating_retry_records(): void
    {
        Exceptions::fake();
        $url = 'https://callback.example.invalid/api/host/sync';
        $unreadable = [
            1 => 'zcred:1:invalid-ciphertext',
            2 => 'zcred:2:unknown-format',
            3 => CredentialCipher::encrypt('{"id":91}', 'host'),
            4 => CredentialCipher::encrypt('invalid-json', 'pushhost'),
            5 => 'invalid-legacy-json',
        ];
        foreach ($unreadable + [6 => '{"id":91,"password":"fixture-legacy-password"}'] as $id => $data) {
            DB::table('zjmf_pushhost')->insert([
                'id' => $id, 'host_id' => 42, 'num' => 4, 'time' => 123, 'url' => $url, 'post_data' => $data,
            ]);
        }
        $http = Mockery::mock(LegacyHttpClient::class);
        $http->shouldReceive('downstreamRequest')->with($url, ['id' => 91, 'password' => 'fixture-legacy-password'])
            ->once()->andReturn(['status' => 200]);
        $this->app->instance(LegacyHttpClient::class, $http);

        (new Cron())->hostInfo();

        foreach ($unreadable as $id => $data) {
            $this->assertDatabaseHas('zjmf_pushhost', ['id' => $id, 'num' => 4, 'time' => 123, 'status' => 0, 'post_data' => $data]);
        }
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 6, 'num' => 5, 'status' => 1]);
        Exceptions::assertReportedCount(3);
    }

    #[RunInSeparateProcess]
    public function test_pending_host_probe_skips_a_failed_supplier_and_continues_with_others(): void
    {
        require_once base_path('tests/Fixtures/host-resource-driver.php');
        DB::table('products')->insert([
            ['id' => 4, 'api_type' => 'resource', 'zjmf_api_id' => 1],
            ['id' => 5, 'api_type' => 'resource', 'zjmf_api_id' => 2],
        ]);
        foreach (range(101, 105) as $id) {
            DB::table('host')->insert(['id' => $id, 'productid' => $id === 105 ? 5 : 4, 'dcimid' => $id, 'domainstatus' => 'Pending']);
        }
        DB::table('host')->where('id', 105)->update(['nextduedate' => self::LOCAL_DUE]);
        $calls = [];
        $this->app->instance('test.resourceCurl', static function ($productId, $path, $data) use (&$calls): array {
            $calls[] = $data['host_id'];

            return $productId === 4
                ? ['status' => 400]
                : ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active', 'nextduedate' => self::UPSTREAM_DUE]]];
        });

        (new Cron())->hostInfo();

        $this->assertSame([101, 102, 103, 105], $calls);
        $this->assertDatabaseHas('host', ['id' => 104, 'domainstatus' => 'Pending']);
        $this->assertDatabaseHas('host', ['id' => 105, 'domainstatus' => 'Active', 'nextduedate' => self::LOCAL_DUE]);
    }

    public function test_outbound_host_sync_signs_state_and_cron_refreshes_transport_with_the_same_nonce(): void
    {
        $url = 'https://callback.example.invalid/api/host/sync';
        $key = 'synthetic-downstream-token';
        DB::table('customfields')->insert(['id' => 1, 'type' => 'product', 'relid' => 3, 'fieldname' => '面板管理密码']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 42, 'value' => 'fixture-panel-password']);
        DB::table('host')->where('id', 42)->update([
            'password' => CredentialCipher::encrypt('fixture-host-password', 'host'),
            'stream_info' => json_encode([
                'downstream_url' => 'https://callback.example.invalid', 'downstream_token' => $key, 'downstream_id' => 91,
            ], JSON_THROW_ON_ERROR),
        ]);
        $sent = null;
        $http = Mockery::mock(LegacyHttpClient::class);
        $http->shouldReceive('downstreamRequest')->once()->with($url, Mockery::type('array'))
            ->andReturnUsing(function ($url, array $data) use (&$sent, $key) {
                $sent = $data;
                $form = array_map(static fn ($value): string => (string) $value, $data);
                $this->assertSame('previous.example.test', HostSyncSignature::verify($form, $key)['domain'] ?? null);
                $this->assertTrue(validateSign($form + ['token' => $key], $form['signature']));
                return null;
            });
        $this->app->instance(LegacyHttpClient::class, $http);
        pushHostInfo(42, '', 'create');

        $queued = DB::table('zjmf_pushhost')->where('host_id', 42)->first();
        $this->assertNotNull($queued);
        $this->assertStringStartsWith('zcred:1:', $queued->post_data);
        $this->assertStringNotContainsString('fixture-host-password', $queued->post_data);
        $this->assertStringNotContainsString('fixture-panel-password', $queued->post_data);
        $first = json_decode(CredentialCipher::decrypt($queued->post_data, 'pushhost'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($sent, $first);
        $this->assertSame('fixture-host-password', $first['password']);
        $this->assertSame('fixture-panel-password', $first['ippassword']);
        $this->travel(900)->seconds();
        $http->shouldReceive('downstreamRequest')->once()->with($url, Mockery::on(static function (array $data) use ($first, $key): bool {
            return $data['sync_nonce'] === $first['sync_nonce'] && $data['signed_at'] > $first['signed_at']
                && $data['password'] === $first['password'] && $data['ippassword'] === $first['ippassword']
                && (HostSyncSignature::verify($data, $key)['domain'] ?? null) === 'previous.example.test';
        }))->andReturn(['status' => 200]);
        (new Cron())->hostInfo();

        $this->assertDatabaseHas('zjmf_pushhost', ['id' => $queued->id, 'status' => 1, 'num' => 2, 'post_data' => $queued->post_data]);
    }

    #[DataProvider('unsuspendReplies')]
    public function test_cloud_unsuspend_requires_a_recognized_recovery_state(array $data, int $expected): void
    {
        DB::table('products')->where('id', 3)->update(['type' => 'dcimcloud']);
        $cloud = Mockery::mock(DcimCloud::class)->makePartial();
        $cloud->shouldReceive('setUrl')->with(6)->once();
        $cloud->shouldReceive('curl')->with('/clouds/92/unsuspend')->once()->andReturn(['status' => 'error']);
        $cloud->shouldReceive('curl')->with('/clouds/92', [], 20, 'GET')->once()->andReturn(['status' => 'success', 'data' => $data]);

        $this->assertSame($expected, $cloud->unsuspend(42)['status']);
    }

    public static function unsuspendReplies(): array
    {
        return [
            'missing' => [[], 400],
            'unknown' => [['status' => 'unknown'], 400],
            'suspend-task' => [['status' => 'task', 'task' => 'suspend'], 400],
            'on' => [['status' => 'on'], 200],
            'accepted-unsuspend-task' => [['status' => 'task', 'task' => 'unsuspend'], 200],
        ];
    }

    public function test_physical_sync_preserves_suspended_state_and_handles_missing_optional_details(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Suspended']);
        $hostModel = Mockery::mock(HostModel::class);
        $hostModel->shouldReceive('getProvisionParams')->with(42)->once()->andReturn(['configoptions' => ['bwt' => 4]]);
        $this->app->instance(HostModel::class, $hostModel);
        $dcim = Mockery::mock(Dcim::class)->makePartial();
        $dcim->shouldReceive('setUrl')->with(6)->once();
        $dcim->shouldReceive('post')->with('ipmiSync', Mockery::on(static fn ($data) => $data['domainstatus'] === 'Suspended'))->once()
            ->andReturn(['status' => 'success', 'password' => 'synthetic', 'zhuip' => '192.0.2.5', 'wltag' => 'updated.example.test']);

        $this->assertSame(200, $dcim->sync(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Suspended', 'dedicatedip' => '192.0.2.5', 'domain' => 'updated.example.test']);
    }

    public function test_physical_reinstall_supplies_confirmation_defaults_and_returns_the_challenge(): void
    {
        DB::table('product_config_links')->insert(['pid' => 3, 'gid' => 4]);
        DB::table('product_config_options')->insert(['id' => 18, 'gid' => 4, 'option_type' => 5]);
        DB::table('product_config_options_sub')->insert(['id' => 19, 'config_id' => 18, 'option_name' => 'ubuntu|Ubuntu']);
        $dcim = Mockery::mock(Dcim::class)->makePartial();
        $dcim->is_admin = true;
        $dcim->shouldReceive('setUrl')->with(6)->once();
        $dcim->shouldReceive('post')->with('reinstallSystem', Mockery::on(static fn ($data) =>
            $data['check_disk_size'] === 0 && $data['disk'] === 0 && $data['part_type'] === 0 && $data['mos'] === 'ubuntu'))->once()
            ->andReturn(['status' => 'confirm', 'msg' => 'Confirm the disk change']);

        $result = $dcim->reinstall(42, ['rootpass' => 'SyntheticPassword1!', 'mos' => 19]);

        $this->assertSame(['status' => 400, 'msg' => 'Confirm the disk change', 'confirm' => true], $result);
        $this->assertDatabaseHas('host', ['id' => 42, 'os' => '']);
    }

    public function test_provision_ticket_methods_ignore_unimplemented_module_callbacks(): void
    {
        $provision = new class extends Provision
        {
            public function getParams($hostid = 0)
            {
                return ['module_type' => 'synthetic_module_without_ticket_callbacks'];
            }

            public function checkAndRequire($module = '')
            {
                return true;
            }
        };

        $this->assertNull($provision->createTicket(42, []));
        $this->assertNull($provision->replyTicket(42, []));
    }

    private function creationNotice(string $domain, int $due = self::UPSTREAM_DUE): array
    {
        return HostSyncSignature::sign(
            ['id' => '42', 'host_id' => 92, 'type' => 'create', 'domainstatus' => 'Active', 'domain' => $domain,
                'nextduedate' => $due],
            'synthetic-callback-token',
        );
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'productid', 'orderid', 'serverid', 'port', 'dcimid', 'regdate', 'nextduedate', 'nextinvoicedate', 'create_time', 'dcim_os', 'dcim_area',
                'bwlimit', 'bwusage', 'lastupdate', 'show_last_act_message'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['stream_info', 'domainstatus', 'domain', 'username', 'password', 'os', 'os_url', 'suspendreason',
                'assignedips', 'dedicatedip', 'reinstall_info'] as $name) {
                $table->string($name)->default('');
            }
            $table->string('billingcycle')->default('monthly');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            foreach (['api_type', 'type', 'pay_type', 'name', 'host', 'config_option1', 'upstream_price_type', 'upstream_price_value'] as $name) {
                $table->string($name)->default('');
            }
            $table->string('password')->default('{"show":0}');
            foreach (['welcome_email', 'server_group', 'zjmf_api_id', 'upstream_pid'] as $name) {
                $table->integer($name)->default(0);
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('email')->default('');
            $table->integer('send_close')->default(0);
        });
        foreach (['servers', 'server_groups'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->default('');
            });
        }
        Schema::create('dcim_servers', function (Blueprint $table): void {
            $table->integer('serverid');
            $table->string('auth')->default('');
            $table->integer('reinstall_times')->default(0);
            $table->string('os')->default('');
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->integer('relid');
            $table->string('fieldname');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('fieldid');
            $table->integer('relid');
            $table->string('value');
        });
        Schema::create('zjmf_pushhost', function (Blueprint $table): void {
            $table->id();
            $table->integer('host_id');
            $table->integer('num');
            $table->integer('time')->default(0);
            $table->integer('status')->default(0);
            $table->string('post_data');
            $table->string('url');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'last_execute_time', 'create_time'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $name) {
                $table->string($name)->default('');
            }
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['user', 'usertype', 'description', 'ipaddr', 'port'] as $name) {
                $table->string($name)->default('');
            }
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('gid');
            $table->integer('option_type');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->id();
            $table->integer('config_id');
            $table->string('option_name');
        });
    }
}
