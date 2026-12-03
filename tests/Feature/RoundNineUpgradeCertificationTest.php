<?php

namespace Tests\Feature;

use App\Server\CustomException;
use App\Services\Logic\Upgrade;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RoundNineUpgradeCertificationTest extends TestCase
{
    use ProductEditDatabase;

    private ?string $certificateDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'plugin', 'certifi_person', 'certifi_company', 'certifi_log',
            'invoices', 'invoice_items', 'activity_log', 'user', 'host', 'products', 'product_upgrade_products',
        ]);
        $migration = require database_path('migrations/2026_11_28_000010_link_certification_attempts_to_invoices.php');
        $migration->up();
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'defaultgateway' => 'fixture_gateway'],
            ['id' => 8, 'status' => 1, 'defaultgateway' => 'fixture_gateway'],
        ]);
        foreach ([
            'certifi_open' => '1', 'certifi_business_open' => '1',
            'certifi_business_is_upload' => '0', 'certifi_business_is_author' => '0',
            'certifi_is_upload' => '2', 'certifi_business_author_path' => '',
            'cookie_clientarea_nmae' => 'round-nine-certification-fixture',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('products')->insert(['id' => 21, 'config_options_upgrade' => 1]);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active']);
        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'round-nine-fixture'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    public static function invalidCertificationParameters(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach (['person', 'company'] as $kind) {
                foreach ([
                    'missing' => [], 'empty' => ['card_type' => ''], 'boolean' => ['card_type' => true],
                    'array' => ['card_type' => ['1']], 'float' => ['card_type' => 1.0],
                    'out of range' => ['card_type' => 2],
                    'invalid identity' => ['card_type' => '1', 'idcard' => ['nested']],
                    'invalid name' => ['card_type' => '1', 'real_name' => ['nested']],
                ] as $name => $payload) {
                    yield "$prefix $kind $name" => ["/$prefix/real_name_auth/$kind", $payload];
                }
            }
        }
    }

    #[DataProvider('invalidCertificationParameters')]
    public function test_missing_or_non_scalar_identity_inputs_are_business_errors_without_writes(string $route, array $payload): void
    {
        $this->postJson($route, $payload)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonMissingPath('exception')->assertJsonMissingPath('trace');
        $this->assertNoCertificationWrites();
    }

    public static function certificationRoutes(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach (['person', 'company'] as $kind) {
                foreach ([0, '0', 1, '1'] as $cardType) {
                    yield $prefix.' '.$kind.' '.get_debug_type($cardType).' '.$cardType => [
                        "/$prefix/real_name_auth/$kind", 'certifi_'.$kind, $cardType,
                    ];
                }
            }
        }
    }

    #[DataProvider('certificationRoutes')]
    public function test_valid_string_or_integer_card_types_keep_manual_submission_and_authenticated_owner(string $route, string $table, int|string $cardType): void
    {
        $this->certificateDirectory = sys_get_temp_dir().'/zjmf-round-nine-certification-'.bin2hex(random_bytes(8));
        mkdir($this->certificateDirectory, 0700);
        config(['certificate' => $this->certificateDirectory.'/']);
        file_put_contents($this->certificateDirectory.'/fixture-front.png', 'isolated front image fixture');
        file_put_contents($this->certificateDirectory.'/fixture-back.png', 'isolated back image fixture');
        $this->postJson($route, [
            'certifi_type' => 'artificial', 'card_type' => $cardType, 'idcard' => '11010519491231002X',
            'real_name' => 'Fixture name', 'company_name' => 'Fixture company', 'company_organ_code' => 'FIXTURE123',
            'idimage' => ['fixture-front.png', 'fixture-back.png'], 'uid' => 8,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'auth_card_type' => (int) $cardType, 'status' => 3]);
        $this->assertDatabaseMissing($table, ['auth_user_id' => 8]);
        $this->assertDatabaseCount('certifi_log', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public static function missingCertificationFields(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach (['person', 'company'] as $kind) {
                yield "$prefix $kind" => ["/$prefix/real_name_auth/$kind"];
            }
        }
    }

    #[DataProvider('missingCertificationFields')]
    public function test_valid_card_type_with_missing_identity_uses_existing_required_field_validation(string $route): void
    {
        $this->postJson($route, ['card_type' => '1', 'certifi_type' => 'artificial'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '身份证必填');
        $this->assertNoCertificationWrites();
    }

    public static function deniedUpgrades(): iterable
    {
        yield 'unavailable product upgrade' => ['product', 'Active', 1, 7, '当前产品无法升级或降级可配置项'];
        yield 'inactive instance' => ['configoptions', 'Suspended', 1, 7, '产品未激活'];
        yield 'disabled configuration upgrade' => ['configoptions', 'Active', 0, 7, '产品未开启配置项升级'];
        yield 'different owner' => ['configoptions', 'Active', 1, 8, '产品未激活'];
    }

    #[DataProvider('deniedUpgrades')]
    public function test_upgrade_business_rejections_use_the_registered_exception_type(string $type, string $status, int $enabled, int $owner, string $message): void
    {
        DB::table('host')->where('id', 11)->update(['domainstatus' => $status, 'uid' => $owner]);
        DB::table('products')->where('id', 21)->update(['config_options_upgrade' => $enabled]);
        try {
            (new Upgrade())->judgeUpgradeConfigError(11, $type, 7);
            $this->fail('Expected a business rejection.');
        } catch (CustomException $exception) {
            $this->assertSame(400, $exception->getCode());
            $this->assertSame($message, $exception->getMessage());
        }
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_eligible_product_and_configuration_upgrades_still_pass(): void
    {
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        $upgrade = new Upgrade();
        $this->assertTrue($upgrade->judgeUpgradeConfigError(11, 'product', 7));
        $this->assertTrue($upgrade->judgeUpgradeConfigError(11, 'configoptions', 7));
    }

    public static function prefixes(): iterable
    {
        yield 'openapi' => ['openapi'];
        yield 'v1' => ['v1'];
    }

    #[DataProvider('prefixes')]
    public function test_checkout_of_ineligible_host_returns_business_json_instead_of_500(string $prefix): void
    {
        $this->postJson("/$prefix/hosts/11/actions/upgrade/checkout")
            ->assertStatus(400)->assertExactJson(['status' => 400, 'msg' => '当前产品无法升级或降级可配置项']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_home_upgrade_page_keeps_its_existing_json_contract_for_business_denial(): void
    {
        DB::table('products')->where('id', 21)->update(['config_options_upgrade' => 0]);
        $this->getJson('/upgrade/index/11')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '产品未开启配置项升级');
    }

    public static function invalidUpgradeParameters(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach ([
                'missing product' => ['hosts/11/actions/upgrade', [], 'Please select an item'],
                'array product' => ['hosts/11/actions/upgrade', ['product_id' => ['21']], 'Please select an item'],
                'boolean product' => ['hosts/11/actions/upgrade', ['product_id' => true], 'Please select an item'],
                'array payment' => ['hosts/11/actions/upgrade/checkout', ['payment' => ['bank']], 'Parameter error'],
                'array cycle' => ['hosts/11/actions/upgrade', ['billingcycle' => ['monthly']], 'Parameter error'],
            ] as $name => [$path, $payload, $message]) {
                yield "$prefix $name" => ["/$prefix/$path", $payload, $message];
            }
            foreach (['hosts', 'products'] as $type) {
                foreach ([[], ['configoption' => 'not-an-array'], ['configoption' => []]] as $key => $payload) {
                    yield "$prefix $type missing configuration $key" => [
                        "/$prefix/$type/11/actions/upgradeconfig", $payload, 'Please select a configuration item',
                    ];
                }
            }
        }
    }

    #[DataProvider('invalidUpgradeParameters')]
    public function test_upgrade_parameters_fail_without_exposing_php_errors_or_creating_bills(string $route, array $payload, string $message): void
    {
        Exceptions::fake();
        $this->postJson($route, $payload)->assertOk()->assertExactJson(['status' => 400, 'msg' => $message]);
        Exceptions::assertNothingReported();
        $this->assertDatabaseCount('invoices', 0);
    }

    public static function upgradeConfigRoutes(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach (['hosts', 'products'] as $type) {
                yield "$prefix $type" => ["/$prefix/$type/11/actions/upgradeconfig"];
            }
        }
    }

    #[DataProvider('upgradeConfigRoutes')]
    public function test_upgrade_internal_sql_failure_is_reported_but_not_returned_to_the_client(string $route): void
    {
        Exceptions::fake();
        DB::statement('DROP TABLE product_upgrade_products');
        $this->postJson($route)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => '操作失败，请稍后重试']);
        Exceptions::assertReported(\Illuminate\Database\QueryException::class);
        Exceptions::assertReportedCount(1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public static function expiredPromoQuotes(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach ([
                ['PUT', 'hosts/11/actions/upgrade/promo', 'product', 'Please select a new product'],
                ['DELETE', 'hosts/11/actions/upgrade/promo', 'product', 'Please select a new product'],
                ['PUT', 'hosts/11/actions/upgradeconfig/promo', 'config', 'Please select a configuration item'],
                ['DELETE', 'hosts/11/actions/upgradeconfig/promo', 'config', 'Please reselect the configuration'],
                ['PUT', 'products/11/actions/upgradeconfig/promo', 'config', 'Please select a configuration item'],
                ['DELETE', 'products/11/actions/upgradeconfig/promo', 'config', 'Please select a configuration item'],
            ] as [$method, $path, $type, $message]) {
                foreach (['missing', 'expired', 'scalar', 'missing field', 'wrong field type'] as $shape) {
                    yield "$prefix $method $path $shape" => [$method, "/$prefix/$path", $type, $message, $shape];
                }
            }
        }
    }

    #[DataProvider('expiredPromoQuotes')]
    public function test_upgrade_promo_rejects_missing_expired_or_malformed_quotes_before_any_mutation(string $method, string $route, string $type, string $message, string $shape): void
    {
        Exceptions::fake();
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        DB::table('host')->where('id', 11)->update(['promoid' => 99]);
        $key = 'upgrade_down_'.$type.'_7_11';
        $quote = $type === 'product' ? ['pid' => 22, 'billingcycle' => 'monthly'] : ['configoptions' => [1 => 2]];
        match ($shape) {
            'expired' => Cache::put($key, $quote, now()->subSecond()),
            'scalar' => Cache::put($key, 'invalid quote'),
            'missing field' => Cache::put($key, $type === 'product' ? ['pid' => 22] : ['currencyid' => 1]),
            'wrong field type' => Cache::put($key, $type === 'product' ? ['pid' => [], 'billingcycle' => 'monthly'] : ['configoptions' => 'invalid']),
            default => null,
        };
        $before = Cache::get($key);
        $payload = [
            'promo_code' => 'FIXTURE', 'pormo_code' => 'FIXTURE',
            'payment' => ['unused extra field'], 'billingcycle' => ['unused extra field'],
        ];
        $this->json($method, $route, $payload)->assertOk()->assertExactJson(['status' => 400, 'msg' => $message]);
        Exceptions::assertNothingReported();
        $this->assertSame($before, Cache::get($key));
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 7, 'promoid' => 99]);
        $this->assertDatabaseCount('invoices', 0);
    }

    public static function missingPromoCodes(): iterable
    {
        foreach (['openapi', 'v1'] as $prefix) {
            foreach ([
                ['hosts/11/actions/upgrade/promo', 'promo_code', '未检测到优惠码'],
                ['hosts/11/actions/upgradeconfig/promo', 'pormo_code', 'Invalid offer code'],
                ['products/11/actions/upgradeconfig/promo', 'pormo_code', 'Invalid offer code'],
            ] as [$path, $field, $message]) {
                foreach (['missing' => [], 'empty' => [$field => ''], 'array' => [$field => ['fixture']], 'boolean' => [$field => true]] as $name => $payload) {
                    yield "$prefix $path $name" => ["/$prefix/$path", $payload, $message];
                }
            }
        }
    }

    #[DataProvider('missingPromoCodes')]
    public function test_missing_or_non_string_promo_code_is_rejected_without_throwing(string $route, array $payload, string $message): void
    {
        Exceptions::fake();
        $this->putJson($route, $payload)->assertOk()->assertExactJson(['status' => 400, 'msg' => $message]);
        Exceptions::assertNothingReported();
        $this->assertDatabaseCount('invoices', 0);
    }

    #[DataProvider('prefixes')]
    public function test_removing_a_product_promo_with_a_valid_quote_preserves_its_existing_success_contract(string $prefix): void
    {
        Exceptions::fake();
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        DB::table('host')->where('id', 11)->update(['promoid' => 99]);
        Cache::put('upgrade_down_product_7_11', ['pid' => 22, 'billingcycle' => 'monthly', 'promo_code' => 'OLD']);
        $this->deleteJson("/$prefix/hosts/11/actions/upgrade/promo")
            ->assertOk()->assertExactJson(['status' => 200, 'msg' => 'Successfully removed promo code']);
        $this->assertSame(['pid' => 22, 'billingcycle' => 'monthly', 'promo_code' => ''], Cache::get('upgrade_down_product_7_11'));
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 7, 'promoid' => 0]);
        Exceptions::assertNothingReported();
    }

    private function assertNoCertificationWrites(): void
    {
        foreach (['certifi_person', 'certifi_company', 'certifi_log', 'invoices', 'invoice_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    protected function tearDown(): void
    {
        if ($this->certificateDirectory !== null) {
            foreach (glob($this->certificateDirectory.'/*') as $file) {
                unlink($file);
            }
            rmdir($this->certificateDirectory);
        }
        parent::tearDown();
    }
}
