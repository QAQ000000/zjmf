<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Services\System\RuntimeProcessStatus;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\FakeRuntimeProcessStatus;
use Tests\TestCase;

final class CronCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public static function environments(): array
    {
        return ['test environment' => ['testing'], 'normal environment' => ['local']];
    }

    #[DataProvider('environments')]
    public function test_normal_invocations_capture_before_dispatching_the_same_cron_path(string $environment): void
    {
        $this->app->instance('env', $environment);
        $this->configuration();
        $processes = new FakeRuntimeProcessStatus();
        $this->app->instance(RuntimeProcessStatus::class, $processes);
        $this->mock(Cron::class)->shouldReceive('execute')->once()->andReturnUsing(function ($input) use ($processes): int {
            $this->assertSame(1, $processes->captures);
            $this->assertNull($input->getOption('retry-daily-step'));
            return 0;
        });

        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame(1, $processes->captures);
    }

    public function test_capture_failure_is_reported_without_preventing_the_business_command(): void
    {
        $this->configuration();
        $failure = new RuntimeException('Synthetic process capture failure');
        $processes = new FakeRuntimeProcessStatus($failure);
        $this->app->instance(RuntimeProcessStatus::class, $processes);
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with($failure);
        $this->app->instance(ExceptionHandler::class, $handler);
        $this->mock(Cron::class)->shouldReceive('execute')->once()->andReturn(0);

        $this->artisan('zjmf:cron')->assertSuccessful();
        $this->assertSame(1, $processes->captures);
    }

    public function test_daily_retry_dispatches_the_named_step_without_capturing_processes(): void
    {
        $this->configuration();
        $processes = new FakeRuntimeProcessStatus();
        $this->app->instance(RuntimeProcessStatus::class, $processes);
        $this->mock(Cron::class)->shouldReceive('execute')->once()->andReturnUsing(function ($input): int {
            $this->assertSame('invoice', $input->getOption('retry-daily-step'));
            return 1;
        });

        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
        $this->assertSame(0, $processes->captures);
    }

    public function test_missing_configuration_skips_capture_and_business_dispatch(): void
    {
        $processes = new FakeRuntimeProcessStatus();
        $this->app->instance(RuntimeProcessStatus::class, $processes);
        $this->mock(Cron::class)->shouldNotReceive('execute');

        $this->artisan('zjmf:cron')->expectsOutput('Skipped zjmf:cron: configuration table not found.')->assertSuccessful();
        $this->artisan('zjmf:cron', ['--retry-daily-step' => 'invoice'])->assertExitCode(1);
        $this->assertSame(0, $processes->captures);
    }

    private function configuration(): void
    {
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
    }
}
