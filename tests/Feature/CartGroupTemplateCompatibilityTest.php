<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewCartController;
use App\Services\Theme\BladeRenderer;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartGroupTemplateCompatibilityTest extends TestCase
{
    use \Tests\Support\ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration']);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
    }

    public static function catalogs(): array
    {
        return [
            'single default group' => [false, false],
            'multiple groups with default selection' => [true, false],
            'explicitly selected group' => [true, true],
        ];
    }

    #[DataProvider('catalogs')]
    public function test_real_cart_parent_templates_render_group_navigation_and_product_content(
        bool $multiple, bool $explicit
    ): void {
        $vars = $this->variables($multiple, $explicit);
        $this->app->instance('request', Request::create('/cart', 'GET', $vars['Get']));
        $view = app(BladeRenderer::class);
        for ($render = 0; $render < 2; $render++) {
            // QRccart renders its catalog and product configuration as separate pages.
            $catalog = $this->renderPage($view, 'product', $vars);
            $this->assertCartContent($catalog, $multiple, $explicit);
            $configuration = $this->renderPage($view, 'configureproduct', $vars);
            $this->assertProductConfiguration($configuration, $vars['CartConfig']['product']['id']);
        }
    }

    public function test_configuration_page_renders_the_missing_product_error_without_an_order_form(): void
    {
        $this->createProductEditTables(['products']);
        $this->bindCartView();

        $this->get('/cart?action=configureproduct&pid=999999')->assertOk()
            ->assertSee('商品不存在')->assertDontSee('id="addCartForm"', false);
        $this->get('/cart?action=configureproduct&pid=999999&ajax=true')->assertOk()
            ->assertSee('商品不存在')->assertDontSee('id="addCartForm"', false);
    }

    public function test_order_summary_renders_the_original_quantity_error_without_a_total(): void
    {
        $this->bindCartView();

        $this->post('/cart?action=ordersummary', ['pid' => 1, 'qty' => '0'])->assertOk()
            ->assertSee('商品数量必须是正整数')->assertDontSee('<table class="table mb-5 mt-2 ordersummary">', false);
    }

    private function bindCartView(): void
    {
        $this->withoutExceptionHandling();
        $this->app->instance(ViewCartController::class, new class extends ViewCartController {
            public function __construct() {}

            public function view($template, $data = [], $config = [])
            {
                return app(BladeRenderer::class)->renderBlade(
                    'themes.cart.qrccart.'.$template,
                    $data,
                    config: ['autoinclude' => false],
                );
            }
        });
    }

    private function renderPage(BladeRenderer $view, string $name, array $vars): string
    {
        return $view->renderBlade('themes.cart.qrccart.'.$name, $vars, config: ['autoinclude' => false]);
    }

    public function test_qualified_theme_includes_render_inside_the_sites_open_basedir_boundary(): void
    {
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ($severity === E_WARNING || $severity === E_NOTICE) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return false;
        });
        \Illuminate\Support\Facades\DB::statement('CREATE TABLE configuration (setting TEXT, value TEXT)');
        $vars = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
        $app->instance('request', Illuminate\Http\Request::create('/cart', 'GET', $vars['Get']));
        echo json_encode(app(\App\Services\Theme\BladeRenderer::class)->renderBlade(
            'themes.cart.qrccart.product', $vars, config: ['autoinclude' => false],
        ), JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINARY, '-d', 'open_basedir='.base_path().PATH_SEPARATOR.'/tmp', '-r', $script,
            json_encode($this->variables(true, true), JSON_THROW_ON_ERROR),
        ], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 15);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $this->assertCartContent(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR), true, true);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        return new DOMXPath($document);
    }

    private function assertCartContent(string $html, bool $multiple, bool $explicit): void
    {
        $xpath = $this->xpath($html);
        $firstId = $explicit ? 12 : 11;
        $secondId = $explicit ? 32 : 21;
        $productId = $explicit ? 72 : 71;
        $secondNames = $explicit ? ['Synthetic Second C', 'Synthetic Second D'] : ['Synthetic Second A', 'Synthetic Second B'];
        $firstLinks = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " firstgroup_box_group ")]//a');
        $this->assertCount($multiple ? 2 : 1, $firstLinks);
        foreach ($firstLinks as $index => $link) {
            $this->assertSame($index === 0 ? 'Synthetic First A' : 'Synthetic First B', trim($link->textContent));
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertSame((string) (11 + $index), $query['fid']);
            $this->assertSame($firstId === (int) $query['fid'], str_contains($link->parentNode->getAttribute('class'), 'active'));
        }
        $secondLinks = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " secondgroup_box_group ")]//a');
        $this->assertCount(2, $secondLinks);
        foreach ($secondLinks as $index => $link) {
            $this->assertSame($secondNames[$index], trim($link->textContent));
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertSame((string) $firstId, $query['fid']);
            $this->assertSame((string) (($explicit ? 31 : 21) + $index), $query['gid']);
            $this->assertSame($secondId === (int) $query['gid'], str_contains($link->parentNode->getAttribute('class'), 'active'));
        }
        $productName = $explicit ? 'Synthetic Product B' : 'Synthetic Product A';
        $this->assertStringContainsString($productName, $html);
        $productLinks = $xpath->query('//a[contains(@href,"pid='.$productId.'")]');
        $this->assertGreaterThan(0, $productLinks->length);
        $this->assertStringNotContainsString('{include', $html);
        $this->assertStringNotContainsString('@include', $html);
    }

    private function assertProductConfiguration(string $html, int $productId): void
    {
        $xpath = $this->xpath($html);
        $this->assertCount(1, $xpath->query('//form[@id="addCartForm"]'));
        $this->assertCount(1, $xpath->query('//form[@id="addCartForm"]//input[@name="pid" and @value="'.$productId.'"]'));
        $this->assertCount(1, $xpath->query('//select[@id="config101"]/option[@value="1001" and @selected and normalize-space(.)="Synthetic option"]'));
        $this->assertCount(1, $xpath->query('//input[@name="billingcycle" and @value="monthly" and @checked]'));
    }

    private function variables(bool $multiple, bool $explicit): array
    {
        $groups = [['id' => 11, 'name' => 'Synthetic First A', 'second' => [
            ['id' => 21, 'gid' => 11, 'name' => 'Synthetic Second A'],
            ['id' => 22, 'gid' => 11, 'name' => 'Synthetic Second B'],
        ]]];
        if ($multiple) {
            $groups[] = ['id' => 12, 'name' => 'Synthetic First B', 'second' => [
                ['id' => 31, 'gid' => 12, 'name' => 'Synthetic Second C'],
                ['id' => 32, 'gid' => 12, 'name' => 'Synthetic Second D'],
            ]];
        }
        $productId = $explicit ? 72 : 71;
        $product = [
            'id' => $productId, 'name' => $explicit ? 'Synthetic Product B' : 'Synthetic Product A',
            'description' => 'Synthetic product description', 'stock_control' => 0, 'qty' => 10,
            'has_bates' => false, 'ontrial' => 0, 'sale_price' => 0, 'product_price' => '10.00',
            'billingcycle_zh' => 'Monthly',
        ];
        return [
            'Cart' => [
                'product_groups' => $groups, 'products' => [$product],
                'product_groups_checked' => ['name' => 'Selected group', 'headline' => '', 'tagline' => ''],
                'currency' => ['prefix' => '¥', 'suffix' => '元'],
            ],
            'Get' => [
                'fid' => $explicit ? 12 : 0, 'gid' => $explicit ? 32 : 0, 'pid' => $productId,
                'site' => 'clientarea', 'keywords' => '', 'carttheme' => 'qrccart',
            ],
            'CartConfig' => [
                'product' => $product + [
                    'cycle' => [['billingcycle' => 'monthly', 'billingcycle_zh' => 'Monthly', 'is_checked' => 1, 'cycle_discount' => 0]],
                    'host' => ['show' => 0, 'host' => 'synthetic'],
                    'password' => ['show' => 0, 'password' => '', 'rule' => []],
                ],
                'config_options' => [101 => 1001], 'dafault_currencyid' => 1,
                'option' => [['id' => 101, 'option_type' => 1, 'option_name' => 'Synthetic configuration', 'notes' => '',
                    'sub' => [['id' => 1001, 'option_name' => 'Synthetic option']]]],
                'custom_fields' => [], 'links' => [], 'billingcyle' => 'monthly',
            ],
            'Lang' => [], 'Ver' => 'synthetic', 'Pages' => '', 'ErrorMsg' => '', 'Night' => false,
            'addParam' => [], 'getUrlConfig' => ['config_options' => []],
            'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom',
        ];
    }
}
