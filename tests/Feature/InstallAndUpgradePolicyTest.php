<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InstallAndUpgradePolicyTest extends TestCase
{
    private string $lockFile;
    private bool $hadLockFile = false;
    private ?string $originalLockContents = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lockFile = base_path('data/install.lock');
        $this->hadLockFile = file_exists($this->lockFile);
        $this->originalLockContents = $this->hadLockFile ? file_get_contents($this->lockFile) : null;
    }

    protected function tearDown(): void
    {
        if ($this->hadLockFile) {
            if (!is_dir(dirname($this->lockFile))) {
                mkdir(dirname($this->lockFile), 0755, true);
            }
            file_put_contents($this->lockFile, $this->originalLockContents ?? '');
        } elseif (file_exists($this->lockFile)) {
            @unlink($this->lockFile);
        }
        parent::tearDown();
    }

    public function test_legacy_installer_and_public_upgrade_artifacts_are_removed(): void
    {
        $removedPaths = [
            base_path('app/Http/Controllers/Api/InstallController.php'),
            base_path('app/Services/Logic/Install.php'),
            public_path('install.html'),
            public_path('install'),
            public_path('static/install'),
            public_path('upgrade'),
        ];

        foreach ($removedPaths as $path) {
            $this->assertFileDoesNotExist($path, "Legacy installer/upgrader artifact still exists: {$path}");
        }

        $registeredUris = array_map(
            static fn ($route) => $route->uri(),
            \Illuminate\Support\Facades\Route::getRoutes()->getRoutes()
        );
        foreach ($registeredUris as $uri) {
            $this->assertStringNotContainsString('api/install', $uri);
        }

        $this->assertContains($this->post('/api/install/steplast')->getStatusCode(), [404, 405]);
    }

    public function test_app_check_returns_explicit_uninitialized_error_instead_of_install_redirect(): void
    {
        if (file_exists($this->lockFile)) {
            unlink($this->lockFile);
        }
        Schema::dropIfExists('options');
        Schema::dropIfExists('option');

        $this->assertFalse(cmf_is_installed());

        $this->get('/login')->assertStatus(503);
        $this->get('/admin/login')
            ->assertOk()
            ->assertJsonPath('status', 302)
            ->assertJsonPath('msg', '系统未安装');
    }

    public function test_online_overwrite_upgrade_endpoints_are_disabled_and_safe(): void
    {
        $this->createInstallerSchema();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'admin', 'user_type' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('configuration')->insert(['setting' => 'update_last_version', 'value' => '3.5.8']);

        $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/api/upgrade/version')
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.version', '3.5.8')
            ->assertJsonPath('data.is_download', 0)
            ->assertJsonPath('data.online_upgrade_disabled', true);

        foreach ([
            ['GET', '/api/upgrade/autoupdate'],
            ['GET', '/api/upgrade/checkautoupdate'],
            ['POST', '/api/upgrade/checkupdateunzip'],
            ['POST', '/api/upgrade/checkupdatecopy'],
            ['GET', '/api/upgrade/sqlupdate'],
            ['GET', '/admin/system/autoupdate'],
            ['GET', '/admin/system/checkautoupdate'],
        ] as [$method, $uri]) {
            $this->withSession(['ADMIN_ID' => 1])
                ->json($method, $uri)
                ->assertOk()
                ->assertJsonPath('status', 501);
        }
    }

    public function test_zjmf_install_command_initializes_admin_site_config_and_lock_file(): void
    {
        if (file_exists($this->lockFile)) {
            unlink($this->lockFile);
        }

        $this->createInstallerSchema();

        $exitCode = Artisan::call('zjmf:install', [
            '--admin' => 'rootadmin',
            '--password' => 'StrongPass123!',
            '--email' => 'ops@example.invalid',
            '--site-name' => 'Example Cloud',
            '--domain' => 'https://cloud.example.invalid/',
            '--skip-migrate' => true,
            '--no-interaction' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertFileExists($this->lockFile);
        $this->assertTrue(cmf_is_installed());

        $user = DB::table('user')->where('user_login', 'rootadmin')->first();
        $this->assertNotNull($user);
        $this->assertSame(1, (int) $user->user_type);
        $this->assertSame(1, (int) $user->user_status);
        $this->assertSame('ops@example.invalid', $user->user_email);
        $this->assertTrue(cmf_compare_password('StrongPass123!', $user->user_pass));

        $role = DB::table('role')->where('id', 1)->first();
        $this->assertSame('1,2', $role->auth_role);
        $this->assertDatabaseHas('role_user', ['role_id' => 1, 'user_id' => $user->id]);
        $this->assertDatabaseHas('ticket_department_admin', ['admin_id' => $user->id, 'dptid' => 1]);
        $this->assertDatabaseHas('configuration', ['setting' => 'company_name', 'value' => 'Example Cloud']);
        $this->assertDatabaseHas('configuration', ['setting' => 'domain', 'value' => 'https://cloud.example.invalid']);

        $siteInfo = cmf_get_option('site_info');
        $this->assertSame('Example Cloud', $siteInfo['company_name']);
        $this->assertSame('https://cloud.example.invalid', $siteInfo['domain']);

        // Refuses to re-run when install.lock already exists without --force.
        $secondExit = Artisan::call('zjmf:install', [
            '--admin' => 'secondadmin',
            '--password' => 'AnotherPass123!',
            '--skip-migrate' => true,
            '--no-interaction' => true,
        ]);
        $this->assertSame(1, $secondExit);
        $this->assertNull(DB::table('user')->where('user_login', 'secondadmin')->first());
    }

    #[DataProvider('partialInstallerSchemas')]
    public function test_zjmf_install_refuses_partial_schema_and_preserves_existing_data(
        string $prefix,
        string $tableName,
        bool $force
    ): void {
        if ($force) {
            file_put_contents($this->lockFile, 'existing installation');
        } elseif (file_exists($this->lockFile)) {
            unlink($this->lockFile);
        }

        DB::connection()->setTablePrefix($prefix);
        Schema::create($tableName, function (Blueprint $table) {
            $table->string('marker');
        });
        DB::table($tableName)->insert(['marker' => 'keep this row']);

        $this->artisan('zjmf:install', [
            '--force' => $force,
            '--password' => 'UnusedPassword123!',
            '--no-interaction' => true,
        ])
            ->expectsOutputToContain("Refusing to import baseline SQL: table '{$prefix}{$tableName}' already exists")
            ->assertFailed();

        $this->assertSame([$prefix . $tableName], Schema::getTableListing('main', schemaQualified: false));
        $this->assertSame('keep this row', DB::table($tableName)->value('marker'));
        if ($force) {
            $this->assertSame('existing installation', file_get_contents($this->lockFile));
        } else {
            $this->assertFileDoesNotExist($this->lockFile);
        }
    }

    public static function partialInstallerSchemas(): array
    {
        return [
            'only non-core table' => ['shd_', 'accounts', false],
            'configuration only with --force' => ['tenant_', 'configuration', true],
            'user only with no prefix' => ['', 'user', false],
        ];
    }

    private function createInstallerSchema(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->nullable();
            $table->integer('update_time')->nullable();
        });
        Schema::create('auth_rule', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->default('');
        });
        Schema::create('auth_access', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('role_id')->default(0);
            $table->string('rule_name')->default('');
            $table->string('type')->default('');
            $table->integer('rule_id')->nullable();
        });
        DB::table('auth_rule')->insert([
            ['id' => 1, 'name' => 'admin/index'],
            ['id' => 2, 'name' => 'admin/system'],
        ]);
        Schema::create('role', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id')->default(0);
            $table->integer('status')->default(1);
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
            $table->float('list_order')->default(0);
            $table->string('name')->default('');
            $table->string('remark')->default('');
            $table->text('auth_role')->nullable();
        });
        Schema::create('user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_type')->default(1);
            $table->integer('create_time')->default(0);
            $table->integer('last_login_time')->default(0);
            $table->integer('last_act_time')->default(0);
            $table->integer('user_status')->default(1);
            $table->string('user_login')->default('');
            $table->string('user_pass')->default('');
            $table->string('user_nickname')->default('');
            $table->string('user_email')->default('');
            $table->string('language')->default('CN');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('role_id')->default(0);
            $table->integer('user_id')->default(0);
        });
        Schema::create('ticket_department_admin', function (Blueprint $table) {
            $table->integer('admin_id');
            $table->integer('dptid');
        });
        Schema::create('option', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('autoload')->default(1);
            $table->string('option_name')->unique();
            $table->longText('option_value')->nullable();
        });
        Schema::create('user_token', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id')->default(0);
            $table->integer('expire_time')->default(0);
            $table->string('token')->default('');
            $table->string('device_type')->default('');
        });
    }
}
