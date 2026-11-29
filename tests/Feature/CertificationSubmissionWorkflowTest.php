<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public static function homeRoutes(): iterable
    {
        yield 'personal' => ['/person_certifi_post', 'certifi_person'];
        yield 'company' => ['/company_certifi_post', 'certifi_company'];
    }

    #[DataProvider('apiRoutes')]
    public function test_paid_certification_rolls_back_materials_and_log_if_invoice_item_write_fails(string $route, string $table, int $type): void
    {
        $this->registerPaidProvider();
        DB::unprepared("CREATE TRIGGER reject_fixture_item BEFORE INSERT ON invoice_items BEGIN SELECT RAISE(ABORT, 'fixture insert failure'); END");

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

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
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
            ->assertJsonMissingPath('CertifiHtml');
        $this->assertDatabaseCount('invoices', 2);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('Verified.paid', true)
            ->assertJsonPath('CertifiPlugin', 'BillingFixture')
            ->assertJsonPath('CertifiHtml', '<p>Fixture verification form</p>');
        $this->assertDatabaseCount('invoices', 2);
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
        yield 'company' => ['/v1/real_name_auth/company', 'certifi_company', 2];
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

    public function personal(): string
    {
        return '<p>Fixture verification form</p>';
    }

    public function company(): array
    {
        return [];
    }
}
