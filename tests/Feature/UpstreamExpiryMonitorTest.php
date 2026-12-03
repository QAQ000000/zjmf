<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Services\PluginManager;
use App\Services\Upstream\ExpiryMonitor;
use App\Services\Upstream\ExpiryMonitorSettings;
use App\Services\Upstream\ExpiryUpstream;
use App\Services\Upstream\ExpiryWebhook;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;
use Tests\TestCase;

final class UpstreamExpiryMonitorTest extends TestCase
{
    private const DUE = 1800000000;
    private const API = '/admin/upstream_expiry_monitor/';
    private const RULE = 'app\\admin\\controller\\UpstreamExpiryMonitorController';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->createTables();
        $this->app->instance(ExpiryWebhook::class, new class extends ExpiryWebhook {
            protected function resolve(string $host): array
            {
                return match ($host) {
                    'hooks.example.test' => ['8.8.8.8'],
                    'mixed.example.test' => ['8.8.8.8', '10.0.0.7'],
                    default => [],
                };
            }
        });
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();
    }

    public function test_migration_is_idempotent_and_assigns_the_menu_and_five_permissions(): void
    {
        $migration = require base_path('database/migrations/2026_12_02_000001_create_upstream_expiry_monitor.php');
        $migration->up();
        $menu = DB::table('auth_rule')->where('name', self::RULE)->sole();
        $this->assertSame([2110, 720, 1, 1, '/upstream-expiry-monitor'], [
            $menu->pid, $menu->order, $menu->is_display, $menu->status, $menu->url,
        ]);
        $this->assertSame(['CN', 'HK', 'US', 'zh-cn', 'zh-hk', 'en-us'], array_keys(json_decode($menu->language_map, true)));
        $this->assertSame(5, DB::table('auth_rule')->where('pid', $menu->id)->count());
        $this->assertSame('', DB::table('user')->find(1)->other_contact);
        $migration->down();
        $this->assertFalse(Schema::hasTable('upstream_expiry_monitors'));
        $this->assertFalse(Schema::hasTable('upstream_expiry_alert_logs'));
        $this->assertSame(0, DB::table('auth_rule')->where('pid', $menu->id)->count());
    }

    public function test_status_option_labels_accept_legacy_strings_and_named_status_arrays(): void
    {
        config(['public.domainstatus' => [
            'All' => '全部', 'Deleted' => ['name' => '已删除'],
            'Active' => ['name' => '运行中', 'color' => 'green'],
            'Pending' => '等待开通', 'Suspended' => ['color' => 'red'],
        ]]);

        $this->withSession(['ADMIN_ID' => 1])->getJson(self::API.'config')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(3, 'data.host_status_options')
            ->assertJsonPath('data.host_status_options.0.label', '运行中')
            ->assertJsonPath('data.host_status_options.1.label', '等待开通')
            ->assertJsonPath('data.host_status_options.2.label', '已暂停');
    }

    #[RunInSeparateProcess]
    public function test_real_driver_adapters_batch_by_supplier_and_fallback_without_aborting(): void
    {
        require_once base_path('tests/Fixtures/host-resource-driver.php');
        $this->host(1, 'zjmf_api', 90);
        $this->host(2, 'zjmf_api', 91);
        $this->host(3, 'resource', 92);
        $this->host(4, 'whmcs', 0);
        $this->host(5, 'whmcs', 0);
        $this->host(6, 'zjmf_api', 96, supplier: 2);
        $this->host(7, 'manual', 97);
        $this->host(8, 'zjmf_api', 0);
        $this->host(9, 'whmcs', 0);
        $this->host(10, 'zjmf_api', 100, due: 0);
        $this->host(11, 'zjmf_api', 101, status: 'Pending');
        $this->host(12, 'zjmf_api', 102, cycle: 'onetime');
        $this->host(13, 'resource', 103);
        // The product changed upstream after purchase. The existing instance still uses its snapshot.
        DB::table('host')->where('id', 1)->update(['binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 1]);
        DB::table('products')->where('id', 1)->update(['api_type' => 'manual', 'zjmf_api_id' => 9]);
        foreach ([4, 5] as $id) {
            DB::table('customfields')->insert(['id' => $id, 'relid' => $id, 'type' => 'product', 'fieldname' => 'hostid']);
            DB::table('customfieldsvalues')->insert(['relid' => $id, 'fieldid' => $id, 'value' => (string) (90 + $id)]);
        }

        Cache::put('zjmf_finance_jwt_1', 'fixture-jwt', 600);
        Cache::put('zjmf_finance_jwt_2', 'fixture-jwt', 600);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->with('https://supplier-1.example.test/cart/hostinfo', ['hostid' => [90, 91], 'all' => 0], 30, 'GET', ['Authorization: Bearer fixture-jwt'])
            ->andReturn(['status' => 200, 'data' => ['hosts' => [['id' => 90, 'nextduedate' => self::DUE - 172800]]]]);
        $http->shouldReceive('request')->once()->with('https://supplier-1.example.test//host/header', ['host_id' => 91], 30, 'GET', ['Authorization: Bearer fixture-jwt'])
            ->andReturn(['status' => 200, 'data' => ['host_data' => ['nextduedate' => self::DUE + 172800]]]);
        $http->shouldReceive('request')->once()->with('https://supplier-2.example.test/cart/hostinfo', ['hostid' => [96], 'all' => 0], 30, 'GET', ['Authorization: Bearer fixture-jwt'])
            ->andThrow(new RuntimeException('Batch timeout'));
        $http->shouldReceive('request')->once()->with('https://supplier-2.example.test//host/header', ['host_id' => 96], 30, 'GET', ['Authorization: Bearer fixture-jwt'])
            ->andReturn(['status' => 400]);
        $http->shouldReceive('request')->once()->withArgs(fn ($url) => str_ends_with($url, '/v1/hosts/94'))
            ->andReturn(['status' => 200, 'data' => ['nextduedate' => '2027-04-09']]);
        $http->shouldReceive('request')->once()->withArgs(fn ($url) => str_ends_with($url, '/v1/hosts/95'))
            ->andReturn(['status' => '200', 'data' => ['nextduedate' => (string) self::DUE]]);
        $this->app->instance('test.resourceCurl', function (...$args): array {
            $id = (int) $args[0];
            $this->assertContains($id, [3, 13]);
            $this->assertSame([$id, '/host/header', ['host_id' => $id === 3 ? 92 : 103], 30, 'GET'], $args);

            return ['status' => 200, 'data' => ['host_data' => ['nextduedate' => $id === 3 ? 0 : self::DUE + 172800]]];
        });

        $result = app(ExpiryMonitor::class)->run(manual: true);
        $this->assertSame([7, 4, 1, 2], [$result['checked'], $result['mismatch'], $result['normal'], $result['error']]);
        $this->assertSame('upstream_earlier', $this->state(1)->direction);
        $this->assertSame('local_earlier', $this->state(2)->direction);
        $this->assertSame('上游未返回有效到期时间', $this->state(3)->last_error);
        $this->assertSame(ExpiryUpstream::timestamp('2027-04-09'), $this->state(4)->upstream_nextduedate);
        $this->assertSame(self::DUE, $this->state(5)->upstream_nextduedate);
        $this->assertSame('error', $this->state(6)->status);
        $this->assertSame('local_earlier', $this->state(13)->direction);
        $this->assertSame(0, ExpiryUpstream::timestamp('2027-02-30'));
        $this->assertSame(0, ExpiryUpstream::timestamp('tomorrow'));
    }

    public function test_comparison_recovery_signature_and_delivery_caps(): void
    {
        $this->host(1, 'zjmf_api', 91);
        $this->host(2, 'zjmf_api', 92, status: 'Suspended');
        $dates = [91 => self::DUE - 86400, 92 => self::DUE + 86401];
        $upstream = $this->mock(ExpiryUpstream::class);
        $upstream->shouldReceive('batch')->andReturnUsing(function () use (&$dates) { return $dates; });
        $settings = app(ExpiryMonitorSettings::class);
        $settings->save(['admin_ids' => [1], 'channels' => ['email'], 'max_alerts' => 1]);
        $monitor = app(ExpiryMonitor::class);
        $mail = $this->mock(Email::class);
        $mail->shouldReceive('sendEmailDirct')->times(5)->andReturn(
            ['status' => 'failed'], ['status' => 'success'], ['status' => 'success'],
            ['status' => 'success'], ['status' => 'success'],
        );

        $this->assertSame(1, $monitor->run(true)['delivery']['failed']);
        $this->assertSame('normal', $this->state(1)->status);
        $this->assertSame('local_earlier', $this->state(2)->direction);
        $this->assertSame(0, $this->state(2)->alert_count);
        $this->assertSame(1, $monitor->run(true)['delivery']['sent']);
        $signature = $this->state(2)->mismatch_signature;
        $this->assertSame(0, $monitor->run(true)['pending_alerts']);

        $dates[92] = 0;
        $monitor->run(true);
        $this->assertSame('error', $this->state(2)->status);
        $dates[92] = self::DUE + 86401;
        $this->assertSame(0, $monitor->run(true)['pending_alerts']);
        $this->assertSame($signature, $this->state(2)->mismatch_signature);

        $settings->save(['direction' => 'upstream_earlier']);
        $dates[91] -= 1;
        $this->assertSame(1, $monitor->run(true)['delivery']['sent']);
        $this->assertSame('upstream_earlier', $this->state(1)->direction);
        $this->assertSame('', $this->state(2)->mismatch_signature);
        $this->assertSame(0, $this->state(2)->alert_count);
        $this->assertGreaterThan(0, $this->state(2)->recovered_at);

        $signature = $this->state(1)->mismatch_signature;
        DB::table('host')->where('id', 1)->increment('nextduedate', 10);
        $this->assertSame(1, $monitor->run(true)['delivery']['sent']);
        $this->assertNotSame($signature, $this->state(1)->mismatch_signature);
        $settings->save(['max_alerts' => 0]);
        $this->assertSame(1, $monitor->run(true)['delivery']['sent']);
        $this->assertSame(2, $this->state(1)->alert_count);
    }

    public function test_expiry_probe_stops_requesting_a_failed_supplier_across_chunks(): void
    {
        foreach (range(1, 202) as $id) {
            $this->host($id, 'zjmf_api', $id, supplier: $id === 202 ? 2 : 1);
        }
        DB::table('upstream_expiry_monitors')->insert([
            'host_id' => 201, 'product_id' => 201, 'uid' => 7, 'supplier_id' => 1, 'api_type' => 'zjmf_api',
            'status' => 'mismatch', 'last_checked_at' => 10,
        ]);
        $upstream = $this->mock(ExpiryUpstream::class);
        $upstream->shouldReceive('batch')->once()->with(1, range(1, 50))
            ->andThrow(new RuntimeException('Synthetic supplier timeout'));
        $upstream->shouldReceive('date')->twice()->withArgs(static fn (array $host): bool => in_array((int) $host['id'], [1, 2], true))
            ->andThrow(new RuntimeException('Synthetic supplier timeout'));
        $upstream->shouldReceive('batch')->once()->with(2, [202])->andReturn([202 => self::DUE]);

        $summary = app(ExpiryMonitor::class)->run(manual: true);

        $this->assertSame([3, 2, 199], [$summary['checked'], $summary['error'], $summary['skipped']]);
        $this->assertSame('error', $this->state(1)->status);
        $this->assertSame('normal', $this->state(202)->status);
        $this->assertSame('mismatch', $this->state(201)->status);
        $this->assertSame(10, (int) $this->state(201)->last_checked_at);
    }

    public function test_scope_changes_clear_active_mismatches_without_discarding_monitor_history(): void
    {
        foreach (range(1, 6) as $id) {
            $this->host($id, 'zjmf_api', 90 + $id);
        }
        $settings = app(ExpiryMonitorSettings::class);
        $settings->save(['host_statuses' => ['Active', 'Deleted']]);
        $upstream = $this->mock(ExpiryUpstream::class);
        $upstream->shouldReceive('batch')->once()->with(1, [91, 92, 93, 94, 95, 96])
            ->andReturn(array_fill_keys(range(91, 96), self::DUE - 172800));
        $upstream->shouldReceive('batch')->once()->with(1, [96])->andReturn([96 => self::DUE - 172800]);
        $upstream->shouldReceive('batch')->once()->with(1, [92, 96])
            ->andReturn(array_fill_keys([92, 96], self::DUE - 172800));
        $monitor = app(ExpiryMonitor::class);
        $this->assertSame(6, $monitor->run(true)['mismatch']);
        $checked = $this->state(1)->last_checked_at;
        DB::table('upstream_expiry_monitors')->where('host_id', '<', 6)->update(['alert_count' => 2]);
        DB::table('host')->where('id', 1)->update(['domainstatus' => 'Deleted']);
        DB::table('host')->where('id', 2)->update(['domainstatus' => 'Suspended']);
        DB::table('products')->where('id', 3)->update(['api_type' => 'manual']);
        DB::table('host')->where('id', 4)->delete();
        DB::table('products')->where('id', 5)->update(['zjmf_api_id' => 0]);

        $result = $monitor->run(true);
        $this->assertSame(5, $result['out_of_scope']);
        $this->assertSame(1, $result['pending_alerts']);
        foreach (range(1, 5) as $id) {
            $state = $this->state($id);
            $this->assertSame(['out_of_scope', '', 0, $checked],
                [$state->status, $state->mismatch_signature, $state->alert_count, $state->last_checked_at]);
        }
        $this->withSession(['ADMIN_ID' => 1])->getJson(self::API.'list?status=mismatch')->assertJsonPath('data.count', 1);
        $this->getJson(self::API.'list?status=out_of_scope')->assertJsonPath('data.count', 5);

        $settings->save(['host_statuses' => ['Active', 'Suspended']]);
        $result = $monitor->run(true);
        $this->assertSame(0, $result['out_of_scope']);
        $this->assertSame(2, $result['mismatch']);
        $this->assertSame('mismatch', $this->state(2)->status);
    }

    public function test_alert_log_list_bounds_previews_and_loads_full_details_by_id(): void
    {
        $ids = range(1, 1000);
        $summary = str_repeat('完整告警摘要', 1000);
        DB::table('upstream_expiry_alert_logs')->insert([
            'id' => 1, 'batch_id' => 'batch', 'admin_id' => 1, 'channel' => 'sms', 'status' => 'failed',
            'host_count' => count($ids), 'host_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
            'summary' => $summary, 'error_message' => '发送失败', 'created_at' => time(),
        ]);
        $this->getJson(self::API.'logs?id=1')->assertJsonPath('status', 405);
        $list = $this->withSession(['ADMIN_ID' => 1])->getJson(self::API.'logs')
            ->assertJsonPath('data.list.0.host_count', 1000)->assertJsonPath('data.list.0.host_ids', array_slice($ids, 0, 10))
            ->assertJsonPath('data.list.0.summary', mb_substr($summary, 0, 240))
            ->assertJsonPath('data.list.0.summary_truncated', true);
        $this->assertLessThan(2000, strlen($list->getContent()));
        $this->getJson(self::API.'logs?id=1')->assertJsonPath('data.host_ids', $ids)
            ->assertJsonPath('data.summary', $summary)->assertJsonPath('data.error_message', '发送失败');
        $this->getJson(self::API.'logs?id=2')->assertJsonPath('status', 404);
        $this->getJson(self::API.'logs?id=0')->assertJsonPath('status', 400);
    }

    public function test_admin_endpoints_and_aggregate_email_sms_and_webhook(): void
    {
        $this->host(1, 'zjmf_api', 91);
        $this->host(2, 'zjmf_api', 92);
        $this->mock(ExpiryUpstream::class)->shouldReceive('batch')->once()
            ->andReturn([91 => self::DUE + 172800, 92 => self::DUE - 259200]);
        DB::table('user')->where('id', 1)->update([
            'mobile' => '13800000000', 'other_contact_type' => 'wecom',
            'other_contact' => 'https://hooks.example.test/receive?key=fixture-secret',
        ]);
        DB::table('message_template')->insert(['id' => 3, 'title' => '到期告警', 'range_type' => 0, 'status' => 2]);
        $this->mock(Email::class)->shouldReceive('sendEmailDirct')->once()
            ->withArgs(fn ($email, $subject, $body) => $email === 'root@example.test'
                && str_contains($body, '#1 &lt;b&gt;Product 1&lt;/b&gt;') && str_contains($body, '#2'))
            ->andReturn(['status' => 'success']);
        $sms = $this->mock(Sms::class);
        $sms->shouldReceive('rangeType')->once()->with('13800000000')->andReturn(0);
        $sms->shouldReceive('sendSmsForMarerkingFinal')->once()
            ->with('13800000000', 3, ['count' => '2', 'product_name' => '<b>Product 1</b>', 'max_diff_days' => '3'])
            ->andReturn(['status' => 200]);
        Http::preventStrayRequests();
        Http::fake(['https://hooks.example.test/*' => Http::response(['errcode' => 0])]);

        $this->postJson(self::API.'run', ['admin_id' => 1])->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 1])->getJson(self::API.'config')
            ->assertJsonPath('data.config.host_statuses', ['Active', 'Suspended'])
            ->assertJsonPath('data.host_status_options.1.value', 'Active')
            ->assertJsonPath('data.host_status_options.1.label', config('public.domainstatus.Active.name'))
            ->assertJsonPath('data.admins.0.mobile', '****0000')
            ->assertJsonPath('data.admins.0.notification_channels.webhook', true)
            ->assertJsonPath('data.sms_templates.0.id', 3)
            ->assertDontSee('fixture-secret');
        $this->postJson(self::API.'config', ['diff_days' => -1])->assertJsonPath('status', 400);
        $this->postJson(self::API.'config', ['admin_ids' => [3]])->assertJsonPath('status', 400);
        $this->postJson(self::API.'config', ['sms_template_id' => 123])->assertJsonPath('status', 400);
        $this->postJson(self::API.'config', [
            'enabled' => 0, 'frequency' => 'hourly', 'direction' => 'both', 'diff_days' => 1,
            'admin_ids' => [1], 'channels' => ['email', 'sms', 'webhook'], 'sms_template_id' => 3,
        ])->assertJsonPath('status', 200)->assertJsonPath('data.sms_template_id', 3);

        $lock = Cache::lock('upstream-expiry-monitor', 60);
        $this->assertTrue($lock->get());
        try {
            $this->postJson(self::API.'run')->assertJsonPath('status', 409);
        } finally {
            $lock->release();
        }
        $response = $this->postJson(self::API.'run')->assertJsonPath('status', 200)
            ->assertJsonPath('data.mismatch', 2);
        $this->assertSame(3, $response->json('data.delivery.sent'), DB::table('upstream_expiry_alert_logs')->get(['channel', 'status', 'error_message'])->toJson());
        $batchId = $response->json('data.delivery.batch_id');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['msgtype'] === 'text'
            && str_contains($request['text']['content'], '#1') && str_contains($request['text']['content'], '#2'));
        $this->assertSame(1, $this->state(1)->alert_count);
        $this->assertSame(1, $this->state(2)->alert_count);
        $this->getJson(self::API.'config')->assertJsonPath('data.last_run.delivery.batch_id', $batchId);
        $this->getJson(self::API.'list?status=mismatch&direction=local_earlier&supplier_id=1&keyword=client-user')
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.list.0.host_id', 1);
        $this->getJson(self::API.'list?keyword=Product&order=diff_seconds&sort=asc&limit=1&page=2')
            ->assertJsonPath('data.count', 2)->assertJsonPath('data.list.0.host_id', 2);
        $this->getJson(self::API.'list?order=unrecognized')->assertJsonPath('status', 400);
        $this->getJson(self::API.'logs?channel=webhook&status=sent')->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.list.0.batch_id', $batchId)->assertJsonPath('data.list.0.host_ids', [1, 2])
            ->assertJsonPath('data.list.0.target', 'wecom')->assertDontSee('fixture-secret');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_rbac_checks_active_roles_and_each_action_separately(): void
    {
        DB::table('role')->insert(['id' => 2, 'name' => 'Monitoring']);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        $this->withSession(['ADMIN_ID' => 2])->getJson(self::API.'config')->assertJsonPath('status', 401);
        $rule = DB::table('auth_rule')->where('name', self::RULE.'::config')->value('id');
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $rule]);
        DB::table('zjmf_finance_api')->insert([
            ['id' => 7, 'name' => 'Manual fixture', 'type' => 'manual', 'is_resource' => 0],
            ['id' => 8, 'name' => 'Resource fixture', 'type' => 'zjmf_api', 'is_resource' => 1],
        ]);
        $this->getJson(self::API.'config')->assertJsonPath('status', 200)
            ->assertJsonFragment(['value' => 'Active', 'label_zh' => '使用中', 'label_en' => 'Active'])
            ->assertJsonFragment(['id' => 8, 'name' => 'Resource fixture', 'type' => 'resource'])
            ->assertDontSee('Manual fixture');
        $this->getJson(self::API.'logs')->assertJsonPath('status', 401);
        $this->postJson(self::API.'run')->assertJsonPath('status', 401);
        DB::table('role')->where('id', 2)->update(['status' => 0]);
        app('router')->getRoutes()->match(\Illuminate\Http\Request::create(self::API.'config'))->flushController();
        $this->getJson(self::API.'config')->assertJsonPath('status', 401);
    }

    public function test_admin_contact_profiles_preserve_second_verification_and_password(): void
    {
        updateConfiguration('second_verify_admin', 1);
        updateConfiguration('second_verify_action_admin', 'modify_password');
        $payload = ['id' => 1, 'mobile' => '86-13800000000', 'other_contact_type' => 'webhook',
            'other_contact' => 'https://hooks.example.test/receiver?key=fixture-secret', 'user_pass' => '', 're_user_pass' => ''];
        $before = DB::table('user')->find(1)->user_pass;
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/user/edit_self_info', $payload)
            ->assertJsonPath('msg', '验证码不能为空');
        tp_cache('modify_password_admin_root@example.test', '135790');
        $this->postJson('/admin/user/edit_self_info', $payload + ['code' => '135790'])->assertJsonPath('status', 200);
        $this->assertSame($before, DB::table('user')->find(1)->user_pass);
        $this->getJson('/admin/user/edit_self_info_page')->assertJsonPath('data.user.mobile', '86-13800000000')
            ->assertJsonPath('data.user.other_contact_configured', true)
            ->assertJsonMissingPath('data.user.other_contact')->assertJsonMissingPath('data.user.user_pass');
        $this->getJson('/admin/adminuser?search=root')->assertJsonPath('list.0.mobile', '****0000')
            ->assertJsonPath('list.0.notification_channels.webhook', true)
            ->assertJsonMissingPath('list.0.other_contact')->assertDontSee('fixture-secret');
        tp_cache('modify_password_admin_root@example.test', '135792');
        $this->postJson('/admin/user/edit_self_info', ['id' => 1, 'code' => '135792', 'mobile' => '13800138000'])
            ->assertJsonPath('status', 200);
        $this->assertSame($payload['other_contact'], DB::table('user')->find(1)->other_contact);

        $other = [
            'user_login' => 'newadmin', 'user_nickname' => 'New Admin', 'user_pass' => 'Password1234',
            'role_id' => 1, 'user_status' => 1, 'signature' => '', 'language' => 'zh-cn',
            'user_email' => 'new@example.test', 'is_sale' => 0, 'is_receive' => 0,
            'mobile' => '+12025550150', 'other_contact_type' => 'text', 'other_contact' => '联系值班管理员',
        ];
        $this->postJson('/admin/adminuser', $other)->assertJsonPath('status', 200);
        $id = DB::table('user')->where('user_login', 'newadmin')->value('id');
        $this->getJson('/admin/adminuser/'.$id)->assertJsonPath('user.mobile', '+12025550150')
            ->assertJsonPath('user.other_contact_configured', true)->assertJsonMissingPath('user.other_contact')
            ->assertJsonMissingPath('user.user_pass');
        $otherUpdate = $other;
        unset($otherUpdate['other_contact'], $otherUpdate['other_contact_type']);
        $this->postJson('/admin/adminuser/update', array_replace($otherUpdate, [
            'id' => $id, 'user_pass' => '', 'mobile' => '+12025550151',
        ]))->assertJsonPath('status', 200);
        $this->assertSame($other['other_contact'], DB::table('user')->find($id)->other_contact);
        $this->postJson('/admin/adminuser/update', array_replace($other, [
            'id' => $id, 'other_contact' => '新的值班联系方式', 'user_pass' => '',
        ]))->assertJsonPath('status', 200);
        $this->assertSame('新的值班联系方式', DB::table('user')->find($id)->other_contact);
        $this->postJson('/admin/adminuser/update', array_replace($other, [
            'id' => $id, 'mobile' => '', 'other_contact_type' => '', 'other_contact' => '', 'user_pass' => '',
        ]))->assertJsonPath('status', 200);
        $this->getJson('/admin/adminuser/'.$id)->assertJsonPath('user.mobile', '')
            ->assertJsonPath('user.other_contact_type', '')->assertJsonPath('user.other_contact_configured', false)
            ->assertJsonMissingPath('user.other_contact');
        tp_cache('modify_password_admin_root@example.test', '135791');
        $this->postJson('/admin/user/edit_self_info', array_replace($payload, [
            'mobile' => '', 'other_contact_type' => '', 'other_contact' => '', 'code' => '135791',
        ]))->assertJsonPath('status', 200);
        $this->getJson('/admin/user/edit_self_info_page')->assertJsonPath('data.user.other_contact_type', '')
            ->assertJsonPath('data.user.other_contact_configured', false)->assertJsonPath('data.user.mobile', '')
            ->assertJsonMissingPath('data.user.other_contact');
        $this->postJson('/admin/user/edit_self_info', array_replace($payload, [
            'other_contact' => 'https://mixed.example.test/receiver',
        ]))->assertJsonPath('status', 400);
        $this->postJson('/admin/adminuser/update', array_replace($other, [
            'id' => $id, 'mobile' => 'invalid', 'user_pass' => '',
        ]))->assertJsonPath('status', 400);
    }

    public function test_granted_user_management_actions_cannot_assign_or_modify_the_superadmin_role(): void
    {
        DB::table('role')->insert(['id' => 2, 'name' => 'Administrator management']);
        DB::table('role_user')->insert([
            ['user_id' => 2, 'role_id' => 2], ['user_id' => 3, 'role_id' => 2], ['user_id' => 3, 'role_id' => 1],
        ]);
        foreach (['UserController::create', 'UserController::update', 'UserController::delete', 'UserController::ban',
            'UserController::cancelBan', 'RbacController::editRole'] as $action) {
            $id = DB::table('auth_rule')->insertGetId([
                'name' => 'app\\\\admin\\\\controller\\\\'.$action, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
            ]);
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id]);
        }
        $this->withSession(['ADMIN_ID' => 2]);
        $payload = ['user_login' => 'newadmin', 'user_nickname' => 'New Admin', 'user_pass' => 'Password1234',
            'user_email' => 'new@example.test', 'role_id' => 1, 'user_status' => 1, 'language' => 'zh-cn', 'signature' => ''];

        $this->postJson('/admin/adminuser', $payload)->assertJsonPath('status', 403);
        $this->postJson('/admin/adminuser/update', $payload + ['id' => 2])->assertJsonPath('status', 403);
        $this->postJson('/admin/adminuser/update', array_replace($payload, ['id' => 1, 'role_id' => 2]))
            ->assertJsonPath('status', 403);
        $this->postJson('/admin/adminuser/update', array_replace($payload, ['id' => 3, 'role_id' => 2]))
            ->assertJsonPath('status', 403);
        $this->deleteJson('/admin/adminuser/3')->assertJsonPath('status', 403);
        $this->postJson('/admin/ban/3')->assertJsonPath('status', 403);
        $this->postJson('/admin/cancelBan/3')->assertJsonPath('status', 403);
        $this->postJson('/admin/rbac/edit', ['id' => 1, 'name' => 'Disabled', 'remark' => '', 'status' => 0, 'auth' => []])
            ->assertJsonPath('status', 403);
        $this->assertSame(1, DB::table('role')->find(1)->status);
        $this->assertSame('root', DB::table('user')->find(1)->user_login);
        $this->assertSame([1, 2], DB::table('role_user')->where('user_id', 3)->orderBy('role_id')->pluck('role_id')->all());
        $this->assertSame(1, DB::table('role_user')->where('role_id', 2)->where('user_id', 2)->count());
    }

    public static function blockedWebhooks(): array
    {
        return array_map(fn ($url) => [$url], [
            'file:///tmp/fixture', 'http://127.0.0.1/hook', 'http://169.254.1.2/hook', 'http://[::1]/hook',
            'http://[::ffff:127.0.0.1]/hook', 'http://2130706433/hook', 'https://mixed.example.test/hook',
            'https://name@hooks.example.test/hook', 'https://hooks.example.test/hook#fragment',
        ]);
    }

    #[DataProvider('blockedWebhooks')]
    public function test_webhook_rejects_nonpublic_and_ambiguous_urls(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ExpiryWebhook::class)->endpoint($url);
    }

    public function test_webhook_formats_and_provider_failures(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://hooks.example.test/*' => Http::sequence()
            ->push(['errcode' => 123])->push(['code' => 0])->push([], 302)->push([], 204)]);
        $hook = app(ExpiryWebhook::class);
        $url = 'https://hooks.example.test/notify';
        $this->assertSame(['hooks.example.test', 443, '8.8.8.8'], $hook->endpoint($url));
        $this->assertFalse($hook->send('dingtalk', $url, 'summary', []));
        $this->assertTrue($hook->send('feishu', $url, 'summary', []));
        $this->assertFalse($hook->send('webhook', $url, 'summary', []));
        $this->assertTrue($hook->send('webhook', $url, 'summary', [['host_id' => 1]]));
        Http::assertSent(fn ($request) => ($request['content'] ?? []) === ['text' => 'summary']);
        Http::assertSent(fn ($request) => ($request['hosts'] ?? []) === [['host_id' => 1]]);
    }

    public static function frequencies(): array
    {
        return ['hourly' => ['hourly', 3600], 'daily' => ['daily', 86400]];
    }

    #[DataProvider('frequencies')]
    public function test_cron_gates_the_monitor_at_the_configured_interval(string $frequency, int $interval): void
    {
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        $cron = Mockery::mock(Cron::class)->makePartial();
        foreach (['dailyCronJob', 'hourlyCronJob', 'databaseBackup', 'halfHourCronJob', 'fiveMinuteCronJob', 'onlyOnce'] as $step) {
            $cron->shouldReceive($step)->byDefault();
        }
        $this->app->instance(Cron::class, $cron);
        $settings = app(ExpiryMonitorSettings::class);
        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame([], $settings->lastRun());
        $settings->save(['enabled' => 1, 'frequency' => $frequency]);
        $start = now()->startOfSecond();
        foreach ([0 => 0, $interval - 1 => 0, $interval => $interval] as $elapsed => $expected) {
            $this->travelTo($start->copy()->addSeconds($elapsed));
            $this->artisan('zjmf:cron')->assertSuccessful();
            $this->assertSame($start->timestamp + $expected, $settings->lastRun()['last_run_at']);
        }
    }

    private function state(int $id): object
    {
        return DB::table('upstream_expiry_monitors')->where('host_id', $id)->sole();
    }

    private function host(int $id, string $type, int $remote, int $supplier = 1, int $due = self::DUE, string $status = 'Active', string $cycle = 'monthly'): void
    {
        DB::table('products')->insert(['id' => $id, 'api_type' => $type, 'zjmf_api_id' => $supplier, 'name' => "<b>Product {$id}</b>"]);
        DB::table('host')->insert(['id' => $id, 'productid' => $id, 'uid' => 7, 'dcimid' => $remote,
            'domain' => "host-{$id}.example.test", 'dedicatedip' => "192.0.2.{$id}", 'domainstatus' => $status,
            'nextduedate' => $due, 'billingcycle' => $cycle]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('auth_rule', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'title', 'app', 'type', 'url', 'language_map'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['pid', 'is_display', 'order', 'status'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('auth_access', function (Blueprint $table): void {
            $table->id();
            $table->integer('role_id');
            $table->integer('rule_id');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            foreach (['user_login', 'user_nickname', 'user_email', 'user_pass', 'mobile', 'signature', 'last_login_ip'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('language')->default('zh-cn');
            $table->integer('user_status')->default(1);
            $table->integer('user_type')->default(1);
            $table->integer('last_login_time')->default(time());
            foreach (['last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'is_receive', 'create_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('auth_role')->default('');
            $table->integer('status')->default(1);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('ticket_department', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('ticket_department_admin', function (Blueprint $table): void {
            $table->integer('admin_id');
            $table->integer('dptid');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            foreach (['create_time', 'description', 'user', 'usertype', 'uid', 'ipaddr', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('message_template', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('sms_operator')->default('fixture');
            $table->integer('range_type');
            $table->integer('status');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('api_type');
            $table->integer('zjmf_api_id');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['productid', 'uid', 'dcimid', 'nextduedate', 'binding_zjmf_api_id'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['domain', 'domainstatus', 'dedicatedip', 'assignedips', 'billingcycle', 'binding_api_type'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'hostname', 'username', 'password', 'type'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('is_resource')->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->string('type');
            $table->string('fieldname');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('relid');
            $table->integer('fieldid');
            $table->string('value');
        });
        DB::table('role')->insert(['id' => 1, 'name' => '超级管理员']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'root', 'user_email' => 'root@example.test', 'user_pass' => cmf_password('OldPassword1')]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'operator']);
        DB::table('user')->insert(['id' => 3, 'user_login' => 'disabled', 'user_status' => 0]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'client-user']);
        foreach ([1, 2] as $id) {
            DB::table('zjmf_finance_api')->insert(['id' => $id, 'name' => "Supplier {$id}", 'hostname' => "https://supplier-{$id}.example.test"]);
        }
        (require base_path('database/migrations/2026_12_02_000001_create_upstream_expiry_monitor.php'))->up();
    }
}
