<?php

namespace Tests\Feature;

use App\Http\Middleware\AppCheck;
use App\Http\Middleware\SameOriginClientRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ClientSpaRouteBoundaryTest extends TestCase
{
    public function test_every_existing_route_keeps_its_method_action_and_middleware(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $key = implode('|', $route->methods()).' '.trim($route->uri(), '/');
            $routes[$key] = $route;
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
        $this->assertSame(1664, $count);
    }

    public function test_every_new_client_api_has_the_same_origin_boundary(): void
    {
        $count = 0;
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'v1/client/')) {
                $this->assertContains(SameOriginClientRequest::class, $route->middleware(), $route->uri());
                $this->assertContains('api', $route->middleware(), $route->uri());
                $this->assertNotContains('web', $route->middleware(), $route->uri());
                $this->assertNotContains('cross.domain', $route->middleware(), $route->uri());
                $count++;
            }
        }
        $this->assertGreaterThan(132, $count);
    }

    public function test_history_fallback_does_not_turn_missing_assets_into_html(): void
    {
        $this->withoutMiddleware(AppCheck::class);
        $this->get('/client/assets/does-not-exist.js')->assertNotFound();
        $entry = $this->get('/client/services/123');
        if (is_file(public_path('client/index.html'))) {
            $entry->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
            $this->assertSame(file_get_contents(public_path('client/index.html')), $entry->getFile()->getContent());
        } else {
            $entry->assertStatus(503)->assertSee('has not been built');
        }
    }
}
