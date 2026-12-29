<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class CertificationSubmissionWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'plugin', 'certifi_person', 'certifi_company', 'certifi_log',
            'invoices', 'invoice_items', 'activity_log', 'user',
        ]);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        $migration = require database_path('migrations/2026_11_28_000010_link_certification_attempts_to_invoices.php');
        $migration->up();
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'defaultgateway' => 'fixture_gateway']);
        foreach ([
            'certifi_open' => '1',
            'certifi_business_open' => '1',
            'certifi_business_is_upload' => '0',
            'certifi_business_is_author' => '0',
            'certifi_is_upload' => '2',
            'certifi_business_author_path' => '',
            'cookie_clientarea_nmae' => 'synthetic-certification-client',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'certification-fixture'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    #[DataProvider('homeRoutes')]
    public function test_home_rejects_an_installed_but_unavailable_certification_method_without_php_error(string $route, string $table): void
    {
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'MissingFixture', 'status' => 1, 'config' => '{}',
        ]);

        $this->postJson($route, $this->submission('MissingFixture'))->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '认证方式错误');
        $this->assertNoCertificationWrites();
    }

    #[DataProvider('homeRoutes')]
    public function test_home_still_accepts_manual_review_without_loading_a_plugin_class(string $route, string $table): void
    {
        $this->postJson($route, $this->submission('artificial'))->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'status' => 3]);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    #[DataProvider('homeRoutes')]
    public function test_home_skips_an_optional_file_and_records_the_next_custom_field(string $route, string $table): void
    {
        $class = 'certification\\upload_fixture\\UploadFixturePlugin';
        if (!class_exists($class, false)) {
            class_alias(CertificationUploadFixture::class, $class);
        }
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'UploadFixture', 'status' => 1,
            'config' => '{"free":0,"amount":"0.00"}',
        ]);

        $data = $this->submission('UploadFixture');
        $this->postJson($route, $data)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '备注必须填写');
        $this->assertNoCertificationWrites();

        $this->postJson($route, $data + ['remark' => 'fixture'])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'custom_fields1' => 'fixture']);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'custom_fields_log' => '{"custom_fields1":"fixture"}']);
    }

    public function test_certification_form_lists_manual_review_when_the_configured_plugin_is_unavailable(): void
    {
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'MissingFixture', 'status' => 1, 'config' => '{}',
        ]);

        $this->getJson('/certifi?action=personal')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.certifi_select.0.value', 'artificial')
            ->assertJsonPath('data.default', 'artificial');
        $this->assertNoCertificationWrites();
    }

    public static function verificationPages(): iterable
    {
        yield 'personal' => ['personal', 'certifi_person'];
        yield 'company' => ['enterprises', 'certifi_company'];
    }

    #[DataProvider('verificationPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_opening_verified_does_not_bill_and_legacy_attempt_resumes_the_original_invoice(string $action, string $table): void
    {
        $this->prepareClientArea();
        $this->registerPaidProvider();
        $url = "/verified?action={$action}&step=info";
        $next = "/verified?action={$action}&step=authstart&plugin=BillingFixture";
        $this->get($url)->assertOk();
        $this->assertNoCertificationWrites();
        $this->post($url, $this->submission())->assertRedirect($next);
        $invoice = DB::table('invoices')->sole();
        DB::table('certifi_log')->update(['invoice_id' => null]);
        $this->post($url, $this->submission())->assertRedirect($next);
        $this->get($next)->assertOk()->assertSee('本次认证需支付');
        DB::table('certifi_log')->update(['invoice_id' => $invoice->id]);
        DB::table('invoices')->update(['delete_time' => time()]);
        $this->post($url, $this->submission())->assertOk()->assertSee('认证账单不可用');
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'type' => $table]);
    }

    #[DataProvider('verificationPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_retries_the_same_form_after_rejection_and_reuses_the_pending_attempt(string $action, string $table): void
    {
        $this->prepareClientArea();
        $this->registerPaidProvider();
        DB::table('plugin')->update(['config' => '{"free":1,"amount":"12.50"}']);
        $url = "/verified?action={$action}&step=info";
        $next = "/verified?action={$action}&step=authstart&plugin=BillingFixture";
        $form = $this->submission();
        $fingerprint = md5(json_encode($form + ['action' => $action, 'step' => 'info']));
        $this->withSession(['post' => $fingerprint]);
        $this->withCookie(session()->getName(), session()->getId());
        $this->from(url($url));

        $this->post($url, $form)->assertRedirect($next);
        $this->post($url, $form)->assertRedirect($next);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseHas('certifi_log', ['invoice_id' => 0]);
        DB::table('certifi_log')->update(['invoice_id' => null]);
        $this->post($url, $form)->assertRedirect($next);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseEmpty('invoices');

        DB::table($table)->update(['status' => 2, 'auth_fail' => 'Rejected', 'certify_id' => 'previous']);
        DB::table('certifi_log')->update(['status' => 2]);
        $this->post($url, $form)->assertRedirect($next);
        $this->assertDatabaseHas($table, ['status' => 4, 'certify_id' => '', 'auth_fail' => '']);
        $invoice = DB::table('invoices')->sole();
        $this->assertDatabaseHas('certifi_log', ['status' => 4, 'invoice_id' => $invoice->id]);
        $this->post($url, $form)->assertRedirect($next);
        $this->get($next)->assertOk()->assertSee('本次认证需支付')->assertDontSee('Fixture verification form');
        DB::table('invoices')->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->post($url, $form)->assertRedirect($next);
        $this->get($next)->assertOk()->assertSee('支付成功');
        $this->assertDatabaseCount('certifi_log', 2);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
    }

    #[DataProvider('verificationPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_write_failure_is_visible_and_the_same_form_can_be_retried(string $action, string $table): void
    {
        $this->prepareClientArea();
        $this->registerPaidProvider();
        $this->withCookie(session()->getName(), session()->getId());
        $url = "/verified?action={$action}&step=info";
        foreach (['certifi_log', 'invoice_items'] as $target) {
            $this->rejectDatabaseWrite('reject_certification', 'INSERT', $target, 'fixture insert failure');
            $this->post($url, $this->submission())->assertOk()->assertSee('认证资料保存失败')
                ->assertDontSee('fixture insert failure');
            $this->assertNoCertificationWrites();
            DB::unprepared('DROP TRIGGER reject_certification');
        }
        $this->post($url, $this->submission())->assertRedirect("/verified?action={$action}&step=authstart&plugin=BillingFixture");
        $this->assertDatabaseCount($table, 1);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseCount('invoices', 1);
    }

    #[DataProvider('verificationPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_page_accepts_manual_review_without_optional_images(string $action, string $table): void
    {
        $this->prepareClientArea();
        $this->post("/verified?action={$action}&step=info", $this->submission('artificial'))
            ->assertRedirect("/verified?action={$action}&step=authstart&plugin=artificial");
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'status' => 3]);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('verificationPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_page_requires_images_when_enabled(string $action, string $table): void
    {
        $this->prepareClientArea();
        DB::table('configuration')->where('setting', 'certifi_is_upload')->update(['value' => '1']);
        $this->post("/verified?action={$action}&step=info", $this->submission('artificial'))
            ->assertOk()->assertSee('请提供证件正面照');
        $this->assertNoCertificationWrites();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_page_shows_missing_company_fields_without_creating_an_invoice(): void
    {
        $this->prepareClientArea();
        $this->registerPaidProvider();
        $this->post('/verified?action=enterprises&step=info', ['certifi_type' => 'BillingFixture'])
            ->assertOk()->assertSee('身份证必填');
        $this->assertNoCertificationWrites();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_page_preserves_the_back_image_slot_when_the_front_is_missing(): void
    {
        $this->prepareClientArea();
        DB::table('configuration')->where('setting', 'certifi_is_upload')->update(['value' => '1']);
        $directory = sys_get_temp_dir().'/verified-'.bin2hex(random_bytes(8));
        try {
            $this->app->instance(\App\Services\Logic\Upload::class, new \App\Services\Logic\Upload($directory));
            $image = \Illuminate\Http\UploadedFile::fake()->createWithContent('back.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWtQAAAAASUVORK5CYII='
            ));
            $this->post('/verified?action=enterprises&step=info', $this->submission('artificial') + [
                'attachments' => [1 => $image],
            ])->assertOk()->assertSee('请提供证件正面照');
            $this->assertCount(1, glob($directory.'/*'));
            $this->assertNoCertificationWrites();
        } finally {
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($directory);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_verified_page_validates_the_provider_document_type_before_redirecting(): void
    {
        $this->prepareClientArea();
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'Idcsmartali', 'status' => 1,
            'config' => '{"free":0,"amount":"0"}',
        ]);
        $url = '/verified?action=enterprises&step=info';
        $fields = $this->submission('Idcsmartali');
        $this->post($url, $fields)->assertOk()->assertSee('证件类型在');
        $this->assertNoCertificationWrites();
        $this->post($url, $fields + ['cert_type' => 'IDENTITY_CARD'])
            ->assertRedirect('/verified?action=enterprises&step=authstart&plugin=Idcsmartali');
        $this->assertDatabaseHas('certifi_company', ['auth_user_id' => 7, 'status' => 4, 'custom_fields1' => 'IDENTITY_CARD']);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseEmpty('invoices');
    }

    public static function scanPages(): iterable
    {
        foreach (['Ali', 'Idcsmartali'] as $provider) {
            foreach (self::verificationPages() as $kind => [$action, $table]) {
                yield "$provider $kind" => [$provider, $action, $table];
            }
        }
    }

    #[DataProvider('scanPages')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_scan_page_saves_the_provider_reference_and_renders_the_scan_link(string $provider, string $action, string $table): void
    {
        $this->prepareClientArea();
        $logic = 'certification\\'.strtolower($provider).'\\logic\\'.$provider;
        $this->assertTrue(class_alias(CertificationScanFixture::class, $logic));
        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => $provider, 'status' => 1,
            'config' => '{"free":0,"amount":"0","biz_code":"SMART_FACE"}',
        ]);
        $url = "/verified?action={$action}&step=authstart&plugin={$provider}";
        $this->post("/verified?action={$action}&step=info", $this->submission($provider) + ['cert_type' => 'IDENTITY_CARD'])
            ->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('请使用支付宝扫描二维码')
            ->assertSee('id="qrcode"', false)->assertSee('scan.example.invalid');
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'status' => 4, 'certify_id' => 'fixture-scan-id']);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertStringContainsString('fixture-scan-id', DB::table('certifi_log')->value('notes'));
        $this->assertDatabaseEmpty('invoices');
    }

    public static function requiredCompanyDocuments(): iterable
    {
        yield 'business license' => ['certifi_business_is_upload', '请上传营业执照扫描件'];
        yield 'authorization letter' => ['certifi_business_is_author', '请上传授权书扫描件'];
    }

    #[DataProvider('requiredCompanyDocuments')]
    public function test_openapi_reports_missing_company_documents_without_writes(string $setting, string $message): void
    {
        DB::table('configuration')->where('setting', $setting)->update(['value' => '1']);
        $this->postJson('/openapi/real_name_auth/company', $this->submission('artificial'))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
        $this->assertNoCertificationWrites();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_missing_authorization_template_returns_a_business_error(): void
    {
        $this->prepareClientArea();
        $this->getJson('/authorDown')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '文件资源不存在');
    }

    public static function homeRoutes(): iterable
    {
        yield 'personal' => ['/person_certifi_post', 'certifi_person'];
        yield 'company' => ['/company_certifi_post', 'certifi_company'];
    }

    #[DataProvider('apiRoutes')]
    public function test_paid_certification_rolls_back_materials_and_log_if_invoice_item_write_fails(string $route, string $table, int $type): void
    {
        $this->registerPaidProvider();
        $this->rejectDatabaseWrite("reject_fixture_item", "INSERT", "invoice_items", "fixture insert failure");

        $this->postJson($route, $this->submission())->assertOk()->assertJsonPath('status', 400);
        $this->assertNoCertificationWrites();
    }

    #[DataProvider('apiRoutes')]
    public function test_paid_certification_reuses_the_same_pending_bill_until_payment(string $route, string $table, int $type): void
    {
        $this->registerPaidProvider();

        $first = $this->postJson($route, $this->submission())->assertOk()->assertJsonPath('status', 200);
        $invoiceId = $first->json('data.invoice_id');
        $this->assertGreaterThan(0, $invoiceId);
        $this->postJson($route, $this->submission())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.invoice_id', $invoiceId);

        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'status' => 4]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'status' => 4, 'type' => $type, 'invoice_id' => $invoiceId]);
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'uid' => 7, 'type' => $table, 'status' => 'Unpaid', 'total' => 12.5]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'uid' => 7, 'type' => $table, 'amount' => 12.5]);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertDatabaseCount('activity_log', $type === 2 ? 1 : 0);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->postJson($route, $this->submission())->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('certifi_log', 1);
    }

    public function test_status_uses_the_recorded_provider_and_waits_for_the_attempt_invoice(): void
    {
        $this->registerPaidProvider();
        $invoiceId = $this->postJson('/openapi/real_name_auth/person', $this->submission())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoice_id');
        DB::table('certifi_person')->where('auth_user_id', 7)->update(['certify_id' => 'fixture-provider-id']);

        $this->getJson('/openapi/real_name_auth/status?type=DifferentMethod')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Authentication method error');
        $this->getJson('/openapi/real_name_auth/status')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data.invoice_id', $invoiceId);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('certifi_person')->where('auth_user_id', 7)->update(['certify_id' => '']);
        $this->getJson('/openapi/real_name_auth/status')->assertOk()->assertJsonPath('status', 200);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_payment_return_uses_the_linked_attempt_and_never_uses_a_different_paid_invoice(): void
    {
        $this->registerPaidProvider();
        $invoiceId = $this->postJson('/openapi/real_name_auth/person', $this->submission())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoice_id');
        $different = DB::table('invoices')->insertGetId([
            'uid' => 7, 'type' => 'certifi_person', 'status' => 'Paid', 'subtotal' => 9, 'total' => 9,
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => $different, 'uid' => 7, 'rel_id' => 7, 'type' => 'certifi_person']);
        $page = new class extends \App\Http\Controllers\Home\ViewClientsController {
            public function __construct() {}

            public function view($tplName, $data = [], $config = [])
            {
                return response()->json($data);
            }
        };
        $this->app->instance(\App\Http\Controllers\Home\ViewClientsController::class, $page);

        $url = '/verified?action=personal&step=authstart&plugin=artificial';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('Verified.invoiceid', $invoiceId)
            ->assertJsonPath('Verified.plugin', 'BillingFixture')
            ->assertJsonPath('Verified.paid', false)
            ->assertJsonPath('CertifiHtml', '');
        $this->assertDatabaseCount('invoices', 2);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('Verified.paid', true)
            ->assertJsonPath('CertifiPlugin', 'BillingFixture')
            ->assertJsonPath('CertifiHtml', '<p>Fixture verification form</p>');
        $this->assertDatabaseCount('invoices', 2);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_certification_renders_the_payment_prompt_then_the_provider_form_after_payment(): void
    {
        $this->prepareClientArea();
        $this->registerPaidProvider();
        $invoiceId = $this->postJson('/openapi/real_name_auth/person', $this->submission())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoice_id');
        $url = '/verified?action=personal&step=authstart';

        $this->get($url)->assertOk()->assertSee('本次认证需支付')->assertSee('去支付')
            ->assertDontSee('Fixture verification form')->assertDontSee('请使用支付宝扫描二维码');

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->get($url)->assertOk()->assertSee('支付成功')->assertSee('<p>Fixture verification form</p>', false)
            ->assertDontSee('请使用支付宝扫描二维码');
        $this->assertDatabaseCount('invoices', 1);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_rejected_certification_renders_the_failure_reason_and_retry_without_personal_approval(): void
    {
        $this->prepareClientArea();
        DB::table('certifi_person')->insert([
            'auth_user_id' => 7, 'status' => 2, 'auth_real_name' => 'Fixture name',
            'auth_card_number' => '11010519491231002X', 'auth_fail' => 'Fixture rejection',
        ]);
        DB::table('certifi_log')->insert(['uid' => 7, 'type' => 1, 'status' => 2, 'certifi_type' => 'artificial']);

        $this->get('/verified')->assertOk()->assertSee('Fixture rejection')
            ->assertSee('href="/verified?status=home"', false);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_historical_attempt_without_invoice_id_reuses_the_matching_invoice(): void
    {
        $this->registerPaidProvider();
        $invoiceId = $this->postJson('/openapi/real_name_auth/person', $this->submission())
            ->assertOk()->assertJsonPath('status', 200)->json('data.invoice_id');
        DB::table('certifi_log')->update(['invoice_id' => null]);
        $this->postJson('/openapi/real_name_auth/person', $this->submission())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.invoice_id', $invoiceId);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_historical_attempt_without_a_timestamp_does_not_infer_a_payment_link(): void
    {
        $this->registerPaidProvider();
        DB::table('certifi_person')->insert(['auth_user_id' => 7, 'status' => 4, 'auth_card_type' => 1]);
        DB::table('certifi_log')->insert([
            'uid' => 7, 'type' => 1, 'status' => 4, 'card_type' => 1, 'certifi_type' => 'BillingFixture',
            'create_time' => null, 'invoice_id' => null,
        ]);
        $unrelatedInvoice = DB::table('invoices')->insertGetId([
            'uid' => 7, 'type' => 'certifi_person', 'status' => 'Unpaid', 'subtotal' => 9, 'total' => 9,
            'url' => 'verified?action=personal&step=authstart&type=BillingFixture', 'create_time' => time(),
        ]);

        $this->getJson('/openapi/real_name_auth/status')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonMissingPath('data.invoice_id');
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'status' => 4]);
        $this->assertDatabaseHas('invoices', ['id' => $unrelatedInvoice, 'status' => 'Unpaid']);
    }

    #[DataProvider('apiRoutes')]
    public function test_completed_certification_is_not_replaced_or_billed_again(string $route, string $table, int $type): void
    {
        $this->registerPaidProvider();
        DB::table($table)->insert(['auth_user_id' => 7, 'status' => 1, 'auth_real_name' => 'Original name']);

        $this->postJson($route, $this->submission())->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'status' => 1, 'auth_real_name' => 'Original name']);
        $this->assertDatabaseCount('certifi_log', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public static function apiRoutes(): iterable
    {
        yield 'personal' => ['/openapi/real_name_auth/person', 'certifi_person', 1];
        yield 'company' => ['/openapi/real_name_auth/company', 'certifi_company', 2];
    }

    private function submission(string $method = 'BillingFixture'): array
    {
        return [
            'certifi_type' => $method, 'card_type' => '1', 'idcard' => '11010519491231002X',
            'real_name' => 'Fixture name', 'company_name' => 'Fixture company', 'company_organ_code' => 'FIXTURE123',
        ];
    }

    private function registerPaidProvider(): void
    {
        $class = 'certification\\billing_fixture\\BillingFixturePlugin';
        if (!class_exists($class, false)) {
            class_alias(CertificationBillingFixture::class, $class);
        }

        DB::table('plugin')->insert([
            'module' => 'certification', 'name' => 'BillingFixture', 'status' => 1,
            'config' => '{"free":0,"amount":"12.50"}',
        ]);
    }

    private function prepareClientArea(): void
    {
        $this->createProductEditTables([
            'currencies', 'contacts', 'nav_group', 'developer', 'client_groups',
            'cart_session', 'friendly_links', 'menu_active', 'host', 'system_message',
            'zjmf_finance_api', 'customfields', 'customfieldsvalues',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        $settings = [
            'company_email', 'company_profile', 'main_address', 'main_phone', 'company_name', 'company_qq',
            'beta_version', 'second_verify_action_home', 'second_verify_action_home_type',
        ];
        foreach (array_fill_keys($settings, '') + ['clientarea_default_themes' => 'QRuser'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
    }

    private function assertNoCertificationWrites(): void
    {
        foreach (['certifi_person', 'certifi_company', 'certifi_log', 'invoices', 'invoice_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}

class CertificationBillingFixture
{
    public function collectionInfo(): array
    {
        return [];
    }

    public function personal(array $fields): string
    {
        \PHPUnit\Framework\Assert::assertSame('', $fields['phone']);
        return '<p>Fixture verification form</p>';
    }

    public function company(): array
    {
        return [];
    }
}

final class CertificationUploadFixture extends CertificationBillingFixture
{
    public function collectionInfo(): array
    {
        return [
            'attachment' => ['type' => 'file', 'required' => false, 'title' => '附件'],
            'remark' => ['type' => 'text', 'required' => true, 'title' => '备注'],
        ];
    }
}

final class CertificationScanFixture
{
    public function getCertifyId(string $name, string $card, ?string $type = null): array
    {
        return ['status' => 200, 'certify_id' => 'fixture-scan-id'];
    }

    public function generateScanForm(string $id): array
    {
        return ['url' => 'https://scan.example.invalid/'.$id];
    }
}
