<?php

namespace Tests\Feature;

use app\admin\model\PluginModel;
use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AppStoreRetirementTest extends TestCase
{
    use ProductEditDatabase;

    public static function routeModes(): array
    {
        return ['registered' => [false], 'compiled' => [true]];
    }

    #[DataProvider('routeModes')]
    public function test_retired_store_paths_cannot_issue_tokens_download_updates_or_return_licenses(bool $compiled): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $router = $this->app['router'];
        if ($compiled) {
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }
        $prefix = '/'.trim(config('zjmf.admin_prefix', 'admin'), '/');
        Cache::put('market_token', 'old-market-token', 300);
        Cache::put('market_jwt', 'old-market-session', 300);

        foreach ([[], ['ADMIN_ID' => 1]] as $session) {
            $this->withSession($session);
            foreach (['GET', 'HEAD', 'POST', 'DELETE'] as $method) {
                foreach (['app_store', 'app_store/set_token', 'app_store/check_token',
                    'app_store/new_version', 'app_store/app/71/install', 'app_store/app/71/update',
                    'app_store/app/71/uninstall', 'app_store/login', 'pl_update'] as $path) {
                    $this->json($method, $prefix.'/'.$path, [
                        'token' => 'old-market-token', 'module' => 'gateways', 'app_id' => 71,
                    ])->assertNotFound()->assertJsonMissingPath('license')->assertJsonMissingPath('jwt');
                }
            }
        }
        $this->assertSame('old-market-token', Cache::get('market_token'));
        $this->assertSame('old-market-session', Cache::get('market_jwt'));
    }

    public function test_local_driver_listing_keeps_the_installed_version_without_market_metadata_or_requests(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createProductEditTables(['configuration', 'plugin', 'option']);
        DB::table('plugin')->insert([
            'name' => 'Smtp', 'title' => 'Local SMTP', 'module' => 'mail', 'status' => 1, 'version' => '7.1.2',
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $drivers = (new PluginModel())->getList('mail');
        $this->assertSame('7.1.2', $drivers['Smtp']['version']);
        $this->assertSame('Local SMTP', $drivers['Smtp']['title']);
        $this->assertSame(1, $drivers['Smtp']['status']);
        foreach ($drivers as $driver) {
            foreach (['update_btn', 'update_disable', 'app_id', 'app_version'] as $field) {
                $this->assertArrayNotHasKey($field, $driver);
            }
        }
    }
}
