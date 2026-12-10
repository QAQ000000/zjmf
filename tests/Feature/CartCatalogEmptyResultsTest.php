<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CartCatalogEmptyResultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'cart_catalog_test_cookie',
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1]);
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1,
        ]);
        config(['zjmf.jwt_key' => str_repeat('catalog-test', 4)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'catalog-test'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        $this->withoutExceptionHandling();
    }

    public static function emptyCatalogs(): array
    {
        return [
            'no groups' => ['none'],
            'first group without child groups' => ['first'],
            'child group without products' => ['group'],
            'all products hidden or retired' => ['hidden'],
            'requested group has no products' => ['requested'],
        ];
    }

    #[DataProvider('emptyCatalogs')]
    public function test_an_empty_catalog_returns_lists_instead_of_a_server_error(string $kind): void
    {
        if ($kind !== 'none') {
            DB::table('product_first_groups')->insert(['id' => 11, 'name' => 'Servers']);
        }
        if (in_array($kind, ['group', 'hidden', 'requested'], true)) {
            $this->seedGroup();
        }
        if ($kind === 'hidden') {
            DB::table('products')->insert([
                ['id' => 31, 'gid' => 21, 'hidden' => 1, 'retired' => 0],
                ['id' => 32, 'gid' => 21, 'hidden' => 0, 'retired' => 1],
            ]);
        }

        $response = $this->getReadOnly('/cart/index'.($kind === 'requested' ? '?gid=999' : ''))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('products', []);
        $this->assertIsArray($response->json('product_groups'));
        $this->assertIsArray($response->json('first_groups'));
        $response->assertJsonPath('default_currency.code', 'CNY')
            ->assertJsonPath('default_currency.prefix', '¥');
    }

    public static function missingCurrencies(): array
    {
        return [
            'requested currency was deleted' => ['requested'],
            'client currency was deleted' => ['client'],
            'default currency is absent' => ['default'],
            'currency list is empty' => ['none'],
        ];
    }

    #[DataProvider('missingCurrencies')]
    public function test_missing_currency_uses_the_existing_business_error(string $kind): void
    {
        if ($kind === 'client') {
            DB::table('clients')->where('id', 7)->update(['currency' => 999]);
        } elseif ($kind === 'default') {
            DB::table('clients')->where('id', 7)->update(['currency' => 0]);
            DB::table('currencies')->update(['default' => 0]);
        } elseif ($kind === 'none') {
            DB::table('currencies')->delete();
        }

        $this->getReadOnly('/cart/index'.($kind === 'requested' ? '?currencyid=999' : ''))
            ->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('NO_THIS_CURRENCY'));
    }

    public function test_a_purchasable_product_retains_its_price_and_selected_currency(): void
    {
        DB::table('product_first_groups')->insert(['id' => 11, 'name' => 'Servers']);
        $this->seedGroup();
        DB::table('products')->insert([
            'id' => 31, 'gid' => 21, 'name' => 'Free test server',
            'pay_type' => '{"pay_type":"free","pay_ontrial_status":0}',
        ]);

        $this->getReadOnly('/cart/index?currencyid=1')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'products')->assertJsonPath('products.0.id', 31)
            ->assertJsonPath('products.0.billingcycle', 'free')
            ->assertJsonPath('products.0.product_price', '0.00')
            ->assertJsonPath('product_groups.0.id', 21)
            ->assertJsonPath('product_groups.0.name', 'Cloud & servers')
            ->assertJsonPath('first_groups.0.id', 11)
            ->assertJsonPath('default_currency.id', 1)
            ->assertJsonMissingPath('default_currency.default');
    }

    public function test_uuid_catalog_selects_visible_developer_products_from_the_application_group(): void
    {
        DB::table('product_first_groups')->insert(['id' => 11, 'name' => 'Apps']);
        $this->seedGroup();
        DB::table('product_groups')->insert(['id' => 22, 'gid' => 11, 'name' => 'Developer apps', 'order_frm_tpl' => 'uuid']);
        foreach ([
            ['id' => 31, 'gid' => 22, 'p_uid' => 21, 'description' => 'First published app'],
            ['id' => 32, 'gid' => 22, 'p_uid' => 22, 'description' => 'Second published app'],
            ['id' => 33, 'gid' => 22, 'p_uid' => 22, 'hidden' => 1],
            ['id' => 34, 'gid' => 22, 'p_uid' => 22, 'retired' => 1],
            ['id' => 35, 'gid' => 22, 'p_uid' => 0],
            ['id' => 36, 'gid' => 21, 'p_uid' => 22],
        ] as $product) {
            DB::table('products')->insert($product + ['pay_type' => '{"pay_type":"free","pay_ontrial_status":0}']);
        }

        $this->getReadOnly('/cart/index?type=uuid')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.id', 32)->assertJsonPath('products.1.id', 31)
            ->assertJsonPath('products.0.description', 'Second published app')
            ->assertJsonPath('products.0.product_price', '0.00')
            ->assertJsonMissingPath('products.0.info')->assertJsonMissingPath('products.0.icon');
    }

    private function getReadOnly(string $url): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->getJson($url);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function seedGroup(): void
    {
        DB::table('product_groups')->insert([
            'id' => 21, 'gid' => 11, 'name' => 'Cloud &amp; servers',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('clients', function (Blueprint $table) {
            foreach (['id', 'status', 'currency', 'groupid'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['code', 'prefix', 'suffix'] as $column) {
                $table->string($column);
            }
            $table->integer('default')->default(0);
        });
        Schema::create('product_first_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->integer('order')->default(0);
            $table->integer('hidden')->default(0);
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'order', 'hidden'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['name', 'headline', 'tagline', 'order_frm_tpl', 'tpl_type'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'hidden', 'retired', 'order', 'tax', 'upstream_version', 'upstream_price_value', 'stock_control', 'qty', 'upstream_stock_control', 'upstream_qty', 'p_uid'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['type', 'name', 'description', 'pay_method', 'pay_type', 'api_type', 'upstream_price_type'] as $column) {
                $table->text($column)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
        });
        Schema::create('product_config_groups', fn (Blueprint $table) => $table->integer('id'));
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            foreach (['id', 'gid', 'hidden', 'option_type', 'qty_minimum', 'is_discount', 'is_rebate'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->string('option_name')->default('');
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            foreach (['type', 'bates', 'products', 'user'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
    }
}
