<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use App\Services\PluginManager;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\View;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class BillingEmptyCartTemplateCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        define('VIEW_TEMPLATE_DIRECTORY', 'clientarea');
        define('VIEW_TEMPLATE_DEFAULT', 'default');
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $request = Request::create('/viewbilling', 'GET', ['id' => 71]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        foreach ([
            'domain' => 'https://billing.example.invalid', 'company_email' => '',
            'company_profile' => '', 'main_address' => '', 'main_phone' => '',
            'company_name' => 'Synthetic company', 'company_qq' => '',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        Schema::create('system_message', function (Blueprint $table): void {
            foreach (['uid', 'delete_time', 'read_time', 'type'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->integer('uid')->primary();
            $table->text('cart_data');
            $table->integer('status')->default(1);
            foreach (['create_time', 'update_time', 'expire_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public static function invoices(): array
    {
        return [
            'unpaid after clear cart' => ['', 'Unpaid'],
            'paid after clear cart' => ['', 'Paid'],
            'unpaid after a previous empty cart read' => ['null', 'Unpaid'],
            'paid after a previous empty cart read' => ['null', 'Paid'],
        ];
    }

    #[DataProvider('invoices')]
    public function test_real_invoice_page_and_shared_layout_render_after_the_cart_is_emptied(string $storedCart, string $status): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $storedCart]);
        $view = (new View())->engine(['view_path' => public_path('themes/clientarea/default')]);
        for ($render = 0; $render < 2; $render++) {
            // Read the real empty cart, then render the shipped invoice, header and footer.
            $vars = $this->variables($status);
            $vars['CartShopData'] = (new Shop(7))->getShoppingCart();
            $html = $view->fetch(public_path('themes/clientarea/default/viewbilling.tpl'), $vars, ['autoinclude' => true]);

            $document = new DOMDocument();
            $before = libxml_use_internal_errors(true);
            try {
                $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($before);
            }
            $xpath = new DOMXPath($document);
            $this->assertCount(1, $xpath->query('//*[@id="page-topbar"]'));
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $this->assertCount(1, $xpath->query('//*[@id="myModal"]'));
            $this->assertCount(1, $xpath->query('//footer[contains(@class,"footer")]'));
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]//tbody/tr/td[normalize-space(.)="¥12.00"]'));
            $this->assertStringContainsString('Synthetic invoice item', $html);
            $this->assertStringContainsString($status === 'Paid' ? 'Synthetic paid' : 'Synthetic unpaid', $html);
            $this->assertStringContainsString('payamount(71)', $html);
            $this->assertSame([], $vars['CartShopData']);
        }
    }

    private function variables(string $status): array
    {
        return [
            'Title' => 'Synthetic invoice', 'TplName' => 'viewbilling', 'Ver' => 'synthetic',
            'Get' => ['id' => 71], 'ShowBreadcrumb' => true, 'Nav' => [], '_LANG' => [],
            'Lang' => ['paid' => 'Synthetic paid', 'unpaid' => 'Synthetic unpaid'],
            'Userinfo' => ['user' => ['username' => 'Synthetic customer']],
            'Setting' => ['company_name' => 'Synthetic company', 'templates' => 'default', 'unread_num' => 0],
            'ViewBilling' => [
                'detail' => ['status' => $status, 'username' => 'Synthetic customer', 'create_time' => 1795710000],
                'payee' => 'Synthetic payee', 'currency' => ['prefix' => '¥', 'suffix' => ''],
                'invoice_items' => [['description' => 'Synthetic invoice item', 'amount' => '12.00', 'type_zh' => 'Product']],
                'accounts' => [],
            ],
            'Pay' => ['invoiceid' => 71, 'total' => '12.00', 'PayStatus' => $status],
            'Action' => 'billing',
        ];
    }
}
