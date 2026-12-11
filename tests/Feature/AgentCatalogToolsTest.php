<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Business\AgentTools;
use App\Services\AgentIntegration\Business\CatalogTools;
use App\Services\AgentIntegration\Business\ToolDefinition;
use App\Services\AgentIntegration\Business\ToolFailure;
use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\ManagementSchema;
use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentCatalogToolsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::connection()->setTablePrefix('shd_');
        }
        app(IntegrationSchema::class)->ensure();
        app(ManagementSchema::class)->ensure();
        $this->createProductEditTables(['configuration', 'products', 'product_groups', 'product_first_groups', 'currencies',
            'pricing', 'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'user', 'auth_rule', 'auth_access', 'role', 'role_user', 'zjmf_finance_api']);
        if (!Schema::hasColumn('product_groups', 'alias')) {
            Schema::table('product_groups', static fn ($table) => $table->string('alias')->default(''));
        }
        app(CatalogPublicationSchema::class)->ensure();
        DB::table('configuration')->insert([
            ['setting' => 'domain', 'value' => 'https://catalog.example.test'],
            ['setting' => 'company_name', 'value' => 'Agent test'],
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_type' => 1, 'user_status' => 1], ['id' => 10, 'user_type' => 1, 'user_status' => 1],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1], ['id' => 2, 'code' => 'USD', 'default' => 0],
        ]);
        DB::table('product_first_groups')->insert([
            ['id' => 1, 'name' => 'Cloud'], ['id' => 2, 'name' => 'Dedicated'],
        ]);
        DB::table('product_groups')->insert([
            ['id' => 1, 'gid' => 1, 'name' => 'Standard', 'headline' => 'Original headline', 'alias' => 'standard', 'order_frm_tpl' => 'qrccart'],
            ['id' => 2, 'gid' => 2, 'name' => 'Premium', 'headline' => 'Premium services', 'alias' => '', 'order_frm_tpl' => 'qrccart'],
            ['id' => 3, 'gid' => 2, 'name' => 'Reserved', 'headline' => '', 'alias' => '', 'order_frm_tpl' => 'uuid'],
        ]);
        DB::table('products')->insert([
            ['id' => 3, 'gid' => 1, 'name' => 'Local cloud', 'description' => '<p>Existing description</p>', 'type' => 'other',
                'api_type' => 'normal', 'upstream_version' => 0, 'upstream_price_type' => '', 'upstream_price_value' => 0,
                'upstream_qty' => 0, 'upstream_stock_control' => 0, 'pay_type' => '{"pay_type":"recurring","custom_flag":2}',
                'config_option1' => 'supplier-secret', 'p_uid' => 0, 'location_version' => 5, 'update_time' => 1730000000],
            ['id' => 4, 'gid' => 1, 'name' => 'Supplier cloud', 'description' => '', 'type' => 'other',
                'api_type' => 'zjmf_api', 'upstream_version' => 1, 'upstream_price_type' => 'percent', 'upstream_price_value' => 110,
                'upstream_qty' => -5, 'upstream_stock_control' => 1, 'pay_type' => '{"pay_type":"recurring"}',
                'config_option1' => 'private-buffer', 'p_uid' => 0, 'location_version' => 1, 'update_time' => 1730000000],
        ]);
        $writer = app(\App\Services\Logic\ProductEditWriter::class);
        $writer->savePrices(3, [1 => ['monthly' => '10.17', 'msetupfee' => '0.13', 'annually' => '100.17']]);
        $writer->savePrices(4, [1 => ['monthly' => '10.00', 'msetupfee' => '2.00']]);
        Http::preventStrayRequests();
        $this->mock(\App\Services\Http\LegacyHttpClient::class)->shouldNotReceive('request', 'downstreamRequest', 'batch', 'batchPost');
    }

    public function test_group_listing_level_permissions_and_partial_updates(): void
    {
        $result = $this->tool('list_product_groups', ['per_page' => 3]);
        $this->assertSame(4, $result['total']);
        $this->assertSame([1, 1, 2], array_column($result['items'], 'level'));
        $this->assertSame([2], array_column($this->tool('list_product_groups', ['parent_id' => 2])['items'], 'id'));
        $this->assertSame(2, $this->tool('list_products', ['group_id' => 1])['total']);
        $this->assertSame(['Supplier cloud'], array_column($this->tool('list_products', ['search' => 'Supplier'])['items'], 'name'));

        $this->grant('ProductController::editFirstGroupPage', 'ProductController::saveProductFirstGroup');
        $this->assertSame('Cloud', $this->tool('get_product_group', ['level' => 1, 'group_id' => 1], 10)['name']);
        $this->withFailure('forbidden', fn () => $this->tool('get_product_group', ['level' => 2, 'group_id' => 1], 10));
        $payload = ['level' => 1, 'group_id' => 1, 'changes' => ['name' => 'Cloud updated'], 'idempotency_key' => 'group-a'];
        $this->assertFalse($this->tool('update_product_group', $payload, 10)['replayed']);
        $this->assertTrue($this->tool('update_product_group', $payload, 10)['replayed']);
        $this->assertSame('Cloud updated', DB::table('product_first_groups')->where('id', 1)->value('name'));
        $this->withFailure('forbidden', fn () => $this->tool('update_product_group', array_replace($payload, ['level' => 2]), 10));
        DB::table('auth_access')->delete();
        $this->withFailure('forbidden', fn () => $this->tool('update_product_group', $payload, 10));

        $this->tool('update_product_group', ['level' => 2, 'group_id' => 1, 'idempotency_key' => 'group-b',
            'changes' => ['tagline' => 'New tagline', 'publication' => ['seo_description' => 'New group description']]]);
        $group = $this->tool('get_product_group', ['level' => 2, 'group_id' => 1]);
        $this->assertSame('Original headline', $group['headline']);
        $this->assertSame('standard', $group['alias']);
        $this->assertSame('New group description', $group['publication']['seo_description']);
    }

    public function test_public_catalogue_reflects_patch_and_local_cycle_prices(): void
    {
        $this->tool('update_product_group', ['level' => 2, 'group_id' => 1, 'idempotency_key' => 'publish-group', 'changes' => [
            'publication' => ['publish_mode' => 'on', 'seo_description' => 'Group copy',
                'product_title_template' => '{product_name} | {group_name}', 'content_markdown' => 'Group **facts**'],
        ]]);
        $this->tool('update_product', ['product_id' => 3, 'idempotency_key' => 'patch-product', 'changes' => [
            'name' => 'Updated cloud', 'stock_control' => 1, 'qty' => 4, 'clientscount' => 2, 'clientscount_rule' => 1,
            'publication' => ['content_markdown' => 'Local **facts**'],
        ]]);
        DB::table('pricing')->where('type', 'product')->where('relid', 3)->update(['quarterly' => '-2.00']);
        $this->tool('update_product_prices', ['product_id' => 3, 'idempotency_key' => 'price-product', 'prices' => [
            ['cycle' => 'monthly', 'currency_id' => 1, 'amount' => '20.66'],
            ['cycle' => 'annually', 'currency_id' => 2, 'amount' => '9.34', 'setup_fee' => '0.66'],
        ]]);
        $data = $this->tool('get_product', ['product_id' => 3]);
        $this->assertSame(4, $data['available_stock']);
        $this->assertSame('recurring', $data['billing_type']);
        $this->assertSame('on', $data['group_publish_mode']);
        $this->assertSame('Local **facts**', $data['publication']['content_markdown']);
        $this->assertStringContainsString('Existing description', $data['description']);
        $this->assertStringNotContainsString('supplier-secret', json_encode($data, JSON_THROW_ON_ERROR));
        $rows = array_column($data['prices'][0]['cycles'], null, 'cycle');
        $this->assertSame(['cycle' => 'monthly', 'amount' => '20.66', 'setup_fee' => '0.13'], $rows['monthly']);
        $this->assertSame('100.17', $rows['annually']['amount']);
        $this->assertSame(-2.0, (float) DB::table('pricing')->where('type', 'product')->where('relid', 3)->where('currency', 1)->value('quarterly'));
        $this->assertSame(7, DB::table('products')->where('id', 3)->value('location_version'));
        $this->assertSame(['pay_type' => 'recurring', 'custom_flag' => 2, 'clientscount_rule' => 1],
            json_decode(DB::table('products')->where('id', 3)->value('pay_type'), true));

        $html = $this->get('/catalog/products/3')->assertOk()->assertSee('Updated cloud | Standard')
            ->assertSee('20.79 CNY')->assertSee('Local <strong>facts</strong>', false);
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html->getContent(), $jsonLd));
        $offers = json_decode($jsonLd[1], true, flags: JSON_THROW_ON_ERROR)['@graph'][0]['offers'];
        $this->assertSame('20.79', $offers[0]['price']);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('20.79 CNY')->assertSee('Group **facts**')->assertSee('Local **facts**');
        $this->get('/catalog/sitemap/products-1.xml')->assertOk()->assertSee('/catalog/products/3');
        $this->tool('update_product', ['product_id' => 3, 'idempotency_key' => 'remove-seo', 'changes' => ['publication' => ['publish_mode' => 'off']]]);
        $this->get('/catalog/products/3')->assertNotFound();
    }

    public function test_agent_cannot_change_supplier_price_or_stock_and_validates_templates(): void
    {
        $product = $this->tool('get_product', ['product_id' => 4]);
        $this->assertFalse($product['price_editable']);
        $this->assertSame(0, $product['available_stock']);
        $this->assertSame('11.00', array_column($product['prices'][0]['cycles'], null, 'cycle')['monthly']['amount']);
        $this->withFailure('forbidden', fn () => $this->tool('update_product_prices', ['product_id' => 4, 'idempotency_key' => 'supplier-price',
            'prices' => [['cycle' => 'monthly', 'currency_id' => 1, 'amount' => '2.00']]]));
        $this->withFailure('forbidden', fn () => $this->tool('update_product', ['product_id' => 4, 'idempotency_key' => 'supplier-stock',
            'changes' => ['qty' => 9]]));
        $this->tool('update_product', ['product_id' => 4, 'idempotency_key' => 'supplier-copy', 'changes' => ['name' => 'New supplier title']]);
        $this->assertSame('New supplier title', DB::table('products')->where('id', 4)->value('name'));

        $this->expectException(ValidationException::class);
        $this->tool('update_product_group', ['level' => 2, 'group_id' => 1, 'idempotency_key' => 'invalid-template',
            'changes' => ['publication' => ['product_title_template' => '{unknown}']]]);
    }

    public function test_audit_error_rolls_back_price_and_publication_patches(): void
    {
        $this->rejectDatabaseWrite('fail_catalog_audit', 'INSERT', DB::connection()->getTablePrefix().'agent_audit', 'audit blocked');
        foreach ([
            'update_product_prices' => ['prices' => [['currency_id' => 1, 'cycle' => 'monthly', 'amount' => '55.13']]],
            'update_product' => ['changes' => ['qty' => 9, 'publication' => ['seo_title' => 'Pending']]],
        ] as $tool => $arguments) {
            try {
                $this->tool($tool, $arguments + ['product_id' => 3, 'idempotency_key' => 'rollback']);
                self::fail('Expected the audit write to fail.');
            } catch (QueryException $error) {
                $this->assertStringContainsString('audit blocked', $error->getMessage());
            }
        }
        $this->assertSame('10.17', (string) DB::table('pricing')->where('type', 'product')->where('relid', 3)->value('monthly'));
        $this->assertSame('', app(PublicationSettings::class)->read('product', 3)['seo_title']);
        $this->assertSame(5, DB::table('products')->where('id', 3)->value('location_version'));
        $this->assertDatabaseCount(ManagementSchema::OPERATIONS, 0);
    }

    private function tool(string $name, array $arguments, int $adminId = 1): array
    {
        $credential = (object) ['id' => $adminId, 'admin_id' => $adminId, 'tools' => array_keys(CatalogTools::definitions())];
        $arguments = (array) json_decode(json_encode((object) $arguments, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        return app(AgentTools::class)->execute($credential, $name, $arguments, '192.0.2.44', 'catalog-test');
    }

    private function withFailure(string $code, callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected tool call to be rejected.');
        } catch (ToolFailure $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }

    private function grant(string ...$permissions): void
    {
        DB::table('role')->insert(['id' => 5, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 10, 'role_id' => 5]);
        foreach ($permissions as $key => $permission) {
            DB::table('auth_rule')->insert(['id' => $key + 100, 'name' => ToolDefinition::rule($permission), 'status' => 1,
                'app' => 'admin', 'type' => 'admin_url']);
            DB::table('auth_access')->insert(['rule_id' => $key + 100, 'role_id' => 5]);
        }
    }
}
