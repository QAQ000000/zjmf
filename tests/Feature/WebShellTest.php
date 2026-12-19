<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\Support\WebThemeDatabase;
use Tests\TestCase;

/** The navigation and footer shell the homepage renders. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebShellTest extends TestCase
{
    use ProductEditDatabase;
    use WebThemeDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWebThemeDatabase();
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $this->closeWebThemeDatabase();
        parent::tearDown();
    }

    public function test_the_homepage_renders_the_navigation_and_footer_shell(): void
    {
        foreach (['index'] as $page) {
            $html = $this->get('/'.$page.'.html')->assertOk()->getContent();
            $xpath = $this->xpath($html);
            $this->assertCount(1, $xpath->query('//body'), $page);
            $this->assertCount(1, $xpath->query('//header[contains(@class,"zj-nav")]'), $page);
            $this->assertCount(1, $xpath->query('//header[contains(@class,"qr-header")]'), $page);
            $this->assertCount(1, $xpath->query('//footer[contains(@class,"zj-footer")]'), $page);
            $this->assertCount(1, $xpath->query('//footer[contains(@class,"qr-footer")]'), $page);
            $this->assertStringContainsString('/themes/web/zjmf/assets/css/theme-web.css?v=', $html, $page);
            $this->assertStringContainsString('/themes/web/zjmf/assets/js/theme-web.js?v=', $html, $page);
        }
    }

    public function test_menu_entries_with_children_are_toggles_reachable_by_touch(): void
    {
        $html = app(BladeRenderer::class)->renderBlade('themes.web.zjmf.index', [
            'setting' => ['company_name' => 'Fixture Cloud'],
            'userInfo' => [],
            'www_top' => [
                ['name' => '首页', 'url' => '/index.html', 'son' => []],
                ['name' => '产品服务', 'url' => '/cloud.html', 'son' => [
                    ['name' => '云服务器', 'url' => '/cloud.html', 'son' => []],
                    ['name' => '提交工单', 'url' => '/supporttickets', 'son' => []],
                ]],
            ],
            'www_bottom' => [],
            'f_links' => [],
            'Lang' => [],
        ]);
        $xpath = $this->xpath($html);
        $toggles = $xpath->query('//nav[contains(@class,"zj-menu")]//button[contains(@class,"zj-menu__toggle")]');
        // A parent that navigates away would hide its own children on touch devices.
        $this->assertSame(1, $toggles->length);
        $this->assertSame(0, $xpath->query('//nav[contains(@class,"zj-menu")]//a[contains(@class,"zj-menu__toggle")]')->length);
        $toggle = $toggles->item(0);
        $this->assertCount(1, $xpath->query('//header[contains(@class,"zj-nav")]//button[contains(@class,"zj-nav__toggle")]'));
        $this->assertSame('产品服务', trim($toggle->textContent));
        $this->assertSame('false', $toggle->getAttribute('aria-expanded'));
        $this->assertSame(1, $xpath->query('//div[contains(@class,"zj-menu__drop")][@id="'.$toggle->getAttribute('aria-controls').'"]')->length);
        $this->assertCount(0, $xpath->query('//nav[contains(@class,"zj-menu")]//a[@href="/cloud.html"]'));
        $this->assertCount(1, $xpath->query('//nav[contains(@class,"zj-menu")]//a[@href="/supporttickets"]'));
    }

    public function test_the_light_shell_prefers_the_colour_logo_and_renders_footer_links(): void
    {
        DB::table('configuration')->updateOrInsert(['setting' => 'logo_url'], ['value' => '/upload/white-logo.png']);
        DB::table('configuration')->updateOrInsert(['setting' => 'logo_url_home'], ['value' => '/upload/colour-logo.png']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('/upload/colour-logo.png', $html);
        $this->assertStringNotContainsString('/upload/white-logo.png', $html);

        $xpath = $this->xpath($html);
        $this->assertCount(0, $xpath->query('//footer[contains(@class,"zj-footer")]//a[@href="/cloud.html"]'));
        $this->assertCount(0, $xpath->query('//footer[contains(@class,"zj-footer")]//a[@href="/about.html"]'));
        $this->assertCount(1, $xpath->query('//footer[contains(@class,"zj-footer")]//a[@href="/catalog"]'));
    }

    public function test_the_homepage_omits_links_to_missing_theme_pages(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $xpath = $this->xpath($html);

        foreach (['/cloud.html', '/server.html', '/about.html', '/news.html', '/help.html',
            '/tos.html', '/privacy.html', '/antiddos.html', '/contact.html', '/helpsearch.html'] as $href) {
            $this->assertCount(0, $xpath->query('//a[@href="'.$href.'"]'), $href);
        }
        $this->assertCount(0, $xpath->query('//form[@action="/helpsearch.html"]'));
        $this->assertCount(0, $xpath->query('//*[contains(@class,"qr-search")]'));
        $this->assertGreaterThan(0, $xpath->query('//a[@href="/cart"]')->length);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }
}
