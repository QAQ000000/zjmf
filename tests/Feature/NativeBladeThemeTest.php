<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeComposer;
use App\Services\Theme\ThemeOutput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class NativeBladeThemeTest extends TestCase
{
    public function test_delivered_views_compile_without_generated_or_think_runtime_dependencies(): void
    {
        $paths = [
            resource_path('views/themes'), resource_path('views/admin'),
            resource_path('views/home/dcim/novnc.blade.php'), public_path('plugins'),
        ];
        $count = 0;
        foreach ($paths as $path) {
            foreach (is_file($path) ? [new \SplFileInfo($path)] : self::tree($path) as $file) {
                if (!str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                foreach (['GENERATED_PREFIX', 'includeAttributes', 'replaceIncludeAttributes', 'compiledLayout', 'ob_start', '\\think\\', '<?php', '$Think', "{{ '' }}"] as $obsolete) {
                    $this->assertStringNotContainsString($obsolete, $source, $file->getPathname());
                }
                $this->assertDoesNotMatchRegularExpression('/<!--(?:(?!-->).)*@php/s', $source);
                $compiled = app('blade.compiler')->compileString($source);
                $this->assertNotEmpty(\PhpToken::tokenize('<?php ?>'.$compiled, TOKEN_PARSE));
                $count++;
            }
        }
        $this->assertGreaterThanOrEqual(135, $count);
    }

    public function test_legacy_engine_and_template_sources_have_been_removed(): void
    {
        $this->assertFalse(class_exists(\think\View::class));
        $this->assertFalse(class_exists(\think\facade\View::class));
        foreach (['app/Compat/Think/View.php', 'app/Compat/Think/facade/View.php',
            'scripts/tpl-to-blade.php', 'tests/Fixtures/legacy-themes'] as $path) {
            $this->assertFalse(file_exists(base_path($path)), $path);
        }

        $legacy = [];
        foreach (['app', 'resources', 'public/themes', 'public/admin/themes', 'public/plugins'] as $directory) {
            foreach (self::tree(base_path($directory)) as $file) {
                if (strtolower($file->getExtension()) === 'tpl') {
                    $legacy[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $legacy);
    }

    private static function tree(string $path): iterable
    {
        $entries = new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS);
        $filtered = new \RecursiveCallbackFilterIterator($entries, static fn ($file) =>
            !$file->isDir() || !in_array($file->getFilename(), ['vendor', 'node_modules', '.git'], true));

        return new \RecursiveIteratorIterator($filtered);
    }

    public function test_native_context_does_not_share_request_values_between_renders(): void
    {
        $view = app(BladeRenderer::class);
        $view->renderBlade('themes.clientarea.QRuser.error.alert', ['value' => 'first request', 'Lang' => []]);
        $html = $view->renderBlade('themes.clientarea.QRuser.error.alert', ['value' => 'second request', 'Lang' => []]);
        $this->assertStringNotContainsString('first', $html);
        $this->assertNull(view()->shared('Think'));
    }

    public function test_captcha_parameters_are_encoded_as_data_attributes(): void
    {
        $payload = "x');alert(1);//";
        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.includes.verify', [
            'Verify' => ['is_captcha' => 1], 'TplName' => 'login', 'Lang' => [],
            'type' => $payload, 'id' => 'fixture', 'positon' => 'top',
        ]);
        $this->assertStringNotContainsString("getVerify('".$payload, $html);
        $this->assertStringNotContainsString('onclick=', strtolower($html));
        $version = substr(hash_file('sha256', public_path('themes/clientarea/QRuser/assets/js/captcha.js')), 0, 12);
        $this->assertStringContainsString('/assets/js/captcha.js?v='.$version, $html);
        $this->assertStringNotContainsString('captcha_key', $html);
        $dom = new \DOMDocument();
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame($payload, $xpath->query('//*[@data-captcha-purpose]')->item(0)->getAttribute('data-captcha-purpose'));
        $this->assertSame('captcha_'.$payload.'fixture', $dom->getElementsByTagName('input')->item(0)->getAttribute('id'));
    }

    public function test_shared_partials_accept_explicit_parameters_and_escape_inline_scripts(): void
    {
        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.error.alert', [
            'value' => "</script><script>alert('x')</script>",
            'Lang' => ['alert' => 'Error'],
        ]);
        $this->assertStringNotContainsString("<script>alert('x')", $html);
        $this->assertStringContainsString('toastr.error(', $html);
        $this->assertStringNotContainsString('[value]', $html);
        $this->assertSame('', ThemeOutput::url('javascript:alert(1)'));
        $this->assertSame('', ThemeOutput::url("https://example.test\n/"));
        $this->assertSame('/cart', ThemeOutput::url('/cart'));
    }

    public function test_only_image_data_urls_allow_base64_line_wrapping(): void
    {
        $encoded = base64_encode(str_repeat('image', 32));
        foreach (['png', 'gif', 'jpeg', 'webp', 'x-icon', 'vnd.microsoft.icon', 'svg+xml'] as $mime) {
            $prefix = "data:image/$mime;base64,";
            $wrapped = $prefix.chunk_split($encoded);
            $this->assertSame($prefix.$encoded, ThemeOutput::url($wrapped, true));
            $this->assertSame($prefix.$encoded, ThemeOutput::url("\r\n".$wrapped, true));
            $this->assertSame('', ThemeOutput::url($wrapped));
        }

        foreach ([
            "https://example.test\r\n/",
            "https://example.test/\r",
            "https://example.test/\0",
            'https://example.test\\logo.png',
            'javascript:alert(1)',
            'data:image/png;base64,invalid<script>',
            'data:image/png;base64,ab=c',
            "data:image/png;base64,abc\0d",
            'data:text/html;base64,PHNjcmlwdD4=',
        ] as $unsafe) {
            $this->assertSame('', ThemeOutput::url($unsafe, true));
            $this->assertSame('', ThemeOutput::url($unsafe));
        }
        $this->assertSame('/avatars/client.png', ThemeOutput::url('/avatars/client.png', true));
        $this->assertSame('https://example.test/logo.svg', ThemeOutput::url('https://example.test/logo.svg', true));
    }

    public function test_manual_theme_mode_uses_cookie_without_changing_the_process_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 21:00:00', 'Asia/Shanghai'));
        $timezone = date_default_timezone_get();
        try {
            foreach ([null, 'light', 'dark', 'invalid'] as $cookie) {
                $cookies = $cookie === null ? [] : [ThemeComposer::MODE_COOKIE => $cookie];
                $this->app->instance('request', Request::create('/login', 'GET', [], $cookies));
                $expected = $cookie === 'dark' ? 'dark' : 'light';

                foreach (['themes.clientarea.QRuser.layouts.fragment', 'themes.cart.qrccart.layouts.app'] as $name) {
                    $view = view($name, ['CustomDepot' => ['OpenNight' => '1', 'QJNight' => '1']]);
                    app(ThemeComposer::class)->compose($view);
                    $this->assertSame($expected, $view->getData()['themeMode']);
                    $this->assertSame($expected === 'dark', $view->getData()['isDark']);
                    $this->assertSame($expected === 'dark' ? ' data-theme="dark"' : '', $view->getData()['Night']);
                }
            }
            $this->assertSame($timezone, date_default_timezone_get());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_web_middleware_accepts_the_plain_theme_preference_cookie(): void
    {
        Route::middleware('web')->get('/api/tests/theme/mode', static function () {
            $view = view('themes.clientarea.QRuser.layouts.fragment');
            $view->render();

            return response()->json([
                'themeMode' => $view->getData()['themeMode'],
                'other' => request()->cookie('other_plain_cookie'),
            ]);
        });

        $this->withUnencryptedCookie(ThemeComposer::MODE_COOKIE, 'dark')
            ->withUnencryptedCookie('other_plain_cookie', 'dark')
            ->get('/api/tests/theme/mode')
            ->assertOk()
            ->assertExactJson(['themeMode' => 'dark', 'other' => null]);
    }
}
