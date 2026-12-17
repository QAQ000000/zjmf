<?php

namespace Tests\Feature;

use App\Services\System\DriverLifecycleData;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GatewayDirectoryCompatibilityTest extends TestCase
{
    private string $pluginRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('title');
            $table->integer('status');
            $table->string('module');
            $table->integer('order');
            $table->string('url')->default('/stored/gateway-url');
            $table->string('author_url')->default('/stored/author-url');
            $table->text('config')->default('{"setting":"fixture"}');
        });
        DB::table('plugin')->insert([
            ['id' => 10, 'name' => 'HpjAlipayPay', 'title' => 'Primary', 'status' => 1, 'module' => 'gateways', 'order' => 8],
            ['id' => 30, 'name' => 'HpjWechatPay', 'title' => 'Fallback', 'status' => 1, 'module' => 'gateways', 'order' => 3],
            ['id' => 20, 'name' => 'HpjWechatPayDisabled', 'title' => 'Invalid primary icon', 'status' => 0, 'module' => 'gateways', 'order' => 3],
            ['id' => 40, 'name' => 'CodexMissingGatewayIcon', 'title' => 'No icon', 'status' => 2, 'module' => 'gateways', 'order' => 11],
            ['id' => 50, 'name' => 'CodexOtherModule', 'title' => 'Mail plugin', 'status' => 1, 'module' => 'mail', 'order' => 0],
        ]);

        $this->pluginRoot = sys_get_temp_dir().'/zjmf-gateway-directory-'.bin2hex(random_bytes(8));
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->pluginRoot)) {
            File::deleteDirectory($this->pluginRoot);
        }

        parent::tearDown();
    }

    public function test_each_list_preserves_its_fields_and_order(): void
    {
        $this->writeIcon('hpj_alipay_pay/HpjAlipayPay.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=', true));
        $this->writeIcon('hpj_wechat_pay/HpjWechatPay.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=', true));
        $icon = $this->imageDataUri(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=', true));
        $fullRows = [
            [
                'id' => 30,
                'name' => 'HpjWechatPay',
                'title' => 'Fallback',
                'status' => 1,
                'module' => 'gateways',
                'url' => 'upload/pay/HpjWechatPay.png',
                'author_url' => $icon,
            ],
            [
                'id' => 10,
                'name' => 'HpjAlipayPay',
                'title' => 'Primary',
                'status' => 1,
                'module' => 'gateways',
                'url' => 'upload/pay/HpjAlipayPay.png',
                'author_url' => $icon,
            ],
        ];

        $this->assertSame($fullRows, gateway_list());
        $this->assertSame(array_map(static function (array $row): array {
            unset($row['url'], $row['author_url']);

            return $row;
        }, $fullRows), gateway_list1());
        $this->assertSame(array_map(static function (array $row): array {
            unset($row['status'], $row['module']);

            return $row;
        }, $fullRows), gateway_list_openapi());
    }

    public static function statusFilters(): array
    {
        return [
            'integer enabled' => [1, [30, 10]],
            'numeric string enabled' => ['1', [30, 10]],
            'loosely equal numeric string' => ['01', [30, 10]],
            'boolean enabled' => [true, [30, 10]],
            'integer zero returns every status' => [0, [20, 30, 10, 40]],
            'string zero returns every status' => ['0', [20, 30, 10, 40]],
            'another integer returns every status' => [2, [20, 30, 10, 40]],
            'null returns every status' => [null, [20, 30, 10, 40]],
            'nonnumeric string returns every status' => ['disabled', [20, 30, 10, 40]],
        ];
    }

    #[DataProvider('statusFilters')]
    public function test_status_is_loose_and_module_argument_does_not_change_gateway_scope(mixed $status, array $ids): void
    {
        foreach (['gateway_list', 'gateway_list1', 'gateway_list_openapi'] as $list) {
            $this->assertSame($ids, array_column($list('mail', $status), 'id'), $list);
        }
    }

    public function test_icon_lists_prefer_the_configured_root_and_only_fall_back_when_the_icon_is_missing(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=', true);
        $this->writeIcon('hpj_wechat_pay/HpjWechatPay.png', $png);
        $this->writeIcon('hpj_alipay_pay/HpjAlipayPay.png', 'this is not an image');

        $expectedIcons = [
            'HpjWechatPayDisabled' => '',
            'HpjWechatPay' => $this->imageDataUri($png),
            'HpjAlipayPay' => '',
            'CodexMissingGatewayIcon' => '',
        ];

        foreach (['gateway_list', 'gateway_list_openapi'] as $list) {
            $rows = $list('gateways', 0);
            $this->assertSame($expectedIcons, array_column($rows, 'author_url', 'name'), $list);
            $this->assertSame([
                'upload/pay/HpjWechatPayDisabled.png', 'upload/pay/HpjWechatPay.png',
                'upload/pay/HpjAlipayPay.png',
                'upload/pay/CodexMissingGatewayIcon.png',
            ], array_column($rows, 'url'), $list);
        }
    }

    public function test_lightweight_list_does_not_resolve_the_plugin_icon_root(): void
    {
        config(['zjmf.paths.plugins' => new class
        {
            public function __toString(): string
            {
                throw new LogicException('The lightweight gateway list must not resolve an icon path');
            }
        }]);

        $this->assertSame([30, 10], array_column(gateway_list1(), 'id'));
    }

    public function test_retired_paypal_is_unavailable_even_with_an_enabled_legacy_record(): void
    {
        DB::table('plugin')->insert(['id' => 60, 'name' => 'PayPal', 'title' => 'PayPal',
            'status' => 1, 'module' => 'gateways', 'order' => 0]);

        app(DriverLifecycleData::class)->ensure();
        // Imported legacy status cannot override the persistent lifecycle.
        DB::table('plugin')->where('id', 60)->update(['status' => 1]);

        foreach (['gateway_list', 'gateway_list1', 'gateway_list_openapi'] as $list) {
            $this->assertNotContains('PayPal', array_column($list(), 'name'));
        }
        $this->assertNull(get_gateway_status('PayPal'));
        $this->assertSame(0, array_column(gateway_list1('gateways', 0), 'status', 'name')['PayPal']);
    }

    public function test_paypal_retirement_migration_clears_only_retired_gateway_defaults(): void
    {
        Schema::create('clients', static function (Blueprint $table): void {
            $table->id();
            $table->string('defaultgateway');
        });
        DB::table('plugin')->insert(['id' => 60, 'name' => 'PayPal', 'title' => 'PayPal',
            'status' => 1, 'module' => 'gateways', 'order' => 0]);
        foreach (['paypal', '60', 'HpjAlipayPay', '10'] as $gateway) {
            DB::table('clients')->insert(['defaultgateway' => $gateway]);
        }

        $migration = require database_path('migrations/2026_12_15_000002_retire_paypal_gateway.php');
        $migration->up();

        $this->assertDatabaseHas('plugin', ['id' => 60, 'name' => 'PayPal', 'status' => 0]);
        $this->assertDatabaseHas('plugin', ['id' => 10, 'name' => 'HpjAlipayPay', 'status' => 1]);
        $this->assertSame(['', '', 'HpjAlipayPay', '10'], DB::table('clients')->orderBy('id')->pluck('defaultgateway')->all());
    }

    private function writeIcon(string $name, string $contents): void
    {
        $file = $this->pluginRoot.'/gateways/'.$name;
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $contents);
    }

    private function imageDataUri(string $contents): string
    {
        return 'data:image/png;base64,'.chunk_split(base64_encode($contents));
    }
}
