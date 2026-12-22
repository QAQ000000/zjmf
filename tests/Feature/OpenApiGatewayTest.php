<?php

namespace Tests\Feature;

use App\Services\System\DriverLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiGatewayTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'option', 'plugin']);
        DriverLifecycle::forgetSchemaState();
    }

    public function test_new_install_without_gateways_returns_an_empty_list(): void
    {
        $response = $this->getJson('/openapi/gateway')->assertOk()
            ->assertExactJson(['status' => 200, 'data' => []]);

        $this->assertSame([], json_decode($response->getContent(), flags: JSON_THROW_ON_ERROR)->data);

        $this->assertDatabaseEmpty('plugin');
    }

    public function test_enabled_gateways_keep_the_existing_fields_order_and_icon_format(): void
    {
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=';
        $pluginRoot = storage_path('framework/testing/openapi-gateway-'.bin2hex(random_bytes(8)));
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($pluginRoot));
        config(['zjmf.paths.plugins' => $pluginRoot]);
        $icon = $pluginRoot.'/gateways/fixture_first_gateway/FixtureFirstGateway.png';
        File::ensureDirectoryExists(dirname($icon));
        File::put($icon, base64_decode($png, true));

        DB::table('plugin')->insert([
            ['name' => 'FixtureSecondGateway', 'title' => 'Second', 'status' => 1, 'module' => 'gateways', 'order' => 20],
            ['name' => 'FixtureFirstGateway', 'title' => 'First', 'status' => 1, 'module' => 'gateways', 'order' => 10],
            ['name' => 'FixtureDisabledGateway', 'title' => 'Disabled', 'status' => 0, 'module' => 'gateways', 'order' => 1],
        ]);

        $this->getJson('/openapi/gateway')->assertOk()->assertExactJson([
            'status' => 200,
            'data' => [
                ['name' => 'FixtureFirstGateway', 'title' => 'First', 'img' => 'data:image/png;base64,'.$png],
                ['name' => 'FixtureSecondGateway', 'title' => 'Second', 'img' => ''],
            ],
        ]);

        $this->assertDatabaseCount('plugin', 3);
        $this->assertDatabaseHas('plugin', ['name' => 'FixtureDisabledGateway', 'status' => 0]);
    }
}
