<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UploadController;
use App\Services\Logic\Upload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyUploadCompatibilityTest extends TestCase
{
    private string $uploadDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->uploadDirectory = sys_get_temp_dir().'/zjmf-upload-compat-'.bin2hex(random_bytes(6));
        mkdir($this->uploadDirectory, 0700, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->uploadDirectory)) {
            (new Filesystem())->deleteDirectory($this->uploadDirectory);
        }
        parent::tearDown();
    }

    public function test_laravel_uploaded_files_expose_legacy_original_metadata(): void
    {
        $content = 'Synthetic authorization letter';
        $file = UploadedFile::fake()->createWithContent('authorization.txt', $content);

        $this->assertSame('authorization.txt', $file->getInfo('name'));
        $info = $file->getInfo();
        $this->assertSame('authorization.txt', $info['name']);
        $this->assertSame($file->getClientMimeType(), $info['type']);
        $this->assertSame(strlen($content), $info['size']);
    }

    public function test_upload_handle_preserves_the_original_name_and_returns_the_saved_file(): void
    {
        $content = 'Synthetic authorization letter';
        $file = UploadedFile::fake()->createWithContent('authorization.txt', $content);

        $result = (new Upload($this->uploadDirectory))->uploadHandle($file, true);

        $this->assertSame(200, $result['status']);
        $this->assertSame('authorization.txt', $result['origin_name']);
        $this->assertStringEndsWith('^authorization.txt', $result['savename']);
        $this->assertSame(basename($result['savename']), $result['savename']);
        $this->assertFileExists($this->uploadDirectory.'/'.$result['savename']);
        $this->assertSame($content, file_get_contents($this->uploadDirectory.'/'.$result['savename']));
    }

    public function test_upload_author_saves_the_same_filename_in_configuration_and_the_response(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting');
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        config([
            'author_attachments' => $this->uploadDirectory.'/',
            'author_attachments_url' => '/synthetic-author/',
        ]);
        session()->put('ADMIN_ID', 1);
        $content = 'Synthetic authorization letter';
        $request = Request::create('/admin/upload_author', 'POST', [], [], [
            'file' => UploadedFile::fake()->createWithContent('authorization.txt', $content),
        ]);
        $this->app->instance('request', $request);
        // Exercise the real action and helpers without unrelated admin initialization.
        $controller = (new \ReflectionClass(UploadController::class))->newInstanceWithoutConstructor();

        $response = $controller->uploadAuthor();
        $data = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(200, $data['status']);
        $savename = $data['data']['savename'];
        $this->assertSame('/synthetic-author/'.$savename, $data['path']);
        $this->assertSame($savename, DB::table('configuration')
            ->where('setting', 'certifi_business_author_path')->value('value'));
        $this->assertSame($content, file_get_contents($this->uploadDirectory.'/'.$savename));
    }

    public function test_an_explicit_filename_takes_precedence_over_the_uniqid_rule(): void
    {
        $file = UploadedFile::fake()->createWithContent('authorization.txt', 'Explicit filename');

        $saved = $file->rule('uniqid')->move($this->uploadDirectory, 'chosen.txt');

        $this->assertNotFalse($saved);
        $this->assertSame('chosen.txt', $saved->getSaveName());
        $this->assertSame('chosen.txt', $saved->getFilename());
        $this->assertSame('Explicit filename', file_get_contents($this->uploadDirectory.'/chosen.txt'));
    }

    public function test_the_uniqid_rule_generates_a_name_without_a_temporary_path_prefix(): void
    {
        $file = UploadedFile::fake()->createWithContent('authorization.txt', 'Generated filename');

        $saved = $file->rule('uniqid')->move($this->uploadDirectory);

        $this->assertNotFalse($saved);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{13}\\.txt$/', $saved->getSaveName());
        $this->assertSame('Generated filename', file_get_contents($this->uploadDirectory.'/'.$saved->getSaveName()));
    }

    public function test_closure_naming_rules_receive_the_uploaded_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('authorization.txt', 'Closure filename');
        $received = null;

        $saved = $file->rule(function (UploadedFile $uploaded) use (&$received): string {
            $received = $uploaded;
            return 'closure-authorization';
        })->move($this->uploadDirectory);

        $this->assertNotFalse($saved);
        $this->assertSame($file, $received);
        $this->assertSame('closure-authorization.txt', $saved->getSaveName());
        $this->assertSame('Closure filename', file_get_contents($this->uploadDirectory.'/'.$saved->getSaveName()));
    }

    public function test_invalid_uploads_return_false_and_a_readable_compatibility_error(): void
    {
        $file = new UploadedFile(
            $this->uploadDirectory.'/missing.tmp', 'authorization.txt', 'text/plain', UPLOAD_ERR_INI_SIZE, true,
        );

        $this->assertSame(UPLOAD_ERR_INI_SIZE, $file->getError());
        $this->assertSame('authorization.txt', $file->getInfo('name'));
        $legacyFile = $file->rule('uniqid');
        $this->assertFalse($legacyFile->move($this->uploadDirectory));
        $this->assertNotSame('', $legacyFile->getError());
        $this->assertSame([], glob($this->uploadDirectory.'/*'));
    }
}
