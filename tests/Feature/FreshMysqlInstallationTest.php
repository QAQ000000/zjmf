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
        $this->assertStringStartsWith('5.7.', DB::selectOne('SELECT VERSION() AS version')->version);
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
        $this->assertSame(0, DB::table('configuration')->select('setting')->groupBy('setting')->havingRaw('COUNT(*) > 1')->count());
        foreach (['allow_resource_api_phone', 'allow_resource_api_realname', 'login_error_max_num'] as $key) {
            $this->assertSame(1, DB::table('configuration')->where('setting', $key)->count());
            $this->assertSame('0', DB::table('configuration')->where('setting', $key)->value('value'));
        }
        $this->assertTrue(collect(Schema::getIndexes('configuration'))
            ->contains(fn ($index) => $index['unique'] && $index['columns'] === ['setting']));
        $this->assertFalse(Schema::hasTable('configuration_duplicate_rows'));
        $admin = DB::table('user')->where('id', 1)->first();
        $this->assertSame('freshadmin', $admin->user_login);
        $this->assertSame('bcrypt', password_get_info($admin->user_pass)['algoName']);
        $this->assertTrue(cmf_compare_password('SyntheticFresh123!', $admin->user_pass));
        $this->assertSame('Fresh install', DB::table('configuration')->where('setting', 'company_name')->value('value'));
        $this->assertSame('https://fresh.example.test', DB::table('configuration')->where('setting', 'domain')->value('value'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $migrationNames = array_map(fn ($path) => basename($path, '.php'), glob($this->originalDatabase.'/migrations/*.php'));
        $this->assertEqualsCanonicalizing($migrationNames, DB::table('migrations')->pluck('migration')->all());
        $before = DB::table('configuration')->orderBy('setting')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->assertSame($before, DB::table('configuration')->orderBy('setting')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame(1, Artisan::call('zjmf:install', ['--password' => 'DoNotReplace123!', '--no-interaction' => true]));
        $this->assertSame($admin->user_pass, DB::table('user')->where('id', 1)->value('user_pass'));
    }
}
