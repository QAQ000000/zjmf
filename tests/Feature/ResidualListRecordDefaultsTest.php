<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AffiliateController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\NewsController as AdminNewsController;
use App\Http\Controllers\Admin\UpperReachesController;
use App\Http\Controllers\Home\NewsController as HomeNewsController;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class ResidualListRecordDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'currencies', 'invoices', 'invoice_items', 'accounts',
            'orders', 'host', 'affiliates', 'affiliates_user', 'affiliate_ladder',
            'news_menu', 'news_type', 'news', 'zjmf_finance_api',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'prefix' => '¥', 'suffix' => '元']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '13.55', 'username' => 'Affiliate owner']);
        foreach ([AffiliateController::class, InvoiceController::class, AdminNewsController::class,
            UpperReachesController::class, HomeNewsController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $this->app->instance($class, $controller);
        }
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_affiliate_registration_list_for_an_inactive_client_is_empty(): void
    {
        $this->getJson('/admin/aff/useraffi_list?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [])->assertJsonPath('total', 0);
    }

    public function test_affiliate_registration_list_keeps_only_its_registered_clients(): void
    {
        DB::table('affiliates')->insert(['id' => 17, 'uid' => 7]);
        DB::table('clients')->insert([
            ['id' => 8, 'username' => 'Invited', 'companyname' => 'Company A'],
            ['id' => 9, 'username' => 'Unrelated', 'companyname' => 'Company B'],
        ]);
        DB::table('affiliates_user')->insert([['affid' => 17, 'uid' => 8], ['affid' => 18, 'uid' => 9]]);
        $this->getJson('/admin/aff/useraffi_list?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', 8)->assertJsonPath('data.0.username', 'Invited(Company A)');
    }

    public static function affiliateHistoryQueries(): array
    {
        return [[''], ['&start_time[]=1700000000'], ['&start_time='], ['&start_time[]=1700000000&start_time[]=1800000000']];
    }

    #[DataProvider('affiliateHistoryQueries')]
    public function test_affiliate_history_accepts_omitted_or_partial_date_values(string $query): void
    {
        DB::table('affiliates')->insert(['id' => 17, 'uid' => 7]);
        $this->getJson('/admin/aff/useraffibuy_record?id=7'.$query)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [])->assertJsonPath('total', 0);
    }

    public function test_inactive_affiliate_history_does_not_read_a_missing_affiliate(): void
    {
        $this->getJson('/admin/aff/useraffibuy_record?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [])->assertJsonPath('total', 0);
    }

    public function test_affiliate_client_is_required(): void
    {
        foreach (['useraffi_list', 'useraffibuy_record'] as $action) {
            $this->getJson('/admin/aff/'.$action)->assertOk()->assertJsonPath('status', 400);
        }
    }

    public function test_affiliate_lists_preserve_the_sales_client_scope(): void
    {
        $controller = $this->app->make(AffiliateController::class);
        $controller->user = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1];
        DB::table('affiliates')->insert(['id' => 17, 'uid' => 7]);
        foreach (['useraffi_list', 'useraffibuy_record'] as $action) {
            $this->getJson('/admin/aff/'.$action.'?id=7')->assertOk()->assertJsonPath('status', 400)
                ->assertJsonPath('msg', lang('NOT_USER_ID'));
        }
        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        $this->getJson('/admin/aff/useraffi_list?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', []);
    }

    public function test_supplier_list_without_filters_keeps_local_non_resource_suppliers(): void
    {
        DB::table('zjmf_finance_api')->insert([
            ['id' => 1, 'name' => 'Manual', 'type' => 'manual', 'is_resource' => 0],
            ['id' => 2, 'name' => 'Resource', 'type' => 'manual', 'is_resource' => 1],
        ]);
        foreach (['', '?type=all', '?name=Manual'] as $query) {
            $this->getJson('/admin/upper/index'.$query)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Manual');
        }
    }

    public function test_admin_news_omitted_sorting_keeps_the_default_descending_order(): void
    {
        DB::table('news_menu')->insert([
            ['id' => 11, 'title' => 'Older', 'push_time' => 1700000000],
            ['id' => 12, 'title' => 'Newer', 'push_time' => 1800000000],
        ]);
        $this->getJson('/admin/news/list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.sorting', 'DESC')->assertJsonPath('data.list.0.id', 12);
        $this->getJson('/admin/news/list?sorting=ASC')->assertOk()->assertJsonPath('data.list.0.id', 11);
    }

    public static function publicListPaths(): array
    {
        return [['/news/list'], ['/news/noticelist'], ['/notice/list']];
    }

    #[DataProvider('publicListPaths')]
    public function test_public_news_and_notice_lists_accept_no_optional_parameters(string $path): void
    {
        $this->getJson($path)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.list', [])->assertJsonPath('data.page', 1)->assertJsonPath('data.search', '');
    }

    public function test_public_notice_projection_keeps_real_content_and_handles_a_missing_body(): void
    {
        DB::table('news_type')->insert(['id' => 1, 'hidden' => 0]);
        DB::table('news_menu')->insert([
            ['id' => 11, 'parent_id' => 1, 'hidden' => 0, 'title' => 'Normal', 'push_time' => 1800000000],
            ['id' => 12, 'parent_id' => 1, 'hidden' => 0, 'title' => 'No body', 'push_time' => 1700000000],
        ]);
        DB::table('news')->insert(['relid' => 11, 'content' => '&lt;p&gt;Readable&lt;/p&gt;']);
        $this->getJson('/notice/list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.list.0.content', 'Readable')->assertJsonPath('data.list.1.content', '')
            ->assertJsonPath('data.count', 2);
    }

    public function test_invoice_balance_preview_rejects_a_removed_invoice_or_client(): void
    {
        $this->getJson('/admin/invoice/add_pay_invoice_page/999')->assertOk()->assertJsonPath('status', 400);
        DB::table('invoices')->insert(['id' => 81, 'uid' => 999, 'total' => '7.50', 'subtotal' => '10.00']);
        $this->getJson('/admin/invoice/add_pay_invoice_page/81')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_invoice_balance_preview_preserves_exact_amounts_and_sales_scope(): void
    {
        DB::table('invoices')->insert(['id' => 81, 'uid' => 7, 'total' => '7.50', 'subtotal' => '10.00']);
        $this->getJson('/admin/invoice/add_pay_invoice_page/81')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('client_credit', '¥13.55元')->assertJsonPath('surplus', '7.50')
            ->assertJsonPath('invoice_credit', '¥2.50元');
        $controller = $this->app->make(InvoiceController::class);
        $controller->user = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1];
        $this->getJson('/admin/invoice/add_pay_invoice_page/81')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('NOT_USER_ID'));
        $this->assertDatabaseHas('invoices', ['id' => 81, 'total' => '7.50', 'subtotal' => '10.00']);
    }

    public function test_invoice_balance_preview_does_not_invent_a_currency(): void
    {
        DB::table('invoices')->insert(['id' => 81, 'uid' => 7]);
        DB::table('currencies')->delete();
        $this->getJson('/admin/invoice/add_pay_invoice_page/81')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '货币配置不存在');
    }
}
