<?php

namespace Tests\Feature;

use App\Http\Middleware\Check;
use App\Http\Controllers\Home\DownController;
use App\Services\Logic\Download;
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

    public function test_admin_and_client_download_category_projections_keep_their_original_fields(): void
    {
        Schema::create('downloadcats', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('parentid');
            $table->string('name');
            $table->string('description');
            $table->integer('hidden');
            $table->integer('sort');
        });
        Schema::create('downloads', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('category');
            $table->integer('type');
            $table->string('title');
            $table->string('description');
            $table->integer('downloads');
            $table->integer('hidden');
        });
        $visible = ['id' => 1, 'parentid' => 0, 'name' => 'Public', 'description' => '', 'hidden' => 0, 'sort' => 20];
        $hidden = ['id' => 2, 'parentid' => 0, 'name' => 'Hidden', 'description' => '', 'hidden' => 1, 'sort' => 10];
        $nested = ['id' => 3, 'parentid' => 1, 'name' => 'Nested', 'description' => '', 'hidden' => 0, 'sort' => 30];
        $nestedHidden = ['id' => 4, 'parentid' => 3, 'name' => 'Nested hidden', 'description' => '', 'hidden' => 1, 'sort' => 40];
        $empty = ['id' => 5, 'parentid' => 0, 'name' => 'Empty', 'description' => '', 'hidden' => 0, 'sort' => 50];
        $sibling = ['id' => 6, 'parentid' => 1, 'name' => 'Sibling', 'description' => '', 'hidden' => 0, 'sort' => 60];
        DB::table('downloadcats')->insert([$visible, $hidden, $nested, $nestedHidden, $empty, $sibling]);
        $file = ['type' => 1, 'title' => 'File', 'description' => '', 'downloads' => 0];
        DB::table('downloads')->insert([
            ['id' => 1, 'category' => 1, 'hidden' => 0] + $file,
            ['id' => 2, 'category' => 1, 'hidden' => 1] + $file,
            ['id' => 3, 'category' => 2, 'hidden' => 0] + $file,
            ['id' => 4, 'category' => 3, 'hidden' => 0] + $file,
            ['id' => 5, 'category' => 3, 'hidden' => 1] + $file,
            ['id' => 6, 'category' => 4, 'hidden' => 0] + $file,
            ['id' => 7, 'category' => 6, 'hidden' => 0] + $file,
        ]);

        $download = new Download();
        DB::enableQueryLog();
        try {
            $this->assertSame([
                $hidden + ['file_count' => 1],
                $visible + ['file_count' => 6],
                $empty + ['file_count' => 0],
            ], $download->getCatesDownload(0));
            $this->assertCount(2, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame([
            $nested + ['file_count' => 3],
            $sibling + ['file_count' => 1],
        ], $download->getCatesDownload(1));
        $this->assertSame([], $download->getCatesDownload(999));
        $this->assertSame([$visible, $empty], $download->getCatesDownload1(0));
        $this->assertSame([
            ['id' => 1, 'name' => 'Public', 'parentid' => 0, 'description' => '', 'file_count' => 3],
            ['id' => 3, 'name' => 'Nested', 'parentid' => 1, 'description' => '', 'file_count' => 1],
            ['id' => 5, 'name' => 'Empty', 'parentid' => 0, 'description' => '', 'file_count' => 0],
            ['id' => 6, 'name' => 'Sibling', 'parentid' => 1, 'description' => '', 'file_count' => 1],
        ], $download->getClassifiedDownloadRecords(0));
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
            $this->assertSame(405, $check->checkTokenDownloads([])['status']);

            $request->headers->set('Authorization', 'JWT ' . $valid);
            Cache::put('client_user_login_token_' . $valid, 7);
            $result = $check->checkToken($input);
            $this->assertSame(1001, $result['status']);
            $this->assertSame(7, $result['id']);
            $this->assertSame('token-test', $result['username']);
            $this->assertSame(7, $check->checkTokenDownloads(['authorization' => 'JWT ' . $valid])['id']);

            Cache::forget('client_user_login_token_' . $valid);
            $this->assertSame(405, $check->checkToken($input)['status']);
            $this->assertSame(405, $check->checkTokenDownloads(['authorization' => 'JWT ' . $valid])['status']);

            $request->headers->set('Authorization', 'JWT ' . $invalid);
            Cache::put('client_user_login_token_' . $invalid, 7);
            $this->assertSame(1002, $check->checkToken($input)['status']);
            $this->assertSame(1002, $check->checkTokenDownloads(['authorization' => 'JWT ' . $invalid])['status']);
        }
    }

    public function test_download_preview_keeps_public_files_available_and_requires_login_for_private_files(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'token_test_cookie']);
        Schema::create('downloads', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('clientsonly');
            $table->integer('productdownload');
        });
        DB::table('downloads')->insert([
            ['id' => 1, 'clientsonly' => 0, 'productdownload' => 0],
            ['id' => 2, 'clientsonly' => 1, 'productdownload' => 0],
        ]);

        foreach ([1 => 200, 2 => 406] as $id => $expectedStatus) {
            $request = Request::create('/download/product_file', 'GET', ['id' => $id, 'type' => 1]);
            $this->app->instance('request', $request);
            $result = (new DownController())->productFile(new ThinkRequest($request));
            $data = $result instanceof \Illuminate\Http\JsonResponse ? $result->getData(true) : $result;
            $this->assertSame($expectedStatus, $data['status']);
            if ($id === 2) {
                $this->assertSame('请先登录再下载', $data['msg']);
            }
        }

        config(['zjmf.jwt_key' => str_repeat('test', 8)]);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'download-test'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_' . $token, 7);
        $request = Request::create('/download/product_file', 'GET', ['id' => 2, 'type' => 1, 'jwt' => $token]);
        $this->app->instance('request', $request);
        $result = (new DownController())->productFile(new ThinkRequest($request));
        $data = $result instanceof \Illuminate\Http\JsonResponse ? $result->getData(true) : $result;
        $this->assertSame(200, $data['status']);
    }
}
