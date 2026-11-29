<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\IndexController;
use App\Http\Middleware\Check;
use App\Services\Http\LegacyHttpClient;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class LegacyBoundaryValidationTest extends TestCase
{
    public function test_admin_journal_rejects_non_date_inputs(): void
    {
        $this->adminFixture();
        $this->indexController();
        Schema::create('admin_menu', static function (Blueprint $table): void {
            $table->id();
            foreach (['app', 'controller', 'action', 'icon', 'name'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['parent_id', 'status', 'list_order'] as $column) {
                $table->integer($column)->default(0);
            }
        });

        $this->getJson('/admin/ad_index?time=invalid-date')->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/ad_index?time=2025-02-29')->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/ad_index?time=2024-02-29')->assertOk()->assertJsonPath('data.time', '2024-02-29');
    }

    public function test_admin_search_rejects_unknown_and_non_scalar_table_and_key(): void
    {
        $this->adminFixture();
        $this->indexController()->data = ['Client' => [['ab_name' => 'ID', 'name' => 'cli.id', 'type' => 0]]];
        foreach ([['table' => ['Client']], ['key' => ['ID']], ['table' => 'missing'], ['key' => 'missing']] as $invalid) {
            $this->postJson('/admin/searchfornamelist', $invalid + ['table' => 'Client', 'key' => 'ID', 'value' => '7', 'flag' => 0])
                ->assertOk()->assertJsonPath('status', 400);
        }
    }

    public function test_journal_reads_only_files_resolved_inside_its_directory(): void
    {
        $base = $this->app->basePath();
        $fixture = sys_get_temp_dir().'/zjmf-h3-journal-'.bin2hex(random_bytes(6));
        mkdir($fixture.'/data/journal', 0700, true);
        try {
            file_put_contents($fixture.'/data/journal/2024-02-29.log', "{\"msg\":\"inside\"}\n");
            file_put_contents($fixture.'/data/external.log', "{\"msg\":\"outside\"}\n");
            symlink($fixture.'/data/external.log', $fixture.'/data/journal/2024-03-01.log');
            $this->app->setBasePath($fixture);
            $method = new \ReflectionMethod(IndexController::class, 'readJournal');
            $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
            $this->assertSame([[['msg' => 'inside']], 1], $method->invoke($controller, '2024-02-29'));
            $this->assertSame([[], 0], $method->invoke($controller, '2024-03-01'));
        } finally {
            $this->app->setBasePath($base);
            (new Filesystem())->deleteDirectory($fixture);
        }
    }

    public function test_market_metadata_requires_plain_directory_identifiers(): void
    {
        $this->adminFixture();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200,
            'data' => [['app_type' => 'invalid type', 'uuid' => 'fixture app', 'app_version' => 'V2']],
        ]);
        $this->getJson('/admin/app_store/new_version')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_malformed_token_has_generic_failure_message(): void
    {
        $result = (new \ReflectionMethod(Check::class, 'verifyJwt'))->invoke(new Check(), 'invalid-token-shape');
        $this->assertSame(['status' => 405, 'msg' => '请重新登录'], $result);
    }

    public function test_where_expression_shorthand_is_disabled(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ThinkDbBridge::name('fixture')->where('name', 'exp', 'sample');
    }

    public function test_download_headers_use_only_a_clean_basename(): void
    {
        $response = download('attachment fixture', "folder\\report\r\n 2026%.txt", true);
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertSame('attachment fixture', $response->getContent());
        $this->assertMatchesRegularExpression('/\Aattachment; filename=/', $disposition);
        $this->assertStringNotContainsString('folder', $disposition);
        $this->assertStringContainsString('report 2026', $disposition);
        $this->assertDoesNotMatchRegularExpression('/[[:cntrl:]]/', $disposition);

        $file = tempnam(sys_get_temp_dir(), 'zjmf-h3-attachment-');
        try {
            file_put_contents($file, 'attachment fixture');
            $binary = download($file, "2026\r\n附件.txt");
            $this->assertSame($file, $binary->getFile()->getPathname());
            $this->assertStringContainsString('filename*=', $binary->headers->get('Content-Disposition'));
            $this->assertDoesNotMatchRegularExpression('/[[:cntrl:]]/', $binary->headers->get('Content-Disposition'));
        } finally {
            unlink($file);
        }
    }

    private function adminFixture(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('user', static function (Blueprint $table): void {
            $table->id();
            $table->integer('user_status')->default(1);
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('option', static fn (Blueprint $table) => $table->id());
        DB::table('user')->insert(['id' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
    }

    private function indexController(): IndexController
    {
        $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(IndexController::class, $controller);

        return $controller;
    }
}
