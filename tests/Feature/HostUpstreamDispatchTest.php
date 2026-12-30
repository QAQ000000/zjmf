<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\FinanceTerminationCases;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class HostUpstreamDispatchTest extends TestCase
{
    use FinanceTerminationCases;
    use \Tests\Support\AdminConfigurationCases;
    use \Tests\Support\FinanceUpgradeCases;
    use ProductEditDatabase;

    private const MIGRATION = 'database/migrations/2026_11_28_000005_add_upstream_binding_to_host.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'host', 'host_config_options', 'product_config_options', 'product_config_options_sub', 'products',
            'servers', 'user', 'zjmf_finance_api', 'zjmf_pushhost',
        ]);
        (require database_path('migrations/2026_12_30_000001_create_finance_host_purchases.php'))->up();
        Schema::create('options', fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-binding-fixture-cookie']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'customer@example.invalid']);
        DB::table('products')->insert([
            'id' => 3, 'type' => 'other', 'api_type' => 'zjmf_api',
            'zjmf_api_id' => 5, 'upstream_pid' => 31, 'server_group' => 5,
        ]);
        DB::table('host')->insert([
            'id' => 42, 'uid' => 7, 'productid' => 3, 'domainstatus' => 'Pending', 'dcimid' => 0,
            'billingcycle' => 'monthly', 'stream_info' => json_encode(['token' => 'fixture-token']),
        ]);
        foreach ([5, 6] as $supplier) {
            DB::table('zjmf_finance_api')->insert([
                'id' => $supplier, 'hostname' => "https://supplier-{$supplier}.example.invalid",
                'username' => 'fixture', 'password' => aesPasswordEncode('fixture'),
            ]);
            Cache::put('zjmf_finance_jwt_'.$supplier, "provider-token-{$supplier}");
        }
        $request = LegacyRequest::createFrom(Request::create('https://customer.example.invalid/'));
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
    }

    public static function vncPayloads(): iterable
    {
        $socket = 'wss://console.example.invalid/websockify?token=~';
        $password = 'fixture+&=#';
        yield '3.8 structured' => [['vnc_url' => $socket, 'vnc_pass' => $password]];
        yield 'empty primary url' => [['vnc_url' => '', 'url' => '', 'iframe_url' => $socket, 'vnc_pass' => $password]];
        yield 'legacy dedicated' => [['url' => rawurlencode(base64_encode($socket)), 'password' => $password]];
        yield 'legacy nested' => [['url' => 'https://supplier.example.invalid/dcim/novnc?'.http_build_query([
            'password' => $password, 'url' => base64_encode($socket), 'host_token' => 'discard-me',
        ])]];
    }

    #[DataProvider('vncPayloads')]
    public function test_vnc_requests_more_and_converts_both_protocols_into_local_tickets(array $data): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'dcimid' => 81]);
        DB::table('products')->where('id', 3)->update(['type' => 'dcimcloud']);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://supplier-5.example.invalid//provision/default', [
                'id' => 81, 'func' => 'vnc', 'is_api' => 1, 'more' => 1,
            ], 30, 'POST', ['Authorization: Bearer provider-token-5'])
            ->andReturn(['status' => 200, 'data' => $data, 'password' => 'discard-me', 'msg' => 'discard-me']);
        $result = (new Host())->vnc(42);
        $this->assertSame(200, $result['status']);
        $this->assertFalse($result['data']['zjmfcloud_out_vnc']);
        $this->assertStringNotContainsString('discard-me', json_encode($result));
        $this->assertMatchesRegularExpression('~^https://customer.example.invalid/dcim/novnc\?tmp_token=[0-9a-f]{64}$~D', $result['data']['url']);
        parse_str(parse_url($result['data']['url'], PHP_URL_QUERY), $query);
        request()->query->replace($query);
        request()->attributes->set('uid', 8);
        $this->assertSame(403, \App\Services\Logic\VncTicket::page(false)->getStatusCode());
        request()->attributes->set('uid', 7);
        request()->attributes->set('admin_id', 7);
        $this->assertSame(403, \App\Services\Logic\VncTicket::page(true)->getStatusCode());
        $page = \App\Services\Logic\VncTicket::page(false);
        $this->assertSame(200, $page->getStatusCode());
        $this->assertStringNotContainsString('discard-me', $page->getContent());
        $process = new \Symfony\Component\Process\Process(['node', base_path('tests/Fixtures/vnc_page_script.cjs')]);
        $process->setInput($page->getContent())->mustRun();
        $this->assertSame(['url' => 'wss://console.example.invalid/websockify?token=~', 'password' => 'fixture+&=#'],
            json_decode($process->getOutput(), true));
    }

    public function test_vnc_keeps_the_supplier_temporary_page_and_rejects_unsafe_or_incomplete_responses(): void
    {
        $host = HostUpstreamBinding::forHost(42);
        $url = 'https://fixture.invalid/dcim/novnc?id=81&tmp_token=synthetic';
        $result = \App\Services\Logic\DcimConsole::launch(['status' => 200, 'data' => ['url' => $url]], $host, false);
        $this->assertSame(['url' => $url], $result['data']);
        foreach (['https://fixture.invalid/panel?password=private', 'ws://fixture.invalid/insecure',
            'wss://fixture.invalid/empty-password', 'malformed', ['unexpected']] as $value) {
            $result = \App\Services\Logic\DcimConsole::launch(['status' => 200, 'url' => $value], $host, false);
            $this->assertSame(400, $result['status']);
            $this->assertArrayNotHasKey('data', $result);
            $this->assertStringNotContainsString('private', $result['msg']);
        }
    }

    public function test_successfully_provisioned_host_keeps_its_supplier_after_product_rebind(): void
    {
        (require base_path(self::MIGRATION))->up();
        DB::table('host')->where('id', 42)->update(['binding_api_type' => '']);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/user_info')
                && $method === 'GET'
        )->andReturn(['status' => 200]);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/cart/clear')
                && $method === 'POST' && $data['downstream_id'] === 42
        )->andReturn(['status' => 200, 'hostid' => 70, 'invoiceid' => 73]);
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/apply_credit')
                && $data['invoiceid'] === 73
        )->andReturnUsing(function () {
            DB::table('products')->where('id', 3)->update(['zjmf_api_id' => 6, 'upstream_pid' => 32, 'server_group' => 6]);

            return ['status' => 1001, 'data' => ['hostid' => [70], 'invoiceid' => 73, 'paid' => 1]];
        });
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/provision/default')
                && $data['id'] === 70 && $data['func'] === 'on'
        )->andReturn(['status' => 200, 'msg' => 'fixture power accepted']);

        $service = new Host();
        $this->assertSame(200, $service->createFinal(42)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 42, 'dcimid' => 70, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5,
            'binding_upstream_pid' => 31, 'binding_server_group' => 5, 'binding_product_type' => 'other',
        ]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);

        $this->assertSame(['status' => 200, 'msg' => 'fixture power accepted'], $service->on(42));
    }

    public function test_configured_module_without_suspend_capability_keeps_the_host_active(): void
    {
        DB::table('products')->where('id', 3)->update([
            'api_type' => 'normal', 'server_group' => 15, 'server_type' => 'fixture-missing-module',
        ]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'serverid' => 16]);
        DB::table('servers')->insert(['id' => 16, 'type' => 'fixture-missing-module', 'gid' => 15]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->suspend(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active']);
    }

    public static function lifecycleActions(): array
    {
        return [
            'suspend' => ['suspend', 'Active', 'Suspended', 'sendEmailBase'],
            'unsuspend' => ['unsuspend', 'Suspended', 'Active', 'sendEmailBase'],
            'terminate' => ['terminate', 'Active', 'Deleted', 'sendEmail'],
        ];
    }

    #[DataProvider('lifecycleActions')]
    public function test_lifecycle_commits_after_the_module_action_and_keeps_real_effects(
        string $action, string $initial, string $final, string $emailMethod
    ): void {
        $this->createProductEditTables(['dcim_buy_record']);
        DB::table('host')->where('id', 42)->update([
            'domainstatus' => $initial, 'dcimid' => 70, 'stream_info' => '',
        ]);
        DB::table('products')->where('id', 3)->update(['qty' => 2, 'auto_terminate_email' => 1]);
        DB::table('dcim_buy_record')->insert(['hostid' => 42, 'status' => 1, 'show_status' => 0]);

        $calls = [];
        app(HostDriverDispatcher::class)->register('zjmf_api', [$action], function ($method) use (&$calls): array {
            $calls[] = ['driver', $method, DB::table('host')->where('id', 42)->value('domainstatus')];

            return ['status' => 200, 'msg' => 'fixture module succeeded'];
        });
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        $this->mock(Email::class)->shouldReceive($emailMethod)->once()->andReturnUsing(function () use (&$calls, $final): void {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => $final]);
            $this->assertSame(1, DB::table('activity_log')->where('type_data_id', 42)->count());
            $calls[] = ['email', $final];
        });
        $service = new Host();
        $service->is_admin = true;

        $result = match ($action) {
            'suspend' => $service->suspend(42, 'due', 'fixture deadline', 1),
            'unsuspend' => $service->unsuspend(42, 1),
            default => $service->terminate(42),
        };

        $this->assertSame(200, $result['status']);
        $this->assertSame([
            ['driver', $action, $initial],
            ['email', $final],
        ], $calls);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => $final]);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, DB::table('activity_log')->where('type_data_id', 42)->count());
        if ($action === 'terminate') {
            $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0, 'stream_info' => '']);
            $this->assertDatabaseHas('products', ['id' => 3, 'qty' => 3]);
            $this->assertDatabaseHas('dcim_buy_record', ['hostid' => 42, 'show_status' => 1]);
        }
    }

    public function test_zjmf_reinstall_forwards_confirmation_and_returns_the_customer_price(): void
    {
        $this->createProductEditTables(['product_config_groups', 'product_config_links', 'product_config_options_links']);
        DB::table('products')->where('id', 3)->update(['upstream_price_type' => 'percent', 'upstream_price_value' => 150]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'dcimid' => 70, 'os' => 'Original']);
        DB::table('product_config_groups')->insert(['id' => 20]);
        DB::table('product_config_links')->insert(['pid' => 3, 'gid' => 20]);
        DB::table('product_config_options')->insert(['id' => 21, 'gid' => 20, 'option_type' => 5, 'option_name' => 'os|OS']);
        DB::table('product_config_options_sub')->insert([
            'id' => 22, 'config_id' => 21, 'option_name' => '99|linux^Fixture Linux', 'upstream_id' => 92,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/provision/default')
                && $data === ['id' => 70, 'func' => 'reinstall', 'is_api' => 1, 'os' => 92, 'format_data_disk' => 1, 'confirm' => 1, 'port' => 2222]
        )->andReturn(['status' => 400, 'msg' => 'fixture quote', 'price' => '12.50', 'confirm' => true]);

        $this->assertSame(['status' => 406, 'msg' => 'fixture quote', 'price' => 18.75, 'confirm' => true],
            (new Host())->reinstall(42, 22, 2222, 1, 1));
        $this->assertDatabaseHas('host', ['id' => 42, 'os' => 'Original']);
        $this->assertDatabaseEmpty('host_config_options');
    }

    public function test_whmcs_password_reset_without_a_requested_password_keeps_the_local_value(): void
    {
        DB::table('products')->where('id', 3)->update(['api_type' => 'whmcs']);
        $ciphertext = cmf_encrypt('existing-fixture-password');
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'password' => $ciphertext]);
        DB::table('customfields')->insert(['id' => 21, 'type' => 'product', 'relid' => 3, 'fieldname' => 'hostid']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 21, 'relid' => 42, 'value' => '71']);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(
            fn ($url, $data) => str_contains($url, 'action=/v1/hosts/71/module/repassword')
                && !array_key_exists('password', $data)
        )->andReturn(['status' => 200, 'msg' => 'fixture reset']);

        $this->assertSame(['status' => 200, 'msg' => 'fixture reset'], (new Host())->crackPass(42));
        $this->assertDatabaseHas('host', ['id' => 42, 'password' => $ciphertext]);
    }

    public function test_whmcs_password_reset_sends_plaintext_and_only_persists_a_successful_change(): void
    {
        DB::table('products')->where('id', 3)->update(['api_type' => 'whmcs']);
        $original = cmf_encrypt('existing-fixture-password');
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'password' => $original]);
        DB::table('customfields')->insert(['id' => 21, 'type' => 'product', 'relid' => 3, 'fieldname' => 'hostid']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 21, 'relid' => 42, 'value' => '71']);
        $plain = 'FixtureReset2026!';
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->twice()->withArgs(
            fn ($url, $data) => str_contains($url, 'action=/v1/hosts/71/module/repassword') && $data['password'] === $plain
        )->andReturn(['status' => 400, 'msg' => 'fixture failure'], ['status' => 200, 'msg' => 'fixture reset']);

        $this->assertSame(406, (new Host())->crackPass(42, $plain)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'password' => $original]);
        $this->assertSame(200, (new Host())->crackPass(42, $plain)['status']);
        $ciphertext = DB::table('host')->where('id', 42)->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($ciphertext));
        $this->assertSame($plain, CredentialCipher::decrypt($ciphertext, 'host'));
    }

    public function test_whmcs_sync_clears_a_port_explicitly_cleared_upstream(): void
    {
        DB::table('products')->where('id', 3)->update(['api_type' => 'whmcs']);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'port' => 2222]);
        DB::table('customfields')->insert(['id' => 21, 'type' => 'product', 'relid' => 3, 'fieldname' => 'hostid']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 21, 'relid' => 42, 'value' => '71']);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(fn ($url) => str_ends_with($url, 'action=/v1/hosts/71'))
            ->andReturn(['status' => 200, 'data' => ['assignedips' => '192.0.2.21', 'port' => '']]);

        $this->assertSame(200, (new Host())->sync(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'assignedips' => '192.0.2.21', 'port' => 0]);
    }

    public function test_manual_password_reset_without_a_requested_password_keeps_the_local_value(): void
    {
        $this->createProductEditTables(['upper_reaches_res']);
        DB::table('products')->where('id', 3)->update(['api_type' => 'manual']);
        $ciphertext = cmf_encrypt('existing-fixture-password');
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'password' => $ciphertext]);
        DB::table('upper_reaches_res')->insert([
            'id' => 1, 'hid' => 42, 'control_mode' => 'dcim_client', 'dcim_client_id' => 71,
            'dcim_client_url' => 'https://manual.example.invalid', 'root' => 'fixture', 'pwd' => 'fixture',
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(
            fn ($url, $data) => str_starts_with($url, 'https://manual.example.invalid/')
                && $data['func'] === 'crackpwd' && $data['password'] === ''
        )->andReturn(['status' => 'success']);

        $this->assertSame(200, (new Host())->crackPass(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'password' => $ciphertext]);
    }

    public function test_registered_driver_dispatches_only_declared_actions(): void
    {
        DB::table('products')->where('id', 3)->update(['api_type' => 'fixture_driver']);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);
        $attempts = [];
        app(HostDriverDispatcher::class)->register('fixture_driver', ['on'], function ($action, $host, $admin) use (&$attempts) {
            $attempts[] = [$action, $host['id'], $admin];

            return ['status' => '200', 'msg' => 'fixture driver'];
        });

        $logic = new Host();
        $this->assertSame(['status' => 200, 'msg' => 'fixture driver'], $logic->on(42));
        $this->assertSame(406, $logic->off(42)['status']);
        $this->assertSame([['on', 42, false]], $attempts);
    }

    public function test_driver_dispatch_uses_its_own_registration(): void
    {
        $dispatcher = new HostDriverDispatcher();
        $dispatcher->register('fixture_driver', ['on'], fn () => ['status' => 200, 'msg' => 'fixture driver']);
        $this->assertSame(['status' => 200, 'msg' => 'fixture driver'],
            $dispatcher->dispatch('on', ['api_type' => 'fixture_driver'], false));
    }

    public function test_old_hosts_without_saved_binding_use_the_existing_product_route(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'dcimid' => 72]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/provision/default')
                && $data['id'] === 72 && $data['func'] === 'status'
        )->andReturn(['status' => 200, 'data' => ['status' => 'on', 'des' => '开机']]);

        $this->assertSame(['status' => 200, 'data' => ['status' => 'on', 'des' => '开机']], (new Host())->status(42));
    }

    public static function productUpgradeTargets(): array
    {
        return [
            'legacy RunMap arguments use current compatible target' => [false],
            'saved target keeps the original plan after a catalog rebind' => [true],
        ];
    }

    #[DataProvider('productUpgradeTargets')]
    public function test_product_upgrade_uses_the_target_plan_in_the_saved_supplier(bool $captured): void
    {
        $this->replaceProductBeforeUpgrade(5);
        $params = [];
        if ($captured) {
            $params['target_upstream_binding'] = [
                'id' => 4, 'productid' => 4, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 5,
                'upstream_pid' => 32, 'upstream_version' => 2, 'server_group' => 5,
            ];
            DB::table('products')->where('id', 4)->update([
                'zjmf_api_id' => 6, 'upstream_pid' => 33, 'server_group' => 6,
            ]);
        }
        $http = $this->mock(LegacyHttpClient::class);
        foreach (['/upgrade/upgrade_product_post', '/upgrade/checkout_upgrade_product'] as $path) {
            $http->shouldReceive('request')->once()->withArgs(
                fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, $path)
                    && $data['hid'] === 70 && $data['pid'] === 32
            )->andReturn(['status' => 200, 'data' => ['invoiceid' => 75]]);
        }
        $http->shouldReceive('request')->once()->withArgs(
            fn ($url, $data, $timeout, $method, $headers) => $this->supplierRequest($url, $headers, 5, '/apply_credit')
                && $data['invoiceid'] === 75
        )->andReturnUsing(function () {
            $this->assertDatabaseHas('host', ['id' => 42, 'binding_upstream_pid' => 31]);

            return ['status' => 1001, 'msg' => 'fixture upgrade charged'];
        });

        $this->assertSame(200, (new Host())->changePackage(42, $params, false, true)['status']);
        // The paid workflow updates the binding and the upgrade status together after dispatch succeeds.
        $this->assertDatabaseHas('host', [
            'id' => 42, 'productid' => 4, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5,
            'binding_upstream_pid' => 31, 'dcimid' => 70,
        ]);
    }

    public function test_product_upgrade_rejects_a_target_from_another_supplier_without_dispatching(): void
    {
        $this->replaceProductBeforeUpgrade(6);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->changePackage(42, [], false, true)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_zjmf_api_id' => 5, 'binding_upstream_pid' => 31, 'dcimid' => 70]);
    }

    public function test_product_upgrade_rechecks_the_saved_source_before_dispatching(): void
    {
        $this->replaceProductBeforeUpgrade(5);
        $source = HostUpstreamBinding::identity(HostUpstreamBinding::forHost(42));
        DB::table('host')->where('id', 42)->update(['dcimid' => 71]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $result = (new Host())->changePackage(42, ['source_upstream_binding' => $source], false, true);
        $this->assertSame(406, $result['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_upstream_pid' => 31, 'dcimid' => 71]);
    }

    public static function resourceUpgradeCosts(): array
    {
        return [
            'valid cost' => ['1.25', '12.00', null, 15],
            'invalid exchange rate' => ['unavailable', '12.00', null, 0],
            'invalid upstream amount' => ['1.25', 'unavailable', null, 0],
            'cost query failure' => ['1.25', '12.00', 'lookup', 0],
            'cost write failure' => ['1.25', '12.00', 'write', 0],
        ];
    }

    #[DataProvider('resourceUpgradeCosts')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_paid_resource_upgrade_acknowledges_the_target_before_collecting_cost(
        string $rate,
        string $amount,
        ?string $failure,
        int $expectedCost,
    ): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';
        if (!Schema::hasColumn('products', 'resource_pid')) {
            Schema::table('products', fn (Blueprint $table) => $table->integer('resource_pid')->default(0));
        }
        DB::table('products')->where('id', 3)->update(['api_type' => 'resource', 'resource_pid' => 31]);
        (require base_path(self::MIGRATION))->up();
        DB::table('products')->insert([
            'id' => 4, 'type' => 'other', 'api_type' => 'resource',
            'zjmf_api_id' => 5, 'server_group' => 5, 'resource_pid' => 32,
        ]);
        DB::table('host')->where('id', 42)->update(['productid' => 4, 'dcimid' => 70, 'domainstatus' => 'Active']);
        Schema::create('res_products', function (Blueprint $table): void {
            $table->integer('productid');
            $table->string('price_type');
            $table->integer('percent_value');
            $table->decimal('current_rate');
        });
        DB::table('res_products')->insert(['productid' => 4, 'price_type' => 'supplier', 'percent_value' => 100, 'current_rate' => $rate]);
        $this->createProductEditTables(['orders', 'upgrades', 'invoices', 'run_maping']);
        Schema::table('orders', fn (Blueprint $table) => $table->string('supplier_id')->default(''));
        Schema::table('invoices', fn (Blueprint $table) => $table->decimal('cost')->default(0));
        DB::table('invoices')->insert(['id' => 72]);
        DB::table('orders')->insert(['id' => 73, 'invoiceid' => 72]);
        DB::table('upgrades')->insert([
            'id' => 74, 'order_id' => 73, 'relid' => 42, 'type' => 'product',
            'original_value' => '3', 'new_value' => '4', 'status' => 'Pending', 'paid' => 'Y',
        ]);
        $target = DB::table('products')->where('id', 4)->first();
        $this->assertTrue((new RunMap())->saveMap([
            'host_id' => 42, 'paid_operation_id' => 74, 'description' => 'fixture paid upgrade',
            'active_type_param' => [['target_upstream_binding' => (array) $target], 0, 1],
        ], 0, 400, 6));
        if ($failure === 'lookup') {
            Schema::table('res_products', fn (Blueprint $table) => $table->dropColumn('current_rate'));
        } elseif ($failure === 'write') {
            $this->rejectDatabaseWrite('block_invoice_cost', 'UPDATE OF cost', 'invoices', 'fixture cost write failure');
        }
        $requests = [];
        $stateAtCostRequest = null;
        $this->app->instance('test.resourceCurl', function ($productId, $path, $payload) use (&$requests, &$stateAtCostRequest, $amount) {
            $requests[] = [$productId, $path, $payload];
            if ($path === '/host/upgradehost') {
                $stateAtCostRequest = DB::table('upgrades')->where('id', 74)->value('status');
            }

            return match ($path) {
                '/upgrade/upgrade_product_post' => ['status' => 200],
                '/upgrade/checkout_upgrade_product' => ['status' => 200, 'data' => ['orderid' => 75, 'invoiceid' => 76]],
                '/apply_credit' => ['status' => 1001, 'msg' => 'fixture upgrade accepted'],
                '/host/upgradehost' => ['status' => 200, 'data' => ['order_amount' => $amount]],
            };
        });

        $upgrade = new Upgrade();
        $this->assertSame(['status' => 200, 'msg' => 'fixture upgrade accepted'], $upgrade->completePaidUpgrade(74, 42));
        $this->assertSame(200, $upgrade->completePaidUpgrade(74, 42)['status']);
        $this->assertSame([4, '/upgrade/upgrade_product_post', ['hid' => 70, 'pid' => 32, 'billingcycle' => 'monthly']], $requests[0]);
        $this->assertSame(['/upgrade/upgrade_product_post', '/upgrade/checkout_upgrade_product', '/apply_credit', '/host/upgradehost'], array_column($requests, 1));
        $this->assertSame('Completed', $stateAtCostRequest);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_resource_pid' => 32, 'dcimid' => 70]);
        $this->assertDatabaseHas('upgrades', ['id' => 74, 'status' => 'Completed']);
        $this->assertDatabaseHas('orders', ['id' => 73, 'supplier_id' => '75']);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'cost' => $expectedCost]);
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => 1]);
    }

    public function test_resource_package_change_without_plugin_does_not_send_a_request(): void
    {
        $this->assertFalse(function_exists('resourceCurl'));
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('products')->where('id', 3)->update(['api_type' => 'resource']);
        DB::table('host')->where('id', 42)->update(['dcimid' => 70, 'domainstatus' => 'Active']);

        $this->assertSame(406, (new Host())->changePackage(42, [], true)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'productid' => 3, 'dcimid' => 70, 'domainstatus' => 'Active']);
    }

    private function replaceProductBeforeUpgrade(int $supplier): void
    {
        (require base_path(self::MIGRATION))->up();
        DB::table('products')->insert([
            'id' => 4, 'type' => 'other', 'api_type' => 'zjmf_api', 'zjmf_api_id' => $supplier,
            'upstream_pid' => 32, 'upstream_version' => 2, 'server_group' => $supplier,
        ]);
        DB::table('host')->where('id', 42)->update(['productid' => 4, 'dcimid' => 70, 'domainstatus' => 'Active']);
    }

    public static function unsupportedActions(): array
    {
        return [
            'unknown driver' => ['future_driver', 'on', 0, []],
            'local host without a module' => ['normal', 'on', 0, []],
            'manual hard off' => ['manual', 'hardOff', 5, []],
            'WHMCS hard reboot' => ['whmcs', 'hardReboot', 5, []],
            'resource rescue without its optional plugin' => ['resource', 'rescueSystem', 5, [1]],
        ];
    }

    #[DataProvider('unsupportedActions')]
    public function test_missing_capabilities_do_not_run_the_local_power_fallback(
        string $apiType,
        string $action,
        int $serverGroup,
        array $parameters,
    ): void {
        DB::table('products')->where('id', 3)->update(['api_type' => $apiType, 'server_group' => $serverGroup]);
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->assertSame(406, (new Host())->{$action}(42, ...$parameters)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0, 'domainstatus' => 'Active']);
        if ($apiType !== 'resource') {
            $this->assertDatabaseEmpty('activity_log');
        }
    }

    private function supplierRequest(string $url, array $headers, int $supplier, string $path): bool
    {
        return str_starts_with($url, "https://supplier-{$supplier}.example.invalid/")
            && str_ends_with($url, $path)
            && in_array("Authorization: Bearer provider-token-{$supplier}", $headers, true);
    }
}
