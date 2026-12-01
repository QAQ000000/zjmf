<?php

namespace Tests\Feature;

use App\Services\Logic\Contract;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\View;

final class ClientContractMarkupTest extends TestCase
{
    use ProductEditDatabase;

    public function test_contract_placeholders_remain_text_inside_formatted_documents(): void
    {
        $this->createProductEditTables(['clients', 'currencies', 'host', 'products']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'username' => '<em>Customer & Company</em>']);
        DB::table('products')->insert(['id' => 8, 'name' => 'Fixture product']);
        DB::table('host')->insert([
            'id' => 9, 'uid' => 7, 'productid' => 8, 'domainstatus' => 'Active', 'billingcycle' => 'monthly',
            'regdate' => 1700000000, 'nextduedate' => 1700000000,
        ]);
        $template = htmlspecialchars('<h2>{$client_username}</h2><p><strong>{$client_product_name}</strong></p>', ENT_QUOTES, 'UTF-8');

        $markup = View::safeHtml((new Contract())->replaceArg($template, 9, forHtml: true));

        $this->assertStringContainsString('<h2>&lt;em&gt;Customer &amp; Company&lt;/em&gt;</h2>', $markup);
        $this->assertStringContainsString('<strong>Fixture product</strong>', $markup);
        $this->assertStringNotContainsString('<em>', $markup);
    }

    public function test_contract_modals_keep_party_data_as_text_and_use_the_formatted_document_field(): void
    {
        foreach (['contract', 'contracthost'] as $template) {
            foreach ([
                base_path('tests/Fixtures/legacy-themes/clientarea/QRuser/'.$template.'.tpl'),
                resource_path('views/themes/clientarea/QRuser/'.$template.'.blade.php'),
            ] as $file) {
                $source = file_get_contents($file);
                $this->assertStringContainsString('.text(resData.party.username)', $source, $file);
                $this->assertStringContainsString('.html(resData.contract.content_html)', $source, $file);
                $this->assertStringNotContainsString('.html(resData.party', $source, $file);
                $this->assertStringNotContainsString('HTMLDecode(', $source, $file);
            }
        }
    }
}
