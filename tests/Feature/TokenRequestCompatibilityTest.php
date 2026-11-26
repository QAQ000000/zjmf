<?php

namespace Tests\Feature;

use App\Http\Middleware\Check;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;
use think\Request as ThinkRequest;

class TokenRequestCompatibilityTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_empty_download_directory_has_an_empty_file_list(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'token_test_cookie']);
        Schema::create('downloadcats', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('parentid');
            $table->integer('hidden');
            $table->integer('sort');
            $table->string('name');
            $table->string('description');
        });
        Schema::create('downloads', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('category');
            $table->integer('type');
            $table->string('title');
            $table->string('description');
            $table->integer('downloads');
        });
        $this->app->instance('request', Request::create('/downloads', 'GET', ['cate_id' => 0]));

        $result = (new \App\Http\Controllers\Home\DownController())->cates(new ThinkRequest());
        $this->assertSame(200, $result['status']);
        $this->assertSame(['downloads' => [], 'cate_data' => []], $result['data']);
    }

    public function test_download_category_legacy_alias_loads_visible_categories(): void
    {
        Schema::create('downloadcats', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('parentid');
            $table->integer('hidden');
            $table->integer('sort');
        });
        DB::table('downloadcats')->insert([
            ['id' => 1, 'parentid' => 0, 'hidden' => 0, 'sort' => 1],
            ['id' => 2, 'parentid' => 0, 'hidden' => 1, 'sort' => 2],
        ]);

        $categories = (new \App\Services\Logic\Download())->getCatesDownload1(0);
        $this->assertSame([1], array_column($categories, 'id'));
    }

    public function test_token_checks_accept_both_request_types_without_bypassing_verification(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'token_test_cookie']);
        config(['zjmf.jwt_key' => str_repeat('test', 8)]);
        $payload = [
            'userinfo' => ['id' => 7, 'username' => 'token-test'],
            'nbf' => time() - 10,
            'exp' => time() + 600,
            'ip' => '127.0.0.1',
        ];
        $valid = JWT::encode($payload, config('zjmf.jwt_key'), 'HS256');
        $invalid = JWT::encode($payload, str_repeat('wrong', 8), 'HS256');
        $check = new Check();

        foreach ([false, true] as $legacy) {
            $request = Request::create('/downloads');
            $this->app->instance('request', $request);
            $input = $legacy ? new ThinkRequest($request) : $request;
            $this->assertSame(405, $check->checkToken($input)['status']);

            $request->headers->set('Authorization', 'JWT ' . $valid);
            Cache::put('client_user_login_token_' . $valid, 7);
            $result = $check->checkToken($input);
            $this->assertSame(1001, $result['status']);
            $this->assertSame(7, $result['id']);
            $this->assertSame('token-test', $result['username']);

            Cache::forget('client_user_login_token_' . $valid);
            $this->assertSame(405, $check->checkToken($input)['status']);

            $request->headers->set('Authorization', 'JWT ' . $invalid);
            Cache::put('client_user_login_token_' . $invalid, 7);
            $this->assertSame(1002, $check->checkToken($input)['status']);
        }
    }
}
