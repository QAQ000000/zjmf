<?php

namespace Tests\Feature;

use App\Services\Cron\CronTaskContext;
use App\Services\Cron\ModuleTasks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CronModuleTasksTest extends TestCase
{
    use ProductEditDatabase;

    public function test_nokvm_query_runs_and_module_failures_do_not_skip_remaining_modules(): void
    {
        $this->createProductEditTables(['servers', 'host', 'products', 'server_groups', 'customfields', 'customfieldsvalues']);
        $tasks = new ModuleTasks(new CronTaskContext(static fn () => null));
        DB::table('servers')->insert(['type' => 'nokvm', 'server_type' => 'normal']);
        DB::enableQueryLog();
        $tasks->moduleCron();
        $this->assertStringContainsString('nextduedate>?', DB::getQueryLog()[1]['query']);

        $root = sys_get_temp_dir().'/cron-modules-'.bin2hex(random_bytes(6));
        config(['zjmf.paths.plugins' => $root]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
        foreach (['badfixture' => 'throw new Error("broken");', 'goodfixture' => 'touch(__DIR__."/ran");'] as $name => $body) {
            $dir = "$root/servers/$name";
            File::ensureDirectoryExists($dir);
            File::put("$dir/$name.php", "<?php function {$name}_DailyCron() { $body }");
            DB::table('servers')->insert(['type' => $name, 'server_type' => 'normal']);
        }
        try {
            $tasks->moduleCron('DailyCron');
            $this->fail('The cron step must report failed modules.');
        } catch (\RuntimeException $error) {
            $this->assertSame('DailyCron failed: badfixture', $error->getMessage());
            $this->assertSame('broken', $error->getPrevious()->getMessage());
        }
        $this->assertFileExists("$root/servers/goodfixture/ran");
    }
}
