<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewController;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// route:list resolves legacy controller constructors, which define process-wide theme constants.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BladeFrontendRoutingTest extends TestCase
{
    public function test_original_blade_and_business_routes_keep_their_actions_and_permissions(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $routes[implode('|', $route->methods()).' '.trim($route->uri(), '/')] = $route;
            $this->assertFalse(str_starts_with($route->uri(), 'v1/client/'));
            $this->assertStringNotContainsString('App\\Http\\Controllers\\Client\\', $route->getActionName());
        }
        $file = fopen(base_path('docs/frontend-inventory/routes.csv'), 'r');
        $header = fgetcsv($file, escape: '');
        $count = 0;
        while (($row = fgetcsv($file, escape: '')) !== false) {
            $record = array_combine($header, $row);
            $key = $record['method'].' '.trim($record['uri'], '/');
            $this->assertArrayHasKey($key, $routes);
            $this->assertSame($record['action'], $routes[$key]->getActionName(), $key);
            $this->assertSame(explode(' | ', $record['middleware']), $routes[$key]->middleware(), $key);
            $count++;
        }
        fclose($file);
        $this->assertGreaterThan(0, $count);
        foreach ([
            '/admin/order/hosts' => \App\Http\Controllers\Admin\OrderController::class.'@orderHosts',
            '/admin/zjmf_finance_api/order_hosts' => \App\Http\Controllers\Admin\ZjmfFinanceApiController::class.'@apiOrderHosts',
        ] as $path => $action) {
            $route = $routes['GET|HEAD '.trim($path, '/')];
            $this->assertSame($action, $route->getActionName());
            $this->assertSame(['web', 'cross.domain', 'admin.check'], $route->middleware());
        }
        Artisan::call('route:list', ['--except-vendor' => true, '--json' => true]);
        $this->assertCount($count, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_installed_blade_themes_remain_available_without_the_withdrawn_application(): void
    {
        $this->assertFileExists(resource_path('views/themes/clientarea/QRuser/clientarea.blade.php'));
        $this->assertFileExists(resource_path('views/themes/clientarea/QRuser/servicedetail.blade.php'));
        $this->assertFileExists(resource_path('views/themes/cart/qrccart/product.blade.php'));
        $this->assertFileDoesNotExist(public_path('themes/clientarea/QRuser/header.tpl'));
        $this->assertFileDoesNotExist(public_path('themes/cart/qrccart/product.tpl'));
        $this->assertDirectoryDoesNotExist(resource_path('client'));
        $this->assertDirectoryDoesNotExist(public_path('client'));
        $this->getJson('/v1/client/hosts/1/presentation')->assertNotFound();
        $this->assertSame(ViewController::class.'@index', Route::getRoutes()->match(Request::create('/'))->getActionName());
    }

    public function test_web_route_file_declares_the_clientarea_redirect_for_get_and_head(): void
    {
        $router = new Router($this->app['events'], $this->app);
        Route::swap($router);
        require base_path('routes/web.php');

        $route = $router->getRoutes()->match(Request::create('/'));
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $response = $router->dispatch(Request::create('/'));
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('http://localhost/clientarea', $response->headers->get('Location'));
    }

    public function test_shipped_blade_scripts_preserve_login_verification_and_single_modal_submission(): void
    {
        $node = (new ExecutableFinder())->find('node');
        $this->assertNotNull($node, 'The shipped frontend script checks require Node.js.');
        foreach (['client-modal.cjs' => '23/23', 'login-second-verification.cjs' => '23/23',
            'qrccart.cjs' => 'QRccart checkout'] as $script => $summary) {
            $process = new Process([$node, base_path('tests/Frontend/'.$script)], base_path());
            $process->mustRun();
            $this->assertStringContainsString($summary, $process->getOutput());
            $this->assertStringNotContainsString('FAIL', $process->getOutput());
        }
    }
}
