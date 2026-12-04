<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\HostController;
use App\Http\Controllers\OpenApi\ProductController;
use App\Http\Controllers\Home\UpgradeController;
use App\Http\Middleware\RequireContactPermission;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ProductUpgradePageArrayKeysTest extends TestCase
{
    use ProductEditDatabase;

    private const PRODUCT_PAGE = '/__tests/upgrade/product/page';
    private const HOST_PAGE = '/__tests/upgrade/host/page';
    private const HOME_PAGE = '/__tests/upgrade/home/page';
    private const JWT_KEY = 'isolated-product-upgrade-page-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'product_groups', 'products',
            'product_upgrade_products', 'host', 'pricing', 'product_config_options',
            'product_config_groups', 'product_config_links', 'user_product_bates', 'user_products',
            'hook_plugin', 'plugin',
        ]);
        config(['zjmf.jwt_key' => self::JWT_KEY]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'upgrade-page-fixture']);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => 'USD', 'default' => 0],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'currency' => 2, 'status' => 1],
            ['id' => 8, 'currency' => 1, 'status' => 1],
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Plans']);
        DB::table('products')->insert([
            ['id' => 21, 'gid' => 1, 'name' => 'Current &amp; plan', 'description' => 'Current &amp; description', 'pay_type' => '{"pay_type":"onetime"}'],
            ['id' => 22, 'gid' => 1, 'name' => 'Upgrade plan', 'description' => 'Target description', 'pay_type' => '{"pay_type":"onetime"}'],
            ['id' => 23, 'gid' => 1, 'name' => 'Unrelated plan', 'description' => '', 'pay_type' => '{"pay_type":"onetime"}'],
        ]);
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active', 'flag' => 1,
            'domain' => 'upgrade.example.test', 'billingcycle' => 'onetime', 'firstpaymentamount' => '40.00',
        ]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 22, 'currency' => 1, 'onetime' => '200.00', 'osetupfee' => '10.00'],
            ['type' => 'product', 'relid' => 22, 'currency' => 2, 'onetime' => '80.00', 'osetupfee' => '5.00'],
        ]);

        // ProductController::upgradeProductPage has no production route. Exercise it through
        // Laravel's HTTP kernel with the same auth/contact middleware, without publishing a new API.
        Route::middleware(['api', 'cross.domain', 'zjmf.check', RequireContactPermission::class.':products'])
            ->group(function (): void {
                Route::get(self::PRODUCT_PAGE.'/{id?}', [ProductController::class, 'upgradeProductPage']);
                Route::get(self::HOST_PAGE, [HostController::class, 'upgradeHostPage']);
                Route::get(self::HOME_PAGE, [UpgradeController::class, 'upgradeProduct']);
            });
    }

    public static function pages(): iterable
    {
        yield 'OpenAPI host' => ['/openapi/hosts/11/actions/upgrade', 'host'];
        yield 'v1 host' => ['/v1/hosts/11/actions/upgrade', 'host'];
        yield 'unmounted OpenAPI product action via test route' => [self::PRODUCT_PAGE.'/11', 'product'];
        yield 'Home product' => ['/upgrade/upgrade_product/11', 'home'];
    }

    #[DataProvider('pages')]
    public function test_omitted_currency_and_host_flag_preserve_upgrade_page_projection(string $url, string $kind): void
    {
        foreach ([0, 1] as $flag) {
            DB::table('host')->where('id', 11)->update(['flag' => $flag]);
            $data = $this->getJson($url, $this->identity())->assertOk()
                ->assertJsonPath('status', 200)->json('data');
            $this->assertProjection($data, $kind, 2);
            if ($kind === 'home') {
                $this->assertSame($flag, $data['old_host']['flag']);
            }
        }
    }

    #[DataProvider('pages')]
    public function test_currency_override_keeps_each_entry_points_original_policy(string $url, string $kind): void
    {
        $data = $this->getJson($url.'?currencyid=1', $this->identity())->assertOk()
            ->assertJsonPath('status', 200)->json('data');
        $this->assertProjection($data, $kind, $kind === 'product' ? 2 : 1);
    }

    #[DataProvider('pages')]
    public function test_unknown_currency_falls_back_to_the_customer_currency(string $url, string $kind): void
    {
        $data = $this->getJson($url.'?currencyid=999', $this->identity())->assertOk()
            ->assertJsonPath('status', 200)->json('data');
        $this->assertProjection($data, $kind, 2);
    }

    #[DataProvider('pages')]
    public function test_deleted_customer_currency_returns_a_business_error(string $url, string $kind): void
    {
        DB::table('currencies')->where('id', 2)->delete();

        $this->getJson($url, $this->identity())->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', lang('CYCLE_ERROR'))->assertJsonMissingPath('data');
    }

    #[DataProvider('pages')]
    public function test_input_uid_cannot_read_another_customers_upgrade_page(string $url, string $kind): void
    {
        $this->getJson($url.'?uid=7', $this->identity(8))->assertOk()
            ->assertJsonPath('status', 400)->assertJsonMissingPath('data');
    }

    public function test_missing_identifiers_keep_the_existing_business_error_messages(): void
    {
        foreach ([self::HOST_PAGE => lang('ID_ERROR'), self::PRODUCT_PAGE => 'ID error', self::HOME_PAGE => lang('ID_ERROR')] as $url => $message) {
            $this->getJson($url, $this->identity())->assertOk()
                ->assertJsonPath('status', 400)->assertJsonPath('msg', $message)->assertJsonMissingPath('data');
        }
    }

    public function test_home_need_pids_filter_keeps_its_existing_empty_list_behavior(): void
    {
        $data = $this->getJson('/upgrade/upgrade_product/11?need_pids[]=23', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->json('data');
        $this->assertSame([], $data['host']);
        $this->assertSame(21, $data['old_host']['pid']);
    }

    private function assertProjection(array $data, string $kind, int $currency): void
    {
        $this->assertSame(['currency', 'old_host', 'host'], array_keys($data));
        $this->assertSame($currency, $data['currency']['id']);
        $this->assertSame(['id', 'code', 'prefix', 'suffix'], array_keys($data['currency']));
        $this->assertSame('Current & plan', $data['old_host']['host']);
        $this->assertSame('Current & description', $data['old_host']['description']);
        $this->assertSame('upgrade.example.test', $data['old_host']['domain']);
        $this->assertSame(21, $data['old_host']['pid']);
        $this->assertCount(1, $data['host']);
        $target = $data['host'][0];
        $this->assertSame(['pid', 'host', 'description', 'cycle'], array_keys($target));
        $this->assertSame(22, $target['pid']);
        $this->assertSame('Upgrade plan', $target['host']);
        $this->assertCount(1, $target['cycle']);
        $cycle = $target['cycle'][0];
        $this->assertSame('onetime', $cycle['billingcycle']);
        $this->assertSame($currency === 1 ? '210.00' : '85.00', $cycle['price']);
        $this->assertSame($currency === 1 ? '10.00' : '5.00', $cycle['setup_fee']);
        $this->assertSame(0, $cycle['saleproducts']);
        if ($kind === 'host') {
            $this->assertArrayNotHasKey('billingcycle_zh', $cycle);
            $this->assertArrayNotHasKey('amount', $cycle);
        } else {
            $this->assertSame(config('billing_cycle.onetime'), $cycle['billingcycle_zh']);
            $this->assertSame('0.00', $cycle['amount']);
        }
        if ($kind === 'home') {
            $this->assertSame(7, $data['old_host']['uid']);
            $this->assertArrayHasKey('flag', $data['old_host']);
            $this->assertSame(config('app.billing_cycle_unit.onetime'), $data['old_host']['billingcycle']);
            $this->assertEquals(40, $data['old_host']['firstpaymentamount']);
        } else {
            $this->assertArrayNotHasKey('uid', $data['old_host']);
            $this->assertArrayNotHasKey('flag', $data['old_host']);
            $this->assertSame(['host', 'domain', 'description', 'pid'], array_keys($data['old_host']));
        }
    }

    private function identity(int $uid = 7): array
    {
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'username' => 'upgrade fixture']], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);
        return ['Authorization' => 'Bearer '.$token];
    }
}
