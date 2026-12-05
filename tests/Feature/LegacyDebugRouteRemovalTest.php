<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class LegacyDebugRouteRemovalTest extends TestCase
{
    public static function routeModes(): array
    {
        return ['registered routes' => [false], 'cached routes' => [true]];
    }

    #[DataProvider('routeModes')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_removed_debug_paths_follow_normal_website_routing(bool $cached): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();
        $admin = trim(config('zjmf.admin_prefix', 'admin'), '/');
        $clientPaths = ['demots', 'cart/shop'];
        $adminPaths = [$admin.'/test', $admin.'/testview', $admin.'/test2', $admin.'/config_general/debugmodel'];
        $paths = [...$clientPaths, ...$adminPaths];

        $registeredPaths = [];
        foreach ($routes as $route) {
            $registeredPaths[] = $route->uri();
        }
        $this->assertSame([], array_intersect($paths, $registeredPaths));

        if ($cached) {
            foreach ($routes as $route) {
                $route->prepareForSerialization();
            }
            $router->setCompiledRoutes($routes->compile());
        }

        $routes = $router->getRoutes();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('options', function (Blueprint $table): void {
            $table->id();
        });
        // Exercise HTTP dispatch without running the catch-all template renderer.
        $view = Mockery::mock(ViewController::class);
        $view->shouldReceive('index')->times(count($clientPaths))->andReturn(response('website view'));
        $this->app->instance(ViewController::class, $view);

        foreach ($clientPaths as $path) {
            $route = $routes->match(Request::create('/'.$path, 'GET'));
            $this->assertSame(ViewController::class.'@index', $route->getActionName());
            $this->assertSame(explode('/', $path)[0], $route->parameter('html'));
            $this->get('/'.$path)->assertOk()->assertSeeText('website view');
            $this->post('/'.$path)->assertStatus(405);
        }
        foreach ($adminPaths as $path) {
            $this->getJson('/'.$path)->assertNotFound();
            $this->postJson('/'.$path)->assertNotFound();
        }
    }
}
