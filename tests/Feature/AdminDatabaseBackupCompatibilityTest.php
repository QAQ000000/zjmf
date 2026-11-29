<?php

namespace Tests\Feature;

use app\admin\lib\Backup;
use App\Http\Controllers\Admin\SystemController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class AdminDatabaseBackupCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_session']);
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('synthetic-admin');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr', 'port'] as $field) {
                $table->text($field)->nullable();
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->id();
            $table->string('sessionid');
        });
        // Keep the real route and auth middleware with an isolated controller fixture.
        $controller = (new \ReflectionClass(SystemController::class))->newInstanceWithoutConstructor();
        $controller->lang = get_system_langs();
        $this->app->instance(SystemController::class, $controller);
    }

    public function test_both_backup_routes_send_the_zip_with_laravel_download_headers(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-backup-response-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($directory, 0700);
        try {
            $filename = 'backup_synthetic.zip';
            $path = $directory.'/'.$filename;
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path, ZipArchive::CREATE));
            $this->assertTrue($zip->addFromString('backup_synthetic.sql', 'SELECT 1;'));
            $this->assertTrue($zip->close());
            $backup = $this->mock(Backup::class);
            $backup->shouldReceive('backupAll')->twice()->andReturn($filename);
            $backup->shouldReceive('pathTo')->with($filename)->andReturn($path);

            foreach (['down_data_backup', 'downdatabackup'] as $route) {
                $this->withSession(['ADMIN_ID' => 1])->post('/admin/system/'.$route)
                    ->assertOk()->assertDownload($filename)
                    ->assertHeader('File_name', $filename)
                    ->assertHeader('Access-Control-Expose-Headers', 'Content-Disposition, File_name');
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_backup_failure_returns_json_instead_of_a_partial_download(): void
    {
        $this->mock(Backup::class)
            ->shouldReceive('backupAll')->once()->andThrow(new \RuntimeException('Synthetic internal detail'));

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/system/downdatabackup')
            ->assertOk()->assertJsonPath('status', '406')->assertJsonPath('msg', '备份数据库失败');
    }
}
