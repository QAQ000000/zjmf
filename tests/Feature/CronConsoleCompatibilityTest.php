<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CronController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Request as ThinkRequest;

class CronConsoleCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        foreach ([
            'cron_last_run_time' => (string) time(),
            'cron_last_run_time_over' => (string) time(),
            'cron_last_run_time_over_in' => (string) time(),
            'unrelated_setting' => 'preserved',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        // Read the real route/action/configuration without unrelated admin hooks.
        $controller = (new \ReflectionClass(CronController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(CronController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_display_commands_use_the_current_cli_artisan_and_legacy_queue_name(): void
    {
        $cron = $this->parseCommand('cron_command');
        $marketing = $this->parseCommand('marking_cron_command');
        $this->assertSame('zjmf:cron', $cron->getArgument('command'));
        $this->assertSame('queue:work', $marketing->getArgument('command'));
        $this->assertSame('SendActivationMarketing', $marketing->getOption('queue'));
        $this->assertSame('128', $marketing->getOption('memory'));
        $this->assertFalse($marketing->hasParameterOption('--daemon'));
    }

    public static function displayedCommands(): array
    {
        return [
            'scheduled business task' => ['cron_command', 'zjmf:cron'],
            'marketing queue worker' => ['marking_cron_command', 'queue:work'],
        ];
    }

    #[DataProvider('displayedCommands')]
    public function test_generated_commands_can_show_help_without_running_any_task(
        string $setting, string $command
    ): void {
        $this->parseCommand($setting);
        // --help is mandatory: Symfony handles it without invoking either handler.
        // Child processes also use an isolated database, cache, session and queue.
        $process = Process::fromShellCommandline(config($setting).' --help', base_path(), [
            'APP_ENV' => 'testing',
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/zjmf-help-config-'.getmypid().'.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 20);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertStringContainsString('Usage:', $process->getOutput());
        $this->assertStringContainsString($command, $process->getOutput());
        $this->assertSame('preserved', DB::table('configuration')
            ->where('setting', 'unrelated_setting')->value('value'));
    }

    public function test_cron_page_returns_the_migrated_commands_using_only_read_queries(): void
    {
        $before = $this->configurationRows();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/cron_page')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.cron_command', config('cron_command'))
                ->assertJsonPath('data.marking_cron_command', config('marking_cron_command'));
            $this->assertSame($before, $this->configurationRows());
            $this->assertNotEmpty(DB::getQueryLog());
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_cron_page_still_requires_an_authenticated_admin(): void
    {
        $before = $this->configurationRows();
        $this->getJson('/admin/cron_page?admin_id=1&uid=1')
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, $this->configurationRows());
    }

    private function parseCommand(string $setting): StringInput
    {
        $command = config($setting);
        $this->assertIsString($command);
        $input = new StringInput($command);
        $input->bind(new InputDefinition([
            new InputArgument('php', InputArgument::REQUIRED),
            new InputArgument('artisan', InputArgument::REQUIRED),
            new InputArgument('command', InputArgument::REQUIRED),
            new InputOption('queue', null, InputOption::VALUE_REQUIRED),
            new InputOption('memory', null, InputOption::VALUE_REQUIRED),
            new InputOption('tries', null, InputOption::VALUE_REQUIRED),
        ]));
        $input->validate();
        $php = $input->getArgument('php');
        $this->assertStringStartsWith('/', $php);
        $this->assertTrue(is_file($php) && is_executable($php));
        $this->assertSame(realpath(PHP_BINDIR.'/php'), realpath($php));
        $this->assertSame(base_path('artisan'), $input->getArgument('artisan'));
        $this->assertFileExists($input->getArgument('artisan'));
        return $input;
    }

    private function configurationRows(): array
    {
        return DB::table('configuration')->orderBy('setting')->get()->map(fn ($row) => (array) $row)->all();
    }
}
