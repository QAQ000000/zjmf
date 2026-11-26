<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CreditLimitController;
use App\Http\Controllers\Home\PluginHomeBaseController;
use App\Http\Controllers\Home\UserController;
use App\Http\Controllers\Home\ViewBaseController;
use App\Http\Controllers\Home\ViewClientsController;
use App\Http\Middleware\UserCheck;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LegacyPageCompatibilityTest extends TestCase
{
    public function test_public_list_aliases_dispatch_to_real_content_actions(): void
    {
        $this->prepareConfiguration();
        $this->withoutMiddleware(UserCheck::class);
        $page = $this->pageWithoutLayout();
        $page->ViewModel = new class {
            public function newsList($params): array
            {
                return ['list' => [['title' => '公告内容']], 'count' => 1];
            }

            public function newsCate(): array
            {
                return [];
            }

            public function helpList($params): array
            {
                return ['list' => [['title' => '帮助内容']], 'count' => 1];
            }

            public function helpCate(): array
            {
                return [];
            }
        };
        $this->app->instance(ViewClientsController::class, $page);

        $this->getJson('/newslist?page=2&limit=10')->assertOk()
            ->assertJsonPath('template', 'news')
            ->assertJsonPath('data.NewsList.0.title', '公告内容');
        $this->getJson('/knowledgebaselist?page=2&limit=10')->assertOk()
            ->assertJsonPath('template', 'knowledgebase')
            ->assertJsonPath('data.HelpList.0.title', '帮助内容');
    }

    public function test_creditlimit_alias_uses_credit_page_and_preserves_sorting(): void
    {
        $this->prepareConfiguration();
        $request = Request::create('/creditlimit', 'GET', ['sorting' => 'ASC']);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $route = Route::getRoutes()->match($request);
        $this->assertSame('credit', $route->getActionMethod());

        $credit = Mockery::mock(CreditLimitController::class);
        $credit->shouldReceive('index')->once()->andReturn(['user' => ['credit_limit' => 100]]);
        $credit->shouldReceive('userInvoice')->once()->andReturn([
            'invoices' => [], 'invoice_status' => [], 'count' => 0,
        ]);
        $this->app->instance(CreditLimitController::class, $credit);

        $result = $this->pageWithoutLayout()->credit(new ThinkRequest($request));
        $this->assertSame('credit', $result['template']);
        $this->assertSame(100, $result['data']['Credit']['credit_limit']);
        $this->assertSame('ASC', $request->param('sort'));
    }

    public function test_maintenance_without_redirect_renders_503_with_configured_message(): void
    {
        $this->prepareConfiguration();
        DB::table('configuration')->insert([
            ['setting' => 'main_tenance_mode', 'value' => '1'],
            ['setting' => 'main_tenance_mode_message', 'value' => '维护中，请稍后再试 <script>alert(1)</script>'],
        ]);
        Route::get('/compat-maintenance-test', function () {
            new ViewBaseController();
            return 'Unexpected normal page';
        });

        $this->get('/compat-maintenance-test')->assertStatus(503)
            ->assertSee('维护中，请稍后再试')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_plugin_page_passes_a_legacy_request_with_the_authenticated_identity(): void
    {
        $this->prepareConfiguration();
        $request = Request::create('/plugin-test', 'GET', ['uid' => 42]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $model = Mockery::mock('overload:app\\home\\model\\ViewModel');
        $model->shouldReceive('setting')->once()->andReturn([]);
        $user = Mockery::mock(UserController::class);
        $user->shouldReceive('index')->once()->with(Mockery::on(
            fn ($legacy) => $legacy instanceof ThinkRequest && $legacy->uid === 7
        ))->andThrow(new RuntimeException('Reached the plugin user action'));
        $this->app->instance(UserController::class, $user);

        $plugin = new class extends PluginHomeBaseController {
            public function __construct()
            {
            }

            public function renderPage()
            {
                return $this->fetch('/test');
            }
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Reached the plugin user action');
        $plugin->renderPage();
    }

    public function test_plugin_constructor_wraps_the_laravel_request_before_loading_the_plugin(): void
    {
        $this->prepareConfiguration();
        $request = Request::create('/plugin-test', 'GET', ['uid' => 42]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Legacy request identity: 7');
        new class extends PluginHomeBaseController {
            public function getPlugin()
            {
                if (!$this->request instanceof ThinkRequest) {
                    throw new RuntimeException('Unexpected request type');
                }
                throw new RuntimeException('Legacy request identity: ' . $this->request->uid);
            }
        };
    }

    private function prepareConfiguration(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'compat_page_test_cookie'],
            ['setting' => 'language', 'value' => 'chinese'],
        ]);
    }

    private function pageWithoutLayout(): ViewClientsController
    {
        return new class extends ViewClientsController {
            public $ViewModel;

            public function __construct()
            {
            }

            public function view($tplName, $data = [], $config = [])
            {
                return ['template' => $tplName, 'data' => $data];
            }
        };
    }
}
