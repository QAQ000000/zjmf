<?php

namespace Tests\Feature;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Logic\Shop;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ClientInterfaceBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        unset($_COOKIE['shop_cookie']);
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'configuration', 'clients', 'user', 'user_token', 'role_user', 'products', 'product_groups',
            'currencies', 'cart_session', 'pricing', 'customfields', 'product_config_links',
            'product_config_options', 'activity_log', 'api_resource_log', 'plugin', 'host', 'api_user_product',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'interface-test-client']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Quantity product', 'gid' => 1, 'allow_qty' => 1,
            'pay_type' => '{"pay_type":"free"}', 'host' => '{"show":0}', 'password' => '{"show":0}',
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Public group', 'hidden' => 0]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public static function uploads(): array
    {
        return [['/uploads'], ['/upload_image'], ['/home/upload_file']];
    }

    #[DataProvider('uploads')]
    public function test_guest_uploads_reject_forged_input_identity(string $route): void
    {
        $this->postJson($route, ['uid' => 7, 'admin_id' => 1, 'ADMIN_ID' => 1])->assertOk()->assertJsonPath('status', 405);
    }

    public function test_customer_and_admin_sessions_reach_upload_validation(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $token = createJwt(['id' => 7, 'username' => 'Interface client']);
        foreach (['/upload_image', '/home/upload_file'] as $route) {
            $this->postJson($route, [], ['Authorization' => 'JWT '.$token])->assertOk()->assertJsonPath('status', 400);
            $this->withSession(['ADMIN_ID' => 1])->postJson($route)->assertOk()->assertJsonPath('status', 400);
        }
    }

    public function test_rich_text_upload_requires_one_image_file(): void
    {
        $token = createJwt(['id' => 7, 'username' => 'Interface client']);
        $this->withHeader('Authorization', 'JWT '.$token);

        $this->postJson('/uploads')->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/uploads', ['image' => 'not a file'])->assertOk()->assertJsonPath('status', 400);
        $this->post('/uploads', ['image' => [UploadedFile::fake()->create('photo.png', 1)]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->post('/uploads', ['image' => UploadedFile::fake()->create('note.txt', 1)])
            ->assertOk()->assertJsonPath('status', 406);
    }

    public function test_rich_text_upload_preserves_the_request_port(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-upload-port-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        config(['attachment' => $directory.'/', 'attachment_url' => '/upload/']);
        $token = createJwt(['id' => 7, 'username' => 'Interface client']);
        try {
            $response = $this->withHeader('Authorization', 'JWT '.$token)
                ->post('http://localhost:8099/uploads', ['image' => UploadedFile::fake()->image('asset.png')])
                ->assertOk()->assertJsonPath('status', 200);
            $url = $response->json('data');
            $this->assertStringStartsWith('http://localhost:8099/upload/', $url);
            $this->assertFileExists($directory.'/'.basename($url));
        } finally {
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($directory);
        }
    }

    public static function invalidAdminUploadSessions(): iterable
    {
        foreach (self::uploads() as [$route]) {
            yield 'disabled admin '.$route => [$route, 0, null];
            yield 'revoked admin '.$route => [$route, 1, 'revoked-token'];
        }
    }

    #[DataProvider('invalidAdminUploadSessions')]
    public function test_upload_rejects_disabled_and_revoked_admin_sessions(string $route, int $status, ?string $token): void
    {
        DB::table('user')->insert(['id' => 3, 'user_status' => $status]);
        DB::table('user_token')->insert(['user_id' => 3, 'device_type' => 'web', 'token' => 'current-token']);

        $session = ['ADMIN_ID' => 3];
        if ($token !== null) {
            $session['token'] = $token;
        }
        $this->withSession($session)->postJson($route)->assertOk()->assertJsonPath('status', 405);
    }

    public function test_current_admin_web_token_allows_upload_validation(): void
    {
        DB::table('user')->insert(['id' => 3, 'user_status' => 1]);
        DB::table('user_token')->insert(['user_id' => 3, 'device_type' => 'web', 'token' => 'current-token']);

        foreach (['/upload_image', '/home/upload_file'] as $route) {
            $this->withSession(['ADMIN_ID' => 3, 'token' => 'current-token'])
                ->postJson($route)->assertOk()->assertJsonPath('status', 400);
        }
    }

    #[DataProvider('uploads')]
    public function test_disabled_customer_token_and_stale_admin_session_do_not_authorize_upload(string $route): void
    {
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        DB::table('user')->insert(['id' => 3, 'user_status' => 0]);
        $token = createJwt(['id' => 7, 'username' => 'Disabled interface client']);

        $this->withSession(['ADMIN_ID' => 3])->postJson($route, [], ['Authorization' => 'JWT '.$token])
            ->assertOk()->assertJsonPath('status', 405);
    }

    public function test_guest_catalog_reads_do_not_write_api_operation_logs(): void
    {
        $this->getJson('/cart/all')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 1);
        $this->assertSame(0, DB::table('api_resource_log')->count());
    }

    public function test_setting_a_salesperson_requires_a_logged_in_customer(): void
    {
        $request = Request::create('/set_saler', 'POST', ['uid' => 7]);
        $request->attributes->set('uid', 0);
        $this->app->instance('request', $request);
        $controller = new \App\Http\Controllers\Home\UserController();

        $this->assertSame(405, $controller->setSaler()->getData(true)['status']);
        $this->assertEquals(0, DB::table('clients')->where('id', 7)->value('sale_id'));
    }

    public function test_openapi_system_log_keeps_both_user_types_within_customer_and_type_filters(): void
    {
        foreach ([
            [1, 7, 2, 'Client'], [2, 7, 2, 'Sub-Account'], [3, 8, 2, 'Sub-Account'],
            [4, 7, 1, 'Sub-Account'], [5, 7, 2, 'Admin'],
        ] as [$id, $uid, $type, $userType]) {
            DB::table('activity_log')->insert([
                'id' => $id, 'uid' => $uid, 'type' => $type, 'usertype' => $userType,
                'description' => 'Boundary fixture', 'create_time' => 100,
            ]);
        }
        $token = createJwt(['id' => 7, 'username' => 'Interface client']);
        $response = $this->getJson('/openapi/log/system', ['Authorization' => 'JWT '.$token])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', 2);
        $this->assertSame([2, 1], array_column($response->json('data.log'), 'id'));
    }

    public static function invalidQuantities(): array
    {
        return [[0], [-1], ['1.5'], [1.5], [true], [[]], ['1001'], [PHP_INT_MAX]];
    }

    #[DataProvider('invalidQuantities')]
    public function test_shop_rejects_invalid_or_excessive_quantities_without_changing_cart(mixed $quantity): void
    {
        $shop = new Shop(0);
        $this->assertSame('error', $this->addProduct($shop, $quantity)['status']);
        $this->assertSame([], $shop->getShoppingCart());
        $this->assertSame('success', $this->addProduct($shop, 1)['status']);
        $before = $shop->getShoppingCart();
        $this->assertSame('error', $shop->modifyQty(0, $quantity)['status']);
        $this->assertSame($before, $shop->getShoppingCart());
    }

    public function test_quantity_boundary_and_single_quantity_products_are_enforced_for_add_edit_and_modify(): void
    {
        $shop = new Shop(0);
        $this->assertSame('success', $this->addProduct($shop, CheckoutCartInput::MAX_QUANTITY)['status']);
        $this->assertSame(CheckoutCartInput::MAX_QUANTITY, $shop->getProductSession(0)['qty']);
        DB::table('products')->where('id', 11)->update(['allow_qty' => 0]);
        $this->assertSame('error', $this->addProduct($shop, 2)['status']);
        $this->assertSame('error', $shop->modifyQty(0, 2)['status']);
        $this->assertSame('error', $shop->editProduct(0, 'free', 0, [], [], 1, 2, [], '', '', 0)['status']);
        $this->assertSame('success', $shop->modifyQty(0, 1)['status']);
    }

    public function test_direct_checkout_cannot_bypass_a_products_quantity_policy(): void
    {
        DB::table('products')->where('id', 11)->update(['allow_qty' => 0]);
        $this->expectException(\InvalidArgumentException::class);
        app(CheckoutCartInput::class)->prepare(7, ['cart_data' => [
            'pid' => 11, 'qty' => 2, 'billingcycle' => 'free',
        ]], 'pos', false);
    }

    public static function addRoutes(): array
    {
        return [['/cart/add_to_shop', 'pid'], ['/openapi/cart/goods', 'pid'], ['/openapi/cart/products', 'product_id']];
    }

    #[DataProvider('addRoutes')]
    public function test_real_add_routes_reject_fractional_or_excessive_quantities(string $route, string $idField): void
    {
        foreach (['1.5', 1001, 0] as $quantity) {
            $response = $this->postJson($route, [
                $idField => 11, 'billingcycle' => 'free', 'currencyid' => 1, 'serverid' => 0,
                'checkout' => 0, 'qty' => $quantity,
            ])->assertOk();
            $this->assertContains($response->json('status'), [400, 406]);
        }
    }

    #[DataProvider('addRoutes')]
    public function test_real_add_routes_enforce_single_quantity_products(string $route, string $idField): void
    {
        DB::table('products')->where('id', 11)->update(['allow_qty' => 0]);
        $input = [
            $idField => 11, 'billingcycle' => 'free', 'currencyid' => 1, 'serverid' => 0,
            'checkout' => 0, 'qty' => 2, 'host' => '', 'password' => '', 'hostid' => 0,
        ];
        $response = $this->postJson($route, $input)->assertOk();
        $this->assertContains($response->json('status'), [400, 406]);
        $this->postJson($route, array_replace($input, ['qty' => 1]))->assertOk()->assertJsonPath('status', 200);
    }

    public static function modifyRoutes(): array
    {
        return [['/cart/modify_product_qty', 'POST', 'i'], ['/openapi/cart/products/0/qty', 'PUT', 'position']];
    }

    #[DataProvider('modifyRoutes')]
    public function test_quantity_update_routes_do_not_truncate_fractions(string $route, string $method, string $position): void
    {
        $shop = new Shop(0);
        $this->assertSame('success', $this->addProduct($shop, 1)['status']);
        $response = $this->json($method, $route, [$position => 0, 'qty' => '1.5'])->assertOk();
        $this->assertNotSame(200, $response->json('status'));
        $this->assertSame(1, (new Shop(0))->getProductSession(0)['qty']);
    }

    public static function cookieTransports(): array
    {
        return [['http', false], ['https', true]];
    }

    #[DataProvider('cookieTransports')]
    public function test_native_auth_cookie_has_browser_security_attributes(string $scheme, bool $secure): void
    {
        $fixture = tempnam(sys_get_temp_dir(), 'zjmf-auth-cookie-');
        $bootstrap = var_export(base_path(), true);
        file_put_contents($fixture, '<?php require '.$bootstrap.'."/vendor/autoload.php"; '
            .'$app = require '.$bootstrap.'."/bootstrap/app.php"; '
            .'$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
            .'config(["database.default"=>"sqlite", "database.connections.sqlite.database"=>":memory:", "cache.default"=>"array", "database.domain_cookie"=>"example.test"]); '
            .'\\Illuminate\\Support\\Facades\\DB::statement("CREATE TABLE configuration (setting TEXT, value TEXT)"); '
            .'\\Illuminate\\Support\\Facades\\DB::table("configuration")->insert(["setting"=>"cookie_clientarea_nmae", "value"=>"boundary_auth"]); '
            .'$app->instance("request", \\Illuminate\\Http\\Request::capture()); userSetCookie("synthetic-token"); echo "cookie issued";');
        try {
            $process = new Process([
                dirname(PHP_BINARY).'/php-cgi', '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', '-d', 'disable_functions=',
            ], base_path(), [
                'SCRIPT_FILENAME' => $fixture, 'REDIRECT_STATUS' => '200', 'REQUEST_METHOD' => 'GET',
                'SERVER_NAME' => 'example.test', 'HTTP_HOST' => 'example.test', 'REQUEST_URI' => '/',
                'SERVER_PORT' => $secure ? '443' : '80', 'HTTPS' => $secure ? 'on' : 'off',
                'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            ]);
            $process->mustRun();
            $headers = strtolower(explode("\r\n\r\n", $process->getOutput(), 2)[0]);
            $this->assertStringContainsString('boundary_auth=synthetic-token', $headers);
            $this->assertStringContainsString('domain=example.test', $headers);
            $this->assertStringContainsString('httponly', $headers);
            $this->assertStringContainsString('samesite=lax', $headers);
            $this->assertSame($secure, str_contains($headers, '; secure'));
        } finally {
            unlink($fixture);
        }
    }

    private function addProduct(Shop $shop, mixed $quantity): array
    {
        return $shop->addProduct(11, 'free', 0, [], [], 1, $quantity, [], '', '', 0);
    }
}
