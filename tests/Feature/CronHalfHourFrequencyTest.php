<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\console\Output;

class CronHalfHourFrequencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        // The legacy defaults omit this marker, even when it exists in the DB.
        $defaults = config('cron_config');
        unset($defaults['last_halfhourcron_invocation_time']);
        config(['cron_config' => $defaults]);
    }

    public function test_recent_persisted_invocation_skips_all_half_hour_business_tasks(): void
    {
        $lastRun = time() - 60;
        DB::table('configuration')->insert([
            'setting' => 'last_halfhourcron_invocation_time', 'value' => (string) $lastRun,
        ]);
        $cron = new HalfHourCronProbe();

        $this->runConfiguredHalfHour($cron);

        $this->assertSame([], $cron->calls);
        $this->assertSame((string) $lastRun, DB::table('configuration')
            ->where('setting', 'last_halfhourcron_invocation_time')->value('value'));
    }

    public function test_due_invocation_runs_once_then_next_invocation_reads_the_saved_marker(): void
    {
        DB::table('configuration')->insert([
            'setting' => 'last_halfhourcron_invocation_time', 'value' => (string) (time() - 1800),
        ]);
        $cron = new HalfHourCronProbe();
        $before = time();

        $this->runConfiguredHalfHour($cron);

        $this->assertSame($this->expectedTasks(), $cron->calls);
        $saved = (int) DB::table('configuration')
            ->where('setting', 'last_halfhourcron_invocation_time')->value('value');
        $this->assertGreaterThanOrEqual($before, $saved);
        $this->assertLessThanOrEqual(time(), $saved);

        $this->runConfiguredHalfHour($cron);

        $this->assertSame($this->expectedTasks(), $cron->calls);
    }

    public function test_first_invocation_without_a_saved_marker_runs_and_creates_it(): void
    {
        $cron = new HalfHourCronProbe();

        $this->runConfiguredHalfHour($cron);

        $this->assertSame($this->expectedTasks(), $cron->calls);
        $this->assertGreaterThan(0, (int) DB::table('configuration')
            ->where('setting', 'last_halfhourcron_invocation_time')->value('value'));
        $this->runConfiguredHalfHour($cron);
        $this->assertSame($this->expectedTasks(), $cron->calls);
    }

    private function runConfiguredHalfHour(HalfHourCronProbe $cron): void
    {
        $config = (new \ReflectionMethod(Cron::class, 'getCronConfig'))->invoke($cron);
        $cron->halfHourCronJob($config, new Output(static function (string $message): void {}));
    }

    private function expectedTasks(): array
    {
        return ['flow', 'cloud-flow', 'usage', 'upstream-flow', 'host', 'module:FiveMinuteCron', 'contract', 'sync-products'];
    }
}

// Keep the real frequency/configuration logic while isolating every business side effect.
class HalfHourCronProbe extends Cron
{
    public array $calls = [];

    public function updateHostFlow() { $this->calls[] = 'flow'; }
    public function updateDcimCloudHostFlow() { $this->calls[] = 'cloud-flow'; }
    public function UsageUpdate() { $this->calls[] = 'usage'; }
    public function updateUpstreamBw() { $this->calls[] = 'upstream-flow'; }
    public function host($config) { $this->calls[] = 'host'; }
    public function moduleCron($type = 'FiveMinuteCron') { $this->calls[] = 'module:'.$type; }
    public function contractHostSuspended() { $this->calls[] = 'contract'; }
    public function syncUpstreamProductInfo() { $this->calls[] = 'sync-products'; }
}
