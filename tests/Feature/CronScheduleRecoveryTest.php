<?php

namespace Tests\Feature;

use App\Services\System\RuntimeProcessStatus;
use App\Services\Cron\DailyCronStepState;
use app\admin\command\Cron;
use app\admin\lib\Backup;
use App\Services\Logic\DatabaseBackupFtp;
use App\Services\Logic\Email;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Support\FakeRuntimeProcessStatus;
use Tests\TestCase;

class CronScheduleRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RuntimeProcessStatus::class, new FakeRuntimeProcessStatus());
        if (getenv('ZJMF_TEST_MYSQL') === '1') {
            $this->assertIsolatedTestDatabase();
        } else {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }
        $this->assertSame('array', config('cache.default'));
        config(['app.timezone' => 'Asia/Shanghai']);
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->integer('bill_generation_date');
        });
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
    }

    public function test_daily_cron_recovers_the_same_day_and_uses_a_local_date_instead_of_a_24_hour_wait(): void
    {
        $this->setting('cron_day_start_time', '3');
        $this->setting('last_dailycron_invocation_time', $this->localTime('2026-11-27 23:30')->timestamp);
        $cron = $this->scheduledProbe();
        $cron->shouldReceive('invoice')->once();
        $cron->shouldReceive('ticket')->once();

        $this->travelTo($this->localTime('2026-11-28 02:59'));
        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame($this->localTime('2026-11-27 23:30')->timestamp, (int) configuration('last_dailycron_invocation_time'));

        $this->travelTo($this->localTime('2026-11-28 07:06'));
        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame($this->localTime('2026-11-28 07:06')->timestamp, (int) configuration('last_dailycron_invocation_time'));

        $this->travelTo($this->localTime('2026-11-28 22:00'));
        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame($this->localTime('2026-11-28 07:06')->timestamp, (int) configuration('last_dailycron_invocation_time'));
    }

    public function test_failed_daily_and_half_hour_steps_are_reported_and_later_steps_still_run(): void
    {
        $this->travelTo($this->localTime('2026-11-28 07:06'));
        $this->setting('cron_day_start_time', '3');
        Log::spy();
        $cron = $this->scheduledProbe();
        $cron->shouldReceive('invoice')->once()->andThrow(new \RuntimeException('Synthetic invoice failure'));
        $cron->shouldReceive('ticket')->once();
        $cron->shouldReceive('updateHostFlow')->once()->andThrow(new \RuntimeException('Synthetic traffic failure'));
        $cron->shouldReceive('syncUpstreamProductInfo')->once();

        $this->artisan('zjmf:cron')
            ->expectsOutput('自动任务失败步骤 daily:invoice, half-hour:updateHostFlow')
            ->assertExitCode(1);
        $this->assertSame(now()->timestamp, (int) configuration('last_dailycron_invocation_time'));
        $this->assertSame(now()->timestamp, (int) configuration('last_halfhourcron_invocation_time'));
        Log::shouldHaveReceived('error')->twice();

        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame(now()->timestamp, (int) configuration('last_hourlycron_invocation_time'));
    }

    public function test_lock_contention_leaves_invocation_markers_unchanged(): void
    {
        $lock = Cache::lock('zjmf:cron', 30);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('zjmf:cron')
                ->expectsOutput('跳过自动任务，已有任务正在运行')
                ->assertSuccessful();
            $this->assertDatabaseEmpty('configuration');
        } finally {
            $lock->release();
        }
    }

    public function test_only_the_named_failed_daily_step_can_be_retried_under_the_cron_lock(): void
    {
        $this->travelTo($this->localTime('2026-11-28 07:06'));
        $this->setting('cron_day_start_time', '3');
        $cron = $this->scheduledProbe();
        $cron->shouldReceive('invoice')->twice()->ordered()->andThrow(new \RuntimeException('Synthetic invoice failure'));
        $cron->shouldReceive('invoice')->once()->ordered();
        $cron->shouldReceive('ticket')->once();
        $state = app(DailyCronStepState::class);

        $this->artisan('zjmf:cron')->assertExitCode(1);
        $this->assertSame(['invoice'], $state->failedSteps());
        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame(['invoice'], $state->failedSteps());

        foreach (['ticket', '', 'unknown'] as $step) {
            $this->artisan('zjmf:cron', ['--retry-daily-step' => $step])->assertExitCode(1);
        }
        $lock = Cache::lock('zjmf:cron', 30);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
        } finally {
            $lock->release();
        }

        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
        $this->assertSame(['invoice'], $state->failedSteps());
        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertSuccessful();
        $this->assertSame([], $state->failedSteps());
        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
    }

    public function test_daily_retry_refuses_interrupted_steps_and_previous_day_failures(): void
    {
        $this->travelTo($this->localTime('2026-11-28 22:00'));
        $state = app(DailyCronStepState::class);
        $state->write('2026-11-28', ['invoice' => 'running', 'ticket' => 'failed']);
        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
        $this->assertSame(['ticket'], $state->failedSteps());

        $this->travelTo($this->localTime('2026-11-29 00:01'));
        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'ticket'])->assertExitCode(1);
        $this->assertSame([], $state->failedSteps());
    }

    public function test_daily_cron_resumes_only_steps_that_never_started(): void
    {
        $date = '2026-11-28';
        $started = $this->localTime($date.' 07:06')->timestamp;
        $this->travelTo($this->localTime($date.' 08:07'));
        $state = app(DailyCronStepState::class);
        $state->start($date, $started);
        $state->write($date, ['invoice' => 'succeeded', 'bot-reminders' => 'failed', 'ticket' => 'running']);
        $cron = $this->scheduledProbe();
        $cron->shouldNotReceive('invoice');
        $cron->shouldNotReceive('ticket');
        $cron->shouldReceive('dcimFlowCls')->once();

        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->artisan('zjmf:cron')->assertSuccessful();

        $this->assertSame($started, (int) configuration('last_dailycron_invocation_time'));
        $this->assertSame('succeeded', $state->read($date)['invoice']);
        $this->assertSame('running', $state->read($date)['ticket']);
        $this->assertSame('succeeded', $state->read($date)['dcimFlowCls']);
        $this->assertSame(['bot-reminders'], $state->failedSteps());
    }

    public function test_same_day_legacy_marker_without_step_state_prevents_duplicate_execution(): void
    {
        $this->travelTo($this->localTime('2026-11-28 08:07'));
        $this->setting('last_dailycron_invocation_time', $this->localTime('2026-11-28 07:06')->timestamp);
        $cron = $this->scheduledProbe();
        $cron->shouldNotReceive('invoice');
        $cron->shouldNotReceive('ticket');

        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertNull(app(DailyCronStepState::class)->read('2026-11-28'));
    }

    public function test_dcim_initialization_is_independent_of_the_hot_order_marker_and_retries_on_failure(): void
    {
        $this->setting('get_hot_order_only_once', '1');
        $this->setting('update_dcim_only_once', '0');
        Log::spy();
        $cron = Mockery::mock(Cron::class)->makePartial();
        $cron->shouldReceive('updateDcim')->once()->ordered()->andThrow(new \RuntimeException('Synthetic DCIM failure'));
        $cron->shouldReceive('updateDcim')->once()->ordered();

        $cron->onlyOnce();
        $this->assertSame(0, (int) configuration('update_dcim_only_once'));
        $cron->onlyOnce();
        $cron->onlyOnce();

        $this->assertSame(1, (int) configuration('update_dcim_only_once'));
        $this->assertSame(1, (int) configuration('get_hot_order_only_once'));
        Log::shouldHaveReceived('error')->once()->with('ZJMF cron step failed', Mockery::on(
            static fn (array $context): bool => $context['step'] === 'only-once:update_dcim_only_once',
        ));
    }

    public function test_daily_backup_retries_only_the_failed_destination_without_regenerating_the_archive(): void
    {
        $this->setting('cron_day_start_time', '3');
        $settings = [
            'daily_ftp_backup_status' => '1', 'ftp_backup_hostname' => 'backup.example.invalid',
            'ftp_backup_port' => '2121', 'ftp_backup_username' => 'fixture', 'ftp_backup_password' => cmf_encrypt('fixture-password'),
            'ftp_backup_destination' => '/daily', 'ftp_secure_mode' => '1', 'ftp_passive_mode' => '1',
            'daily_email_backup_status' => '1', 'daily_email_backup' => 'ops@example.invalid',
        ];
        foreach ($settings as $name => $value) {
            $this->setting($name, $value);
        }

        $archive = tempnam(sys_get_temp_dir(), 'zjmf-daily-backup-');
        $filename = 'backup_20261128070600_123456789abc.zip';
        try {
            $backup = $this->mock(Backup::class);
            $backup->shouldReceive('backupAll')->once()->andReturn($filename);
            $backup->shouldReceive('pathTo')->with($filename)->andReturn($archive);
            $this->mock(DatabaseBackupFtp::class)->shouldReceive('upload')->once()
                ->withArgs(static fn (array $config, string $password, string $path, string $name): bool =>
                    $config['ftp_backup_username'] === 'fixture' && $config['ftp_secure_mode'] === '1'
                    && $config['ftp_passive_mode'] === '1' && $config['ftp_backup_destination'] === '/daily'
                    && $password === 'fixture-password' && $path === $archive && $name === $filename);
            $this->mock(Email::class)->shouldReceive('sendEmailDirct')->twice()
                ->with('ops@example.invalid', '数据库备份', Mockery::type('string'), $archive.'^'.$filename)
                ->andReturn(['status' => 'error'], ['status' => 'success']);
            $cron = $this->scheduledProbe();
            $cron->shouldReceive('invoice')->once();
            $cron->shouldReceive('ticket')->once();

            $this->travelTo($this->localTime('2026-11-28 02:59'));
            $this->artisan('zjmf:cron')->assertSuccessful();
            $this->travelTo($this->localTime('2026-11-28 07:06'));
            $this->artisan('zjmf:cron')->expectsOutput('自动任务失败步骤 database-backup')->assertExitCode(1);
            $this->artisan('zjmf:cron')->assertSuccessful();

            $this->travelTo($this->localTime('2026-11-28 08:06'));
            $this->artisan('zjmf:cron')->assertSuccessful();
            $this->artisan('zjmf:cron')->assertSuccessful();
            $this->assertSame($this->localTime('2026-11-28 07:06')->timestamp, (int) configuration('last_dailycron_invocation_time'));
        } finally {
            unlink($archive);
        }
    }

    public function test_log_cleanup_prunes_only_expired_laravel_archives(): void
    {
        $storage = sys_get_temp_dir().'/zjmf-cron-logs-'.bin2hex(random_bytes(8));
        $originalStorage = storage_path();
        File::ensureDirectoryExists($storage.'/logs');
        $this->app->useStoragePath($storage);
        try {
            $this->travelTo($this->localTime('2026-11-28 07:06'));
            $this->setting('deletelogtime', 7);
            $oldTime = $this->localTime('2026-11-18 10:00')->timestamp;
            $preserved = [
                'laravel.log', 'cron.log', 'unrelated-2026-11-11.log', 'laravel-2021-02-29.log',
                'laravel-2026-11-02.log', 'laravel-2026-11-21.log',
            ];
            foreach (['laravel-2026-11-18.log', ...$preserved] as $name) {
                File::put(storage_path('logs/'.$name), $name);
                touch(storage_path('logs/'.$name), $oldTime);
            }
            File::put(storage_path('logs/laravel-2026-11-03.log'), 'recently written');
            touch(storage_path('logs/laravel-2026-11-03.log'), now()->timestamp);
            File::put($storage.'/outside.log', 'unrelated symlink target');
            symlink($storage.'/outside.log', storage_path('logs/laravel-2026-11-04.log'));
            config(['logging.channels.single.path' => storage_path('logs/laravel-2026-11-02.log')]);

            (new Cron())->deleteLogs();

            $this->assertFileDoesNotExist(storage_path('logs/laravel-2026-11-18.log'));
            foreach ([...$preserved, 'laravel-2026-11-03.log', 'laravel-2026-11-04.log'] as $name) {
                $this->assertFileExists(storage_path('logs/'.$name));
            }
            $this->assertFileExists($storage.'/outside.log');
            $this->assertNotNull(configuration('lastdeletelogtime'));
        } finally {
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($storage);
        }
    }

    private function scheduledProbe(): Cron
    {
        $cron = Mockery::mock(Cron::class)->makePartial();
        foreach ([
            'dcimFlowCls', 'dcimCloudFlowCls', 'order', 'unCertifi', 'updateCommission', 'cancellations',
            'moduleCron', 'deleteLogs', 'creditLimitInvoice', 'creditLimit', 'updateHostFlow',
            'updateDcimCloudHostFlow', 'UsageUpdate', 'updateUpstreamBw', 'host', 'contractHostSuspended',
            'syncUpstreamProductInfo', 'fiveMinuteCronJob', 'onlyOnce',
        ] as $method) {
            $cron->shouldReceive($method)->byDefault();
        }
        $this->app->instance(Cron::class, $cron);

        return $cron;
    }

    private function setting(string $name, string|int $value): void
    {
        DB::table('configuration')->insert(['setting' => $name, 'value' => $value]);
    }

    private function localTime(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Asia/Shanghai');
    }
}
