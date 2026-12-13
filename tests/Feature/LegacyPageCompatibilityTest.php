<?php

namespace Tests\Feature;

use App\Services\Billing\Home\CreditStatements;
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

        $credit = Mockery::mock((new \ReflectionClass(CreditStatements::class))->newInstanceWithoutConstructor());
        $credit->shouldReceive('index')->once()->andReturn(['user' => ['credit_limit' => 100]]);
        $credit->shouldReceive('userInvoice')->once()->andReturn([
            'invoices' => [], 'invoice_status' => [], 'count' => 0,
        ]);
        $this->app->bind(CreditStatements::class, static fn () => $credit);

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
