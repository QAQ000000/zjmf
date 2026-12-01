<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BaseController;
use App\Http\Controllers\Home\CertificationController;
use App\Http\Controllers\Home\NewsController;
use App\Http\Controllers\OpenApi\LoginController;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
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

            public function renderInitialization(): string
            {
                return $this->fetch('initialization');
            }

            protected function initialize()
            {
                $this->initialized[] = [$this->app, $this->request->uid];
                $this->assign('initialized', true);
            }
        };

        $this->assertCount(1, $controller->initialized);
        $this->assertSame($this->app, $controller->initialized[0][0]);
        $this->assertSame(7, $controller->initialized[0][1]);
        $directory = sys_get_temp_dir().'/controller-view-'.bin2hex(random_bytes(8));
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($directory));
        file_put_contents($directory.'/initialization.blade.php', '@if($initialized) initialized @endif');
        view()->getFinder()->prependLocation($directory);
        $this->assertSame('initialized', trim($controller->renderInitialization()));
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

    public static function homeDictionaryConsumers(): array
    {
        return [
            'withdrawal' => [\App\Http\Controllers\Home\UserAffiliateController::class, 'Aff_home_withdraw'],
            'host remark' => [\App\Http\Controllers\Home\HostController::class, 'Host_home_postRemark'],
            'ticket creation' => [\App\Http\Controllers\Home\TicketController::class, 'Ticket_home_createTicket'],
            'profile save' => [\App\Http\Controllers\Home\UserController::class, 'User_home_update_userinfo_success'],
            'cart with its own initializer' => [\App\Http\Controllers\Home\CartController::class, 'Cart_home_settle_success'],
            'certification with its own initializer' => [CertificationController::class, 'Certification_home_personCertifiPost'],
        ];
    }

    #[DataProvider('homeDictionaryConsumers')]
    public function test_home_actions_receive_their_log_dictionary_before_they_run(string $class, string $key): void
    {
        $this->app->instance('request', Request::create('https://initialization.example.invalid/'));
        $controller = new $class();

        $this->assertIsArray($controller->lang);
        $this->assertSame(home_system_lang(), $controller->lang);
        $this->assertNotEmpty($controller->lang[$key]);
        $this->assertArrayNotHasKey('Ur_admin_addupper', $controller->lang);
    }
}
