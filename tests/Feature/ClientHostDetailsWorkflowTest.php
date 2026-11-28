<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'api_resource_log', 'dcim_servers', 'zjmf_finance_api',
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
