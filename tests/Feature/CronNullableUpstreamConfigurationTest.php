<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CronNullableUpstreamConfigurationTest extends TestCase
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
        Schema::create('servers', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['server_type', 'hostname', 'username', 'password'] as $column) {
                $table->string($column);
            }
            $table->integer('secure');
            $table->integer('port')->nullable();
            $table->text('accesshash')->nullable();
        });
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('serverid');
        });
        DB::table('servers')->insert([
            'id' => 7, 'server_type' => 'dcim', 'hostname' => 'synthetic.invalid',
            'username' => 'synthetic-user', 'password' => aesPasswordEncode('synthetic-password'),
            'secure' => 1, 'port' => null, 'accesshash' => null,
        ]);
        DB::table('host')->insert(['id' => 77, 'serverid' => 7]);
    }

    public static function dcimInitializationPaths(): array
    {
        return ['array configuration' => ['init'], 'server ID' => ['server'], 'host ID' => ['host']];
    }

    #[DataProvider('dcimInitializationPaths')]
    public function test_dcim_configuration_with_a_null_accesshash_loads_without_deprecations(string $path): void
    {
        $before = (array) DB::table('servers')->find(7);
        $dcim = $this->withoutPhpDeprecations(function () use ($path, $before) {
            if ($path === 'server') {
                return new Dcim(7);
            }
            $dcim = new Dcim();
            if ($path === 'init') {
                $dcim->init($before);
            } else {
                $dcim->setUrlByHost(77);
            }
            return $dcim;
        });
        // Initialization must not contact the configured host.
        $this->assertFalse($dcim->error);
        $this->assertSame('https://synthetic.invalid', $dcim->url);
        $this->assertSame('synthetic-user', $dcim->username);
        $this->assertSame('synthetic-password', $dcim->password);
        $this->assertSame('', $dcim->user_prefix);
        $this->assertSame($before, (array) DB::table('servers')->find(7));
    }

    public function test_dcim_empty_accesshash_preserves_the_existing_prefix_and_valid_values_still_parse(): void
    {
        $dcim = new Dcim();
        $this->withoutPhpDeprecations(function () use ($dcim) {
            $this->assertSame('', $dcim->formatAccesshash(null));
            $this->assertSame('prefixsegment', $dcim->formatAccesshash(' role:prefix:segment '));
            foreach ([null, '', '   ', '0'] as $empty) {
                $this->assertSame('prefixsegment', $dcim->formatAccesshash($empty));
            }
        });
    }

    public function test_dcim_cloud_empty_accesshash_preserves_existing_properties_and_valid_values_still_parse(): void
    {
        $cloud = new DcimCloud();
        $this->withoutPhpDeprecations(function () use ($cloud) {
            $this->assertNull($cloud->formatAccesshash(null));
            $this->assertNull($cloud->formatAccesshash("user_prefix:keep".PHP_EOL."username:synthetic"));
            $this->assertSame('keep', $cloud->user_prefix);
            $this->assertSame('synthetic', $cloud->username);
            foreach ([null, '', '   ', '0'] as $empty) {
                $this->assertNull($cloud->formatAccesshash($empty));
                $this->assertSame('keep', $cloud->user_prefix);
                $this->assertSame('synthetic', $cloud->username);
            }
        });
    }

    public static function productCacheGetters(): array
    {
        return [
            'detail' => ['getDetailCache', [7], 'shd_all_products_detail_7'],
            'info' => ['getInfoCache', [], 'shd_all_products_info'],
            'list' => ['getListCache', [], 'shd_all_products_list'],
        ];
    }

    #[DataProvider('productCacheGetters')]
    public function test_empty_product_caches_keep_null_and_valid_json_keeps_its_original_shape(
        string $method, array $arguments, string $key
    ): void {
        $product = new Product();
        $this->withoutPhpDeprecations(function () use ($product, $method, $arguments, $key) {
            $this->assertNull($product->{$method}(...$arguments));
            $expected = [7 => ['name' => 'Synthetic product', 'qty' => 0]];
            Cache::put($key, json_encode($expected), 60);
            $this->assertSame($expected, $product->{$method}(...$arguments));
            Cache::put($key, 'invalid-json', 60);
            $this->assertNull($product->{$method}(...$arguments));
        });
    }

    public static function rateConfigurationSources(): array
    {
        return ['top-level legacy config' => [false], 'explicit app namespace override' => [true]];
    }

    #[DataProvider('rateConfigurationSources')]
    public function test_missing_currency_cache_loads_configured_rates_once_and_caches_them(bool $legacyOverride): void
    {
        // Native cURL reads only local fixtures; no HTTP server or external API runs.
        $topLevel = tempnam(sys_get_temp_dir(), 'zjmf-rate-top-');
        $override = tempnam(sys_get_temp_dir(), 'zjmf-rate-app-');
        try {
            file_put_contents($topLevel, '{"rates":{"USD":1,"CNY":7}}');
            file_put_contents($override, '{"rates":{"USD":1,"CNY":8}}');
            config([
                'getRateUrl.json' => 'file://'.$topLevel,
                'app.getRateUrl' => $legacyOverride ? ['json' => 'file://'.$override] : null,
            ]);
            $expected = ['USD' => 1, 'CNY' => $legacyOverride ? 8 : 7];
            $product = new Product();
            $this->assertNull(Cache::get('shd_cron_currency_rate'));
            $first = $this->withoutPhpDeprecations(fn () => $product->getCurrencyRateCache());
            $this->assertSame($expected, $first);
            $this->assertSame($expected,
                json_decode(Cache::get('shd_cron_currency_rate'), true, flags: JSON_THROW_ON_ERROR));

            file_put_contents($topLevel, '{"rates":{"USD":1,"CNY":99}}');
            file_put_contents($override, '{"rates":{"USD":1,"CNY":98}}');
            $this->assertSame($expected,
                $this->withoutPhpDeprecations(fn () => $product->getCurrencyRateCache()));
        } finally {
            unlink($topLevel);
            unlink($override);
        }
    }

    private function withoutPhpDeprecations(callable $operation): mixed
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
