<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContractController as AdminContractController;
use App\Http\Controllers\Home\ContractController as HomeContractController;
use App\Services\PluginManager;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\ContractSigningPdfOutput;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ContractSigningCompatibilityTest extends TestCase
{
    private string $directory;
    private string $pdfDirectory;
    private string $signDirectory;
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGMQUDD4DwACBAFgjby7cQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/contract_signing_pdf.php';
        if ($this->name() !== 'test_real_tcpdf_output_signs_a_synthetic_contract') {
            $pdf = Mockery::mock('overload:app\\common\\logic\\Pdf');
            $pdf->shouldReceive('setPdfHead')->andReturnNull();
            $pdf->shouldReceive('createPDFConfig')->andReturnTrue();
            $pdf->shouldReceive('getPdfObject')->andReturn(new ContractSigningPdfOutput());
            $pdf->shouldReceive('createSeal')->andReturnUsing(function ($file): bool {
                if (!is_file($file)) {
                    throw new \RuntimeException('Synthetic PDF received a non-file signature: '.$file);
                }
                ContractSigningPdfOutput::$seals[] = $file;
                return true;
            });
            $pdf->shouldReceive('createPDF')->andReturnUsing(function ($info): void {
                (new ContractSigningPdfOutput())->Output($info['path'], 'F');
            });
        }
        Mockery::mock('overload:app\\common\\logic\\Contract')->shouldReceive('replaceArg')->andReturn('Synthetic contract');
        parent::setUp();
        // Check still mirrors trusted attributes as dynamic properties in PHP 8.4.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Synthetic client', 'status' => 1],
            ['id' => 8, 'username' => 'Another client', 'status' => 1],
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_contract_cookie'],
            ['setting' => 'contract_company_logo', 'value' => 'stamp.png'],
        ]);
        DB::table('contract')->insert(['id' => 11, 'name' => 'Synthetic contract', 'base' => 1]);
        DB::table('contract_pdf')->insert(['id' => 71, 'uid' => 7, 'contract_id' => 11]);
        $this->directory = sys_get_temp_dir().'/zjmf-signing-'.bin2hex(random_bytes(6));
        $this->pdfDirectory = $this->directory.'/pdf/';
        $this->signDirectory = $this->directory.'/sign/';
        mkdir($this->pdfDirectory, 0700, true);
        mkdir($this->signDirectory, 0700, true);
        file_put_contents($this->pdfDirectory.'stamp.png', base64_decode(self::PNG));
        config([
            'contract' => $this->pdfDirectory, 'contract_sign' => $this->signDirectory,
            'contract_get' => '/synthetic-contract/', 'contract_sign_get' => '/synthetic-sign/',
            'zjmf.jwt_key' => str_repeat('synthetic-contract-key', 3),
        ]);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
        foreach ([HomeContractController::class, AdminContractController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'Synthetic client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Synthetic signing test';
        $_SERVER['SERVER_PORT'] = '80';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) (new Filesystem())->deleteDirectory($this->directory);
        parent::tearDown();
    }

    public static function endpoints(): array
    {
        return ['frontend' => ['home'], 'backend' => ['admin']];
    }

    #[DataProvider('endpoints')]
    public function test_first_signature_with_empty_previous_filenames_persists_the_new_files(string $mode): void
    {
        $this->submit($mode, $this->signedPayload())->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(1, $row->status);
        $this->assertFileExists($this->signDirectory.$row->sign_addr);
        $this->assertSame(base64_decode(self::PNG), file_get_contents($this->signDirectory.$row->sign_addr));
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertDirectoryExists($this->pdfDirectory);
        $this->assertDirectoryExists($this->signDirectory);
    }

    public static function previousFiles(): array
    {
        return [
            'frontend present' => ['home', true], 'backend present' => ['admin', true],
            'frontend missing' => ['home', false], 'backend missing' => ['admin', false],
        ];
    }

    #[DataProvider('previousFiles')]
    public function test_new_signatures_replace_existing_or_missing_old_files(string $mode, bool $present): void
    {
        $this->previousFilesFixture($present);
        $this->submit($mode, $this->signedPayload())->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertNotSame('old.png', $row->sign_addr);
        $this->assertNotSame('old.pdf', $row->pdf_address);
        $this->assertFileExists($this->signDirectory.$row->sign_addr);
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertFileDoesNotExist($this->signDirectory.'old.png');
        $this->assertFileDoesNotExist($this->pdfDirectory.'old.pdf');
    }

    #[DataProvider('endpoints')]
    public function test_an_existing_signature_can_be_reused_without_deleting_it(string $mode): void
    {
        $this->previousFilesFixture(true);
        $this->submit($mode, ['content' => 'Synthetic contract'])->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame('old.png', $row->sign_addr);
        $this->assertSame(1, $row->status);
        $this->assertFileExists($this->signDirectory.'old.png');
        $this->assertFileDoesNotExist($this->pdfDirectory.'old.pdf');
        if ($mode === 'home') $this->assertContains($this->signDirectory.'old.png', ContractSigningPdfOutput::$seals);
    }

    #[DataProvider('previousFiles')]
    public function test_preview_without_a_new_signature_preserves_the_signature_and_status(string $mode, bool $present): void
    {
        $this->previousFilesFixture($present);
        $this->submit($mode, ['content' => 'Preview', 'type' => 'I'])->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertSame('old.png', $row->sign_addr);
        $this->assertSame($present, is_file($this->signDirectory.'old.png'));
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertFileDoesNotExist($this->pdfDirectory.'old.pdf');
    }

    public function test_a_first_preview_needs_no_signature_and_does_not_sign_the_contract(): void
    {
        $this->submit('home', ['content' => 'Preview', 'type' => 'I'])->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertSame('', $row->sign_addr);
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertSame([$this->pdfDirectory.'stamp.png'], ContractSigningPdfOutput::$seals);
    }

    public function test_signing_without_a_usable_signature_fails_before_writing_a_pdf(): void
    {
        $before = (array) DB::table('contract_pdf')->find(71);
        $this->submit('home', ['content' => 'No signature'])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([], ContractSigningPdfOutput::$outputs);
        $this->assertSame([], glob($this->signDirectory.'*'));
    }

    #[DataProvider('endpoints')]
    public function test_pdf_output_failure_preserves_the_record_and_previous_files(string $mode): void
    {
        $this->previousFilesFixture(true);
        $before = (array) DB::table('contract_pdf')->find(71);
        ContractSigningPdfOutput::$failOutput = true;
        try {
            $response = $this->submit($mode, $this->signedPayload());
            $this->assertNotSame(200, $response->json('status'));
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic PDF output failure', $exception->getMessage());
        }
        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertSame([$this->pdfDirectory.'old.pdf', $this->pdfDirectory.'stamp.png'], glob($this->pdfDirectory.'*'));
    }

    #[DataProvider('endpoints')]
    public function test_failed_record_updates_preserve_the_old_files(string $mode): void
    {
        $this->previousFilesFixture(true);
        $before = (array) DB::table('contract_pdf')->find(71);
        DB::unprepared("CREATE TRIGGER reject_contract_update BEFORE UPDATE ON contract_pdf BEGIN SELECT RAISE(ABORT, 'Synthetic update failure'); END;");
        try {
            $response = $this->submit($mode, $this->signedPayload());
            $this->assertNotSame(200, $response->json('status'));
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('Synthetic update failure', $exception->getMessage());
        }
        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertSame([$this->pdfDirectory.'old.pdf', $this->pdfDirectory.'stamp.png'], glob($this->pdfDirectory.'*'));
    }

    public static function homeContractActions(): array
    {
        return ['page' => ['page'], 'signature' => ['signature'], 'final PDF' => ['final']];
    }

    #[DataProvider('homeContractActions')]
    public function test_another_clients_contract_cannot_be_accessed_using_a_forged_input_uid(string $action): void
    {
        DB::table('contract_pdf')->where('id', 71)->update(['uid' => 8]);
        $before = (array) DB::table('contract_pdf')->find(71);
        $payload = $this->signedPayload() + ['uid' => 8];
        if ($action === 'page') {
            $response = $this->getJson('/contract/contract_page?id=71&uid=8');
        } elseif ($action === 'signature') {
            $response = $this->postJson('/contract/contract_sign', $payload + ['id' => 71]);
        } else {
            $response = $this->postJson('/contract/contract/71', $payload);
        }
        $response->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([], glob($this->signDirectory.'*'));
        $this->assertSame([], ContractSigningPdfOutput::$outputs);
    }

    public function test_the_separate_signature_endpoint_saves_a_real_image_for_the_current_client(): void
    {
        $this->postJson('/contract/contract_sign', ['id' => 71, 'sign' => 'data:image/png;base64,'.self::PNG])
            ->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertNotSame('', $row->sign_addr);
        $this->assertSame(base64_decode(self::PNG), file_get_contents($this->signDirectory.$row->sign_addr));
        $this->assertSame([], ContractSigningPdfOutput::$outputs);
    }

    public function test_signature_upload_rejects_an_image_header_that_does_not_match_the_file(): void
    {
        $this->postJson('/contract/contract_sign', ['id' => 71, 'sign' => 'data:image/jpeg;base64,'.self::PNG])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('contract_pdf', ['id' => 71, 'status' => 2, 'sign_addr' => '']);
        $this->assertSame([], glob(config('contract_sign').'*'));
    }

    public function test_the_signature_endpoint_replaces_only_the_old_signature_and_retains_the_pdf(): void
    {
        $this->previousFilesFixture(true);
        $this->postJson('/contract/contract_sign', ['id' => 71, 'sign' => 'data:image/png;base64,'.self::PNG])
            ->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertNotSame('old.png', $row->sign_addr);
        $this->assertFileExists($this->signDirectory.$row->sign_addr);
        $this->assertFileDoesNotExist($this->signDirectory.'old.png');
        $this->assertSame('old.pdf', $row->pdf_address);
        $this->assertSame('%PDF old', file_get_contents($this->pdfDirectory.'old.pdf'));
    }

    public function test_signature_upload_discards_its_image_when_the_contract_is_signed_during_the_update(): void
    {
        $this->previousFilesFixture(true);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER signed_before_upload BEFORE UPDATE OF sign_addr ON contract_pdf
            BEGIN
                UPDATE contract_pdf SET status = 1 WHERE id = OLD.id;
                SELECT RAISE(IGNORE);
            END
            SQL);

        $this->postJson('/contract/contract_sign', $this->signedPayload() + ['id' => 71])
            ->assertOk()
            ->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同状态已变更，请刷新后重试');

        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(1, $row->status);
        $this->assertSame('old.png', $row->sign_addr);
        $this->assertSame('old.pdf', $row->pdf_address);
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertSame(base64_decode(self::PNG), file_get_contents($this->signDirectory.'old.png'));
        $this->assertSame('%PDF old', file_get_contents($this->pdfDirectory.'old.pdf'));
    }

    #[DataProvider('endpoints')]
    public function test_pdf_transition_that_affects_no_rows_discards_both_new_files(string $mode): void
    {
        $this->previousFilesFixture(true);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER ignore_pdf_update BEFORE UPDATE OF pdf_address ON contract_pdf
            BEGIN
                SELECT RAISE(IGNORE);
            END
            SQL);

        $this->submit($mode, $this->signedPayload())
            ->assertOk()
            ->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同状态已变更，请刷新后重试');

        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertSame('old.png', $row->sign_addr);
        $this->assertSame('old.pdf', $row->pdf_address);
        $this->assertCount(1, ContractSigningPdfOutput::$outputs);
        $this->assertFileDoesNotExist(ContractSigningPdfOutput::$outputs[0]);
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertSame('%PDF old', file_get_contents($this->pdfDirectory.'old.pdf'));
    }

    #[DataProvider('endpoints')]
    public function test_preview_and_signing_cannot_replace_a_signed_contract(string $mode): void
    {
        $this->previousFilesFixture(true);
        DB::table('contract_pdf')->where('id', 71)->update(['status' => 1]);
        $before = (array) DB::table('contract_pdf')->find(71);

        $this->submit($mode, $this->signedPayload() + ['type' => 'I'])->assertOk()->assertJsonPath('status', 400);
        $this->submit($mode, $this->signedPayload())->assertOk()->assertJsonPath('status', 400);

        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([], ContractSigningPdfOutput::$outputs);
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertSame('%PDF old', file_get_contents($this->pdfDirectory.'old.pdf'));
    }

    #[DataProvider('endpoints')]
    public function test_preview_discards_an_inline_signature_and_keeps_the_existing_one(string $mode): void
    {
        $this->previousFilesFixture(true);
        $this->submit($mode, $this->signedPayload() + ['type' => 'I'])->assertOk()->assertJsonPath('status', 200);

        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(2, $row->status);
        $this->assertSame('old.png', $row->sign_addr);
        $this->assertSame([$this->signDirectory.'old.png'], glob($this->signDirectory.'*'));
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertFileDoesNotExist($this->pdfDirectory.'old.pdf');
    }

    public function test_signing_with_an_unknown_user_agent_still_generates_the_pdf(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Synthetic unrecognized browser';
        $this->submit('home', $this->signedPayload())->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(1, $row->status);
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
    }

    public function test_real_tcpdf_output_signs_a_synthetic_contract(): void
    {
        $this->submit('home', $this->signedPayload())->assertOk()->assertJsonPath('status', 200);
        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(1, $row->status);
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
        $this->assertStringStartsWith('%PDF-', file_get_contents($this->pdfDirectory.$row->pdf_address));
        $this->assertSame(base64_decode(self::PNG), file_get_contents($this->signDirectory.$row->sign_addr));
    }

    public function test_anonymous_requests_cannot_write_signatures_or_contracts(): void
    {
        $before = (array) DB::table('contract_pdf')->find(71);
        $this->withoutHeader('Authorization')->postJson('/contract/contract_sign', $this->signedPayload() + ['id' => 71, 'uid' => 7])
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/contract/contract/71', $this->signedPayload() + ['uid' => 7])
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/contract/contract_page/71', $this->signedPayload() + ['admin_id' => 1])
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, (array) DB::table('contract_pdf')->find(71));
        $this->assertSame([], glob($this->signDirectory.'*'));
    }

    public function test_free_or_unbilled_host_without_invoice_items_can_open_and_sign_contract(): void
    {
        DB::table('products')->insert(['id' => 12, 'name' => 'Free Tier Host']);
        DB::table('orders')->insert(['id' => 22, 'ordernum' => 'ORD-FREE-22']);
        DB::table('host')->insert([
            'id' => 301,
            'uid' => 7,
            'orderid' => 22,
            'productid' => 12,
            'amount' => '0.00',
            'create_time' => time(),
            'nextduedate' => 0,
            'domainstatus' => 'Active',
        ]);
        DB::table('contract')->where('id', 11)->update(['base' => 0]);
        DB::table('contract_pdf')->where('id', 71)->update(['host_id' => 301]);

        $this->getJson('/contract/contract_page?id=71')
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.host.name', 'Free Tier Host')
            ->assertJsonPath('data.host.ordernum', 'ORD-FREE-22')
            ->assertJsonPath('data.host.description', '');

        $this->submit('home', $this->signedPayload())
            ->assertOk()
            ->assertJsonPath('status', 200);

        $row = DB::table('contract_pdf')->find(71);
        $this->assertSame(1, $row->status);
        $this->assertFileExists($this->pdfDirectory.$row->pdf_address);
    }

    public function test_contract_page_and_sign_reject_unowned_host_without_invoice_items(): void
    {
        DB::table('products')->insert(['id' => 13, 'name' => 'Other Client Host']);
        DB::table('orders')->insert(['id' => 23, 'ordernum' => 'ORD-OTHER-23']);
        DB::table('host')->insert([
            'id' => 302,
            'uid' => 8,
            'orderid' => 23,
            'productid' => 13,
            'amount' => '10.00',
            'create_time' => time(),
            'nextduedate' => 0,
            'domainstatus' => 'Active',
        ]);
        DB::table('contract')->where('id', 11)->update(['base' => 0]);
        DB::table('contract_pdf')->where('id', 71)->update(['host_id' => 302]);

        $this->getJson('/contract/contract_page?id=71')
            ->assertOk()
            ->assertJsonPath('status', 400);

        $this->submit('home', $this->signedPayload())
            ->assertOk()
            ->assertJsonPath('status', 400);

        $this->assertSame(2, DB::table('contract_pdf')->find(71)->status);
    }

    private function submit(string $mode, array $payload): \Illuminate\Testing\TestResponse
    {
        if ($mode === 'admin') return $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/contract/contract_page/71', $payload);
        return $this->postJson('/contract/contract/71', $payload);
    }

    private function signedPayload(): array
    {
        return ['sign' => 'data:image/png;base64,'.self::PNG, 'content' => '<p>Synthetic contract</p>', 'enclosure' => ''];
    }

    private function previousFilesFixture(bool $present): void
    {
        DB::table('contract_pdf')->where('id', 71)->update(['sign_addr' => 'old.png', 'pdf_address' => 'old.pdf']);
        if ($present) {
            file_put_contents($this->signDirectory.'old.png', base64_decode(self::PNG));
            file_put_contents($this->pdfDirectory.'old.pdf', '%PDF old');
        }
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) { $table->string('setting'); $table->string('value')->default(''); });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->increments('id');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $name) $table->integer($name)->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id'); $table->string('username')->default(''); $table->integer('status')->default(1);
            foreach (['phonenumber', 'email', 'address1', 'companyname'] as $name) $table->string($name)->default('');
        });
        Schema::create('contract_pdf', function (Blueprint $table) {
            $table->increments('id'); $table->integer('uid'); $table->integer('contract_id');
            $table->integer('host_id')->default(0); $table->integer('status')->default(2);
            $table->string('sign_addr')->default(''); $table->string('pdf_address')->default('');
        });
        Schema::create('contract', function (Blueprint $table) {
            $table->increments('id'); $table->integer('base')->default(1); $table->integer('status')->default(1);
            $table->integer('inscribe_custom')->default(0);
            foreach (['name', 'represent', 'phonenumber', 'content', 'email'] as $name) $table->string($name)->default('');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->increments('id');
            foreach (['uid', 'orderid', 'productid', 'create_time', 'nextduedate'] as $name) $table->integer($name)->default(0);
            foreach (['suspendreason', 'domainstatus', 'amount'] as $name) $table->string($name)->default('');
        });
        Schema::create('orders', function (Blueprint $table) { $table->increments('id'); $table->string('ordernum'); });
        Schema::create('products', function (Blueprint $table) { $table->increments('id'); $table->string('name'); });
        Schema::create('invoice_items', function (Blueprint $table) { $table->increments('id'); $table->integer('rel_id'); $table->string('type'); $table->string('description'); });
        foreach (['certifi_company', 'certifi_person'] as $name) {
            Schema::create($name, function (Blueprint $table) { $table->increments('id'); $table->integer('auth_user_id'); $table->integer('status'); });
        }
    }
}
