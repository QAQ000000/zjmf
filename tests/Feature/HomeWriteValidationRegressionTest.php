<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeWriteValidationRegressionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'plugin', 'invoices', 'invoice_items', 'accounts', 'credit',
            'voucher_post', 'certifi_person', 'certifi_company', 'certifi_log', 'activity_log', 'user',
        ]);
        (require database_path('migrations/2026_11_28_000010_link_certification_attempts_to_invoices.php'))->up();
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1, 'credit' => '0.00'],
            ['id' => 8, 'username' => 'Other', 'status' => 1, 'currency' => 1, 'credit' => '0.00'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => '1.00']);
        DB::table('plugin')->insert(['name' => 'Dpayment', 'status' => 1, 'module' => 'gateways']);
        foreach ([
            'cookie_clientarea_nmae' => 'home-write-validation-fixture',
            'addfunds_enabled' => '1', 'addfunds_minimum' => '0.01', 'addfunds_maximum' => '100',
            'addfunds_maximum_balance' => '1000000', 'addfunds_require_order' => '0',
            'certifi_open' => '1', 'certifi_is_upload' => '2',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'Owner'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withToken($token);
        $this->withoutExceptionHandling();
    }

    public static function malformedRechargeAmounts(): iterable
    {
        yield 'scientific notation' => ['1e1'];
        yield 'signed exponent' => ['1E+1'];
        yield 'array' => [['10']];
        yield 'null' => [null];
        yield 'boolean' => [true];
    }

    #[DataProvider('malformedRechargeAmounts')]
    public function test_recharge_rejects_non_decimal_input_without_creating_a_bill(mixed $amount): void
    {
        $this->postJson('/recharge', ['payment' => 'Dpayment', 'amount' => $amount])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '0.00']);
    }

    public function test_recharge_preserves_cents_at_the_balance_ceiling(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '999999.90']);
        $response = $this->postJson('/recharge', ['payment' => 'Dpayment', 'amount' => '0.10'])
            ->assertOk()->assertJsonPath('status', 200);
        $id = $response->json('data.invoice_id');
        $this->assertDatabaseHas('invoices', ['id' => $id, 'uid' => 7, 'total' => '0.10', 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $id, 'amount' => '0.10']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '999999.90']);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_recharge_rejects_one_cent_above_the_balance_ceiling(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '999999.90']);
        $this->postJson('/recharge', ['payment' => 'Dpayment', 'amount' => '0.11'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
    }

    public function test_replacing_and_cleaning_up_old_recharge_returns_wallet_credit_once(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '10.00']);
        DB::table('invoices')->insert(['id' => 91, 'uid' => 7, 'type' => 'recharge', 'status' => 'Unpaid',
            'create_time' => time() - 86400, 'subtotal' => '10.00', 'total' => '6.75', 'credit' => '3.25']);
        DB::table('invoice_items')->insert(['invoice_id' => 91, 'uid' => 7, 'type' => 'recharge']);

        $this->postJson('/recharge', ['payment' => 'Dpayment', 'amount' => '5.00'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 91, 'is_delete' => 1, 'credit' => '0.00']);

        $cron = new Cron();
        $config = ['cron_order_unpaid_time_high' => 0, 'cron_order_unpaid_time' => 0];
        $cron->order($config);
        $cron->order($config);

        $this->assertDatabaseMissing('invoices', ['id' => 91]);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => 91]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '13.25']);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'relid' => 91, 'amount' => '-3.25']);
        $this->assertDatabaseCount('credit', 1);
    }

    public static function previousRechargeProtection(): iterable
    {
        yield 'partial payment' => ['receipt'];
        yield 'legacy combination' => ['combination'];
    }

    #[DataProvider('previousRechargeProtection')]
    public function test_recharge_preserves_existing_funded_or_reserved_invoice(string $protection): void
    {
        DB::table('invoices')->insert(['id' => 91, 'uid' => 7, 'type' => 'recharge', 'status' => 'Unpaid',
            'create_time' => time() - 86400, 'subtotal' => '10.00', 'total' => '10.00', 'credit' => 0]);
        if ($protection === 'receipt') {
            DB::table('accounts')->insert(['invoice_id' => 91, 'uid' => 7, 'amount_in' => '3.25']);
        } else {
            DB::table('invoices')->insert(['id' => 92, 'uid' => 7, 'type' => 'combine', 'status' => 'Unpaid']);
            DB::table('invoice_items')->insert(['invoice_id' => 92, 'uid' => 7, 'type' => 'combine', 'rel_id' => 91]);
        }

        $this->postJson('/recharge', ['payment' => 'Dpayment', 'amount' => '5.00'])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertDatabaseHas('invoices', ['id' => 91, 'status' => 'Unpaid', 'is_delete' => 0]);
        $this->assertSame([91], DB::table('invoices')->where('type', 'recharge')->pluck('id')->all());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '0.00']);
        $this->assertDatabaseCount('credit', 0);
    }

    public static function incompletePersonalSubmissions(): iterable
    {
        yield 'missing card number' => ['idcard', null, true];
        yield 'empty card number' => ['idcard', '', false];
        yield 'null card number' => ['idcard', null, false];
        yield 'array card number' => ['idcard', ['11010519491231002X'], false];
        yield 'missing name' => ['real_name', null, true];
        yield 'empty name' => ['real_name', '', false];
        yield 'null name' => ['real_name', null, false];
        yield 'array name' => ['real_name', ['Owner'], false];
        yield 'array method' => ['certifi_type', ['artificial'], false];
        yield 'array card type' => ['card_type', ['1'], false];
        yield 'unknown card type' => ['card_type', '2', false];
        yield 'array phone' => ['phone', ['12345'], false];
        yield 'array bank' => ['bank', ['bank'], false];
    }

    #[DataProvider('incompletePersonalSubmissions')]
    public function test_personal_submission_rejects_missing_and_invalid_fields_without_writes(string $field, mixed $value, bool $omit): void
    {
        $payload = $this->personalSubmission();
        if ($omit) {
            unset($payload[$field]);
        } else {
            $payload[$field] = $value;
        }
        $response = $this->postJson('/person_certifi_post', $payload)->assertOk();
        $this->assertContains($response->json('status'), [400, 406]);
        $this->assertNoCertificationWrites();
    }

    public function test_personal_submission_defaults_to_a_mainland_identity_card(): void
    {
        $payload = $this->personalSubmission();
        unset($payload['card_type']);
        $this->postJson('/person_certifi_post', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('certifi_person', ['auth_user_id' => 7, 'auth_card_type' => 1, 'status' => 3]);
        $this->assertDatabaseCount('certifi_log', 1);
    }

    public function test_two_identical_invalid_addresses_both_fail_and_do_not_prime_success_cache(): void
    {
        $payload = $this->address();
        unset($payload['detail']);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->postJson('/voucher/voucherpost', $payload)->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertNull(Cache::get('voucher_address_post_7'));
        $this->assertDatabaseCount('voucher_post', 0);
    }

    public function test_successful_address_retry_is_deduplicated_and_optional_fields_are_empty(): void
    {
        $payload = $this->address();
        unset($payload['phone'], $payload['post']);
        $this->postJson('/voucher/voucherpost', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/voucher/voucherpost', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('voucher_post', 1);
        $this->assertDatabaseHas('voucher_post', ['uid' => 7, 'phone' => '', 'post' => '', 'detail' => '123 Fixture St']);
    }

    public function test_array_address_is_not_accepted_or_cached_as_a_success(): void
    {
        $this->postJson('/voucher/voucherpost', ['detail' => ['bad']] + $this->address())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertNull(Cache::get('voucher_address_post_7'));
        $this->assertDatabaseCount('voucher_post', 0);
    }

    public function test_address_update_still_checks_the_authenticated_owner(): void
    {
        DB::table('voucher_post')->insert(['id' => 91, 'uid' => 8] + $this->address());
        $this->postJson('/voucher/voucherpost', ['id' => 91] + $this->address())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('voucher_post', ['id' => 91, 'uid' => 8]);
        $this->assertNull(Cache::get('voucher_address_post_7'));
    }

    private function personalSubmission(): array
    {
        return ['certifi_type' => 'artificial', 'card_type' => '1', 'idcard' => '11010519491231002X', 'real_name' => 'Owner'];
    }

    private function address(): array
    {
        return ['username' => 'Owner', 'province' => 'A', 'city' => 'B', 'region' => 'C', 'detail' => '123 Fixture St', 'phone' => '', 'post' => '', 'default' => '1'];
    }

    private function assertNoCertificationWrites(): void
    {
        foreach (['certifi_person', 'certifi_log', 'invoices', 'invoice_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
