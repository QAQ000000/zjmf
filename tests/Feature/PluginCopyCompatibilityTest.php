<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PluginController;
use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PluginCopyCompatibilityTest extends TestCase
{
    private string $pluginRoot;
    private PluginController $controller;
    private const PLUGIN_SOURCE = <<<'PHP'
    <?php
    namespace gateways\user_custom;
    class UserCustomPlugin
    {
        public string $name = 'UserCustom';
        public function UserCustomHandle(): string { return 'user_custom'; }
    }
    PHP;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->pluginRoot = sys_get_temp_dir().'/zjmf-plugin-copy-'.bin2hex(random_bytes(6));
        mkdir($this->templateDirectory().'/controller/nested', 0700, true);
        file_put_contents($this->templateDirectory().'/UserCustomPlugin.php', self::PLUGIN_SOURCE);
        file_put_contents($this->templateDirectory().'/UserCustom.png', 'synthetic-icon-bytes');
        file_put_contents($this->templateDirectory().'/config.php', '<?php return ["synthetic" => true];');
        file_put_contents($this->templateDirectory().'/controller/nested/example.txt', 'nested synthetic content');
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
        $this->createTables();
        DB::table('plugin')->insert([
            'id' => 1, 'name' => 'UserCustom', 'title' => 'Synthetic offline payment',
            'module' => 'gateways', 'status' => 1, 'config' => '{"seller_id":"synthetic"}',
            'create_time' => 123,
        ]);
        DB::table('user')->insert(['id' => 1]);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);
        session()->put('ADMIN_ID', 1);
        $this->controller = (new \ReflectionClass(PluginController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($this->controller, new ThinkRequest());
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->pluginRoot)) {
            (new Filesystem())->deleteDirectory($this->pluginRoot);
        }
        parent::tearDown();
    }

    public function test_copy_creates_an_independent_plugin_with_matching_files_and_database_name(): void
    {
        $original = (array) DB::table('plugin')->find(1);

        $result = $this->copyPlugin();

        $this->assertSame(200, $result['status']);
        $this->assertSame(2, DB::table('plugin')->count());
        $copy = DB::table('plugin')->where('id', '<>', 1)->first();
        $this->assertNotNull($copy);
        $this->assertSame('UserCustom'.$copy->id, $copy->name);
        $this->assertSame($original['title'], $copy->title);
        $this->assertSame($original['config'], $copy->config);
        $this->assertSame('gateways', $copy->module);
        $destination = $this->pluginRoot.'/gateways/user_custom'.$copy->id;
        $pluginFile = $destination.'/UserCustom'.$copy->id.'Plugin.php';
        $this->assertFileExists($pluginFile);
        $this->assertSame(str_replace(
            ['user_custom', 'UserCustom'], ['user_custom'.$copy->id, 'UserCustom'.$copy->id],
            self::PLUGIN_SOURCE,
        ), file_get_contents($pluginFile));
        $this->assertFileDoesNotExist($destination.'/UserCustomPlugin.php');
        $this->assertFileDoesNotExist($destination.'/UserCustom.png');
        $this->assertSame('synthetic-icon-bytes', file_get_contents($destination.'/UserCustom'.$copy->id.'.png'));
        $this->assertSame('nested synthetic content', file_get_contents($destination.'/controller/nested/example.txt'));
        $this->assertSame(file_get_contents($this->templateDirectory().'/config.php'), file_get_contents($destination.'/config.php'));
        $this->assertSame(self::PLUGIN_SOURCE, file_get_contents($this->templateDirectory().'/UserCustomPlugin.php'));
        $this->assertSame($original, (array) DB::table('plugin')->find(1));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_a_retired_source_driver_cannot_be_copied_into_a_new_active_identity(): void
    {
        app(DriverLifecycleData::class)->ensure();
        DriverLifecycle::retire('gateways', 'UserCustom');

        $this->assertSame(400, $this->copyPlugin()['status']);
        $this->assertOnlyTheTemplateRemains();
    }

    public function test_an_unwritable_gateway_directory_does_not_insert_a_plugin(): void
    {
        $gateways = $this->pluginRoot.'/gateways';
        chmod($gateways, 0555);
        clearstatcache(true, $gateways);
        try {
            if (is_writable($gateways)) {
                $this->markTestSkipped('Requires a user that cannot write mode 0555 directories.');
            }
            $this->assertSame(400, $this->copyPlugin()['status']);
            $this->assertOnlyTheTemplateRemains();
        } finally {
            chmod($gateways, 0700);
        }
    }

    public function test_a_missing_source_directory_does_not_insert_a_plugin(): void
    {
        (new Filesystem())->deleteDirectory($this->templateDirectory());

        $this->assertSame(400, $this->copyPlugin()['status']);
        $this->assertSame(['UserCustom'], DB::table('plugin')->pluck('name')->all());
        $this->assertSame([], glob($this->pluginRoot.'/gateways/*'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_a_missing_template_class_does_not_insert_a_plugin(): void
    {
        unlink($this->templateDirectory().'/UserCustomPlugin.php');

        $this->assertSame(400, $this->copyPlugin()['status']);
        $this->assertOnlyTheTemplateRemains();
    }

    public function test_an_existing_destination_is_preserved_when_the_database_insert_is_rolled_back(): void
    {
        $destination = $this->pluginRoot.'/gateways/user_custom2';
        mkdir($destination, 0700);
        file_put_contents($destination.'/existing.txt', 'Keep this existing plugin');

        $this->assertSame(400, $this->copyPlugin()['status']);

        $this->assertSame(['UserCustom'], DB::table('plugin')->pluck('name')->all());
        $this->assertSame('Keep this existing plugin', file_get_contents($destination.'/existing.txt'));
        $this->assertSame([$destination.'/existing.txt'], glob($destination.'/*'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_a_nested_copy_failure_rolls_back_the_plugin_and_removes_the_partial_copy(): void
    {
        $unreadable = $this->templateDirectory().'/controller/nested/example.txt';
        chmod($unreadable, 0000);
        clearstatcache(true, $unreadable);
        try {
            if (is_readable($unreadable)) {
                $this->markTestSkipped('Requires a user that cannot read mode 0000 files.');
            }
            $this->assertSame(400, $this->copyPlugin()['status']);
            $this->assertOnlyTheTemplateRemains();
        } finally {
            chmod($unreadable, 0600);
        }
    }

    public function test_recursive_copy_propagates_a_nested_failure_instead_of_reporting_success(): void
    {
        $unreadable = $this->templateDirectory().'/controller/nested/example.txt';
        chmod($unreadable, 0000);
        clearstatcache(true, $unreadable);
        try {
            if (is_readable($unreadable)) {
                $this->markTestSkipped('Requires a user that cannot read mode 0000 files.');
            }
            $result = recurse_copy($this->templateDirectory(), $this->pluginRoot.'/helper-copy');
            $this->assertSame(400, $result['status']);
        } finally {
            chmod($unreadable, 0600);
        }
    }

    private function templateDirectory(): string
    {
        return $this->pluginRoot.'/gateways/user_custom';
    }

    private function copyPlugin(): array
    {
        $this->app->instance('request', Request::create('/admin/pl_copy', 'POST', ['name' => 'UserCustom']));
        $response = $this->controller->plCopy();
        $this->assertSame(200, $response->getStatusCode());
        return $response->getData(true);
    }

    private function assertOnlyTheTemplateRemains(): void
    {
        $this->assertSame(['UserCustom'], DB::table('plugin')->pluck('name')->all());
        $this->assertSame([$this->templateDirectory()], glob($this->pluginRoot.'/gateways/*'));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function createTables(): void
    {
        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'title', 'module'] as $column) {
                $table->string($column);
            }
            $table->text('config');
            $table->integer('status');
            $table->integer('create_time');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
    }
}
