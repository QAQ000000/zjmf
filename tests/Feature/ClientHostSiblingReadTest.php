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

class ClientHostSiblingReadTest extends TestCase
{
    use ProductEditDatabase;

    private const JWT_KEY = 'isolated-client-host-sibling-read-JWT-key';
    private const MODULE_MAIN_AREA = '<div>Fixture module output</div>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->createProductEditTables([
            'clients', 'contacts', 'configuration', 'currencies', 'dcim_buy_record', 'dcim_flow_packet',
            'dcim_servers', 'downloads', 'host', 'invoices', 'servers',
            'orders', 'pricing', 'product_config_groups', 'product_config_links', 'product_downloads',
            'products', 'product_upgrade_products', 'user_product_bates', 'user_products', 'zjmf_finance_api',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'sibling-fixture-cookie']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert([['id' => 7, 'status' => 1, 'currency' => 1], ['id' => 8, 'status' => 1, 'currency' => 1]]);
        DB::table('contacts')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets'],
            ['id' => 32, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 33, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 34, 'uid' => 8, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('products')->insert([
            'id' => 11, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 5,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_cycle_type' => 'day'], JSON_THROW_ON_ERROR),
        ]);
        DB::table('products')->insert(['id' => 12, 'type' => 'other', 'api_type' => 'normal']);
        foreach ([5, 6] as $supplier) {
            DB::table('zjmf_finance_api')->insert([
                'id' => $supplier, 'hostname' => "https://supplier-{$supplier}.example.invalid",
                'username' => 'supplier-fixture', 'password' => aesPasswordEncode('supplier-fixture-password'),
            ]);
            Cache::put('zjmf_finance_jwt_'.$supplier, "supplier-{$supplier}-fixture-token", 600);
        }
        DB::table('invoices')->insert([
            ['id' => 21, 'uid' => 7, 'status' => 'Paid'],
            ['id' => 22, 'uid' => 8, 'status' => 'Paid'],
        ]);
        DB::table('orders')->insert([
            ['id' => 51, 'uid' => 7, 'invoiceid' => 21, 'amount' => 42.25],
            ['id' => 52, 'uid' => 8, 'invoiceid' => 22, 'amount' => 123.75],
        ]);
        DB::table('host')->insert([
            ['id' => 41, 'uid' => 7, 'dcimid' => 81, 'orderid' => 51],
            ['id' => 42, 'uid' => 8, 'dcimid' => 82, 'orderid' => 52],
        ]);
        DB::table('host')->update([
            'productid' => 11, 'serverid' => 3, 'domainstatus' => 'Active', 'amount' => 18.25,
            'regdate' => 1710000000, 'nextduedate' => 1712600000, 'billingcycle' => 'monthly',
        ]);
        DB::table('downloads')->insert(['id' => 61, 'title' => 'Local package']);
        DB::table('product_downloads')->insert(['product_id' => 11, 'download_id' => 61]);
        $prices = ['type' => 'product', 'relid' => 11, 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $prices[$amount] = -1;
            $prices[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($prices, ['monthly' => 18.25]));

        config(['zjmf.jwt_key' => self::JWT_KEY]);
        $this->withoutExceptionHandling();
    }

    public static function projections(): array
    {
        return [
            'chart' => ['chart', 'data.module_chart.0.key', 'fixture-chart'],
            'module' => ['moudle', 'data.control_view.module_power_status', true],
            'flow package' => ['flowpacket', 'data.dcim.flowpacket.0.price', 15],
        ];
    }

    #[DataProvider('projections')]
    public function test_sibling_reads_use_the_owned_hosts_stored_supplier(string $route, string $path, mixed $result): void
    {
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()
            ->withArgs(fn ($url, $data, $timeout, $verb, $headers) =>
                str_starts_with($url, 'https://supplier-5.example.invalid/')
                && str_ends_with($url, '/host/header') && $verb === 'GET' && $data === ['host_id' => 81]
                && in_array('Authorization: Bearer supplier-5-fixture-token', $headers, true))
            ->andReturn($this->supplierHeader());

        $response = $this->asCustomer(7, 32)->getJson('/host/'.$route.'?'.http_build_query([
            'host_id' => 41, 'api_type' => 'zjmf_api', 'productid' => 12, 'zjmf_api_id' => 6,
            'domainstatus' => 'Suspended', 'type' => 'other', 'dcimid' => 999, 'serverid' => 999,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 400,
        ]))->assertOk()->assertJsonPath('status', 200)->assertJsonPath($path, $result);
        if ($route === 'moudle') {
            $response->assertJsonPath('data.download_data', true)
                ->assertJsonPath('data.module_client_main_area', self::MODULE_MAIN_AREA);
        }
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 7, 'dcimid' => 81, 'domainstatus' => 'Active']);
    }

    public static function projectionRoutes(): array
    {
        return array_map(fn (array $projection) => [$projection[0]], self::projections());
    }

    #[DataProvider('projectionRoutes')]
    public function test_sibling_reads_denied_for_foreign_host_or_ineligible_contact(string $route): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        foreach ([[8, 0], [7, 31], [7, 33], [7, 34], [7, 99]] as [$uid, $contact]) {
            $this->asCustomer($uid, $contact)->getJson('/host/'.$route.'?host_id=41&productid=11')
                ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
        }
        $this->asCustomer(7)->getJson('/host/'.$route.'?host_id[]=41&productid=11')
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
        $this->assertSame([], $writes);
    }

    #[DataProvider('projectionRoutes')]
    public function test_sibling_reads_recheck_ownership_after_the_supplier_returns(string $route): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturnUsing(function () {
            DB::table('host')->where('id', 41)->update(['uid' => 8]);

            return $this->supplierHeader();
        });

        $this->asCustomer(7)->getJson('/host/'.$route.'?host_id=41&api_type=zjmf_api&productid=11&zjmf_api_id=5&dcimid=81')
            ->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 8]);
    }

    public static function renewReaders(): array
    {
        return [
            'renew quote' => ['/host/renewpage'],
            'renew template data' => ['/host/renewpageview'],
        ];
    }

    #[DataProvider('renewReaders')]
    public function test_renew_quote_requires_an_owned_host_and_a_valid_contact(string $path): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        foreach ([[8, 0], [7, 31], [7, 33], [7, 34], [7, 99]] as [$uid, $contact]) {
            $this->asCustomer($uid, $contact)->getJson($path.'?hostid=41&uid=7')
                ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }
        $response = $this->asCustomer(7, 32)->getJson($path.'?hostid=41')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.cycle.0.billingcycle', 'monthly');
        if ($path === '/host/renewpageview') {
            $response->assertJsonPath('data.hostid', '41');
        } else {
            $response->assertJsonPath('data.host.uid', 7)->assertJsonPath('data.host.billingcycle', 'monthly');
        }
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 7, 'amount' => 18.25]);
        $this->assertDatabaseCount('invoices', 2);
    }

    #[DataProvider('renewReaders')]
    public function test_renew_quote_rechecks_ownership_before_returning_details(string $path): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $transferred = false;
        DB::listen(function (QueryExecuted $query) use (&$transferred): void {
            if (!$transferred && preg_match('/\bfrom\s+["`]?pricing["`]?(?:\s|$)/i', $query->sql)) {
                $transferred = true;
                DB::table('host')->where('id', 41)->update(['uid' => 8]);
            }
        });

        $this->asCustomer(7)->getJson($path.'?hostid=41')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertTrue($transferred);
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 8]);
    }

    public function test_local_flow_package_uses_the_owned_product_and_servers_catalogue(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction(
                'FIND_IN_SET',
                static fn ($needle, $list) => (int) in_array((string) $needle, explode(',', $list), true),
                2,
            );
        }
        DB::table('products')->where('id', 11)->update(['api_type' => 'normal', 'type' => 'dcim', 'config_option1' => 'rent']);
        DB::table('host')->where('id', 41)->update(['bwlimit' => 300, 'bwusage' => 150, 'dcim_area' => 23, 'dcim_os' => 24]);
        DB::table('servers')->insert(['id' => 3]);
        DB::table('dcim_servers')->insert([
            'serverid' => 3,
            'auth' => json_encode(['on' => 'off'], JSON_THROW_ON_ERROR),
            'area' => json_encode([['id' => 23, 'area' => 'fixture-region', 'name' => 'Fixture region']], JSON_THROW_ON_ERROR),
            'os' => json_encode([
                'group' => [['id' => 25, 'svg' => 'fixture-icon']],
                'os' => [['id' => 24, 'group_id' => 25, 'os_name' => 'Fixture OS', 'ostype' => 'Linux', 'port' => 22]],
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('dcim_flow_packet')->insert([
            ['id' => 66, 'status' => 1, 'name' => 'Local product package', 'allow_products' => '11', 'price' => 3.5],
            ['id' => 67, 'status' => 1, 'name' => 'Different product package', 'allow_products' => '12', 'price' => 5.5],
        ]);

        $this->asCustomer(7)->getJson('/host/flowpacket?host_id=41&productid=12&serverid=999&bwlimit=0')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'data.dcim.flowpacket')
            ->assertJsonPath('data.dcim.flowpacket.0.id', 66)->assertJsonPath('data.dcim.area_code', 'fixture-region')
            ->assertJsonPath('data.dcim.auth.on', 'off')->assertJsonPath('data.host_data.os_osname', 'Fixture OS');
    }

    public function test_status_aliases_keep_the_zero_result_for_missing_and_inaccessible_hosts(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        foreach (['/getHostStatus', '/host/hoststatus'] as $path) {
            $this->asCustomer(7, 32)->getJson($path.'?hid=41')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', 1);
            $this->asCustomer(8)->getJson($path.'?hid=41&uid=7')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', 0);
            $this->asCustomer(7, 31)->getJson($path.'?hid=41')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', 0);
            $this->asCustomer(7)->getJson($path.'?hid[]=41')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', 0);
            $this->getJson($path.'?hid=99')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', 0);
        }
        $this->assertDatabaseHas('host', ['id' => 41, 'domainstatus' => 'Active']);
    }

    public function test_upgrade_cost_keeps_scalar_and_batch_contracts_and_only_adds_owned_orders(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->asCustomer(7, isApi: 1)->getJson('/host/upgradehost?ids=51')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.order_amount', 42.25);
        $this->asCustomer(7)->getJson('/host/upgradehost?ids[]=51&ids[]=52&ids[]=51')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.order_amount', 42.25);
        $this->asCustomer(8)->getJson('/host/upgradehost?ids=51&uid=7')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.order_amount', 0);
        $this->asCustomer(7, 31)->getJson('/host/upgradehost?ids=51')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.order_amount', 0);
        $this->assertDatabaseCount('orders', 2);
    }

    private function asCustomer(int $uid, int $contact = 0, int $isApi = 0): self
    {
        $token = JWT::encode([
            'userinfo' => ['id' => $uid, 'username' => 'fixture-client', 'contactid' => $contact, 'is_api' => $isApi],
            'exp' => time() + 60,
        ], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 600);

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function supplierHeader(): array
    {
        return ['status' => 200, 'data' => [
            'module_chart' => [['key' => 'fixture-chart']],
            'module_power_status' => true, 'module_button' => ['control' => [], 'console' => []],
            'module_client_main_area' => self::MODULE_MAIN_AREA,
            'dcim' => ['flowpacket' => [['id' => 77, 'price' => 10]]],
        ]];
    }
}
