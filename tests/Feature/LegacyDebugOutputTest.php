<?php

namespace Tests\Feature;

use App\Services\Admin\Suppliers\ManualResourceManager;
use App\Services\Admin\Suppliers\ManualSupplierRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Exception;
use think\Request;

final class LegacyDebugOutputTest extends TestCase
{
    use ProductEditDatabase;

    public static function supplierActions(): array
    {
        return [
            [ManualSupplierRegistry::class, 'index', []],
            [ManualSupplierRegistry::class, 'addPost', [[]]],
            [ManualSupplierRegistry::class, 'editupPost', [[]]],
            [ManualResourceManager::class, 'upperIndex', [[], []]],
            [ManualResourceManager::class, 'addUpperPost', [[]]],
            [ManualResourceManager::class, 'editUpperPost', [[]]],
        ];
    }

    #[DataProvider('supplierActions')]
    public function test_supplier_actions_report_caught_exceptions_without_writing_to_output(
        string $service,
        string $action,
        array $arguments,
    ): void {
        Exceptions::fake();
        $exception = new Exception('supplier fixture failure');
        $request = Mockery::mock(Request::class);
        $request->shouldReceive('param')->once()->andThrow($exception);
        $this->expectOutputString('');

        $this->assertNull((new $service)->{$action}($request, ...$arguments));
        Exceptions::assertReported(static fn (Exception $reported): bool => $reported === $exception);
    }

    public function test_ticket_auto_reply_rolls_back_without_writing_exception_output(): void
    {
        $this->createProductEditTables(['ticket', 'ticket_department', 'ticket_reply']);
        DB::table('ticket_department')->insert(['id' => 4, 'is_open_auto_reply' => 1, 'minutes' => 0]);
        DB::table('ticket')->insert(['id' => 5, 'uid' => 7, 'dptid' => 4, 'create_time' => 1, 'is_auto_reply' => 0]);
        $this->rejectDatabaseWrite('reject_auto_reply_flag', 'UPDATE OF is_auto_reply', 'ticket', 'ticket fixture failure');
        Exceptions::fake();
        $this->expectOutputString('');

        autoTicket(7);

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseCount('ticket_reply', 0);
        $this->assertDatabaseHas('ticket', ['id' => 5, 'is_auto_reply' => 0]);
        Exceptions::assertReportedCount(1);
    }

    public function test_disabled_configuration_helper_exits_without_printing_config_values(): void
    {
        $script = <<<'PHP'
            require 'app/Support/LegacyFunctions/Common/Configuration.php';
            echo 'before';
            editConfig('unused.php', ['fixture_setting'], ['fixture_value']);
            echo 'after';
            PHP;
        $process = new Process([getenv('APP_PHP') ?: PHP_BINARY, '-d', 'opcache.enable_cli=0', '-r', $script], base_path());

        $this->assertSame('before', $process->mustRun()->getOutput());
        $this->assertSame('', $process->getErrorOutput());
    }

    public function test_disabled_demo_action_returns_without_dumping_request_data(): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $controller = (new ReflectionClass(App\Http\Controllers\Home\DemoController::class))->newInstanceWithoutConstructor();
            $request = new class extends think\Request {
                public function __construct() {}

                public function param(string|array $name = '', mixed $default = null, string|array|null $filter = null): mixed
                {
                    throw new LogicException('Demo action must not read parameters');
                }
            };
            $controller->dd($request);
            echo 'returned';
            PHP;
        $process = new Process([getenv('APP_PHP') ?: PHP_BINARY, '-d', 'opcache.enable_cli=0', '-r', $script], base_path());

        $this->assertSame('returned', $process->mustRun()->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $this->assertSame('demo', $this->app['router']->getRoutes()->match(
            \Illuminate\Http\Request::create('/demo/1'),
        )->getActionMethod());
    }
}
