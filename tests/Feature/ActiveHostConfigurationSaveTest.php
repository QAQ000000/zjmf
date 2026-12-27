<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsServicesController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ActiveHostConfigurationSaveTest extends TestCase
{
    private \Mockery\MockInterface $provision;

    protected function setUp(): void
    {
        // postInfo constructs this legacy class directly; replace only the external module action.
        $this->provision = Mockery::mock('overload:app\\common\\logic\\Provision');
        parent::setUp();

        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        // updateConfig also joins legacy table names containing the production prefix.
        DB::connection()->setTablePrefix('shd_');
        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'configuration_test_cookie']);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    }

    public function test_invalid_host_fields_stop_before_inventory_module_or_host_writes(): void
    {
        $host = $this->hostAttributes();
        DB::table('host')->insert($host);
        DB::table('products')->insert(['id' => 11, 'type' => 'other', 'api_type' => '']);
        $before = DB::table('host')->first();
        $this->provision->shouldNotReceive('adminSave');
        $payload = ['hostid' => 41, 'domainstatus' => 'Cancelled'] + $host;
        foreach (['amount' => -1, 'firstpaymentamount' => 'abc', 'billingcycle' => 'invalid',
            'nextduedate' => '2147483648000', 'dedicatedip' => 'invalid', 'regdate' => 'tomorrow',
            'domainstatus' => 'missing', 'auto_terminate_end_cycle' => 'wrong'] as $field => $bad) {
            $result = app(\App\Services\Admin\Hosts\HostUpdate::class)->save([$field => $bad] + $payload, fn () => true, []);
            $this->assertSame(406, $result['status'], $field);
        }
        $this->assertEquals($before, DB::table('host')->first());
        $this->assertDatabaseEmpty('activity_log');
    }

    public static function configurationChanges(): array
    {
        return [
            'selection changes' => [1002, 2, '方案由 基础版 变更为专业版、'],
            'quantity changes' => [1001, 4, 'CPU核心由 2 变更为4、'],
            'both change' => [1002, 4, '方案由 基础版 变更为专业版、CPU核心由 2 变更为4、'],
            'configuration unchanged' => [1001, 2, '未修改'],
            'OS code before display label' => [1001, 2, '未修改', 'ubuntu22|展示名称', 'ubuntu22', ''],
            'OS image URL and name before display label' => [
                1001, 2, '未修改', 'https://images.example.invalid/a.iso^Ubuntu22|展示名',
                'Ubuntu22', 'https://images.example.invalid/a.iso',
            ],
            'OS name without display delimiter' => [1001, 2, '未修改', 'Debian12', 'Debian12', ''],
        ];
    }

    #[DataProvider('configurationChanges')]
    public function test_active_host_configuration_is_saved_and_logged(
        int $selection, int $quantity, string $changeText,
        ?string $osOption = null, ?string $expectedOs = null, string $expectedOsUrl = ''
    ): void
    {
        $host = $this->hostAttributes();
        DB::table('host')->insert($host);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'configuration-test-admin']);
        DB::table('products')->insert(['id' => 11, 'type' => 'other', 'api_type' => '']);
        DB::table('product_config_groups')->insert(['id' => 9, 'name' => '测试配置', 'description' => '']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 9]);
        DB::table('product_config_options')->insert([
            ['id' => 501, 'gid' => 9, 'option_name' => 'plan|方案', 'option_type' => 1, 'qty_minimum' => 0, 'qty_maximum' => 0],
            ['id' => 502, 'gid' => 9, 'option_name' => 'cpu|CPU核心', 'option_type' => 4, 'qty_minimum' => 1, 'qty_maximum' => 64],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 1001, 'config_id' => 501, 'option_name' => 'basic|基础版', 'qty_minimum' => 0, 'qty_maximum' => 0],
            ['id' => 1002, 'config_id' => 501, 'option_name' => 'pro|专业版', 'qty_minimum' => 0, 'qty_maximum' => 0],
            ['id' => 2001, 'config_id' => 502, 'option_name' => 'cores|核心', 'qty_minimum' => 1, 'qty_maximum' => 64],
        ]);
        DB::table('host_config_options')->insert([
            ['relid' => 41, 'configid' => 501, 'optionid' => 1001, 'qty' => 0],
            ['relid' => 41, 'configid' => 502, 'optionid' => 2001, 'qty' => 2],
        ]);
        if ($osOption !== null) {
            DB::table('product_config_options')->insert([
                'id' => 503, 'gid' => 9, 'option_name' => 'os|操作系统', 'option_type' => 5,
                'qty_minimum' => 0, 'qty_maximum' => 0,
            ]);
            DB::table('product_config_options_sub')->insert([
                'id' => 3001, 'config_id' => 503, 'option_name' => $osOption,
                'qty_minimum' => 0, 'qty_maximum' => 0,
            ]);
            DB::table('host_config_options')->insert([
                'relid' => 41, 'configid' => 503, 'optionid' => 3001, 'qty' => 0,
            ]);
        }

        $payload = array_diff_key($host, array_flip(['id', 'uid', 'stream_info'])) + [
            'hostid' => 41, 'oldproductid' => 11, 'oldnextduedate' => $host['nextduedate'],
            'configoption' => [501 => $selection, 502 => $quantity], 'custom' => [],
        ];
        if ($osOption !== null) {
            $payload['configoption'][503] = 3001;
        }
        $validate = new \app\admin\validate\HostValidate();
        $this->assertTrue($validate->check($payload), (string) $validate->getError());
        $payload = ['regdate' => '1700000000000', 'nextduedate' => '1702592000000',
            'oldnextduedate' => '', 'oldproductid' => '', 'termination_date' => '', 'overidesuspenduntil' => null] + $payload;
        $controller = (new \ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        $this->app->instance(ClientsServicesController::class, $controller);
        $this->provision->shouldReceive('adminSave')->with(41)->once()->andReturn(true);
        $this->withoutExceptionHandling();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', $payload)
            ->assertOk()->assertJson(['status' => 200, 'msg' => '更改保存成功！']);

        $this->assertDatabaseHas('host', ['id' => 41, 'regdate' => 1700000000, 'nextduedate' => 1702592000]);
        $this->assertDatabaseHas('host_config_options', [
            'relid' => 41, 'configid' => 501, 'optionid' => $selection, 'qty' => 0,
        ]);
        $this->assertDatabaseHas('host_config_options', [
            'relid' => 41, 'configid' => 502, 'optionid' => 2001, 'qty' => $quantity,
        ]);
        $this->assertSame($osOption === null ? 2 : 3, DB::table('host_config_options')->where('relid', 41)->count());
        $this->assertDatabaseHas('host', ['id' => 41, 'domainstatus' => 'Active', 'dcimid' => 0, 'password' => '']);
        if ($osOption !== null) {
            $this->assertDatabaseHas('host', ['id' => 41, 'os' => $expectedOs, 'os_url' => $expectedOsUrl]);
        }
        $this->assertSame(1, DB::table('activity_log')->count());
        $this->assertDatabaseHas('activity_log', [
            'description' => '主机配置修改 Host ID:41 '.$changeText,
            'uid' => 7, 'type' => 2, 'type_data_id' => 41,
            'user' => 'configuration-test-admin', 'usertype' => 'Admin', 'activeid' => 1,
        ]);
    }

    private function hostAttributes(): array
    {
        return [
            'id' => 41, 'uid' => 7, 'productid' => 11, 'serverid' => 0, 'dcimid' => 0,
            'regdate' => 1700000000, 'nextduedate' => 1702592000, 'termination_date' => 0,
            'firstpaymentamount' => 10, 'amount' => 10, 'upstream_cost' => 0,
            'username' => 'test-user', 'password' => '', 'billingcycle' => 'monthly', 'payment' => 'alipay',
            'domain' => 'host.example.invalid', 'domainstatus' => 'Active', 'promoid' => 0,
            'dedicatedip' => '192.0.2.1', 'assignedips' => '', 'overideautosuspend' => 0,
            'overidesuspenduntil' => 0, 'auto_terminate_end_cycle' => 1, 'auto_terminate_reason' => '',
            'notes' => '', 'port' => 0, 'initiative_renew' => 0, 'stream_info' => '', 'os' => '', 'os_url' => '',
        ];
    }

    private function createTables(): void
    {
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach ([
                'uid', 'productid', 'serverid', 'dcimid', 'regdate', 'nextduedate', 'termination_date', 'promoid',
                'overideautosuspend', 'overidesuspenduntil', 'auto_terminate_end_cycle', 'port', 'initiative_renew',
            ] as $column) {
                $table->integer($column);
            }
            foreach (['firstpaymentamount', 'amount', 'upstream_cost'] as $column) {
                $table->decimal($column, 10, 2);
            }
            foreach ([
                'username', 'password', 'billingcycle', 'payment', 'domain', 'domainstatus', 'dedicatedip',
                'assignedips', 'auto_terminate_reason', 'notes', 'stream_info', 'os', 'os_url',
            ] as $column) {
                $table->text($column);
            }
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('type');
            $table->string('api_type');
        });
        Schema::create('product_config_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('description');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->string('option_name');
            $table->integer('option_type');
            $table->integer('qty_minimum');
            $table->integer('qty_maximum');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name');
            $table->integer('qty_minimum');
            $table->integer('qty_maximum');
            $table->integer('sort_order')->default(0);
        });
        Schema::create('host_config_options', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            $table->text('description');
            foreach (['user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->string('sessionid');
            $table->integer('logouttime');
            $table->integer('lastvisit');
        });
    }
}
