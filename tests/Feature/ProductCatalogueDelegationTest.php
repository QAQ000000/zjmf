<?php

namespace Tests\Feature;

use App\Services\Logic\ConfigOptions;
use App\Services\Logic\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ProductCatalogueDelegationTest extends TestCase
{
    public function test_partial_catalogue_refresh_keeps_the_public_query_override_and_removes_deleted_requested_products(): void
    {
        Cache::forever('shd_all_products_list', json_encode([
            11 => ['name' => 'Old'], 22 => ['name' => 'Retained'], 33 => ['name' => 'Deleted'],
        ]));
        $product = new class extends Product {
            public array $calls = [];
            public function getList($pids = [])
            {
                $this->calls[] = $pids;
                return [11 => ['name' => 'Fresh']];
            }
        };

        $this->assertTrue($product->updateListCache([11, 33]));
        $this->assertSame([[11, 33]], $product->calls);
        $this->assertSame([11 => ['name' => 'Fresh'], 22 => ['name' => 'Retained']], $product->getListCache());
        $this->assertSame(json_encode([11 => ['name' => 'Fresh'], 22 => ['name' => 'Retained']]), Cache::get('shd_all_products_list'));
    }

    public function test_update_cache_keeps_original_override_order_and_scalar_detail_query_normalization(): void
    {
        $product = new class extends Product {
            public array $calls = [];
            public function updateInfoCache()
            {
                $this->calls[] = ['info'];
                return true;
            }
            public function getProducts($pids = [])
            {
                $this->calls[] = ['details', $pids];
                return [11 => ['blank' => '', 'zero' => 0]];
            }
            public function updateListCache($pids = [], $force = false)
            {
                $this->calls[] = ['list', $pids, $force];
                return true;
            }
        };

        $this->assertTrue($product->updateCache(11));
        $this->assertSame([['info'], ['details', [11]], ['list', [11], false]], $product->calls);
        $this->assertSame([11 => ['blank' => '', 'zero' => 0]], $product->getDetailCache(11));
        $this->assertTrue($product->deleteDetailCache(11));
        $this->assertNull($product->getDetailCache(11));
    }

    public function test_linkage_default_keeps_reference_mutations_and_tree_override_on_original_instance(): void
    {
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id');
            $table->integer('linkage_pid');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->integer('id');
            $table->string('linkage_level');
        });
        DB::table('product_config_options')->insert(['id' => 11, 'linkage_pid' => 0]);
        DB::table('product_config_options_sub')->insert(['id' => 33, 'linkage_level' => '0-33']);
        $options = new class extends ConfigOptions {
            public array $calls = [];
            public function getSubId(&$list)
            {
                $this->calls[] = 'sub';
                $list[11]['override'] = 'original-reference';
                return 33;
            }
            public function getTree($data, $son = 'son')
            {
                $this->calls[] = ['tree', $data[11]['override'], $son];
                return [];
            }
        };

        $this->assertSame([], $options->setLinkAgeListDefaultVal([11 => ['id' => 11]], ['cid' => 11]));
        $this->assertSame(['sub', ['tree', 'original-reference', 'son']], $options->calls);
    }
}
