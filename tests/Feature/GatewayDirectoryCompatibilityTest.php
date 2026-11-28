<?php

namespace Tests\Feature;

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
            ['id' => 10, 'name' => 'AliPay', 'title' => 'Primary', 'status' => 1, 'module' => 'gateways', 'order' => 8],
            ['id' => 30, 'name' => 'Paypal', 'title' => 'Fallback', 'status' => 1, 'module' => 'gateways', 'order' => 3],
            ['id' => 20, 'name' => 'HpjAlipayPay', 'title' => 'Invalid primary icon', 'status' => 0, 'module' => 'gateways', 'order' => 3],
            ['id' => 40, 'name' => 'CodexMissingGatewayIcon', 'title' => 'No icon', 'status' => 2, 'module' => 'gateways', 'order' => 11],
            ['id' => 50, 'name' => 'CodexOtherModule', 'title' => 'Mail plugin', 'status' => 1, 'module' => 'mail', 'order' => 0],
        ]);

        $this->pluginRoot = sys_get_temp_dir().'/zjmf-gateway-directory-'.bin2hex(random_bytes(8));
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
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
        $fullRows = [
            [
                'id' => 30,
                'name' => 'Paypal',
                'title' => 'Fallback',
                'status' => 1,
                'module' => 'gateways',
                'url' => 'upload/pay/Paypal.png',
                'author_url' => $this->imageDataUri(File::get(base_path('public/plugins/gateways/paypal/Paypal.png'))),
            ],
            [
                'id' => 10,
                'name' => 'AliPay',
                'title' => 'Primary',
                'status' => 1,
                'module' => 'gateways',
                'url' => 'upload/pay/AliPay.png',
                'author_url' => $this->imageDataUri(File::get(base_path('public/plugins/gateways/ali_pay/AliPay.png'))),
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
        $this->writeIcon('ali_pay/AliPay.png', $png);
        $this->writeIcon('hpj_alipay_pay/HpjAlipayPay.png', 'this is not an image');
        $this->assertFileExists(base_path('public/plugins/gateways/hpj_alipay_pay/HpjAlipayPay.png'));

        $expectedIcons = [
            'HpjAlipayPay' => '',
            'Paypal' => $this->imageDataUri(File::get(base_path('public/plugins/gateways/paypal/Paypal.png'))),
            'AliPay' => $this->imageDataUri($png),
            'CodexMissingGatewayIcon' => '',
        ];

        foreach (['gateway_list', 'gateway_list_openapi'] as $list) {
            $rows = $list('gateways', 0);
            $this->assertSame($expectedIcons, array_column($rows, 'author_url', 'name'), $list);
            $this->assertSame([
                'upload/pay/HpjAlipayPay.png', 'upload/pay/Paypal.png',
                'upload/pay/AliPay.png', 'upload/pay/CodexMissingGatewayIcon.png',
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
