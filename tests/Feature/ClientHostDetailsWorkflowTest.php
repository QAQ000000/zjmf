<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Email;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Sms;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ClientHostDetailsWorkflowTest extends TestCase
{
    use ProductEditDatabase { createProductEditTables as createLegacyTables; }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacyTables([
            'configuration', 'clients', 'contacts', 'currencies', 'products', 'product_groups',
            'nav_group', 'host', 'orders', 'invoices', 'promo_code', 'plugin', 'customfields',
            'customfieldsvalues', 'product_upgrade_products', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'host_config_options', 'pricing', 'servers',
            'downloads', 'product_downloads', 'cancel_reason', 'cancel_requests',
            'activity_log', 'admin_log', 'api_resource_log', 'dcim_buy_record', 'dcim_servers', 'role_user', 'run_maping',
            'user', 'user_token', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'client-host-details-test'],
            ['setting' => 'second_verify_action', 'value' => ''],
            ['setting' => 'second_verify_action_type', 'value' => ''],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1],
            ['id' => 9, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('contacts')->insert([
            ['id' => 70, 'uid' => 7, 'status' => 1, 'permissions' => 'emails'],
            ['id' => 71, 'uid' => 7, 'status' => 1, 'permissions' => 'emails,products'],
            ['id' => 72, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 73, 'uid' => 9, 'status' => 1, 'permissions' => 'products'],
            ['id' => 74, 'uid' => 7, 'status' => 1, 'permissions' => 'manageproducts'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('products')->insert([
            'id' => 21, 'api_type' => 'normal', 'type' => 'other', 'name' => 'Fixture product',
            'gid' => 1, 'password' => '{}', 'pay_method' => 'prepayment',
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture group']);
        DB::table('orders')->insert(['id' => 31, 'uid' => 7, 'invoiceid' => 32, 'create_time' => 1700000000]);
        DB::table('invoices')->insert(['id' => 32, 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 31, 'domainstatus' => 'Pending',
            'billingcycle' => 'onetime', 'domain' => 'fixture-host.example.test',
            'username' => 'fixture-owner', 'password' => cmf_encrypt('fixture-password'),
            'assignedips' => '192.0.2.20,192.0.2.21', 'suspendreason' => 'other-maintenance',
        ]);
        DB::table('product_config_groups')->insert(['id' => 43]);
        DB::table('product_config_links')->insert(['gid' => 43, 'pid' => 21]);
        DB::table('product_config_options')->insert([
            'id' => 44, 'gid' => 43, 'option_name' => 'location|Location', 'option_type' => 1, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => 45, 'config_id' => 44, 'option_name' => 'zone|Default zone', 'hidden' => 0,
        ]);
    }

    public static function deniedDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' foreign account' => [$route, 9, 0];
            yield $route.' missing products permission' => [$route, 7, 70];
            yield $route.' disabled contact' => [$route, 7, 72];
            yield $route.' contact of another account' => [$route, 7, 73];
        }
    }

    public static function suspensionLabels(): iterable
    {
        yield 'null' => [null, '', ''];
        yield 'empty' => ['', '', ''];
        yield 'single segment' => ['uncertifi', 'uncertifi', ''];
        yield 'legacy zero' => ['0-0', '', ''];
        yield 'multiple separators' => ['uncertifi-Verification-required', 'uncertifi', 'Verification'];
    }

    #[DataProvider('suspensionLabels')]
    public function test_suspend_popup_preserves_legacy_reason_parts(?string $stored, string $type, string $reason): void
    {
        $this->createLegacyTables(['auth_rule']);
        DB::table('host')->where('id', 11)->update(['suspendreason' => $stored]);
        DB::table('user')->insert(['id' => 1, 'last_login_time' => time()]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/clients_services/host_suspend?hostid=11')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host.suspendreason_type', $type)
            ->assertJsonPath('data.host.suspendreason', $reason);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_certification_skips_incomplete_suspension_reasons_and_continues_to_eligible_host(): void
    {
        $this->createLegacyTables(['certifi_person', 'certifi_company']);
        DB::table('certifi_person')->insert(['auth_user_id' => 7, 'status' => 1]);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended', 'suspendreason' => null]);
        foreach ([12 => '', 13 => 'uncertifi', 14 => 'uncertifi-0', 15 => 'uncertifi-Verification'] as $id => $reason) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Suspended',
                'billingcycle' => 'onetime', 'suspendreason' => $reason,
            ]);
        }
        $request = LegacyRequest::create('/certification-test');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $dispatched = [];
        app(HostDriverDispatcher::class)->register('normal', ['unsuspend'], function (string $action, array $host) use (&$dispatched): array {
            $dispatched[] = [$action, $host['id']];
            return ['status' => 200];
        });
        $this->mock(Email::class)->shouldReceive('sendEmailBase')->with(15, 'Resume_Use', 'product', true)->once();
        $this->mock(Sms::class)->shouldNotReceive('sendSms');

        unsuspendAfterCertify(7);

        $this->assertSame([['unsuspend', 15]], $dispatched);
        $this->assertSame([11, 12, 13, 14], DB::table('host')->where('domainstatus', 'Suspended')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('host', ['id' => 15, 'domainstatus' => 'Active', 'suspendreason' => '']);
    }

    public function test_nokvm_status_without_a_remote_id_returns_the_existing_module_error(): void
    {
        DB::table('servers')->insert(['id' => 5, 'type' => 'nokvm']);
        DB::table('products')->where('id', 21)->update(['server_group' => 1, 'server_type' => 'nokvm']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active', 'serverid' => 5]);

        $this->postJson('/provision/default', ['id' => 11, 'func' => 'status'], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', 'nokvmID错误');
        $this->assertSame(87, nokvm_GetServerid(['customfields' => ['vserverid' => '87']]));
    }

    #[DataProvider('deniedDetails')]
    public function test_detail_denial_has_no_upstream_calls_or_writes(string $route, int $uid, int $contactId): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->getJson('/host/'.$route.'?host_id=11&source=API', $this->identity($uid, $contactId))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data.host_data');

        $this->assertSame([], $writes);
    }

    public static function allowedDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' owner' => [$route, 0];
            yield $route.' contact' => [$route, 71];
        }
    }

    #[DataProvider('allowedDetails')]
    public function test_details_keep_legacy_fields_and_show_defaults_without_writing(string $route, int $contactId): void
    {
        $this->getJson('/host/'.$route.'?host_id=11', $this->identity(7, $contactId))
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.password', 'fixture-password')
            ->assertJsonPath('data.host_data.assignedips', ['192.0.2.20', '192.0.2.21'])
            ->assertJsonPath('data.host_data.suspendreason_type', 'other')
            ->assertJsonPath('data.host_data.suspendreason', 'maintenance')
            ->assertJsonPath('data.config_options.0.sub_name', 'Default zone');

        $this->assertDatabaseEmpty('host_config_options');
    }

    public static function defaultOsDetails(): iterable
    {
        foreach (['details', 'header', 'dedicatedserver', 'product'] as $route) {
            yield $route.' missing OS' => [$route, null];
            yield $route.' orphaned OS' => [$route, 99];
        }
    }

    #[DataProvider('defaultOsDetails')]
    public function test_the_projected_os_drives_the_default_username_without_writing(string $route, ?int $storedOs): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'cloud']);
        DB::table('host')->where('id', 11)->update(['username' => '']);
        DB::table('product_config_options')->insert([
            'id' => 46, 'gid' => 43, 'option_name' => 'os|Operating system', 'option_type' => 5, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 47, 'config_id' => 46, 'option_name' => 'windows|win^Windows Server', 'hidden' => 0],
            ['id' => 48, 'config_id' => 46, 'option_name' => 'linux|linux^Debian', 'hidden' => 0],
        ]);
        if ($storedOs !== null) {
            DB::table('host_config_options')->insert(['relid' => 11, 'configid' => 46, 'optionid' => $storedOs]);
        }
        // The default location also participates in the advanced OS selection rules.
        DB::table('product_config_options_links')->insert([
            ['id' => 1, 'config_id' => 44, 'relation' => 'seq', 'sub_id' => '{"45":{"qty_minimum":0,"qty_maximum":0}}', 'type' => 'condition', 'relation_id' => 0],
            ['id' => 2, 'config_id' => 46, 'relation' => 'seq', 'sub_id' => '{"47":{"qty_minimum":0,"qty_maximum":0}}', 'type' => 'result', 'relation_id' => 1],
        ]);
        $before = DB::table('host_config_options')->get()->all();

        $response = $this->getJson('/host/'.$route.'?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.username', 'administrator')
            ->assertJsonPath('data.config_options.1.sub_name', 'Windows Server');

        if (in_array($route, ['header', 'dedicatedserver'], true)) {
            $response->assertJsonCount(1, 'data.cloud_os')->assertJsonPath('data.cloud_os.0.id', 47);
        }
        $this->assertEquals($before, DB::table('host_config_options')->get()->all());
    }

    public function test_dedicated_details_discard_the_upstream_read_if_the_host_changes_owner(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_ends_with($url, '/host/header') && $data === ['host_id' => 81] && $method === 'GET')
            ->andReturnUsing(static function (): array {
                DB::table('host')->where('id', 11)->update(['uid' => 9]);
                return ['status' => 200, 'data' => ['host_data' => ['dedicatedip' => '192.0.2.50']]];
            });

        $this->getJson('/host/dedicatedserver?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data.host_data');

        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 9, 'dedicatedip' => '']);
        $this->assertDatabaseEmpty('host_config_options');
        $this->assertDatabaseEmpty('api_resource_log');
    }

    public static function defaultOsOpenApiDetails(): iterable
    {
        foreach ([
            ['hosts', 'data.host.username', 'data.host.config_option.1.value'],
            ['products', 'data.product.username', 'data.config_options.1.sub_name'],
        ] as [$route, $usernamePath, $optionPath]) {
            yield $route.' missing OS' => [$route, $usernamePath, $optionPath, null];
            yield $route.' orphaned OS' => [$route, $usernamePath, $optionPath, 99];
        }
    }

    #[DataProvider('defaultOsOpenApiDetails')]
    public function test_openapi_projects_the_default_os_username_without_writing(
        string $route,
        string $usernamePath,
        string $optionPath,
        ?int $storedOs,
    ): void {
        DB::table('products')->where('id', 21)->update(['type' => 'cloud']);
        DB::table('host')->where('id', 11)->update(['username' => '', 'remark' => '']);
        DB::table('product_config_options')->insert([
            'id' => 46, 'gid' => 43, 'option_name' => 'os|Operating system', 'option_type' => 5, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 47, 'config_id' => 46, 'option_name' => 'windows|win^Windows Server', 'hidden' => 0, 'sort_order' => 10],
            ['id' => 48, 'config_id' => 46, 'option_name' => 'linux|linux^Debian', 'hidden' => 0, 'sort_order' => 1],
        ]);
        if ($storedOs !== null) {
            DB::table('host_config_options')->insert(['relid' => 11, 'configid' => 46, 'optionid' => $storedOs]);
        }
        $before = DB::table('host_config_options')->get()->all();

        $this->getJson('/openapi/'.$route.'/11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath($optionPath, 'Windows Server')
            ->assertJsonPath($usernamePath, 'administrator');

        $this->assertEquals($before, DB::table('host_config_options')->get()->all());
    }

    public static function reboundSupplierRoutes(): iterable
    {
        yield 'Home header' => ['/host/header?host_id=11&nat=1', 'data.module_power_status', true];
        yield 'Home dedicated' => ['/host/dedicatedserver?host_id=11', 'data.module_power_status', true];
        yield 'Home product' => ['/host/product?host_id=11', 'data.host_data.serverid', 1];
        yield 'Home chart' => ['/host/chart?host_id=11', 'data.module_chart.0.key', 'fixture'];
        yield 'Home module' => ['/host/moudle?host_id=11', 'data.control_view.module_power_status', true];
        yield 'Home flow package' => ['/host/flowpacket?host_id=11', 'data.dcim.flowpacket.0.price', 25];
        yield 'OpenAPI host module' => ['/openapi/hosts/11/module?nat=1', 'data.module_power_status', true];
        yield 'OpenAPI product' => ['/openapi/products/11', 'data.product.serverid', 1];
    }

    #[DataProvider('reboundSupplierRoutes')]
    public function test_existing_host_reads_its_opening_supplier_after_product_rebind(
        string $route,
        string $path,
        mixed $value,
    ): void {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['upstream_pid' => 101, 'upstream_price_type' => 'custom']);
        $this->captureOpeningBinding();
        DB::table('host')->where('id', 11)->update(['remark' => '']);
        DB::table('zjmf_finance_api')->insert(['id' => 2, 'hostname' => 'https://replacement.example.invalid']);
        Cache::put('zjmf_finance_jwt_2', 'replacement-upstream-session', 60);
        DB::table('products')->where('id', 21)->update(['zjmf_api_id' => 2, 'upstream_pid' => 102]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/host/header') && $data['host_id'] === 81 && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => [
                'module_power_status' => true, 'module_chart' => [['key' => 'fixture']],
                'host_data' => ['bwlimit' => 1000, 'bwusage' => 8.5],
                'dcim' => ['flowpacket' => [['price' => 25]]],
            ]]);

        $this->getJson($route, $this->identity(7, 0))->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath($path, $value);
    }

    public function test_original_driver_remains_in_effect_when_the_catalogue_driver_changes(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['type' => 'dcimcloud', 'upstream_pid' => 101]);
        $this->captureOpeningBinding();
        DB::table('products')->where('id', 21)->update([
            'type' => 'other', 'api_type' => 'normal', 'zjmf_api_id' => 0, 'upstream_pid' => 0,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && $data === ['host_id' => 81, 'nat' => true] && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => ['module_power_status' => true]]);

        $this->getJson('/host/header?host_id=11&nat=1', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.type', 'dcimcloud')
            ->assertJsonPath('data.host_data.api_type', 'zjmf_api')
            ->assertJsonPath('data.module_power_status', true)
            ->assertJsonMissingPath('data.host_data.binding_api_type')
            ->assertJsonMissingPath('data.host_data.binding_upstream_pid');
    }

    public function test_cloud_os_keeps_null_and_empty_legacy_labels_and_existing_groups(): void
    {
        DB::table('product_config_options')->insert([
            'id' => 46, 'gid' => 43, 'option_name' => 'os|Operating system', 'option_type' => 5, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 47, 'config_id' => 46, 'option_name' => 'legacy label', 'hidden' => 0],
            ['id' => 48, 'config_id' => 46, 'option_name' => 'empty|', 'hidden' => 0],
            ['id' => 49, 'config_id' => 46, 'option_name' => 'zero|0', 'hidden' => 0],
            ['id' => 50, 'config_id' => 46, 'option_name' => 'invalid|Linux^', 'hidden' => 0],
        ]);
        $route = '/host/cloudos?productid=21&os_config_option_id=46';
        $this->getJson($route, $this->identity(7, 0))->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cloud_os', [
                ['id' => 47, 'name' => null], ['id' => 48, 'name' => ''], ['id' => 49, 'name' => '0'],
            ])
            ->assertJsonPath('data.cloud_os_group', []);

        DB::table('product_config_options_sub')->insert([
            'id' => 51, 'config_id' => 46, 'option_name' => 'debian|Linux^Debian^ignored|ignored', 'hidden' => 0,
        ]);
        $this->getJson($route, $this->identity(7, 0))->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cloud_os', [['id' => 51, 'name' => 'Debian', 'group' => 'Linux']])
            ->assertJsonPath('data.cloud_os_group', [['id' => 'Linux', 'name' => 'Linux']]);
    }

    public function test_whmcs_os_read_uses_the_opening_supplier_and_instance_id(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs', 'type' => 'other']);
        $this->captureOpeningBinding();
        DB::table('zjmf_finance_api')->insert(['id' => 2, 'hostname' => 'https://replacement.example.invalid']);
        DB::table('products')->where('id', 21)->update(['api_type' => 'normal', 'zjmf_api_id' => 2]);
        DB::table('customfields')->insert(['id' => 64, 'type' => 'product', 'relid' => 21, 'fieldname' => 'hostid', 'adminonly' => 1]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 64, 'relid' => 11, 'value' => 'whmcs-remote-81']);

        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/v1/hosts/whmcs-remote-81/module/os') && $method === 'POST')
            ->andReturn(['os' => [null, ['id' => 17, 'group_name' => 'Linux', 'name' => 'Debian'], ['id' => 18]]]);

        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.dcimid', 'whmcs-remote-81')
            ->assertJsonPath('data.cloud_os.0.name', 'Debian')
            ->assertJsonCount(1, 'data.cloud_os');
    }

    public function test_whmcs_read_without_an_instance_id_returns_empty_os_options(): void
    {
        $this->useUpstreamProduct();
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs']);
        $this->captureOpeningBinding();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.cloud_os', []);
    }

    public function test_openapi_reinstall_purchase_reads_the_opening_supplier_and_product_type(): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/check_reinstall') && $data['id'] === 81 && $method === 'POST')
            ->andReturn(['status' => 200]);

        $this->postJson('/openapi/hosts/11/module/reinstall_buy', [], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Cannot purchase times');
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public static function dedicatedReinstallPorts(): iterable
    {
        yield 'custom port' => [['port' => 2222], 2222];
        yield 'omitted port' => [[], 0];
    }

    #[DataProvider('dedicatedReinstallPorts')]
    public function test_openapi_dedicated_reinstall_forwards_validated_parameters_and_returns_confirmation(
        array $portParameter, int $expectedPort,
    ): void
    {
        $this->rebindDedicatedProduct();
        DB::table('products')->where('id', 21)->update([
            'password' => '{"show":0}', 'upstream_price_type' => 'percent', 'upstream_price_value' => '125',
        ]);
        DB::table('product_config_options')->where('id', 44)->update(['option_type' => 5]);
        DB::table('product_config_options_sub')->where('id', 45)->update(['upstream_id' => 91]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(function ($url, $data, $timeout, $method) use ($expectedPort): bool {
                $this->assertSame('provider.example.invalid', parse_url($url, PHP_URL_HOST));
                $this->assertStringEndsWith('/dcim/reinstall', $url);
                $this->assertSame('POST', $method);
                $this->assertEquals([
                    'id' => 81, 'os' => 91, 'password' => 'NewPass2026', 'action' => 1, 'mcon' => '2', 'port' => $expectedPort,
                    'disk' => 2, 'check_disk_size' => 1, 'part_type' => 1, 'confirm' => 1, 'format_data_disk' => 1, 'is_api' => 1,
                ], $data);

                return true;
            })
            ->andReturn(['status' => 400, 'msg' => '需要确认', 'confirm' => true, 'price' => '10.00']);

        $this->putJson('/openapi/hosts/11/module/reinstall', [
            'id' => 88, 'os_id' => 45, 'confirm' => 1,
            'dcim' => $portParameter + ['password' => 'NewPass2026', 'action' => 1, 'mcon' => '2', 'disk' => 2,
                'part_type' => 1, 'format_data_disk' => 1],
        ], $this->identity(7, 74))->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('confirm', true)->assertJsonPath('price', 12.5);
        $this->assertDatabaseEmpty('host_config_options');
    }

    public function test_openapi_power_action_keeps_its_dedicated_driver_after_product_rebind(): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/on') && $data['id'] === 81 && $method === 'POST')
            ->andReturn(['status' => 200]);

        $this->putJson('/openapi/hosts/11/module/on', [], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '开机成功');
    }

    public function test_admin_dedicated_reinstall_defaults_the_form_empty_disk(): void
    {
        $this->rebindDedicatedProduct();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
        DB::table('products')->where('id', 21)->update(['password' => '{"show":0}']);
        DB::table('product_config_options')->where('id', 44)->update(['option_type' => 5]);
        DB::table('product_config_options_sub')->where('id', 45)->update(['upstream_id' => 91]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data) => str_ends_with($url, '/dcim/reinstall') && $data['id'] === 81
                && $data['disk'] === 0 && $data['port'] === 2222)
            ->andReturn(['status' => 400, 'msg' => '需要确认', 'confirm' => true]);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->postJson('/admin/dcim/reinstall', [
            'id' => 11, 'os' => 45, 'port' => 2222, 'password' => 'NewPass2026', 'disk' => '', 'check_disk_size' => 1,
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('confirm', true)
            ->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
    }

    public static function powerActionRoutes(): iterable
    {
        yield 'Home general' => ['/provision/default', '/provision/default', false];
        yield 'Home dedicated' => ['/dcim/on', '/dcim/on', false];
        yield 'admin general' => ['/admin/provision/default', '/provision/default', true];
        yield 'admin dedicated' => ['/admin/dcim/on', '/dcim/on', true];
    }

    #[DataProvider('powerActionRoutes')]
    public function test_power_action_dispatches_using_the_authorized_instance(string $route, string $upstreamPath, bool $admin): void
    {
        $this->rebindDedicatedProduct();
        $headers = [];
        if ($admin) {
            DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
            $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        } else {
            $headers = $this->identity(7, 74);
        }
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data) => parse_url($url, PHP_URL_HOST) === 'provider.example.invalid'
                && str_ends_with($url, $upstreamPath) && $data['id'] === 81
                && ($upstreamPath !== '/provision/default' || $data['func'] === 'on'))
            ->andReturn(['status' => 200]);

        $this->postJson($route, ['id' => 11, 'func' => 'on'], $headers)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonStructure(['status', 'msg']);
    }

    public static function protectedHostOperations(): iterable
    {
        yield 'Home provision' => ['POST', '/provision/default', ['id' => 11, 'func' => 'on'], 406];
        yield 'Home suspend' => ['POST', '/provision/default', ['id' => 11, 'func' => 'suspend'], 406];
        yield 'Home unsuspend' => ['POST', '/provision/default', ['id' => 11, 'func' => 'unsuspend'], 406];
        yield 'Home DCIM' => ['POST', '/dcim/on', ['id' => 11], 400];
        yield 'Home DCIM refresh power' => ['POST', '/dcim/refresh_power_status', ['id' => 11], 400];
        yield 'OpenAPI' => ['PUT', '/openapi/hosts/11/module/on', [], 406];
    }

    #[DataProvider('protectedHostOperations')]
    public function test_host_operation_checks_authenticated_owner_and_contact_before_dispatch(
        string $method, string $route, array $payload, int $denial,
    ): void {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        foreach ([[9, 0], [7, 70], [7, 72], [7, 73]] as [$uid, $contactId]) {
            $this->json($method, $route, $payload + ['uid' => 7, 'contactid' => 0], $this->identity($uid, $contactId))
                ->assertOk()->assertJsonPath('status', $contactId === 0 ? $denial : 403)->assertJsonStructure(['status', 'msg']);
        }
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertDatabaseEmpty('run_maping');
    }

    public function test_home_batch_operation_rejects_mixed_ownership_before_dispatch(): void
    {
        $this->rebindDedicatedProduct();
        DB::table('host')->insert(['id' => 12, 'uid' => 9, 'productid' => 21, 'domainstatus' => 'Active']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/provision/default', ['id' => [11, 12], 'func' => 'on'], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_admin_operations_use_the_session_and_action_permission(): void
    {
        $this->postJson('/admin/provision/default', ['id' => 11, 'func' => 'on'])
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/dcim/on', ['id' => 11])
            ->assertOk()->assertJsonPath('status', 405);

        $this->createLegacyTables(['role', 'auth_access', 'auth_rule']);
        DB::table('user')->insert([
            'id' => 2, 'user_login' => 'fixture-limited-admin', 'last_login_time' => time(),
        ]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('auth_rule')->insert([
            'name' => 'app\\admin\\controller\\Provisioncontroller::execute', 'title' => 'Operate host',
        ]);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2], 'AUTH_IDS_2' => '[]'])
            ->postJson('/admin/provision/default', ['id' => 11, 'func' => 'on'])
            ->assertOk()->assertJsonPath('status', 401)->assertJsonPath('name', 'Operate host');
    }

    public static function malformedHostOperations(): iterable
    {
        yield 'Home provision ID' => ['/provision/default', ['id' => '11invalid', 'func' => 'on'], 406];
        yield 'Home DCIM ID' => ['/dcim/on', ['id' => '11invalid'], 400];
        yield 'Home DCIM rescue OS' => ['/dcim/rescue', ['id' => 11, 'system' => 3], 406];
        yield 'Home DCIM reinstall password' => ['/dcim/reinstall', ['id' => 11, 'os' => 9, 'port' => 22, 'password' => ['unexpected']], 406];
        yield 'Home DCIM reset password' => ['/dcim/crack_pass', ['id' => 11, 'password' => ['unexpected']], 406];
        yield 'admin unknown suspension reason' => ['/admin/provision/default', ['id' => 11, 'func' => 'suspend', 'reason_type' => ['unexpected']], 406];
        yield 'admin DCIM power ID' => ['/admin/dcim/on', ['id' => '11invalid'], 400];
        yield 'admin DCIM rescue OS' => ['/admin/dcim/rescue', ['id' => 11, 'system' => 3], 406];
    }

    #[DataProvider('malformedHostOperations')]
    public function test_malformed_host_operation_stops_before_upstream(string $route, array $data, int $status): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $headers = [];
        if (str_starts_with($route, '/admin/')) {
            DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
            $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        } else {
            $headers = $this->identity(7, 0);
        }

        $response = $this->postJson($route, $data, $headers)
            ->assertOk()->assertJsonPath('status', $status)->assertJsonStructure(['status', 'msg']);
        if ($headers === []) {
            $response->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
        }
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_openapi_password_reset_uses_route_host_and_validated_dedicated_parameters(): void
    {
        $this->rebindDedicatedProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_ends_with($url, '/dcim/crack_pass') && $method === 'POST'
                && $data === ['id' => 81, 'password' => 'NewPass2026', 'other_user' => 0, 'user' => '', 'action' => '', 'is_api' => 1])
            ->andReturn(['status' => 200]);

        $this->putJson('/openapi/hosts/11/module/repassword', ['id' => 88, 'password' => 'NewPass2026'], $this->identity(7, 74))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '发起成功');
    }

    public static function dedicatedAddOns(): iterable
    {
        yield ['reinstall_times', ['id' => 81]];
        yield ['flow_packet', ['id' => 81, 'fid' => 6]];
    }

    #[DataProvider('dedicatedAddOns')]
    public function test_paid_dedicated_add_on_uses_the_opening_supplier(string $type, array $arguments): void
    {
        $this->rebindDedicatedProduct();
        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
        DB::table('invoices')->where('id', 32)->update(['status' => 'Paid', 'type' => 'zjmf_'.$type]);
        DB::table('dcim_buy_record')->insert(['invoiceid' => 32, 'uid' => 7, 'hostid' => 11, 'relid' => 6, 'type' => $type, 'status' => 0]);

        $transport = $this->mock(LegacyHttpClient::class);
        $transport->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/dcim/buy_'.$type) && $data === $arguments && $method === 'POST')
            ->andReturn(['status' => 200, 'data' => ['invoiceid' => 100]]);
        $transport->shouldReceive('request')->once()->ordered()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/apply_credit') && $data === ['invoiceid' => 100, 'use_credit' => 1] && $method === 'POST')
            ->andReturn(['status' => 1001]);

        $this->assertTrue(dcim_callback(32));
        $this->assertDatabaseHas('dcim_buy_record', [
            'invoiceid' => 32, 'status' => 1, 'delivery_status' => 'delivered', 'upstream_invoice_id' => 100,
        ]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_details_use_the_adapter_only_while_the_frozen_routing_matches(): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';

        DB::table('products')->where('id', 21)->update([
            'api_type' => 'resource', 'upstream_pid' => 102, 'server_group' => 103,
        ]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81]);
        $this->captureOpeningBinding();
        $calls = [];
        $this->app->instance('test.resourceCurl', static function (...$args) use (&$calls): array {
            $calls[] = $args;

            return ['status' => 200, 'data' => ['module_power_status' => true]];
        });

        $route = '/host/dedicatedserver?host_id=11';
        $identity = $this->identity(7, 0);
        $this->getJson($route, $identity)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_power_status', true)->assertJsonMissingPath('data.host_data.id');

        DB::table('products')->where('id', 21)->update(['upstream_pid' => 104]);
        $this->getJson($route, $identity)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_power_status', false);
        $this->assertSame([[21, '/host/header', ['host_id' => 81], 30, 'GET']], $calls);
    }

    public function test_customer_upstream_info_read_is_owned_sanitized_and_does_not_write_local_host(): void
    {
        $this->useUpstreamProduct();
        $responseData = [
            'id' => 81, 'domain' => 'upstream-host.example.test', 'domainstatus' => 'Active',
            'nextduedate' => 1800000000, 'dedicatedip' => '192.0.2.81',
            'assignedips' => ['192.0.2.82'], 'username' => 'upstream-user', 'os' => 'Linux',
            'port' => 22, 'bwusage' => 12.5, 'bwlimit' => 1000,
            'password' => 'must-not-return', 'token' => 'upstream-token-secret',
        ];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_starts_with($url, 'https://provider.example.invalid/')
                && str_ends_with($url, '/host/header') && $data === ['host_id' => 81] && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => ['host_data' => $responseData]]);
        $before = (array) DB::table('host')->where('id', 11)->first();

        $response = $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.domain', 'upstream-host.example.test')
            ->assertJsonPath('data.domainstatus', 'Active')
            ->assertJsonPath('data.domainstatus_desc', '已激活')
            ->assertJsonPath('data.dedicatedip', '192.0.2.81')
            ->assertJsonPath('data.assignedips', ['192.0.2.82'])
            ->assertJsonPath('data.username', 'upstream-user')
            ->assertJsonPath('data.port', 22);

        $this->assertStringNotContainsString('must-not-return', $response->getContent());
        $this->assertStringNotContainsString('upstream-token-secret', $response->getContent());
        $this->assertEquals($before, (array) DB::table('host')->where('id', 11)->first());
    }

    public function test_customer_upstream_info_read_rejects_another_customers_host_before_contacting_upstream(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(9, 0))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
    }

    public function test_customer_upstream_info_read_requires_product_contact_permission(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 70))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
    }

    public function test_customer_upstream_info_read_rejects_a_changed_remote_id_and_keeps_local_data(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturn(['status' => 200, 'data' => ['host_data' => [
                'id' => 82, 'domain' => 'wrong-host.example.test', 'domainstatus' => 'Active',
            ]]]);
        $before = (array) DB::table('host')->where('id', 11)->first();

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 502)->assertJsonMissingPath('data');

        $this->assertEquals($before, (array) DB::table('host')->where('id', 11)->first());
    }

    public function test_customer_upstream_info_read_supports_the_resource_adapter(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'resource', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81]);
        $this->app->instance(\App\Services\Logic\UpstreamHostSnapshot::class,
            new \App\Services\Logic\UpstreamHostSnapshot(resourceReader: static fn (): array => [
                'host_data' => ['id' => 81, 'domainstatus' => 'Suspended', 'nextduedate' => 1800000000],
            ]));

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.domainstatus', 'Suspended')
            ->assertJsonPath('data.domainstatus_desc', '已暂停');
    }

    public function test_customer_upstream_info_read_refuses_a_host_with_an_unsupported_driver(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
    }

    public function test_customer_upstream_info_read_hides_transport_errors(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturn(['status' => 400, 'msg' => 'CURL ERROR: secret upstream response body']);

        $response = $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 502);
        $this->assertStringNotContainsString('secret upstream response body', $response->getContent());
    }

    public function test_customer_upstream_info_read_rejects_a_binding_changed_during_the_fetch(): void
    {
        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturnUsing(static function (): array {
                DB::table('host')->where('id', 11)->update(['dcimid' => 82]);
                return ['status' => 200, 'data' => ['host_data' => [
                    'id' => 81, 'domain' => 'upstream-host.example.test', 'domainstatus' => 'Active',
                ]]];
            });

        $this->postJson('/provision/upstream-info', ['id' => 11], $this->identity(7, 0))
            ->assertOk()->assertJsonPath('status', 409)->assertJsonMissingPath('data');
    }

    public function test_customer_header_advertises_pull_only_for_bound_supported_upstream_products(): void
    {
        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('data.upstream_info_available', false);

        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 0]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81]);
        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('data.upstream_info_available', false);

        $this->useUpstreamProduct();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturn(['status' => 200, 'data' => ['host_data' => ['id' => 81, 'domainstatus' => 'Active']]]);

        $this->getJson('/host/header?host_id=11', $this->identity(7, 0))
            ->assertOk()->assertJsonPath('data.upstream_info_available', true)
            ->assertJsonMissingPath('data.host_data.api_type');
    }

    private function captureOpeningBinding(): void
    {
        $migration = require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php');
        $migration->up();
    }

    private function rebindDedicatedProduct(): void
    {
        $this->useUpstreamProduct();
        DB::table('dcim_servers')->insert(['serverid' => 4, 'is_certifi' => '{}']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active', 'serverid' => 4]);
        DB::table('products')->where('id', 21)->update(['type' => 'dcim']);
        $this->captureOpeningBinding();
        DB::table('products')->where('id', 21)->update(['type' => 'other', 'api_type' => 'normal', 'zjmf_api_id' => 0]);
    }

    private function useUpstreamProduct(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81, 'dedicatedip' => '']);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
    }

    private function identity(int $uid, int $contactId): array
    {
        $key = str_repeat('client-host-workflow', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => $contactId, 'username' => 'fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
