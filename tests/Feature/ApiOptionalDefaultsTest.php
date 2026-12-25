<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ApiOptionalDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'pricing', 'plugin', 'cart_session',
            'ticket', 'ticket_department', 'ticket_status', 'host', 'news_type', 'news_menu', 'news',
            'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'user_products', 'user_product_bates',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'allow_login_email', 'value' => '1'],
            ['setting' => 'allow_login_phone', 'value' => '0'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'optional-defaults-client', 'status' => 1, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        $this->withoutExceptionHandling();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public function test_retired_proxy_package_download_returns_gone(): void
    {
        $this->withExceptionHandling()->getJson('/api/product/1/resource')->assertGone();
    }

    public static function productIdForms(): array
    {
        return [
            'CSV identifiers' => ['pids=11,%2012,999', [11, 12]],
            'array identifiers' => ['pids[]=11&pids[]=12', [11, 12]],
            'single identifier' => ['pids=11', [11]],
            'missing identifier' => ['pids=999', []],
        ];
    }

    #[DataProvider('productIdForms')]
    public function test_bulk_product_details_accept_csv_and_omit_unavailable_products(string $query, array $ids): void
    {
        foreach ([11, 12] as $id) {
            Cache::forever('shd_all_products_detail_'.$id, json_encode([$id => ['id' => $id, 'name' => 'Fixture '.$id]]));
        }

        $response = $this->getJson('/api/product/prodetail?'.$query)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($ids, array_map('intval', array_keys($response->json('data.detail'))));
    }

    public function test_invalid_product_id_arrays_return_a_business_error(): void
    {
        $this->getJson('/api/product/prodetail?pids[][]=11')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_single_unknown_product_returns_404_without_php_warnings(): void
    {
        $this->getJson('/api/product/999')->assertOk()->assertJsonPath('status', 404);
    }

    public static function missingBillingConfigurations(): array
    {
        return [
            'empty pay type' => ['', false],
            'unknown pay type' => ['{"pay_type":"unknown"}', true],
            'missing recurring price row' => ['{"pay_type":"recurring"}', false],
            'missing one-time price row' => ['{"pay_type":"onetime"}', false],
            'missing enabled trial price row' => ['{"pay_type":"free","pay_ontrial_status":1}', false],
            'all recurring cycles disabled' => ['{"pay_type":"recurring"}', true],
            'one-time cycle disabled' => ['{"pay_type":"onetime"}', true],
        ];
    }

    #[DataProvider('missingBillingConfigurations')]
    public function test_single_product_without_billing_configuration_returns_a_business_error(string $payType, bool $withPrice): void
    {
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'pay_type' => $payType]);
        if ($withPrice) {
            $price = ['relid' => 11, 'type' => 'product', 'currency' => 1];
            foreach (config('price_type') as [$amount, $setup]) {
                $price[$amount] = -1;
                $price[$setup] = 0;
            }
            DB::table('pricing')->insert($price);
        }

        $this->getJson('/api/product/11')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_valid_single_product_keeps_its_response_fields_and_decimal_price(): void
    {
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'pay_type' => '{"pay_type":"recurring"}']);
        $price = ['relid' => 11, 'type' => 'product', 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $price[$amount] = -1;
            $price[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($price, ['monthly' => '12.25', 'msetupfee' => '1.30']));
        Cache::forever('shd_all_products_detail_11', json_encode([11 => ['customfields' => []]]));

        $this->getJson('/api/product/11')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.id', 11)->assertJsonPath('data.product.price', '13.55')
            ->assertJsonPath('data.product.billingcycle', 'monthly')
            ->assertJsonPath('data.product.pay_type', 'recurring_prepayment')
            ->assertJsonPath('data.product.customfields', []);
    }

    public function test_product_list_and_detail_price_in_the_announced_default_currency(): void
    {
        DB::table('currencies')->where('id', 1)->update(['default' => 0]);
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'default' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'type' => 'dcim', 'name' => 'Fixture', 'api_type' => 'zjmf_api', 'upstream_version' => 1,
            'upstream_price_type' => 'percent', 'upstream_price_value' => '123.47',
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":2}',
        ]);
        $price = ['relid' => 11, 'type' => 'product'];
        foreach (config('price_type') as [$amount, $setup]) {
            $price[$amount] = -1;
            $price[$setup] = 0;
        }
        DB::table('pricing')->insert([
            array_replace($price, ['currency' => 1, 'monthly' => '99.00']),
            array_replace($price, ['currency' => 2, 'monthly' => '10.17', 'msetupfee' => '0.13', 'ontrialfee' => '1.00']),
        ]);
        Cache::forever('shd_all_products_detail_11', json_encode([11 => ['customfields' => []]]));

        foreach (['/api/product/11' => 'product', '/api/product/list' => 'list.0'] as $url => $path) {
            $this->getJson($url)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath("data.$path.price", '12.71')
                ->assertJsonPath("data.$path.setup_fee", '0.16')
                ->assertJsonPath("data.$path.ontrial_price", '-1.00');
        }
    }

    public function test_login_options_use_the_request_domain_for_oauth_urls(): void
    {
        $this->createProductEditTables(['user']);
        DB::table('plugin')->insert([
            ['module' => 'oauth', 'name' => 'qq', 'title' => 'QQ', 'status' => 1, 'config' => '{}'],
            ['module' => 'oauth', 'name' => 'weibo', 'title' => '微博', 'status' => 1, 'config' => '{}'],
            ['module' => 'oauth', 'name' => 'missing', 'title' => 'Missing', 'status' => 1, 'config' => '{}'],
            ['module' => 'oauth', 'name' => 'weixin', 'title' => '微信', 'status' => 1, 'config' => '{"appid":"fixture"}'],
        ]);

        $this->getJson('https://fixture.example/openapi/login')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.login_email.captcha', 0)
            ->assertJsonCount(1, 'data.Oauth')
            ->assertJsonPath('data.Oauth.0.url', 'https://fixture.example/oauth/url/weixin');
        $this->getJson('/oauth')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.dirName', 'weixin');
        $this->withExceptionHandling()->get('/oauth/url/qq')->assertNotFound();
        $this->get('/oauth/url/weibo')->assertNotFound();
    }

    public function test_login_options_with_all_login_modes_disabled_remain_an_array(): void
    {
        DB::table('configuration')->where('setting', 'allow_login_email')->update(['value' => '0']);

        $this->getJson('/openapi/login')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.Oauth', []);
    }

    public function test_ticket_lists_hide_outdated_host_links_after_a_transfer(): void
    {
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support', 'hidden' => 0]);
        DB::table('products')->insert(['id' => 12, 'name' => 'Original plan']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 12]);
        DB::table('ticket')->insert(['id' => 1, 'tid' => 1, 'uid' => 7, 'host_id' => 51, 'dptid' => 1]);
        foreach (['/openapi/tickets', '/ticket/list'] as $url) {
            DB::table('host')->where('id', 51)->update(['uid' => 7]);
            $this->getJson($url, $this->authorization())->assertOk()->assertJsonPath('data.list.0.product_name', 'Original plan');
            DB::table('host')->where('id', 51)->update(['uid' => 8]);
            $this->getJson($url, $this->authorization())->assertOk()->assertJsonPath('data.list.0.host_id', 0)
                ->assertJsonPath('data.list.0.product_name', null);
        }
    }

    public function test_tickets_default_pagination_and_keep_customer_scope(): void
    {
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support', 'hidden' => 0]);
        foreach ([1 => 7, 2 => 8] as $id => $uid) {
            DB::table('ticket')->insert(['id' => $id, 'tid' => $id, 'uid' => $uid, 'dptid' => 1, 'title' => 'Fixture '.$id]);
        }

        $this->getJson('/openapi/tickets', $this->authorization())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 1)->assertJsonCount(1, 'data.list')->assertJsonPath('data.list.0.uid', 7);
    }

    public function test_public_news_and_knowledgebase_accept_default_list_parameters(): void
    {
        foreach (['news', 'knowledgebase'] as $route) {
            $this->getJson('/openapi/'.$route, $this->authorization())->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.total', 0)->assertJsonPath('data.'.$route, []);
        }
    }

    public function test_missing_cart_positions_return_empty_session_and_business_error(): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '{"products":[{"pid":11}]}']);
        $this->assertSame([], (new Shop(7))->getProductSession(1));
        $this->getJson('/openapi/cart/products/1', $this->authorization())->assertOk()->assertJsonPath('status', 400);
        DB::table('cart_session')->where('uid', 7)->update(['cart_data' => '']);
        $this->assertSame([], (new Shop(7))->getProductSession(0));
        $this->getJson('/openapi/cart/products/1', $this->authorization())->assertOk()->assertJsonPath('status', 400);
        $this->assertSame([], (new Shop(0))->getProductSession(1));
        $this->getJson('/openapi/cart/products/1')->assertOk()->assertJsonPath('status', 400);
    }

    public static function documentationRoutes(): array
    {
        return ['default document' => [''], 'optional public fields' => ['?module=Public&action=secondVerify']];
    }

    #[DataProvider('documentationRoutes')]
    public function test_real_document_route_renders_without_missing_optional_fields(string $query): void
    {
        // This legacy action exits after rendering; keep its real HTTP kernel in a fresh process.
        $script = <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$_GET = [];
parse_str(parse_url($argv[2], PHP_URL_QUERY) ?? '', $_GET);
$response = $kernel->handle(Illuminate\Http\Request::create($argv[2]));
fwrite(STDERR, 'HTTP '.$response->getStatusCode());
echo $response->getContent();
PHP;
        $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', '-d', 'memory_limit=512M', '-r', $script, base_path(), '/openapi/document'.$query], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ]);
        $process->mustRun();

        $this->assertSame('', $process->getErrorOutput());
        $this->assertStringContainsString('<title>魔方财务API文档</title>', $process->getOutput());
        $this->assertStringContainsString('API - ', $process->getOutput());
        $this->assertStringNotContainsString('Undefined', $process->getOutput());
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'optional-defaults-client'])];
    }
}
