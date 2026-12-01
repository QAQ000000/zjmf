<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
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

    public function test_qruser_invoice_uses_a_shipped_logo_when_no_logo_is_configured(): void
    {
        $this->assertFileIsReadable(public_path('static/images/logo.png'));
        $this->assertStringContainsString(
            'src="{$Setting.system_url}/static/images/logo.png"',
            file_get_contents(base_path('tests/Fixtures/legacy-themes/clientarea/QRuser/viewbilling.tpl')),
        );

        $renderer = app(BladeRenderer::class);
        $data = ['Setting' => ['system_url' => 'https://billing.example.test', 'logo_url_bill' => '']];
        $html = $renderer->renderBlade('themes.clientarea.QRuser.viewbilling', $data, config: ['autoinclude' => false]);
        $this->assertStringContainsString('class="head-img" src="https://billing.example.test/static/images/logo.png"', $html);

        $data['Setting']['logo_url_bill'] = '/upload/company-logo.png';
        $html = $renderer->renderBlade('themes.clientarea.QRuser.viewbilling', $data, config: ['autoinclude' => false]);
        $this->assertStringContainsString('class="head-img" src="/upload/company-logo.png"', $html);
        $this->assertStringNotContainsString('/static/images/logo.png', $html);
    }
}
