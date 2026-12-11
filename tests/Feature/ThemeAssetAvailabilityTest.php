<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ThemeAssetAvailabilityTest extends TestCase
{
    public function test_qruser_stylesheets_use_readable_local_images(): void
    {
        $theme = 'themes/clientarea/QRuser/';
        $images = [
            'assets_custom/login/css/user.css' => [
                '/'.$theme.'assets_custom/img/new-background.jpg',
            ],
            'assets/static/css/zjmfcloud.css' => [
                '/'.$theme.'assets/legacy-default/images/money.png',
            ],
            'assets/static/css/pay.css' => [
                '../images/ico-lock-wallet.9f706b0.png',
                '../images/ico-center-wallet.d3b6118.png',
            ],
        ];

        foreach ($images as $stylesheet => $urls) {
            $stylesheet = public_path($theme.$stylesheet);
            $css = file_get_contents($stylesheet);
            foreach ($urls as $url) {
                $this->assertStringContainsString($url, $css, $stylesheet);
                $path = str_starts_with($url, '/') ? public_path(ltrim($url, '/')) : dirname($stylesheet).'/'.$url;
                $this->assertFileIsReadable($path);
            }
        }
    }

    public function test_qruser_icon_fonts_use_readable_woff_sources(): void
    {
        $stylesheets = [
            'assets/css/icons.min.css' => 7,
            'assets_custom/fonts/iconfont.css' => 1,
            'assets/libs/summernote/summernote-bs4.min.css' => 1,
        ];

        foreach ($stylesheets as $file => $count) {
            $stylesheet = public_path('themes/clientarea/QRuser/'.$file);
            preg_match_all('/@font-face\s*\{([^{}]+)\}/', file_get_contents($stylesheet), $matches);
            $this->assertCount($count, $matches[1], $file);

            foreach ($matches[1] as $face) {
                preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/', $face, $urls);
                $this->assertNotEmpty($urls[1], $file);

                foreach ($urls[1] as $url) {
                    if (str_starts_with($url, 'data:')) {
                        $this->assertStringStartsWith('data:application/x-font-woff2;', $url, $file);
                        $encoded = explode(',', $url, 2)[1];
                        $this->assertSame('wOF2', substr(base64_decode($encoded, true), 0, 4), $file);
                        continue;
                    }

                    $path = dirname($stylesheet).'/'.parse_url($url, PHP_URL_PATH);
                    $this->assertContains(pathinfo($path, PATHINFO_EXTENSION), ['woff', 'woff2'], $file);
                    $this->assertFileIsReadable($path);
                    $this->assertSame(str_ends_with($path, '.woff2') ? 'wOF2' : 'wOFF', file_get_contents($path, length: 4));
                }
            }
        }
    }

    public function test_qruser_invoice_uses_a_shipped_logo_when_no_logo_is_configured(): void
    {
        $this->assertFileIsReadable(public_path('static/images/logo.png'));

        $renderer = app(BladeRenderer::class);
        $data = ['Setting' => ['system_url' => 'https://billing.example.test', 'logo_url_bill' => '']];
        $html = $renderer->renderBlade('themes.clientarea.QRuser.viewbilling', $data, config: ['autoinclude' => false]);
        $this->assertStringContainsString('class="head-img" src="https://billing.example.test/static/images/logo.png"', $html);

        $data['Setting']['logo_url_bill'] = '/upload/company-logo.png';
        $html = $renderer->renderBlade('themes.clientarea.QRuser.viewbilling', $data, config: ['autoinclude' => false]);
        $this->assertStringContainsString('class="head-img" src="/upload/company-logo.png"', $html);
        $this->assertStringNotContainsString('/static/images/logo.png', $html);
    }

    public function test_qruser_assets_follow_the_configured_day_and_night_styles(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });

        $renderer = app(BladeRenderer::class);
        $data = [
            'TplName' => 'login',
            'CustomDepot' => [
                'Xuhua' => '1', 'Nitai' => '1', 'LoginCardXuhua' => '1', 'round' => '1',
                'LazCh' => '1', 'QJNight' => '1', 'StartNight' => '10',
            ],
        ];
        $template = 'themes.clientarea.QRuser.includes.head';
        $cssRoot = '/themes/clientarea/QRuser/assets_custom/css/';
        $round = $cssRoot.'round.qr.css';
        $nitai = $cssRoot.'Nitai.qr.css';
        $dark = $cssRoot.'Dark-Theme.css';
        $version = substr(hash_file('sha256', public_path(ltrim($nitai, '/'))), 0, 12);
        $nitaiVersioned = 'href="'.$nitai.'?v='.$version.'"';

        $day = $renderer->renderBlade($template, $data);
        $this->assertStringContainsString($nitaiVersioned, $day);
        $this->assertStringContainsString($round, $day);
        $this->assertStringNotContainsString($dark, $day);
        $this->assertStringContainsString('#page-topbar{', $day);
        $this->assertStringContainsString('.loginDiv{', $day);
        $this->assertStringContainsString('backdrop-filter: blur(5px)', $day);
        $this->assertStringContainsString('transition: background-color 0.5s ease-out', $day);

        $data['CustomDepot']['OpenNight'] = '1';
        $this->assertStringNotContainsString($dark, $renderer->renderBlade($template, $data));

        request()->cookies->set(ThemeComposer::MODE_COOKIE, 'dark');
        $night = $renderer->renderBlade($template, $data);
        $this->assertStringContainsString($dark, $night);
        $this->assertStringContainsString($round, $night);
        $this->assertStringContainsString($nitaiVersioned, $night);
        $this->assertLessThan(strpos($night, $round), strpos($night, $dark));
        $this->assertStringContainsString('background-color: var(--qr-color-surface, #2e3044)', $night);

        $legacyNight = $renderer->renderBlade($template, $data, 'child-theme-example');
        $this->assertStringContainsString($dark, $legacyNight);
        $this->assertStringNotContainsString($round, $legacyNight);
        $this->assertStringNotContainsString($nitai, $legacyNight);

        $data['CustomDepot']['OpenNight'] = '0';
        $legacyDay = $renderer->renderBlade($template, $data, 'child-theme-example');
        $this->assertStringNotContainsString($dark, $legacyDay);
        $this->assertStringContainsString($round, $legacyDay);
        $this->assertStringContainsString($nitai, $legacyDay);

        foreach (['light', 'dark'] as $mode) {
            request()->cookies->set(ThemeComposer::MODE_COOKIE, $mode);

            $data['CustomDepot']['round'] = '1';
            $data['CustomDepot']['Nitai'] = '0';
            $roundOnly = $renderer->renderBlade($template, $data);
            $this->assertStringContainsString($round, $roundOnly, $mode);
            $this->assertStringNotContainsString($nitai, $roundOnly, $mode);

            $data['CustomDepot']['round'] = '0';
            $data['CustomDepot']['Nitai'] = '1';
            $nitaiOnly = $renderer->renderBlade($template, $data);
            $this->assertStringNotContainsString($round, $nitaiOnly, $mode);
            $this->assertStringContainsString($nitaiVersioned, $nitaiOnly, $mode);
        }

        foreach ([$day, $night] as $html) {
            $this->assertStringNotContainsString('solve-error.js', $html);
            $this->assertStringNotContainsString('throttle.js', $html);
        }
    }
}
