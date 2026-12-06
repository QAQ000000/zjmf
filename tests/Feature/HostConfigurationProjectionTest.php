<?php

namespace Tests\Feature;

use App\Services\Logic\ConfigOptions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HostConfigurationProjectionTest extends TestCase
{
    public static function tablePrefixes(): array
    {
        return ['legacy' => ['shd_'], 'custom' => ['tenant_'], 'none' => ['']];
    }

    #[DataProvider('tablePrefixes')]
    public function test_config_projection_keeps_stored_rows_and_displays_deterministic_fallbacks(string $prefix): void
    {
        $connection = DB::connection();
        $this->assertIsolatedTestDatabase();
        $connection->setTablePrefix($prefix);
        $this->createTables();
        $this->seedOptions();
        $this->assertSame('legacy-invalid', DB::table('host_config_options')->where('relid', 41)
            ->where('configid', 34)->value('qty'));

        $before = DB::table('host_config_options')->orderBy('id')->get()->all();
        $connection->enableQueryLog();
        try {
            $config = new ConfigOptions();
            $currency = ['id' => 1, 'prefix' => '¥', 'suffix' => ' CNY'];
            $withPrices = $config->showInfo(11, 41, $currency, 'monthly');
            $withoutPrices = $config->showInfo(11, 41, $currency, 'monthly', false);
            $queries = array_column($connection->getQueryLog(), 'query');
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        $this->assertEquals($before, DB::table('host_config_options')->orderBy('id')->get()->all());
        $this->assertLessThanOrEqual(9, count($queries));
        $this->assertCount(1, array_filter($queries, static fn (string $query): bool => str_contains($query, $prefix.'pricing')));
        foreach ($queries as $query) {
            $this->assertStringStartsWith('select ', strtolower(ltrim($query)));
        }

        $this->assertSame([30, 38, 31, 32, 33, 34, 40], array_column($withoutPrices, 'id'));
        $options = array_column($withoutPrices, null, 'id');
        $this->assertSame([
            'id' => 30, 'pid' => 0, 'option_type' => 1, 'name' => '镜像', 'name_k' => 'image', 'sub_name' => '默认镜像',
        ], $options[30]);
        $this->assertSame('0GB', $options[31]['sub_name']);
        $this->assertSame('Debian 12', $options[32]['sub_name']);
        $this->assertSame('linux', $options[32]['os_group']);
        $this->assertSame('否', $options[33]['sub_name']);
        $this->assertSame('0GB', $options[34]['sub_name']);
        $this->assertSame(30, $options[38]['pid']);
        $this->assertSame('香港', $options[38]['sub_name']);
        $this->assertSame('HK', $options[38]['code']);
        $this->assertSame('是', $options[40]['sub_name']);

        $pricedOptions = array_column($withPrices, null, 'id');
        $mysql = $connection->getDriverName() === 'mysql';
        $this->assertSame('默认镜像 ¥'.($mysql ? '12.50' : '12.5').' CNY', $pricedOptions[30]['sub_name']);
        $this->assertSame('否', $pricedOptions[33]['sub_name']);
        $this->assertSame('是 ¥'.($mysql ? '2.00' : '2').' CNY', $pricedOptions[40]['sub_name']);
    }

    private function createTables(): void
    {
        Schema::create('products', fn (Blueprint $table) => $table->id());
        Schema::create('product_config_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->default('');
            $table->string('description')->default('');
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('gid');
            $table->integer('hidden')->default(0);
            $table->integer('qty_minimum')->default(0);
            $table->integer('linkage_top_pid')->default(0);
            $table->integer('option_type');
            $table->string('option_name');
            $table->string('unit')->default('');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->id();
            $table->integer('config_id');
            $table->integer('hidden')->default(0);
            $table->string('option_name');
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid')->default(0);
            // Preserve the deliberately malformed historical value on MySQL as well.
            $table->string('qty')->default('0');
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->string('type');
            $table->integer('currency');
            $table->integer('relid');
            $table->decimal('monthly');
        });
    }

    private function seedOptions(): void
    {
        DB::table('products')->insert(['id' => 11]);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 1]);
        foreach ([
            [30, 1, 'image|镜像', '', 0],
            [31, 4, 'memory|内存', 'GB', 0],
            [32, 5, 'os|系统', '', 0],
            [33, 3, 'feature|增强功能', '', 0],
            [34, 4, 'disk|磁盘', 'GB', 0],
            [36, 1, 'empty|没有可见子项', '', 0],
            [37, 20, 'linked|未购买的联动配置', '', 30],
            [38, 12, 'region|区域', '', 30],
            [40, 3, 'backup|备份', '', 0],
        ] as [$id, $type, $name, $unit, $parent]) {
            DB::table('product_config_options')->insert([
                'id' => $id, 'gid' => 1, 'option_type' => $type, 'option_name' => $name,
                'unit' => $unit, 'linkage_top_pid' => $parent,
            ]);
        }
        foreach ([
            [301, 30, 'hidden|隐藏镜像', 1],
            [302, 30, 'default|默认镜像', 0],
            [311, 31, '内存', 0],
            [321, 32, 'id|linux^Debian 12', 1],
            [322, 32, 'next|linux^其他系统', 0],
            [331, 33, '增强功能', 0],
            [341, 34, '磁盘', 0],
            [361, 36, '隐藏子项', 1],
            [371, 37, '未购买的联动配置', 0],
            [381, 38, 'region|HK^香港', 0],
            [401, 40, '备份', 0],
        ] as [$id, $configId, $name, $hidden]) {
            DB::table('product_config_options_sub')->insert([
                'id' => $id, 'config_id' => $configId, 'option_name' => $name, 'hidden' => $hidden,
            ]);
        }
        DB::table('host_config_options')->insert([
            ['relid' => 41, 'configid' => 32, 'optionid' => 321, 'qty' => 0],
            ['relid' => 41, 'configid' => 33, 'optionid' => 311, 'qty' => 2],
            ['relid' => 41, 'configid' => 34, 'optionid' => 341, 'qty' => 'legacy-invalid'],
            ['relid' => 41, 'configid' => 38, 'optionid' => 999, 'qty' => 0],
            ['relid' => 41, 'configid' => 40, 'optionid' => 401, 'qty' => 1],
            ['relid' => 42, 'configid' => 30, 'optionid' => 301, 'qty' => 0],
        ]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 302, 'currency' => 1, 'monthly' => 12.5],
            ['type' => 'configoptions', 'relid' => 331, 'currency' => 1, 'monthly' => 8],
            ['type' => 'configoptions', 'relid' => 401, 'currency' => 1, 'monthly' => 2],
        ]);
    }
}
