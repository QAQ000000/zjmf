<?php

namespace Tests\Feature;

use app\admin\lib\Backup;
use App\Http\Controllers\Admin\SystemController;
use App\Services\Logic\DatabaseBackupFtp;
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
            $table->unsignedInteger('create_time')->default(0);
            $table->unsignedInteger('update_time')->default(0);
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_session']);
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('synthetic-admin');
            $table->unsignedInteger('last_login_time')->default(0);
            $table->unsignedInteger('last_act_time')->default(0);
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1, 'last_login_time' => time()]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        Schema::create('role_user', static function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', static function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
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

    public function test_ftp_settings_return_the_username_and_probe_with_the_saved_password(): void
    {
        $password = 'synthetic-backup-password';
        updateConfiguration('ftp_backup_password', cmf_encrypt($password));
        updateConfiguration('ftp_backup_username', 'saved-user');
        $mask = str_repeat('*', strlen($password));
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->getJson('/admin/database_backup')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.config_data.ftp_backup_username', 'saved-user')
            ->assertJsonPath('data.config_data.ftp_backup_password', $mask);

        $options = [
            'ftp_backup_hostname' => 'backup.example.invalid', 'ftp_backup_port' => '2121',
            'ftp_backup_username' => 'next-user', 'ftp_backup_destination' => '/daily',
            'ftp_secure_mode' => '1', 'ftp_passive_mode' => '1',
        ];
        $probe = $this->mock(DatabaseBackupFtp::class);
        $probe->shouldReceive('probe')->with($options, $password)->once()->andThrow(new \RuntimeException('FTP服务器登录失败'));
        $probe->shouldReceive('probe')->with($options, $password)->once();

        $this->postJson('/admin/backup_ftp', $options + ['ftp_backup_password' => $mask, 'type' => 'save'])
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame('saved-user', configuration('ftp_backup_username'));
        $this->postJson('/admin/backup_ftp', $options + ['ftp_backup_password' => $mask, 'type' => 'save'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('next-user', configuration('ftp_backup_username'));
        $this->assertSame($password, cmf_decrypt(configuration('ftp_backup_password')));
        $this->assertEquals(1, configuration('daily_ftp_backup_status'));
    }
}
