<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FreshMysqlInstallationTest extends TestCase
{
    private string $root;
    private string $originalRoot;
    private string $originalDatabase;
    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->originalRoot = base_path();
        $this->originalDatabase = database_path();
        $this->originalStorage = storage_path();
        $this->root = sys_get_temp_dir().'/zjmf-fresh-install-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->root.'/data', 0755, true);
        File::makeDirectory($this->root.'/storage/framework', 0755, true);
        foreach (['app', 'database', 'resources', 'composer.json'] as $entry) {
            symlink($this->originalRoot.'/'.$entry, $this->root.'/'.$entry);
        }
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalRoot);
        $this->app->useDatabasePath($this->originalDatabase);
        $this->app->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public static function prefixes(): array
    {
        return ['default prefix' => ['shd_'], 'custom prefix' => ['tenant_']];
    }

    #[DataProvider('prefixes')]
    public function test_empty_database_installs_with_all_migrations_without_normalization_or_maintenance(string $prefix): void
    {
        DB::connection()->setTablePrefix($prefix);
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.innodb_strict_mode AS enabled')->enabled);
        $this->assertSame([], Schema::getTableListing(DB::connection()->getDatabaseName()));
        $this->app->setBasePath($this->root);
        $this->app->useDatabasePath($this->originalDatabase);
        $this->app->useStoragePath($this->root.'/storage');
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertSame(0, Artisan::call('zjmf:install', [
            '--admin' => 'freshadmin', '--password' => 'SyntheticFresh123!', '--email' => 'admin@example.test',
            '--domain' => 'https://fresh.example.test', '--site-name' => 'Fresh install', '--no-interaction' => true,
        ]), Artisan::output());
        $this->assertFileExists($this->root.'/data/install.lock');
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertTrue(Schema::hasTable('client_security_groups'));
        $this->assertTrue(Schema::hasTable('client_security_deployments'));
        $this->assertTrue(Schema::hasTable('promo_code_usage'));
        $this->assertTrue(Schema::hasColumn('promo_code', 'promotion_scope'));
        $this->assertTrue(Schema::hasColumn('invoices', 'renewal_usage_id'));
        $rowFormats = collect(DB::select('SHOW TABLE STATUS'))->pluck('Row_format', 'Name');
        foreach (['certifi_company', 'certifi_person', 'clients', 'contacts', 'host', 'products', 'servers'] as $table) {
            $this->assertSame('Dynamic', $rowFormats->get($prefix.$table), $prefix.$table);
        }
        $this->assertSame(0, DB::table('configuration')->select('setting')->groupBy('setting')->havingRaw('COUNT(*) > 1')->count());
        foreach (['allow_resource_api_phone', 'allow_resource_api_realname', 'login_error_max_num'] as $key) {
            $this->assertSame(1, DB::table('configuration')->where('setting', $key)->count());
            $this->assertSame('0', DB::table('configuration')->where('setting', $key)->value('value'));
        }
        foreach ([
            'cron_order_unpaid_time_high' => '1',
            'cron_order_unpaid_time' => '1',
            'cron_order_unpaid_action' => 'Cancelled',
        ] as $setting => $value) {
            $this->assertDatabaseHas('configuration', ['setting' => $setting, 'value' => $value]);
        }
        $this->assertTrue(collect(Schema::getIndexes('configuration'))
            ->contains(fn ($index) => $index['unique'] && $index['columns'] === ['setting']));
        $this->assertFalse(Schema::hasTable('configuration_duplicate_rows'));
        $admin = DB::table('user')->where('id', 1)->first();
        $this->assertSame('freshadmin', $admin->user_login);
        $this->assertSame('admin@example.test', $admin->user_email);
        $this->assertSame(1, (int) $admin->user_type);
        $this->assertSame(1, (int) $admin->user_status);
        $this->assertDatabaseHas('role_user', ['role_id' => 1, 'user_id' => 1]);
        $this->assertDatabaseHas('ticket_department_admin', ['admin_id' => 1, 'dptid' => 1]);
        $this->assertSame('Fresh install', cmf_get_option('site_info')['company_name']);
        $this->assertSame('https://fresh.example.test', cmf_get_option('site_info')['domain']);
        $this->assertSame('bcrypt', password_get_info($admin->user_pass)['algoName']);
        $this->assertTrue(cmf_compare_password('SyntheticFresh123!', $admin->user_pass));
        $this->assertSame('Fresh install', DB::table('configuration')->where('setting', 'company_name')->value('value'));
        $this->assertSame('https://fresh.example.test', DB::table('configuration')->where('setting', 'domain')->value('value'));
        foreach (['logo_url', 'logo_url_home'] as $setting) {
            $logo = DB::table('configuration')->where('setting', $setting)->value('value');
            $this->assertSame('/static/images/logo.png', $logo);
            $this->assertSame('image/png', getimagesize($this->originalRoot.'/public'.$logo)['mime']);
        }
        $this->assertTrue(Schema::hasTable('sessions'));
        $migrationNames = array_map(fn ($path) => basename($path, '.php'), glob($this->originalDatabase.'/migrations/*.php'));
        $this->assertEqualsCanonicalizing($migrationNames, DB::table('migrations')->pluck('migration')->all());
        $before = DB::table('configuration')->orderBy('setting')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->assertSame($before, DB::table('configuration')->orderBy('setting')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame(1, Artisan::call('zjmf:install', ['--password' => 'DoNotReplace123!', '--no-interaction' => true]));
        $this->assertSame($admin->user_pass, DB::table('user')->where('id', 1)->value('user_pass'));
    }

    public function test_logo_upgrade_only_replaces_missing_legacy_defaults(): void
    {
        Schema::create('configuration', static function ($table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        $logos = DB::table('configuration');
        $logos->insert([
            ['setting' => 'logo_url', 'value' => '/upload/logo.png'],
            ['setting' => 'logo_url_home', 'value' => '/upload/logo-colours.png'],
        ]);
        $this->assertSame('/upload/logo.png', configuration('logo_url'));
        $publicPath = public_path();
        $this->app->usePublicPath($this->root.'/public');
        File::ensureDirectoryExists(public_path('upload'));
        File::copy($publicPath.'/static/images/logo.png', public_path('upload/logo-colours.png'));

        try {
            $migration = require database_path('migrations/2026_12_10_000003_repair_missing_default_logos.php');
            $migration->up();
            $this->assertSame([
                'logo_url' => '/static/images/logo.png',
                'logo_url_home' => '/upload/logo-colours.png',
            ], (clone $logos)->orderBy('setting')->pluck('value', 'setting')->all());
            $this->assertSame('/static/images/logo.png', configuration('logo_url'));

            (clone $logos)->where('setting', 'logo_url')->update(['value' => 'https://cdn.example.test/brand.png']);
            File::delete(public_path('upload/logo-colours.png'));
            $migration->up();
            $this->assertSame([
                'logo_url' => 'https://cdn.example.test/brand.png',
                'logo_url_home' => '/static/images/logo.png',
            ], (clone $logos)->orderBy('setting')->pluck('value', 'setting')->all());
            $this->assertSame('/static/images/logo.png', configuration('logo_url_home'));
        } finally {
            $this->app->usePublicPath($publicPath);
        }
    }
}
