<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\HostController;
use App\Services\Client\ModulePanel;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientModulePanelTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin', 'host', 'products']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'module_panel_fixture']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        DB::table('products')->insert(['id' => 2, 'api_type' => 'normal', 'type' => 'other']);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 2, 'domainstatus' => 'Active']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public function test_module_document_removes_executable_markup_resources_and_credentials(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Owner']);
        $document = app(ModulePanel::class)->document('<h2>Panel</h2><p onclick="alert(1)">Hello</p>'
            .'<script>steal()</script><iframe srcdoc="x"></iframe><form action="/mutate"><input value="secret"></form>'
            .'<img src="https://tracker.invalid" onerror="steal()"><a href="javascript:steal()" style="background:url(https://tracker.invalid)">Label</a>'
            .'<pre>'.$jwt.'</pre><svg><a href="javascript:alert(1)">SVG</a></svg>', $jwt);
        $this->assertStringContainsString('<h2>Panel</h2>', $document);
        $this->assertStringContainsString('[credential removed]', $document);
        foreach (['<script', '<iframe', '<form', '<input', '<img', 'onclick', 'onerror', 'javascript:', 'tracker.invalid', '<svg', $jwt] as $needle) {
            $this->assertStringNotContainsString($needle, $document);
        }
        $this->assertStringContainsString('default-src \'none\'', $document);
        $this->assertStringContainsString('form-action \'none\'', $document);
    }

    public function test_only_capability_keys_for_the_owned_host_are_rendered(): void
    {
        $controller = Mockery::mock(HostController::class);
        $controller->shouldReceive('module')->once()->andReturn(response()->json(['status' => 200, 'data' => [
            ['type' => 'custom', 'function' => 'snapshot', 'name' => 'Snapshot'],
        ]]));
        $controller->shouldNotReceive('custom');
        $this->app->instance(HostController::class, $controller);
        $this->getJson('/v1/client/hosts/11/module/custom?key=unlisted')->assertForbidden();
        $this->getJson('/v1/client/hosts/99/module/custom?key=snapshot&id=11')->assertNotFound();
    }

    public function test_read_only_projection_uses_route_identity_and_rechecks_after_provider_returns(): void
    {
        $controller = Mockery::mock(HostController::class);
        $controller->shouldReceive('module')->twice()->andReturnUsing(function () {
            $this->assertSame(11, request()->input('id'));

            return response()->json(['status' => 200, 'data' => [['type' => 'custom', 'function' => 'snapshot', 'name' => 'Snapshot']]]);
        });
        $calls = 0;
        $controller->shouldReceive('custom')->twice()->andReturnUsing(function () use (&$calls) {
            if (++$calls === 2) {
                DB::table('host')->where('id', 11)->update(['uid' => 8]);
            }

            return response('<div onclick="steal()">Snapshot data</div><script>secret()</script>');
        });
        $this->app->instance(HostController::class, $controller);
        $this->getJson('/v1/client/hosts/11/module/custom?key=snapshot&id=99')->assertOk()
            ->assertJsonPath('data.read_only', true)->assertJsonPath('status', 200);
        $this->getJson('/v1/client/hosts/11/module/custom?key=snapshot')->assertNotFound()->assertJsonMissingPath('data.document');
    }
}
