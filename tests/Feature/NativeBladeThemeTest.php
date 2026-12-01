<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeOutput;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class NativeBladeThemeTest extends TestCase
{
    public function test_delivered_views_compile_without_generated_or_think_runtime_dependencies(): void
    {
        $count = 0;
        foreach (['themes'] as $directory) {
            foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views/'.$directory)) as $file) {
                $source = $file->getContents();
                foreach (['GENERATED_PREFIX', 'includeAttributes', 'replaceIncludeAttributes', 'compiledLayout', 'ob_start', '\\think\\', '<?php', '$Think', "{{ '' }}"] as $obsolete) {
                    $this->assertStringNotContainsString($obsolete, $source, $file->getRelativePathname());
                }
                $this->assertDoesNotMatchRegularExpression('/<!--(?:(?!-->).)*@php/s', $source);
                $compiled = app('blade.compiler')->compileString($source);
                $this->assertNotEmpty(\PhpToken::tokenize('<?php ?>'.$compiled, TOKEN_PARSE));
                $count++;
            }
        }
        $this->assertGreaterThanOrEqual(135, $count);
    }

    public function test_native_context_does_not_share_request_values_between_renders(): void
    {
        $view = app(BladeRenderer::class);
        $view->renderBlade('themes.clientarea.QRuser.error.alert', ['value' => 'first request', 'Lang' => []]);
        $html = $view->renderBlade('themes.clientarea.QRuser.error.alert', ['value' => 'second request', 'Lang' => []]);
        $this->assertStringNotContainsString('first', $html);
        $this->assertNull(view()->shared('Think'));
    }

    public function test_captcha_parameters_cannot_break_out_of_inline_javascript(): void
    {
        $payload = "x');alert(1);//";
        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.includes.verify', [
            'Verify' => ['is_captcha' => 1], 'TplName' => 'login', 'Lang' => [],
            'type' => $payload, 'id' => 'fixture', 'positon' => 'top',
        ]);
        $this->assertStringNotContainsString("getVerify('".$payload, $html);
        $this->assertStringContainsString('getVerify(\'x\\u0027\\u0029', $html);
        $dom = new \DOMDocument();
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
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

    public function test_night_mode_is_composed_without_changing_the_process_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 21:00:00', 'Asia/Shanghai'));
        $timezone = date_default_timezone_get();
        try {
            $view = view('themes.clientarea.QRuser.layouts.fragment', ['CustomDepot' => ['OpenNight' => '1']]);
            $view->render();
            $this->assertSame(' data-theme="dark"', $view->getData()['Night']);
            $this->assertSame($timezone, date_default_timezone_get());
        } finally {
            Carbon::setTestNow();
        }
    }
}
