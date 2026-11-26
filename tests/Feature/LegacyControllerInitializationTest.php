<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BaseController;
use App\Http\Controllers\Home\CertificationController;
use App\Http\Controllers\Home\NewsController;
use App\Http\Controllers\OpenApi\LoginController;
use Illuminate\Http\Request;
use Tests\TestCase;

class LegacyControllerInitializationTest extends TestCase
{
    public function test_legacy_initialization_can_use_the_application_request_and_view(): void
    {
        $request = Request::create('/initialization', 'GET', ['uid' => 99]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $controller = new class extends \think\Controller {
            public array $initialized = [];

            protected function initialize()
            {
                $this->initialized[] = [$this->app, $this->request->uid, $this->view];
                $this->assign('initialized', true);
            }
        };

        $this->assertCount(1, $controller->initialized);
        $this->assertSame($this->app, $controller->initialized[0][0]);
        $this->assertSame(7, $controller->initialized[0][1]);
        $this->assertInstanceOf(\think\View::class, $controller->initialized[0][2]);
    }

    public function test_admin_initializes_once_after_its_view_is_prepared(): void
    {
        $this->app->instance('request', Request::create('/admin/initialization', 'GET', [
            'page' => 3, 'limit' => 25,
        ]));

        $controller = new class extends BaseController {
            public array $events = [];

            protected function _initializeView()
            {
                $this->events[] = 'view';
            }

            protected function initialize()
            {
                $this->events[] = 'initialize';
                $this->assign('initialized', true);
            }
        };

        $this->assertSame(['view', 'initialize'], $controller->events);
        $this->assertEquals(3, $controller->page);
        $this->assertSame(25, $controller->limit);
    }

    public function test_home_controllers_receive_their_configured_paths_and_type(): void
    {
        $this->app->instance('request', Request::create('https://initialization.example.invalid/news'));

        $news = new NewsController();
        $certification = new CertificationController();

        $this->assertSame('initialization.example.invalid/upload/news/',
            (new \ReflectionProperty($news, 'upload_url'))->getValue($news));
        $this->assertSame(CMF_ROOT . '/public/upload/news/',
            (new \ReflectionProperty($news, 'upload_path'))->getValue($news));
        $this->assertSame('initialization.example.invalid/upload/home/certification/image/',
            (new \ReflectionProperty($certification, 'getimage'))->getValue($certification));
        $this->assertSame(1, (new \ReflectionProperty($certification, 'type'))->getValue($certification));
    }

    public function test_openapi_login_initializes_its_home_language_dictionary(): void
    {
        $controller = new LoginController();
        $dictionary = (new \ReflectionProperty($controller, 'lang'))->getValue($controller);

        $this->assertSame(home_system_lang(), $dictionary);
        $this->assertSame('使用%s : %s - User ID:%d 登录成功', $dictionary['User_home_login']);
        $this->assertNotEmpty($dictionary['User_home_reset_pass']);
    }
}
