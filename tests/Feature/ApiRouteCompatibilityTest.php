<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\HostController as ApiHostController;
use App\Http\Controllers\OpenApi\CartController;
use App\Http\Controllers\OpenApi\DocumentController;
use App\Http\Controllers\OpenApi\LoginController;
use App\Http\Controllers\OpenApi\TicketController;
use App\Http\Controllers\OpenApi\UserController;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiRouteCompatibilityTest extends TestCase
{
    public static function routeModes(): array
    {
        return ['registered' => [false], 'cached' => [true]];
    }

    #[DataProvider('routeModes')]
    public function test_module_callback_keeps_the_original_api_path(bool $cached): void
    {
        $routes = $this->routes($cached);

        foreach (['GET', 'POST'] as $method) {
            $route = $routes->match(Request::create('/api/exec_module_func', $method));
            $this->assertSame(ApiHostController::class.'@execProvision', $route->getActionName());
        }
    }

    #[DataProvider('routeModes')]
    public function test_retired_paths_return_404_without_dispatching_business_or_theme_actions(bool $cached): void
    {
        $routes = $this->routes($cached);
        Schema::create('options', static function (Blueprint $table): void {
            $table->id();
        });

        foreach ($routes as $route) {
            $prefix = explode('/', $route->uri())[0];
            if (in_array($prefix, ['v1', 'addons', 'plugin'], true)) {
                $this->assertSame($prefix.'/{path?}', $route->uri());
                $this->assertSame('Closure', $route->getActionName());
                $this->assertSame(['api', 'cross.domain'], $route->middleware());
            }
        }

        foreach (['/v1', '/v1/', '/v1/login', '/v1/captcha', '/v1/cart/checkout', '/v1/hosts/41/module/reinstall', '/v1/unknown', '/addons', '/addons/demo_style/index', '/plugin', '/plugin/demo_style/index'] as $path) {
            foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
                $route = $routes->match(Request::create($path, $method));
                $this->assertSame(explode('/', trim($path, '/'))[0].'/{path?}', $route->uri());
                $this->json($method, $path, ['uid' => 7], ['Authorization' => 'Bearer retired-token'])
                    ->assertNotFound();
            }
        }
    }

    #[DataProvider('routeModes')]
    public function test_openapi_paths_keep_their_auth_boundaries(bool $cached): void
    {
        $routes = $this->routes($cached);

        foreach (['openapi'] as $prefix) {
            foreach (['GET' => 'loginPage', 'POST' => 'login'] as $method => $action) {
                $route = $routes->match(Request::create('/'.$prefix.'/login', $method));
                $this->assertSame(LoginController::class.'@'.$action, $route->getActionName());
                $this->assertContains('api', $route->getAction('middleware'));
                $this->assertContains('cross.domain', $route->getAction('middleware'));
                $this->assertContains('user.check', $route->getAction('middleware'));
            }

            $route = $routes->match(Request::create('/'.$prefix.'/user', 'GET'));
            $this->assertSame(UserController::class.'@userPage', $route->getActionName());
            $this->assertContains('zjmf.check', $route->getAction('middleware'));
        }
    }

    #[DataProvider('routeModes')]
    public function test_document_routes_reach_the_api_document_controller(bool $cached): void
    {
        $routes = $this->routes($cached);

        foreach (['/document', '/openapi/document'] as $uri) {
            $route = $routes->match(Request::create($uri, 'GET'));
            $this->assertSame(DocumentController::class.'@index', $route->getActionName());
            $this->assertContains('api', $route->getAction('middleware'));
            $this->assertContains('cross.domain', $route->getAction('middleware'));
        }
    }

    #[DataProvider('routeModes')]
    public function test_ticket_form_is_not_captured_as_a_ticket_id(bool $cached): void
    {
        $routes = $this->routes($cached);

        foreach (['openapi'] as $prefix) {
            $page = $routes->match(Request::create('/'.$prefix.'/tickets/page', 'GET'));
            $this->assertSame(TicketController::class.'@getOpenTicketPage', $page->getActionName());

            $detail = $routes->match(Request::create('/'.$prefix.'/tickets/123', 'GET'));
            $this->assertSame(TicketController::class.'@ticketDetail', $detail->getActionName());
            $this->assertSame('123', $detail->parameter('id'));
        }
    }

    #[DataProvider('routeModes')]
    public function test_cart_goods_edit_routes_match_the_openapi_prefix(bool $cached): void
    {
        $routes = $this->routes($cached);

        foreach (['openapi'] as $prefix) {
            foreach (['GET' => 'cartEditPage', 'HEAD' => 'cartEditPage', 'PUT' => 'cartEdit'] as $method => $action) {
                $route = $routes->match(Request::create('/'.$prefix.'/cart/goods/17', $method));
                $this->assertSame($prefix.'/cart/goods/{position}', $route->uri());
                $this->assertSame($method === 'PUT' ? ['PUT'] : ['GET', 'HEAD'], $route->methods());
                $this->assertSame(CartController::class.'@'.$action, $route->getActionName());
                $this->assertSame(['api', 'cross.domain', 'user.check', RequireContactPermission::class.':orders'], $route->gatherMiddleware());
                $this->assertSame([], $route->excludedMiddleware());
                $this->assertSame('17', $route->parameter('position'));
            }
        }
    }

    private function routes(bool $cached): RouteCollectionInterface
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();

        if ($cached) {
            foreach ($routes as $route) {
                $route->prepareForSerialization();
            }
            $router->setCompiledRoutes($routes->compile());
        }

        return $router->getRoutes();
    }
}
