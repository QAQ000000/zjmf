<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\UserController;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\Request as ThinkRequest;

class QueryCompatibilityTest extends TestCase
{
    public function test_explicit_null_and_raw_where_each_keep_their_fluent_semantics(): void
    {
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        Schema::create('nullable_legacy_fields', function (Blueprint $table) {
            $table->integer('id');
            $table->string('value')->nullable();
        });
        DB::table('nullable_legacy_fields')->insert([
            ['id' => 1, 'value' => null],
            ['id' => 2, 'value' => ''],
            ['id' => 3, 'value' => 'active'],
        ]);

        $query = ThinkDbBridge::name('nullable_legacy_fields')->alias('legacy');
        $this->assertSame($query, $query->where('legacy.value', null));
        $this->assertSame([1], $query->column('legacy.id'));
        $this->assertSame([2, 3], ThinkDbBridge::name('nullable_legacy_fields')
            ->whereRaw('id > 1')->order('id')->column('id'));
        $this->assertSame([2], ThinkDbBridge::name('nullable_legacy_fields')
            ->where('value', '')->column('id'));
    }

    public function test_transfer_participant_array_matches_sender_or_receiver(): void
    {
        Schema::create('product_divert', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('push_userid');
            $table->integer('pull_userid');
            $table->integer('status');
        });
        DB::table('product_divert')->insert([
            ['id' => 1, 'push_userid' => 7, 'pull_userid' => 8, 'status' => 1],
            ['id' => 2, 'push_userid' => 9, 'pull_userid' => 7, 'status' => 1],
            ['id' => 3, 'push_userid' => 8, 'pull_userid' => 9, 'status' => 1],
        ]);

        $ids = ThinkDbBridge::name('product_divert')
            ->whereOr(['push_userid' => 7, 'pull_userid' => 7])
            ->order('id')->column('id');
        $this->assertSame([1, 2], $ids);
        $this->assertSame([1, 2], ThinkDbBridge::name('product_divert')
            ->whereOr([['push_userid', '=', 7], ['pull_userid', '=', 7]])
            ->order('id')->column('id'));
        $this->assertSame([1, 2], ThinkDbBridge::name('product_divert')
            ->whereOr(['push_userid' => ['=', 7], 'pull_userid' => ['=', 7]])
            ->order('id')->column('id'));
    }

    public function test_ticket_multiple_status_comparisons_keep_bindings_and_other_filters(): void
    {
        Schema::create('ticket', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('status');
        });
        foreach ([1, 2, 3, 4] as $status) {
            DB::table('ticket')->insert(['uid' => 7, 'status' => $status]);
        }
        DB::table('ticket')->insert(['uid' => 8, 'status' => 2]);

        $this->assertSame(2, ThinkDbBridge::name('ticket')->where('uid', 7)
            ->where('status', ['<>', 1], ['<>', 4])->count());
        $this->assertSame(3, ThinkDbBridge::name('ticket')->where('uid', 7)
            ->where('status', ['<>', 1])->count());
        $this->assertSame(2, ThinkDbBridge::name('ticket')->whereRaw('uid = ?', [7])
            ->whereRaw('status > :minimum and status < :maximum', ['minimum' => 1, 'maximum' => 4])->count());
        $this->assertSame(1, ThinkDbBridge::name('ticket')->where('uid', 7)->where('status', 2)->count());
    }

    public function test_phone_binding_rejects_another_users_current_phone_without_query_cache(): void
    {
        $this->createBindingTables();
        DB::table('clients')->insert(['id' => 8, 'phonenumber' => '13800000001', 'email' => 'owner@example.invalid']);
        $request = Request::create('/bind_phone_handle', 'POST', [
            'phone_code' => '86', 'phone' => '13800000001', 'code' => '123456',
        ]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $result = $this->data((new UserController())->bind_phone_handle());
        $this->assertSame(400, $result['status']);
        $this->assertSame('该手机号已被他人绑定，请检查', $result['msg']);
        $this->assertSame('owner@example.invalid', DB::table('clients')->where('id', 8)->value('email'));
    }

    public function test_phone_binding_reaches_code_validation_without_writing_a_phone(): void
    {
        $this->createBindingTables();
        DB::table('clients')->insert(['id' => 7, 'phonenumber' => '', 'email' => 'current@example.invalid']);
        app(\App\Services\Clients\PhoneBindingVerification::class)->issue(7, 'home-bind', ['area' => '86', 'phone' => '13800000001'], '654321');
        $request = Request::create('/bind_phone_handle', 'POST', [
            'phone_code' => '86', 'phone' => '13800000001', 'code' => '123456',
        ]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $result = $this->data((new UserController())->bind_phone_handle());
        $this->assertSame(['status' => 400, 'msg' => '验证码错误或已过期'], $result);
        $this->assertSame('', DB::table('clients')->where('id', 7)->value('phonenumber'));
    }

    public function test_email_binding_verified_code_handles_missing_current_client_without_query_cache(): void
    {
        $this->createBindingTables();
        DB::table('clients')->insert(['id' => 8, 'phonenumber' => '', 'email' => 'other@example.invalid']);
        Cache::put('bind_emailtest@example.invalid', '123456');
        $request = Request::create('/bind_email_handle', 'POST', [
            'email' => 'test@example.invalid', 'code' => '123456', 'captcha' => '',
        ]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $result = $this->data((new UserController())->bind_email_handle(new ThinkRequest($request)));
        $this->assertSame(['status' => 400, 'msg' => '绑定出错啦'], $result);
        $this->assertSame('other@example.invalid', DB::table('clients')->where('id', 8)->value('email'));
    }

    private function createBindingTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->string('phonenumber');
            $table->string('email');
        });
    }

    private function data(mixed $response): array
    {
        return $response instanceof JsonResponse ? $response->getData(true) : $response;
    }
}
