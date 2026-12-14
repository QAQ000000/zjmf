<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Renew;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class OpenApiBatchRenewPreviewTest extends TestCase
{
    use ProductEditDatabase;

    private const JWT_KEY = 'isolated-openapi-batch-renew-fixture-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'contacts', 'currencies',
            'host', 'invoice_items', 'invoices', 'nav_group', 'orders', 'pricing',
            'product_config_groups', 'product_config_links', 'products', 'renew_cycle',
            'user', 'plugin', 'user_product_bates', 'user_products',
        ]);
        config(['zjmf.jwt_key' => self::JWT_KEY]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'batch-renew-fixture-cookie']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        foreach ([7, 8] as $uid) {
            DB::table('clients')->insert([
                'id' => $uid, 'status' => 1, 'currency' => 1,
                'username' => 'fixture-'.$uid, 'defaultgateway' => 'fixture',
            ]);
        }
        DB::table('contacts')->insert([
            ['id' => 81, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets'],
            ['id' => 82, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets,products'],
            ['id' => 83, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 84, 'uid' => 8, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Fixture', 'api_type' => 'normal', 'pay_method' => 'prepayment',
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_cycle_type' => 'day'], JSON_THROW_ON_ERROR),
        ]);
        foreach ([41 => 7, 42 => 8] as $hostId => $uid) {
            DB::table('host')->insert([
                'id' => $hostId, 'uid' => $uid, 'productid' => 11, 'dedicatedip' => "192.0.2.$hostId",
                'billingcycle' => 'monthly', 'domainstatus' => 'Active', 'amount' => '18.25',
                'regdate' => 1735689600, 'nextduedate' => 1767225600,
            ]);
        }
        $pricing = ['relid' => 11, 'type' => 'product', 'currency' => 1];
        foreach (config('price_type') as [$price, $setup]) {
            $pricing[$price] = -1;
            $pricing[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($pricing, ['monthly' => '27.50', 'quarterly' => '68.75']));
    }

    public static function routes(): array
    {
        return [
            'hosts' => ['/openapi/hosts/renew/batch'],
            'products' => ['/openapi/products/renew/batch'],
        ];
    }

    public function test_home_batch_preview_uses_fixed_dates_and_rejects_unavailable_changes(): void
    {
        DB::table('products')->update(['pay_type' => '{"pay_type":"recurring"}']);
        $this->postJson('/host/batchrenewpage', ['host_ids' => [41]], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', '18.25')
            ->assertJsonPath('data.hosts.0.nextduedate_renew', strtotime('+1 month', 1767225600));
        $this->postJson('/host/batchrenewpage', ['host_ids' => [41], 'cycles' => [41 => 'annually']], $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_admin_preview_and_batch_invoice_accept_partial_manual_amounts(): void
    {
        $second = (array) DB::table('host')->where('id', 41)->first();
        DB::table('host')->insert(array_replace($second, ['id' => 43]));
        $data = (new \App\Services\Logic\OpenApiBatchRenewalPreview())
            ->quoteForHosts(7, [41, 43], [], [41 => 0]);
        $this->assertSame(200, $data['status']);
        $this->assertSame('18.25', $data['data']['total']);
        $hosts = array_column($data['data']['hosts'], null, 'id');
        $this->assertSame('0.00', $hosts[41]['amount']);
        $this->assertEquals('18.25', $hosts[43]['amount']);

        $renew = new Renew();
        $renew->is_admin = true;
        $renew->uid = 7;
        $result = $renew->setOtherParams([41 => 0])->batchRenew([41, 43], [41 => 'monthly', 43 => 'monthly']);
        $this->assertSame(200, $result['status']);
        $this->assertEquals('18.25', DB::table('invoices')->sole()->total);
        $this->assertSame(DB::connection()->getDriverName() === 'mysql' ? ['0.00', '18.25'] : [0, 18.25],
            DB::table('invoice_items')->orderBy('rel_id')->pluck('amount')->all());
    }

    #[DataProvider('routes')]
    public function test_omitted_cycle_uses_the_current_cycle_and_preserves_the_preview_response(string $route): void
    {
        $before = DB::table('host')->get()->all();

        $this->getJson($route.'?ids[]=41', $this->identity(7, 82))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.currency.code', 'CNY')
            ->assertJsonCount(1, 'data.hosts')
            ->assertJsonPath('data.hosts.0.id', 41)
            ->assertJsonPath('data.hosts.0.billingcycle', 'monthly')
            ->assertJsonPath('data.hosts.0.amount', DB::connection()->getDriverName() === 'mysql' ? '18.25' : 18.25)
            ->assertJsonPath('data.total', '18.25');

        $this->assertEquals($before, DB::table('host')->get()->all());
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('renew_cycle');
    }

    #[DataProvider('routes')]
    public function test_invalid_cycle_input_is_rejected_before_querying_prices(string $route): void
    {
        $pricesRead = 0;
        DB::listen(function (QueryExecuted $query) use (&$pricesRead): void {
            if (preg_match('/from [`"]pricing[`"]/i', $query->sql)) {
                $pricesRead++;
            }
        });

        foreach (['monthly', [41 => ['monthly']], [41 => 'unsupported'], [41 => 'free'], [41 => 'ontrial']] as $cycles) {
            $this->getJson($route.'?'.http_build_query(['ids' => [41], 'billingcycles' => $cycles]), $this->identity())
                ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }

        $this->assertSame(0, $pricesRead);
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('routes')]
    public function test_foreign_ids_and_contacts_without_product_permissions_are_rejected(string $route): void
    {
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        foreach ([81, 83, 84, 99] as $contactId) {
            $this->getJson($route.'?ids[]=41', $this->identity(7, $contactId))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }

        $this->getJson($route.'?ids[]=41&ids[]=42&uid=8', $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->getJson($route.'?ids[][id]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertSame([], $writes);
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('routes')]
    public function test_a_transfer_during_price_lookup_discards_the_preview(string $route): void
    {
        $transferred = false;
        DB::listen(function (QueryExecuted $query) use (&$transferred): void {
            if (!$transferred && preg_match('/from [`"]pricing[`"]/i', $query->sql)) {
                $transferred = true;
                DB::table('host')->where('id', 41)->update(['uid' => 8, 'dedicatedip' => '192.0.2.100']);
            }
        });

        $this->getJson($route.'?ids[]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');

        $this->assertTrue($transferred);
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 8, 'dedicatedip' => '192.0.2.100']);
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('routes')]
    public function test_resource_price_for_current_cycle_matches_its_new_invoice_after_product_rebinding(string $route): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => 'resource']);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->where('id', 11)->update(['api_type' => 'normal']);

        $response = $this->getJson($route.'?ids[]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.hosts.0.billingcycle', 'monthly');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseHas('host', ['id' => 41, 'amount' => '18.25', 'binding_api_type' => 'resource']);

        $checkout = $this->postJson($route, ['ids' => [41], 'billingcycles' => [41 => 'monthly']], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $invoice = DB::table('invoices')->find($checkout->json('data.invoice_id'));
        $this->assertEquals('27.50', $invoice->total);
        $this->assertSame('27.50', $response->json('data.total'));
        $this->assertEquals($invoice->total, $response->json('data.hosts.0.amount'));
    }

    public function test_single_resource_previews_match_invoice_at_the_existing_cycle(): void
    {
        \Illuminate\Support\Facades\Schema::create('res_products', static function ($table): void {
            $table->unsignedInteger('productid');
            $table->string('price_type');
        });
        DB::table('products')->where('id', 11)->update(['api_type' => 'resource']);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->where('id', 11)->update(['api_type' => 'normal']);

        $routes = ['/host/renewpage?hostid=41', '/openapi/hosts/41/renew', '/openapi/products/41/renew'];
        foreach ($routes as $route) {
            $this->getJson($route, $this->identity())->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.host.amount', '27.50')->assertJsonPath('data.cycle.0.amount', '27.50');
        }
        $this->getJson('/host/renewpageview?hostid=41', $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cycle.0.amount', '27.50');
        $this->assertDatabaseEmpty('invoices');
        $response = $this->postJson('/openapi/hosts/41/renew', ['billingcycle' => 'monthly'], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => $response->json('data.invoiceid'), 'total' => '27.50']);
        $this->assertDatabaseHas('host', ['id' => 41, 'amount' => '18.25']);
    }

    public function test_changed_cycle_quote_caps_fixed_discount_at_the_renewal_amount(): void
    {
        DB::table('host')->where('id', 41)->update(['flag' => 1]);
        DB::table('clients')->where('id', 7)->update(['groupid' => 1]);
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 1]);
        DB::table('user_product_bates')->insert(['products' => 1, 'user' => 1, 'type' => 2, 'bates' => '100.00']);

        $this->getJson('/openapi/hosts/41/renew?billingcycle=quarterly', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.host.amount', '0.00')
            ->assertJsonPath('data.host.saleproducts', '68.75');
        $this->getJson('/openapi/hosts/renew/batch?ids[]=41&billingcycles[41]=quarterly', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', '0.00')
            ->assertJsonPath('data.totalsale', '68.75');
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('routes')]
    public function test_trial_with_no_renewable_cycle_returns_a_business_error(string $route): void
    {
        DB::table('host')->where('id', 41)->update(['billingcycle' => 'ontrial']);
        DB::table('pricing')->update(['monthly' => -1, 'quarterly' => -1, 'ontrial' => 1]);
        DB::table('products')->where('id', 11)->update([
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 1], JSON_THROW_ON_ERROR),
        ]);

        $this->getJson($route.'?ids[]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
    }

    #[DataProvider('routes')]
    public function test_available_changed_cycle_matches_invoice_and_disabled_cycle_is_unavailable(string $route): void
    {
        $quarterly = ['ids' => [41], 'billingcycles' => [41 => 'quarterly']];
        $response = $this->getJson($route.'?'.http_build_query($quarterly), $this->identity())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.hosts.0.billingcycle', 'quarterly')
            ->assertJsonPath('data.total', '68.75');
        $this->assertDatabaseEmpty('invoices');
        $checkout = $this->postJson($route, $quarterly, $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => $checkout->json('data.invoice_id'), 'total' => $response->json('data.total')]);
        $this->assertDatabaseHas('renew_cycle', ['new_cycle' => 'quarterly', 'new_recurring_amount' => '68.75']);

        DB::table('pricing')->update(['quarterly' => -1, 'monthly' => -1]);
        $this->getJson($route.'?'.http_build_query($quarterly), $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->getJson($route.'?ids[]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.hosts.0.billingcycle', 'monthly')
            ->assertJsonPath('data.total', '18.25');
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_original_price_lookup_rejects_an_unknown_cycle_without_selecting_a_price_column(): void
    {
        $pricesRead = 0;
        DB::listen(function (QueryExecuted $query) use (&$pricesRead): void {
            if (preg_match('/from [`"]pricing[`"]/i', $query->sql)) {
                $pricesRead++;
            }
        });

        $this->assertSame(-1, (new Renew())->unchangePrice(41, 'unsupported', 1));
        $this->assertSame(0, $pricesRead);
    }

    public function test_legacy_monthly_catalog_cycle_is_available_for_existing_monthly_contracts(): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"monthly"}']);
        DB::table('host')->where('id', 41)->update(['billingcycle' => 'quarterly']);
        $product = new Product();
        $this->assertSame(['monthly'], array_column($product->getProductCycle(11, 1), 'billingcycle'));
        $this->assertFalse($product->checkProductPrice(11, 'monthly', 1));
        $this->assertSame([], $product->getProductCycle(11, 1, 41, 'quarterly', '18.25'));

        $route = '/openapi/hosts/renew/batch';
        $payload = ['ids' => [41], 'billingcycles' => [41 => 'monthly']];
        $this->getJson($route.'?'.http_build_query($payload), $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->postJson($route, $payload, $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertDatabaseEmpty('invoices');

        $this->getJson($route.'?ids[]=41', $this->identity())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.hosts.0.billingcycle', 'quarterly')
            ->assertJsonPath('data.total', '18.25');
        DB::table('host')->where('id', 41)->update(['billingcycle' => 'monthly']);
        $this->getJson($route.'?'.http_build_query($payload), $this->identity())
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.hosts.0.billingcycle', 'monthly')
            ->assertJsonPath('data.total', '18.25');
        $this->postJson($route, $payload, $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('renew_cycle', ['new_cycle' => 'monthly', 'new_recurring_amount' => '18.25']);
    }

    private function identity(int $uid = 7, int $contactId = 0): array
    {
        $token = JWT::encode([
            'userinfo' => ['id' => $uid, 'username' => 'fixture-client', 'contactid' => $contactId],
            'exp' => time() + 60,
        ], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
