<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeOutput;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class NativeBladeThemeTest extends TestCase
{
    public function test_shared_partials_accept_explicit_parameters_and_escape_inline_scripts(): void
    {
        $html = app(BladeRenderer::class)->renderBlade('clientarea.error.alert', [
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
            $view = view('clientarea.layouts.fragment', ['CustomDepot' => ['OpenNight' => '1']]);
            $view->render();
            $this->assertSame(' data-theme="dark"', $view->getData()['Night']);
            $this->assertSame($timezone, date_default_timezone_get());
        } finally {
            Carbon::setTestNow();
        }
    }
}
