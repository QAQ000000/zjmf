<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdvancedOptionsController;
use App\Http\Controllers\Admin\ConfigGeneralController;
use App\Http\Controllers\Admin\ConfigOptionsController;
use App\Http\Controllers\Admin\ContractController;
use App\Http\Controllers\Admin\SaleController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminConfigurationMissingDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'user', 'configuration', 'products', 'product_config_options', 'product_config_options_sub',
            'product_config_links', 'product_config_groups', 'product_config_options_links',
            'affiliate_ladder', 'sale_ladder', 'sales_product_groups', 'sale_products',
            'contract_pdf', 'contract', 'clients', 'host', 'orders', 'invoice_items', 'currencies',
        ]);
        // The signing controllers also support these optional legacy template fields.
        Schema::table('contract', function (Blueprint $table): void {
            $table->string('email')->default('');
            $table->integer('inscribe_custom')->default(0);
        });
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
        foreach ([AdvancedOptionsController::class, ConfigGeneralController::class, ConfigOptionsController::class,
            ContractController::class, SaleController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $this->app->instance($class, $controller);
        }
    }

    public static function missingReferences(): iterable
    {
        foreach (['missing' => '', 'empty' => '?id=', 'zero' => '?id=0'] as $state => $query) {
            yield 'affiliate ladder '.$state => ['/admin/aff/edit_affladderpage'.$query, 'GET'];
            yield 'sales ladder '.$state => ['/admin/sale/edit_saleladderpage'.$query, 'GET'];
            yield 'contract '.$state => ['/admin/contract/contract_page'.$query, 'GET'];
            yield 'linked option '.$state => ['/admin/options/getNextLinkAgeList'.$query, 'GET'];
            yield 'sales group deletion '.$state => ['/admin/sale/del_salegroup'.$query, 'DELETE'];
            yield 'sales ladder deletion '.$state => ['/admin/sale/del_saleladder'.$query, 'DELETE'];
            yield 'affiliate ladder deletion '.$state => ['/admin/aff/del_affladder'.$query, 'DELETE'];
        }
        foreach (['', '?pid=', '?pid=0', '?pid=999'] as $query) {
            yield 'advanced options '.$query => ['/admin/advanced_options/page'.$query, 'GET'];
        }
    }

    #[DataProvider('missingReferences')]
    public function test_required_reference_is_a_business_error_instead_of_a_warning(string $uri, string $method): void
    {
        // Existing rows must not become a fallback target when the ID is absent.
        DB::table('affiliate_ladder')->insert(['id' => 8, 'turnover' => '13.55', 'bates' => '2.25']);
        DB::table('sale_ladder')->insert(['id' => 9, 'turnover' => '24.75', 'bates' => '3.50']);
        DB::table('sales_product_groups')->insert(['id' => 10, 'group_name' => 'Preserved']);
        DB::table('product_config_options_sub')->insert(['id' => 15, 'config_id' => 16, 'linkage_pid' => 0]);

        $this->json($method, $uri)->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(1, DB::table('affiliate_ladder')->count());
        $this->assertSame(1, DB::table('sale_ladder')->count());
        $this->assertSame(1, DB::table('sales_product_groups')->count());
    }

    public function test_unknown_positive_references_keep_their_existing_empty_or_not_found_contract(): void
    {
        $this->getJson('/admin/contract/contract_page?id=999')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '合同不存在');
        foreach (['aff/edit_affladderpage', 'sale/edit_saleladderpage'] as $path) {
            $this->getJson('/admin/'.$path.'?id=999')->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.ladder', null);
        }
        $this->getJson('/admin/options/getNextLinkAgeList?id=999')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data', ['sub_pid' => '999']);
    }

    public function test_ladder_detail_keeps_existing_amounts_without_updating_the_database(): void
    {
        // The final legacy definition changes affiliate turnover to DECIMAL. Sales turnover stays INT.
        Schema::table('affiliate_ladder', function (Blueprint $table): void {
            $table->decimal('turnover', 12, 2)->nullable()->default(0)->change();
        });
        foreach ([['affiliate_ladder', 'aff/edit_affladderpage', '13.55'], ['sale_ladder', 'sale/edit_saleladderpage', 14]] as [$table, $path, $turnover]) {
            DB::table($table)->insert(['id' => 19, 'turnover' => $turnover, 'bates' => '2.25', 'is_flag' => 1]);
            $response = $this->getJson('/admin/'.$path.'?id=19')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.ladder.id', 19);
            $this->assertEquals($turnover, $response->json('data.ladder.turnover'));
            $this->assertEquals('2.25', $response->json('data.ladder.bates'));
            $this->assertEquals($turnover, DB::table($table)->where('id', 19)->value('turnover'));
        }
    }

    public function test_linked_option_returns_children_and_preserves_the_echoed_reference_type(): void
    {
        DB::table('product_config_options')->insert(['id' => 31, 'option_name' => 'Region']);
        DB::table('product_config_options_sub')->insert([
            'id' => 32, 'config_id' => 31, 'linkage_pid' => 30, 'option_name' => 'Existing region',
        ]);
        $this->getJson('/admin/options/getNextLinkAgeList?id=30')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.id', 31)->assertJsonPath('data.sub_pid', '30')
            ->assertJsonPath('data.sub_son.0.id', 32)->assertJsonPath('data.sub_son.0.disable', false);
    }

    public function test_linked_option_with_a_deleted_parent_is_an_empty_next_level(): void
    {
        DB::table('product_config_options_sub')->insert(['id' => 32, 'config_id' => 31, 'linkage_pid' => 30]);
        $this->getJson('/admin/options/getNextLinkAgeList?id=30')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['sub_pid' => '30']);
    }

    public function test_existing_product_without_advanced_options_returns_the_documented_empty_lists(): void
    {
        DB::table('products')->insert(['id' => 7, 'name' => 'Fixture product']);
        $this->getJson('/admin/advanced_options/page?pid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['options' => [], 'link' => []]);
    }

    public function test_contract_missing_customer_and_nonpending_status_stop_before_rendering(): void
    {
        DB::table('contract_pdf')->insert(['id' => 71, 'contract_id' => 81, 'status' => 1]);
        $this->getJson('/admin/contract/contract_page?id=71')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同非待签订状态');
        DB::table('contract_pdf')->where('id', 71)->update(['status' => 2]);
        $this->getJson('/admin/contract/contract_page?id=71')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同模板不存在');
        DB::table('contract')->insert(['id' => 81, 'status' => 1]);
        // A query-string uid cannot provide an authenticated client identity.
        $this->getJson('/admin/contract/contract_page?id=71&uid=7')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同关联客户不存在');
    }

    public function test_admin_contract_uses_its_persisted_client_and_ignores_a_query_string_uid(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client', 'companyname' => 'Fixture company', 'currency' => 1]);
        DB::table('clients')->insert(['id' => 8, 'username' => 'Other client', 'currency' => 1]);
        DB::table('contract')->insert(['id' => 81, 'status' => 1, 'content' => 'Party {$client_username}']);
        DB::table('contract_pdf')->insert(['id' => 71, 'uid' => 7, 'status' => 2, 'contract_id' => 81]);
        foreach (['', '&uid=8'] as $extra) {
            $this->getJson('/admin/contract/contract_page?id=71'.$extra)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.party.username', 'Fixture client')->assertJsonPath('data.party.institutions', 'Fixture company')
                ->assertJsonPath('data.contract.content', 'Party Fixture client')->assertJsonPath('data.id', 71);
        }
    }

    public function test_contract_preview_preserves_sales_client_scope(): void
    {
        DB::table('user')->insert(['id' => 2, 'user_status' => 1, 'is_sale' => 1, 'only_mine' => 1]);
        DB::table('clients')->insert(['id' => 7, 'sale_id' => 3]);
        DB::table('contract_pdf')->insert(['id' => 71, 'uid' => 7, 'status' => 2]);
        (new \ReflectionProperty(\App\Http\Controllers\Admin\AdminBaseController::class, 'authenticatedAdmin'))
            ->setValue($this->app->make(ContractController::class), ['id' => 2, 'is_sale' => 1, 'only_mine' => 1]);
        $this->withSession(['ADMIN_ID' => 2])->getJson('/admin/contract/contract_page?id=71&uid=2')->assertOk()
            ->assertJsonPath('status', 403);
    }

    public function test_parameter_defaults_do_not_remove_the_admin_login_requirement(): void
    {
        session()->forget('ADMIN_ID');
        $this->getJson('/admin/advanced_options/page?pid=7&admin_id=1')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/admin/options/getNextLinkAgeList?id=30&admin_id=1')->assertOk()->assertJsonPath('status', 405);
    }
}
