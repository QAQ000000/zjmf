<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ContractController;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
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
final class HomeDocumentsFinalDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'user', 'activity_log', 'admin_log', 'voucher', 'voucher_type', 'voucher_post',
            'voucher_invoices', 'express', 'invoices', 'invoice_items', 'contract_pdf', 'contract',
            'downloadcats', 'downloads', 'knowledge_base', 'knowledge_base_tags',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'documents_defaults_cookie'],
            ['setting' => 'voucher_rate', 'value' => '5'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'First customer', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other customer', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        $this->authenticate();
        $this->withoutExceptionHandling();
        // Keep the HTTP authentication middleware, while avoiding the contract
        // initializer's edition-dependent exit in these isolated fixtures.
        $contract = (new \ReflectionClass(ContractController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($contract, new Request());
        $this->app->instance(ContractController::class, $contract);
    }

    public static function invalidDocumentIds(): iterable
    {
        foreach (['', '?id=', '?id=0', '?id=999'] as $query) {
            yield 'voucher '.$query => ['/voucher/voucherdetail'.$query];
            yield 'contract '.$query => ['/contract/contract_page'.$query];
        }
    }

    #[DataProvider('invalidDocumentIds')]
    public function test_missing_or_unknown_required_document_id_returns_a_business_error(string $uri): void
    {
        $this->getJson($uri)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('voucher')->count());
        $this->assertSame(0, DB::table('contract_pdf')->count());
    }

    public function test_voucher_detail_keeps_the_customer_boundary_and_original_tax_amounts(): void
    {
        $this->voucherFixture();
        $response = $this->getJson('/voucher/voucherdetail?id=21')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher.id', 21)->assertJsonCount(1, 'data.invoices')
            ->assertJsonPath('data.invoices.0.items.0.description', 'Fixture service');
        $this->assertEquals('13.55', $response->json('data.invoices.0.subtotal'));
        $this->assertEquals(0.68, $response->json('data.invoices.0.taxed_amount'));
        $this->assertSame('0.67', $response->json('data.voucher_amount'));
        $this->getJson('/voucher/voucherdetail?id=22&uid=8')->assertOk()->assertJsonPath('status', 400);
        $this->assertEquals('13.55', DB::table('invoices')->where('id', 31)->value('subtotal'));
    }

    public function test_voucher_dictionary_projection_handles_deleted_or_unknown_labels(): void
    {
        $this->voucherFixture();
        DB::table('voucher_type')->where('id', 11)->update(['issue_type' => 'legacy-value']);
        DB::table('voucher')->where('id', 21)->update(['status' => 'legacy-value']);
        $this->getJson('/voucher/voucherdetail?id=21')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher.issue_type_zh', '')->assertJsonPath('data.voucher.status_zh', '');
    }

    public function test_voucher_request_defaults_search_and_pagination_but_keeps_explicit_search(): void
    {
        DB::table('invoices')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'],
            ['id' => 32, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '22.25'],
            ['id' => 33, 'uid' => 8, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '99.99'],
        ]);
        $this->getJson('/voucher/voucherrequest')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'data.invoices')->assertJsonPath('data.total', 2);
        $this->getJson('/voucher/voucherrequest?keywords=31&limit=1&page=1')->assertOk()
            ->assertJsonPath('data.invoices.0.id', 31)->assertJsonPath('data.total', 1);
    }

    public function test_empty_issue_preview_and_add_forms_still_render_without_optional_ids(): void
    {
        $this->getJson('/voucher/issuevoucher')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.invoices', [])->assertJsonPath('data.voucher_amount', '0.00');
        $this->getJson('/voucher/voucherinfo')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher_info', []);
        $this->getJson('/voucher/voucherpost')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher_post', []);
    }

    public function test_issue_preview_only_reads_selected_owned_invoices_and_preserves_tax_rounding(): void
    {
        DB::table('invoices')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'],
            ['id' => 32, 'uid' => 8, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '99.99'],
        ]);
        $response = $this->getJson('/voucher/issuevoucher?invoice_ids[]=31&invoice_ids[]=32&uid=8')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'data.invoices')
            ->assertJsonPath('data.invoices.0.id', 31);
        $this->assertEquals(0.68, $response->json('data.invoices.0.taxed_amount'));
        $this->assertSame('0.67', $response->json('data.voucher_amount'));
        $this->assertSame(0, DB::table('voucher')->count());
    }

    public static function emptyVoucherWrites(): iterable
    {
        yield 'issue' => ['POST', '/voucher/issuevoucher'];
        yield 'delete header' => ['DELETE', '/voucher/voucherinfo'];
        yield 'delete address' => ['DELETE', '/voucher/voucherpost'];
        yield 'default address' => ['POST', '/voucher/voucherdefaultpost'];
    }

    #[DataProvider('emptyVoucherWrites')]
    public function test_missing_voucher_write_ids_fail_before_updating_other_customers(string $method, string $uri): void
    {
        DB::table('voucher_type')->insert(['id' => 11, 'uid' => 8, 'title' => 'Other header']);
        DB::table('voucher_post')->insert(['id' => 12, 'uid' => 8, 'default' => 1]);
        $this->json($method, $uri, ['uid' => 8])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(1, DB::table('voucher_type')->count());
        $this->assertSame(1, DB::table('voucher_post')->count());
    }

    public function test_deleting_the_last_owned_post_address_does_not_dereference_a_missing_replacement(): void
    {
        DB::table('voucher_post')->insert([
            ['id' => 11, 'uid' => 7, 'default' => 1], ['id' => 12, 'uid' => 8, 'default' => 1],
        ]);
        $this->deleteJson('/voucher/voucherpost?id=11')->assertOk()->assertJsonPath('status', 200);
        $this->assertNull(DB::table('voucher_post')->where('id', 11)->first());
        $this->assertSame(8, DB::table('voucher_post')->where('id', 12)->value('uid'));
    }

    public function test_contract_lookup_ignores_a_forged_customer_and_keeps_status_validation(): void
    {
        DB::table('contract_pdf')->insert(['id' => 71, 'uid' => 8, 'status' => 2]);
        $this->getJson('/contract/contract_page?id=71&uid=8')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同不存在');
        DB::table('contract_pdf')->where('id', 71)->update(['uid' => 7, 'status' => 1]);
        $this->getJson('/contract/contract_page?id=71')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同非待签订状态');
    }

    public static function tagPayloads(): iterable
    {
        yield 'missing' => [[]];
        yield 'empty' => [['tag' => '']];
        yield 'spaces' => [['tag' => '  ']];
    }

    #[DataProvider('tagPayloads')]
    public function test_missing_required_tag_is_a_business_error(array $payload): void
    {
        $this->postJson('/knowledge_base/tags_list', $payload)->assertOk()->assertJsonPath('status', 400);
    }

    public function test_tag_search_still_returns_the_selected_article_and_handles_a_deleted_article(): void
    {
        DB::table('knowledge_base')->insert(['id' => 41, 'title' => 'Fixture article', 'article' => 'Contents for fixture article']);
        DB::table('knowledge_base_tags')->insert(['article_id' => 41, 'tag' => 'fixture']);
        $this->postJson('/knowledge_base/tags_list', ['tag' => ' fixture '])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('article.0.id', 41)
            ->assertJsonPath('article.0.article', 'Contents for fixture');
        DB::table('knowledge_base')->where('id', 41)->delete();
        $this->postJson('/knowledge_base/tags_list', ['tag' => 'fixture'])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('article.0.article', '');
    }

    public function test_empty_download_search_and_directory_return_normal_empty_payloads(): void
    {
        $this->postJson('/download/search')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
        $this->getJson('/openapi/downloads')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['cate' => [], 'downloads' => []]);
    }

    public function test_download_category_default_and_explicit_selection_keep_real_file_rows(): void
    {
        DB::table('downloadcats')->insert([
            ['id' => 1, 'parentid' => 0, 'hidden' => 0, 'name' => 'First'],
            ['id' => 2, 'parentid' => 0, 'hidden' => 0, 'name' => 'Second'],
        ]);
        DB::table('downloads')->insert([
            ['id' => 51, 'category' => 1, 'title' => 'First file', 'create_time' => 1700000000],
            ['id' => 52, 'category' => 2, 'title' => 'Second file', 'create_time' => 1700000000],
        ]);
        $this->getJson('/download/cates?cate_id=1')->assertOk()->assertJsonPath('data.downloads.0.id', 51)
            ->assertJsonMissingPath('data.downloads.0.location')->assertJsonMissingPath('data.downloads.0.locationname');
        $this->getJson('/openapi/downloads')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.downloads.0.id', 51);
        $this->getJson('/openapi/downloads?cate_id=2')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.downloads.0.id', 52);
        $this->postJson('/download/search', ['search' => 'First'])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.downloads.0.id', 51);
    }

    public function test_document_parameter_defaults_do_not_replace_the_login_requirement(): void
    {
        $this->withHeader('Authorization', '');
        $this->getJson('/voucher/voucherdetail?uid=7')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/contract/contract_page?uid=7')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_download_access_checks_all_linked_products_and_the_requested_host(): void
    {
        $this->createProductEditTables(['host', 'products', 'pricing', 'product_downloads']);
        DB::table('products')->insert([['id' => 11, 'name' => 'First'], ['id' => 12, 'name' => 'Second']]);
        DB::table('downloads')->insert(['id' => 4, 'clientsonly' => 1, 'productdownload' => 1, 'downloads' => 0,
            'filetype' => 'remote', 'locationname' => 'https://example.invalid/fixture.zip']);
        DB::table('product_downloads')->insert([['product_id' => 11, 'download_id' => 4], ['product_id' => 12, 'download_id' => 4]]);
        DB::table('host')->insert([
            ['id' => 21, 'uid' => 7, 'productid' => 12, 'domainstatus' => 'Active'],
            ['id' => 22, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Suspended'],
            ['id' => 23, 'uid' => 8, 'productid' => 11, 'domainstatus' => 'Active'],
            ['id' => 24, 'uid' => 7, 'productid' => 13, 'domainstatus' => 'Active'],
        ]);
        $previews = ['/openapi/downloads/4?type=1', '/download/product_file?id=4&type=1'];
        foreach ($previews as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonPath('status', 200);
        }
        foreach ([22, 23, 24] as $id) {
            $this->getJson("/openapi/hosts/{$id}/downloads/4")->assertOk()->assertJsonPath('status', 400);
        }
        $this->getJson('/openapi/hosts/21/downloads/4')->assertRedirect('https://example.invalid/fixture.zip');
        DB::table('host')->where('id', 21)->update(['domainstatus' => 'Terminated']);
        foreach ($previews as $uri) {
            $this->getJson($uri.'&uid=8')->assertOk()->assertJsonPath('type', 2);
        }
        DB::table('product_downloads')->delete();
        $this->getJson($previews[0])->assertJsonPath('data.type', 3);
        $this->assertSame(1, (int) DB::table('downloads')->value('downloads'));
    }

    private function authenticate(): void
    {
        $key = str_repeat('documents-test-', 3);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'First customer'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function voucherFixture(): void
    {
        DB::table('voucher_type')->insert(['id' => 11, 'uid' => 7, 'title' => 'Owned title', 'issue_type' => 'person']);
        DB::table('voucher')->insert([
            ['id' => 21, 'uid' => 7, 'type_id' => 11, 'amount' => '13.55', 'status' => 'Paid'],
            ['id' => 22, 'uid' => 8, 'type_id' => 11, 'amount' => '99.99', 'status' => 'Paid'],
        ]);
        DB::table('invoices')->insert(['id' => 31, 'uid' => 7, 'type' => 'product', 'status' => 'Paid', 'subtotal' => '13.55']);
        DB::table('voucher_invoices')->insert(['voucher_id' => 21, 'invoice_id' => 31]);
        DB::table('invoice_items')->insert(['id' => 61, 'invoice_id' => 31, 'type' => 'host', 'description' => 'Fixture service']);
    }
}
