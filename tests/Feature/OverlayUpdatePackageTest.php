<?php

namespace Tests\Feature;

use Closure;
use App\Services\Deployment\OverlayUpdateBlocked;
use App\Services\Deployment\OverlayUpdateJournal;
use App\Services\Deployment\OverlayUpdatePackage;
use App\Services\Deployment\OverlayUpdateRunner;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class OverlayUpdatePackageTest extends TestCase
{
    private const TOKEN = 'overlay-update-csrf-token';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installSchema();
        $this->root = sys_get_temp_dir().'/zjmf-overlay-update-'.bin2hex(random_bytes(8));
        $this->copyReleaseFiles();
        mkdir($this->root.'/update', 0700, true);
        mkdir($this->root.'/vendor', 0700, true);
        file_put_contents($this->root.'/vendor/autoload.php', '<?php');
        $this->writeManifest();
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            $this->removeTree($this->root);
        }
        parent::tearDown();
    }

    public function test_update_routes_use_web_csrf_and_admin_middleware(): void
    {
        $get = Route::getRoutes()->match(Request::create('/update', 'GET'));
        $post = Route::getRoutes()->match(Request::create('/update', 'POST'));

        $this->assertSame(\App\Http\Controllers\UpdateController::class.'@index', $get->getActionName());
        $this->assertSame(\App\Http\Controllers\UpdateController::class.'@apply', $post->getActionName());
        foreach ([$get, $post] as $route) {
            $this->assertContains('web', $route->middleware());
            $this->assertContains('cross.domain', $route->middleware());
            $this->assertContains('admin.check', $route->middleware());
        }
    }

    public function test_public_request_cannot_open_update_page_or_post(): void
    {
        $this->app->instance('env', 'local');
        $this->getJson('/update')->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/update', ['writers_paused' => '1'])->assertStatus(419);
    }

    public function test_non_super_admin_cannot_open_the_updater(): void
    {
        $this->withSession(['ADMIN_ID' => 2])->get('/update')->assertForbidden();
    }

    public function test_super_admin_can_reach_update_page_while_site_is_in_maintenance(): void
    {
        $events = [];
        $maintenance = new ArrayMaintenanceMode();
        $maintenance->activate(['time' => time(), 'retry' => 60]);
        $this->app->instance(MaintenanceMode::class, $maintenance);
        $this->app->instance(OverlayUpdateRunner::class, $this->runner($events, maintenance: $maintenance));

        $this->withSession(['ADMIN_ID' => 1])->get('/update')->assertOk()->assertSee('更新预检通过');
    }

    public function test_post_requires_real_csrf_token_and_super_admin_then_executes_the_fixture(): void
    {
        $this->app->instance('env', 'local');
        $events = [];
        $this->app->instance(OverlayUpdateRunner::class, $this->runner($events));
        $payload = ['writers_paused' => '1', 'release' => 'fixture-release-1'];

        $this->withSession(['ADMIN_ID' => 1, '_token' => self::TOKEN])
            ->post('/update', $payload)->assertStatus(419);
        $this->assertFileExists($this->root.'/update/manifest.json');

        $this->withSession(['ADMIN_ID' => 1, '_token' => self::TOKEN])
            ->post('/update', $payload, ['X-CSRF-TOKEN' => self::TOKEN, 'Sec-Fetch-Site' => 'same-origin'])
            ->assertOk()->assertSee('更新完成');
        $this->assertSame(['business:down', 'migrations:down'], $events);
        $this->assertDirectoryDoesNotExist($this->root.'/update');
    }

    public function test_package_requires_fixed_manifest_and_refuses_extra_files(): void
    {
        $package = new OverlayUpdatePackage($this->root);
        $this->assertSame('fixture-release-1', $package->inspect()['release']);

        file_put_contents($this->root.'/update/run.php', '<?php');
        try {
            $package->inspect();
            $this->fail('The package must not contain executable or extra files.');
        } catch (OverlayUpdateBlocked) {
            $this->assertFileExists($this->root.'/update/manifest.json');
            $this->assertFileExists($this->root.'/update/run.php');
        }
    }

    public function test_package_refuses_symlinks_invalid_json_and_source_fingerprint_mismatch(): void
    {
        $outside = sys_get_temp_dir().'/zjmf-overlay-outside-'.bin2hex(random_bytes(6));
        mkdir($outside, 0700, true);
        file_put_contents($outside.'/manifest.json', '{"format":1,"release":"fixture"}');
        $original = $this->root.'/update-saved';
        rename($this->root.'/update', $original);
        if (@symlink($outside, $this->root.'/update')) {
            try {
                (new OverlayUpdatePackage($this->root))->inspect();
                $this->fail('A symlinked update directory must be rejected.');
            } catch (OverlayUpdateBlocked) {
                $this->assertFileExists($outside.'/manifest.json');
            } finally {
                unlink($this->root.'/update');
                rename($original, $this->root.'/update');
            }
        } else {
            rename($original, $this->root.'/update');
        }
        $this->removeTree($outside);

        file_put_contents($this->root.'/update/manifest.json', '{invalid');
        try {
            (new OverlayUpdatePackage($this->root))->inspect();
            $this->fail('Malformed JSON must be rejected.');
        } catch (OverlayUpdateBlocked) {
            $this->assertFileExists($this->root.'/update/manifest.json');
        }
        $this->writeManifest();
        file_put_contents($this->root.'/routes/web.php', '<?php // stale overlay');
        $this->expectException(OverlayUpdateBlocked::class);
        (new OverlayUpdatePackage($this->root))->inspect();
    }

    public function test_confirmation_and_preflight_are_required_before_maintenance_or_database_work(): void
    {
        $events = [];
        $runner = $this->runner($events);
        try {
            $runner->apply(false);
            $this->fail('Updater must require confirmation.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame([], $events);
            $this->assertFileExists($this->root.'/update/manifest.json');
        }
        $blocked = $this->runner($events, preflightFails: true);
        try {
            $blocked->apply(true);
            $this->fail('Failed preflight must stop before maintenance.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame([], $events);
            $this->assertFalse(app(MaintenanceMode::class)->active());
            $this->assertFileDoesNotExist($this->root.'/storage/framework/overlay-update-state.json');
        }
    }

    public function test_success_runs_database_then_migrations_and_removes_only_update_directory(): void
    {
        $events = [];
        $runner = $this->runner($events);
        file_put_contents($this->root.'/keep.php', '<?php');

        $result = $runner->apply(true);

        $this->assertSame(['business:down', 'migrations:down'], $events);
        $this->assertSame('completed', $result['status']);
        $this->assertFalse($result['maintenance_active']);
        $this->assertTrue($result['update_directory_removed']);
        $this->assertDirectoryDoesNotExist($this->root.'/update');
        $this->assertFileExists($this->root.'/keep.php');
        $this->assertFileDoesNotExist($this->root.'/storage/framework/overlay-update-state.json');
    }

    public function test_preexisting_maintenance_stays_active_after_successful_update(): void
    {
        $events = [];
        $maintenance = new ArrayMaintenanceMode();
        $maintenance->activate(['time' => time(), 'retry' => 60]);
        $runner = $this->runner($events, maintenance: $maintenance);

        $result = $runner->apply(true);

        $this->assertSame(['business:down', 'migrations:down'], $events);
        $this->assertTrue($result['maintenance_active']);
        $this->assertTrue($maintenance->active());
        $this->assertFalse($runner->available());
    }

    public function test_business_upgrade_failure_preserves_maintenance_marker_and_database_phase(): void
    {
        $events = [];
        $runner = $this->runner($events, businessFails: true);
        try {
            $runner->apply(true);
            $this->fail('A failed business upgrade must not consume the release.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame(['business:down'], $events);
            $this->assertTrue(app(MaintenanceMode::class)->active());
        }
        $this->assertSame('business', json_decode(file_get_contents($this->root.'/storage/framework/overlay-update-state.json'), true)['phase']);
        $this->assertFileExists($this->root.'/update/manifest.json');
    }

    public function test_migration_failure_keeps_maintenance_and_retry_skips_completed_business_stage(): void
    {
        $events = [];
        $runner = $this->runner($events, migrationResult: 1);
        try {
            $runner->apply(true);
            $this->fail('A failed migration must not consume the package.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame(['business:down', 'migrations:down'], $events);
            $this->assertTrue(app(MaintenanceMode::class)->active());
        }
        $state = json_decode(file_get_contents($this->root.'/storage/framework/overlay-update-state.json'), true);
        $this->assertSame('migrations', $state['phase']);
        $this->assertSame('/private/fixture/manifest.json', $state['backup_manifest']);

        $events = [];
        $retry = $this->runner($events);
        $retry->apply(true);
        $this->assertSame(['migrations:down'], $events);
        $this->assertFalse(app(MaintenanceMode::class)->active());
    }

    public function test_cleanup_failure_can_be_resumed_without_rerunning_database_steps(): void
    {
        $events = [];
        $runner = $this->runner($events, addExtraFileAfterMigrations: true);
        try {
            $runner->apply(true);
            $this->fail('Cleanup must refuse unrelated update files.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame(['business:down', 'migrations:down'], $events);
            $this->assertTrue(app(MaintenanceMode::class)->active());
        }
        $this->assertSame('cleanup', json_decode(file_get_contents($this->root.'/storage/framework/overlay-update-state.json'), true)['phase']);
        unlink($this->root.'/update/extra.txt');

        $events = [];
        $this->runner($events)->apply(true);
        $this->assertSame([], $events);
        $this->assertDirectoryDoesNotExist($this->root.'/update');
        $this->assertFalse(app(MaintenanceMode::class)->active());
    }

    public function test_successful_update_cannot_be_replayed_after_marker_removal(): void
    {
        $events = [];
        $runner = $this->runner($events);
        $runner->apply(true);
        $events = [];

        try {
            $runner->apply(true);
            $this->fail('A consumed update marker must not be replayed.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame([], $events);
        }
    }

    public function test_update_lock_prevents_two_concurrent_requests(): void
    {
        $events = [];
        $journal = new OverlayUpdateJournal($this->root.'/storage/framework');
        $held = $journal->lock();
        try {
            $this->runner($events)->apply(true);
            $this->fail('The updater must reject a concurrent run.');
        } catch (OverlayUpdateBlocked) {
            $this->assertSame([], $events);
        } finally {
            flock($held, LOCK_UN);
            fclose($held);
        }
    }

    public function test_shared_lock_is_acquired_before_database_phases(): void
    {
        $events = [];
        $this->runner($events, databaseLock: static function () use (&$events): void {
            $events[] = 'shared-database-lock';
        })->apply(true);

        $this->assertSame(['shared-database-lock', 'business:down', 'migrations:down'], $events);
    }

    private function runner(
        array &$events,
        int $migrationResult = 0,
        bool $preflightFails = false,
        bool $businessFails = false,
        bool $addExtraFileAfterMigrations = false,
        ?ArrayMaintenanceMode $maintenance = null,
        ?Closure $databaseLock = null,
    ): OverlayUpdateRunner {
        $maintenance ??= new ArrayMaintenanceMode();
        $databaseLock ??= static function (): void {};
        $this->app->instance(MaintenanceMode::class, $maintenance);

        return new OverlayUpdateRunner(
            new OverlayUpdatePackage($this->root),
            new OverlayUpdateJournal($this->root.'/storage/framework'),
            $maintenance,
            static function () use ($preflightFails): void {
                if ($preflightFails) {
                    throw new OverlayUpdateBlocked('fixture preflight failure');
                }
            },
            static fn (): array => ['completed' => true],
            static function () use (&$events, $maintenance, $businessFails): array {
                $events[] = 'business:'.($maintenance->active() ? 'down' : 'up');
                if ($businessFails) {
                    throw new OverlayUpdateBlocked('fixture business failure');
                }
                return ['status' => 'completed', 'backup_manifest' => '/private/fixture/manifest.json'];
            },
            function () use (&$events, $maintenance, $migrationResult, $addExtraFileAfterMigrations): int {
                $events[] = 'migrations:'.($maintenance->active() ? 'down' : 'up');
                if ($addExtraFileAfterMigrations) {
                    file_put_contents($this->root.'/update/extra.txt', 'not safe to delete');
                }
                return $migrationResult;
            },
            $databaseLock,
        );
    }

    private function installSchema(): void
    {
        Schema::create('options', static function (Blueprint $table): void { $table->id(); });
        Schema::create('user', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('user_status')->default(1);
        });
        DB::table('user')->insert([['id' => 1, 'user_status' => 1], ['id' => 2, 'user_status' => 1]]);
        Schema::create('role', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('status')->default(1);
        });
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        Schema::create('role_user', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
        });
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
    }

    private function copyReleaseFiles(): void
    {
        foreach (OverlayUpdatePackage::SOURCE_FILES as $path) {
            $destination = $this->root.'/'.$path;
            mkdir(dirname($destination), 0700, true);
            $this->assertTrue(copy(base_path($path), $destination), 'Unable to copy release fixture: '.$path);
        }
        foreach (glob(base_path('database/migrations/*_*.php')) ?: [] as $source) {
            $destination = $this->root.'/database/migrations/'.basename($source);
            mkdir(dirname($destination), 0700, true);
            $this->assertTrue(copy($source, $destination));
        }
    }

    private function writeManifest(): void
    {
        $package = new OverlayUpdatePackage($this->root);
        file_put_contents($this->root.'/update/manifest.json', json_encode([
            'format' => 1, 'release' => 'fixture-release-1', 'build_sha256' => $package->fingerprint(),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n");
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
            return;
        }
        foreach (new \FilesystemIterator($path) as $entry) {
            $this->removeTree($entry->getPathname());
        }
        rmdir($path);
    }
}
