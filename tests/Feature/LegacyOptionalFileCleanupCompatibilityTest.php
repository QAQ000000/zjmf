<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigServersController;
use App\Http\Controllers\Admin\EmailTemplateController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LegacyOptionalFileCleanupCompatibilityTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        require_once __DIR__.'/../Fixtures/optional_file_cleanup_effects.php';
        $this->directory = sys_get_temp_dir().'/zjmf-optional-cleanup-'.bin2hex(random_bytes(6));
        foreach (['servers', 'emails', 'old-email-path'] as $folder) {
            mkdir($this->directory.'/'.$folder, 0700, true);
            file_put_contents($this->directory.'/'.$folder.'/unrelated.txt', 'Keep unrelated file');
        }
        config(['servers' => $this->directory.'/servers/', 'email_attachments' => $this->directory.'/emails/']);
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);

        $servers = $this->controller(ConfigServersController::class);
        (new \ReflectionProperty(ConfigServersController::class, 'imageaddress'))->setValue($servers, config('servers'));
        $this->app->instance(ConfigServersController::class, $servers);
        $emails = $this->controller(EmailTemplateController::class);
        (new \ReflectionProperty(EmailTemplateController::class, 'attachment_path'))->setValue($emails, config('email_attachments'));
        $this->app->instance(EmailTemplateController::class, $emails);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public static function optionalFiles(): array
    {
        return ['empty filename' => ['', false], 'missing file' => ['missing.png', false], 'existing file' => ['old.png', true]];
    }

    #[DataProvider('optionalFiles')]
    public function test_deleting_a_server_handles_empty_missing_and_existing_icons(string $filename, bool $exists): void
    {
        $this->insertServer($filename);
        if ($exists) {
            file_put_contents(config('servers').$filename, 'Old server icon');
        }

        $this->withSession(['ADMIN_ID' => 1])->deleteJson('/admin/delete_servers/71')
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(0, DB::table('servers')->count());
        $this->assertDirectoryExists(config('servers'));
        $this->assertFileExists(config('servers').'unrelated.txt');
        if ($filename !== '') {
            $this->assertFileDoesNotExist(config('servers').$filename);
        }
    }

    public static function editedIcons(): array
    {
        return [
            'empty old icon' => ['', '', '', false],
            'unchanged missing icon' => ['missing.png', 'missing.png', 'missing.png', false],
            'unchanged existing icon' => ['old.png', 'old.png', 'old.png', true],
            'omitted icon' => ['old.png', null, 'old.png', true],
            'replace icon' => ['old.png', 'new.png', 'new.png', true],
            'decoded moved filename' => ['old.png', 'new&amp;icon.png', 'new&icon.png', true],
            'remove icon' => ['old.png', '', '', true],
        ];
    }

    #[DataProvider('editedIcons')]
    public function test_other_server_changes_preserve_current_icons_and_replacements_remove_only_the_previous_file(
        string $old, ?string $posted, string $expected, bool $oldExists
    ): void {
        $this->insertServer($old);
        if ($oldExists) {
            file_put_contents(config('servers').$old, 'Old server icon');
        }
        if ($expected !== '' && $expected !== $old) {
            // Existing destination files exercise moveTo's supported saved-file path.
            file_put_contents(config('servers').$expected, 'New server icon');
        }
        $payload = $this->serverPayload();
        if ($posted !== null) {
            $payload['noc'] = $posted;
        }

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/edit_servers_post', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $server = DB::table('servers')->find(71);
        $this->assertSame('Changed server name', $server->name);
        $this->assertSame($expected, $server->noc);
        if ($oldExists) {
            $this->assertSame($expected === $old, is_file(config('servers').$old));
        }
        if ($expected !== '' && $expected !== 'missing.png') {
            $this->assertFileExists(config('servers').$expected);
        }
        $this->assertFileExists(config('servers').'unrelated.txt');
    }

    public static function emailAttachments(): array
    {
        return ['none' => [''], 'missing' => ['missing.txt'], 'one' => ['one.txt'], 'multiple and empty slots' => [',one.txt,,two.txt,']];
    }

    #[DataProvider('emailAttachments')]
    public function test_template_deletion_cleans_only_existing_files_from_the_actual_attachment_directory(string $attachments): void
    {
        DB::table('email_templates')->insert(['id' => 81, 'custom' => 1, 'attachments' => $attachments]);
        foreach (['one.txt', 'two.txt'] as $name) {
            file_put_contents(config('email_attachments').$name, 'Actual email attachment');
            file_put_contents($this->directory.'/old-email-path/'.$name, 'Unrelated legacy directory');
        }

        $this->withSession(['ADMIN_ID' => 1])->deleteJson('/admin/email_template/delete_template/81')
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(0, DB::table('email_templates')->count());
        foreach (['one.txt', 'two.txt'] as $name) {
            $this->assertSame(!in_array($name, explode(',', $attachments), true), is_file(config('email_attachments').$name));
            $this->assertFileExists($this->directory.'/old-email-path/'.$name);
        }
        $this->assertDirectoryExists(config('email_attachments'));
        $this->assertFileExists(config('email_attachments').'unrelated.txt');
    }

    public function test_cleanup_routes_still_require_an_authenticated_admin(): void
    {
        $this->insertServer('');
        DB::table('email_templates')->insert(['id' => 81, 'custom' => 1, 'attachments' => '']);
        $this->deleteJson('/admin/delete_servers/71?admin_id=1')->assertOk()->assertJsonPath('status', 405);
        $this->deleteJson('/admin/email_template/delete_template/81?admin_id=1')->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/edit_servers_post', $this->serverPayload()+['admin_id' => 1])->assertOk()->assertJsonPath('status', 405);
        $this->assertSame(1, DB::table('servers')->count());
        $this->assertSame(1, DB::table('email_templates')->count());
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $controller->lang = [
            'Configserver_admin_editServersPost' => 'Changed server %s %s',
            'Configserver_admin_delete' => 'Deleted server %s', 'EmailTem_admin_delete' => 'Deleted email template %s',
        ];
        return $controller;
    }

    private function serverPayload(): array
    {
        return [
            'id' => 71, 'name' => 'Changed server name', 'ip_address' => '192.0.2.71', 'assigned_ips' => '',
            'hostname' => '', 'gid' => 0, 'status_address' => '', 'username' => '', 'password' => '',
            'accesshash' => '', 'secure' => '0', 'port' => '22', 'disabled' => '0',
            'type' => 'synthetic_no_module', 'max_accounts' => '10',
        ];
    }

    private function insertServer(string $noc): void
    {
        DB::table('servers')->insert(array_replace($this->serverPayload(), ['name' => 'Original server', 'server_type' => 'normal', 'noc' => $noc]));
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) { $table->string('setting'); $table->string('value'); });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $name) { $table->integer($name)->default(0); }
        });
        Schema::create('host', function (Blueprint $table) { $table->integer('id')->primary(); $table->integer('serverid')->default(0); });
        Schema::create('servers', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['name', 'ip_address', 'assigned_ips', 'hostname', 'gid', 'noc', 'status_address', 'username', 'password', 'accesshash', 'secure', 'port', 'disabled', 'type', 'max_accounts', 'server_type'] as $name) {
                $table->string($name)->default('');
            }
        });
        Schema::create('email_templates', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->integer('custom')->default(1); $table->string('attachments')->default('');
        });
    }
}
