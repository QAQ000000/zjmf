<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Request as ThinkRequest;

class OrderBillingCycleImageCompatibilityTest extends TestCase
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

        // Same minimal real-cart schema as AdminOrderConfigurationLoadTest.
        // Its fixture helpers are private, so keep this image regression independent.
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1,
        ]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Image configuration product',
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0}',
            'host' => '{"rule":"test"}', 'password' => '{}',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 10, 'annually' => 100,
        ]);
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => 'OS group']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        DB::table('product_config_options')->insert([
            'id' => 31, 'gid' => 21, 'option_type' => 1, 'option_name' => 'system|操作系统',
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => 131, 'currency' => 1, 'monthly' => 5, 'annually' => 50, 'asetupfee' => 2,
        ]);

        // Keep admin.check and construct the nested Home Cart controller normally.
        $controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(OrderController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function imageKinds(): array
    {
        return [
            'missing image' => ['missing'],
            'Debian mapped SVG' => ['debian'],
            'unknown OS fallback SVG' => ['unknown'],
        ];
    }

    #[DataProvider('imageKinds')]
    public function test_payment_configuration_keeps_cycles_and_system_images(string $kind): void
    {
        $this->assertConfigurationWithImage($kind);
    }

    public function test_payment_configuration_loads_under_open_basedir(): void
    {
        if (getenv('ZJMF_IMAGE_RESTRICTED_CHILD') === '1') {
            $this->assertSame(base_path().PATH_SEPARATOR.sys_get_temp_dir(), ini_get('open_basedir'));
            $this->assertConfigurationWithImage('debian');
            return;
        }
        // Restrict only this child process; do not change the real CLI/FPM config.
        $process = new Process([
            PHP_BINARY, '-d', 'open_basedir='.base_path().PATH_SEPARATOR.sys_get_temp_dir(),
            base_path('vendor/bin/phpunit'), '--do-not-cache-result',
            '--filter', 'OrderBillingCycleImageCompatibilityTest::test_payment_configuration_loads_under_open_basedir',
            __FILE__,
        ], base_path(), [
            'ZJMF_IMAGE_RESTRICTED_CHILD' => '1', 'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        ], null, 30);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_payment_configuration_still_requires_an_admin_session(): void
    {
        $this->getJson('/admin/orders/set_config?pid=11&admin_id=1&uid=1')
            ->assertOk()->assertJsonPath('status', 405);
    }

    private function assertConfigurationWithImage(string $kind): void
    {
        $folder = 'codex_image_'.bin2hex(random_bytes(8));
        $imageDirectory = public_path('upload/common/system/'.$folder);
        $system = $kind === 'unknown' ? 'synthetic_os' : 'debian';
        $imageFile = $imageDirectory.'/'.($kind === 'unknown' ? 9 : 4).'.svg';
        $bytes = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>';
        // Use an isolated directory so real numbered OS assets stay untouched.
        $this->assertTrue(mkdir($imageDirectory));
        config(['system' => '/upload/common/system/'.$folder.'/']);
        try {
            if ($kind !== 'missing') {
                $this->assertSame(strlen($bytes), file_put_contents($imageFile, $bytes));
            }
            DB::table('product_config_options_sub')->insert([
                'id' => 131, 'config_id' => 31, 'option_name' => $system.'|'.$system.'^12',
            ]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->withSession(['ADMIN_ID' => 1])
                ->getJson('/admin/orders/set_config?pid=11&billingcycle=annually')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('product.id', 11)
                ->assertJsonPath('product.child.1.2.billingcycle', 'monthly')
                ->assertJsonPath('product.child.1.2.product_price', 10)
                ->assertJsonPath('product.child.1.5.billingcycle', 'annually')
                ->assertJsonPath('product.child.1.5.product_price', 100)
                ->assertJsonPath('option.0.option_name', '操作系统')
                ->assertJsonPath('option.0.child.'.$system.'.system', $system)
                ->assertJsonPath('option.0.child.'.$system.'.child.0.id', 131)
                ->assertJsonPath('option.0.child.'.$system.'.child.0.version', '12')
                ->assertJsonPath('option.0.child.'.$system.'.child.0.child.1', ['fee' => 50, 'setupfee' => 2]);
            $image = $response->json('option.0.child.'.$system.'.ico_url');
            if ($kind === 'missing') {
                $this->assertSame('', $image);
            } else {
                $this->assertStringStartsWith('data:image/svg+xml;base64,', $image);
                $this->assertSame($bytes, base64_decode(explode(',', $image, 2)[1], true));
            }
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
            if ($kind !== 'missing' && is_file($imageFile)) {
                unlink($imageFile);
            }
            rmdir($imageDirectory);
        }
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->integer('id'));
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id');
            foreach (['code', 'prefix', 'suffix'] as $column) {
                $table->string($column);
            }
            $table->integer('default');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id');
            foreach (['name', 'description', 'pay_type', 'host', 'password'] as $column) {
                $table->text($column)->default('');
            }
            $table->integer('allow_qty')->default(1);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            foreach (config('price_type') as [$fee, $setupFee]) {
                $table->decimal($fee, 10, 2)->default(-1);
                $table->decimal($setupFee, 10, 2)->default(0);
            }
        });
        Schema::create('customfields', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('relid');
            foreach (['type', 'fieldname', 'description', 'fieldtype', 'fieldoptions', 'regexpr'] as $column) {
                $table->text($column)->default('');
            }
            $table->integer('required')->default(0);
            $table->integer('sortorder')->default(0);
        });
        Schema::create('product_config_groups', function (Blueprint $table) {
            $table->integer('id');
            $table->string('name');
            $table->string('description')->default('');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('gid');
            $table->integer('option_type');
            $table->string('option_name');
            foreach (['order', 'hidden', 'linkage_pid', 'qty_minimum', 'qty_maximum'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('config_id');
            $table->string('option_name');
            $table->integer('sort_order')->default(0);
            $table->integer('hidden')->default(0);
        });
    }
}
