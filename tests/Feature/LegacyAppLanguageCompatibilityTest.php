<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegacyAppLanguageCompatibilityTest extends TestCase
{
    public function test_bootstrap_initializes_translated_statuses_without_a_business_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertFalse(Schema::hasTable('configuration'));
        $dictionary = $this->dictionary('chinese');
        foreach ([
            'client_status.0.status' => 'client_status_off',
            'client_status.1.status' => 'client_status_on',
            'client_status1.2.name' => 'client_status_close',
            'client_certifi_status.1' => 'client_certifi_status_1',
            'domainstatus.Active' => 'domainstatus_select_active',
            'billing_cycle.monthly' => 'billing_cycle_monthly',
            'product_type.dcimcloud' => 'product_type_dcimcloud',
            'custom_brokerage.none' => 'custom_brokerage_none',
        ] as $path => $key) {
            $this->assertSame($dictionary[$key], config($path), $path);
        }
    }

    #[DataProvider('adminLanguages')]
    public function test_admin_language_matches_the_legacy_public_dictionary(string $code, string $language): void
    {
        $this->app->instance('request', Request::create('/admin/summary?languagesys='.$code));
        $dictionary = $this->dictionary($language);
        $actual = app_lang();
        $this->assertIsArray($actual);
        $this->assertSame($dictionary['client_status_on'], $actual['client_status_on']);
        $this->assertSame($dictionary['client_status_off'], app_lang('client_status_off'));
    }

    public static function adminLanguages(): array
    {
        return [
            'simplified Chinese' => ['CN', 'chinese'],
            'English' => ['US', 'english'],
            'traditional Chinese' => ['HK', 'chinese_tw'],
            'unknown language uses Chinese' => ['unknown', 'chinese'],
        ];
    }

    public function test_admin_language_uses_the_configured_admin_prefix(): void
    {
        config(['zjmf.admin_prefix' => 'backoffice']);
        $this->app->instance('request', Request::create('/backoffice/summary?languagesys=US'));
        $this->assertSame($this->dictionary('english')['client_status_on'], app_lang('client_status_on'));
    }

    public function test_unrouted_bootstrap_can_read_the_language_cookie_without_a_database(): void
    {
        $this->app->instance('request', Request::create('/clientarea', 'GET', [], ['lang' => 'english']));
        $this->assertFalse(Schema::hasTable('configuration'));
        $this->assertSame($this->dictionary('english')['client_status_on'], app_lang('client_status_on'));
    }

    public function test_routed_frontend_keeps_the_existing_database_language_preference(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'language', 'value' => 'english']);
        $request = Request::create('/clientarea');
        $request->setRouteResolver(fn () => new Route('GET', 'clientarea', fn () => ''));
        $this->app->instance('request', $request);

        $this->assertSame($this->dictionary('english')['client_status_on'], app_lang('client_status_on'));
        $this->assertSame('english', DB::table('configuration')->where('setting', 'language')->value('value'));
    }

    public static function storedLanguages(): array
    {
        return [
            'legacy English' => ['en-us', 'english'],
            'legacy traditional Chinese' => ['zh-xg', 'chinese_tw'],
            'legacy simplified Chinese' => ['zh-cn', 'chinese'],
            'unknown' => ['old-placeholder', 'chinese'],
            'missing' => [null, 'chinese'],
        ];
    }

    #[DataProvider('storedLanguages')]
    public function test_frontend_resolves_language_without_writing_global_configuration(
        ?string $stored,
        string $resolved,
    ): void {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        if ($stored !== null) {
            DB::table('configuration')->insert(['setting' => 'language', 'value' => $stored]);
        }
        $request = Request::create('/clientarea');
        $request->setRouteResolver(fn () => new Route('GET', 'clientarea', fn () => ''));
        $this->app->instance('request', $request);

        $this->assertSame($this->dictionary($resolved)['client_status_on'], app_lang('client_status_on'));
        $this->assertSame($resolved, customload_lang(['chinese' => ['display_name' => 'Custom Chinese']]));
        $this->assertSame($stored, DB::table('configuration')->where('setting', 'language')->value('value'));
        $this->assertSame($stored === null ? 0 : 1, DB::table('configuration')->count());

        $request->cookies->set('lang', 'english');
        $this->assertSame('english', load_lang(get_lang('all')));
        $this->assertSame($stored, DB::table('configuration')->where('setting', 'language')->value('value'));
    }

    private function dictionary(string $language): array
    {
        $_LANG = [];
        require __DIR__.'/../../public/language/'.$language.'.php';
        return $_LANG;
    }
}
