<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationSmokeTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $response = $this->get('/up');
        $response->assertStatus(200);
    }

    public function test_admin_protected_route_requires_login(): void
    {
        $response = $this->getJson('/admin/clients');
        $response->assertStatus(200)
            ->assertJson(['status' => 405, 'msg' => '您还没有登录']);
    }

    public function test_think_db_bridge_crud_and_query_methods(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username');
            $table->integer('status')->default(1);
            $table->decimal('credit', 10, 2)->default(0);
        });

        $id1 = ThinkDbBridge::name('clients')->insertGetId([
            'username' => 'alice',
            'status' => 1,
            'credit' => 100,
        ]);
        $id2 = ThinkDbBridge::name('clients')->insertGetId([
            'username' => 'bob',
            'status' => 0,
            'credit' => 50,
        ]);

        $this->assertGreaterThan(0, $id1);

        $row = ThinkDbBridge::name('clients')->alias('c')->field('c.id, c.username')->where('c.id', $id1)->find();
        $this->assertSame('alice', $row['username']);

        $list = ThinkDbBridge::name('clients')->whereIn('id', [$id1, $id2])->order('id desc')->select()->toArray();
        $this->assertCount(2, $list);
        $this->assertSame('bob', $list[0]['username']);

        ThinkDbBridge::name('clients')->where('id', $id1)->setInc('credit', 25);
        $this->assertEquals(125, ThinkDbBridge::name('clients')->where('id', $id1)->value('credit'));

        ThinkDbBridge::name('clients')->where('id', $id1)->setDec('credit', 5);
        $this->assertEquals(120, ThinkDbBridge::name('clients')->where('id', $id1)->value('credit'));

        $this->assertSame(2, ThinkDbBridge::name('clients')->count());
        $this->assertEquals(170, ThinkDbBridge::name('clients')->sum('credit'));

        $names = ThinkDbBridge::name('clients')->order('id', 'asc')->column('username', 'id');
        $this->assertSame([$id1 => 'alice', $id2 => 'bob'], $names);

        ThinkDbBridge::name('clients')->where('id', $id2)->delete();
        $this->assertSame(1, ThinkDbBridge::name('clients')->count());
    }

    public function test_think_compat_validate_and_cache_and_legacy_aliases(): void
    {
        $validate = \think\Validate::make([
            'email' => 'require|email',
            'age' => 'number',
        ]);

        $this->assertFalse($validate->check(['email' => 'bad', 'age' => 'abc']));
        $this->assertNotEmpty($validate->getError());
        $this->assertTrue($validate->check(['email' => 'user@example.com', 'age' => 25]));

        \think\facade\Cache::set('zjmf_test_key', 'hello', 60);
        $this->assertSame('hello', \think\facade\Cache::get('zjmf_test_key'));
        \think\facade\Cache::rm('zjmf_test_key');
        $this->assertFalse(\think\facade\Cache::get('zjmf_test_key', false));

        $this->assertTrue(class_exists(\app\common\logic\Cart::class));
        $this->assertTrue(class_exists(\app\common\model\HostModel::class));
        $this->assertTrue(trait_exists(\app\admin\common\server\ConfigGeneral::class));
        $this->assertTrue(function_exists('cmf_password'));
        $this->assertTrue(cmf_compare_password('secret123', cmf_password('secret123')));
    }

    public function test_artisan_zjmf_commands_run_cleanly(): void
    {
        $this->artisan('zjmf:cron')->assertExitCode(0);
        $this->artisan('zjmf:create')->assertExitCode(0);
    }
}
