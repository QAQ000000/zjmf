<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

final class QruserDisplayComponentsTest extends TestCase
{
    public function test_display_components_keep_native_controls_and_escape_values(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-qruser.card id="example">
                <x-qruser.button variant="outline-primary" size="sm" type="submit" data-submit :disabled="true">{{ $text }}</x-qruser.button>
                <x-qruser.button :href="$url" :disabled="true">Disabled link</x-qruser.button>
                <x-qruser.button :variant="false" class="legacy">Plain button</x-qruser.button>
                <x-qruser.button :href="$url">Unsafe target</x-qruser.button>
                <x-qruser.field id="field" name="search" :label="$text" :value="$value" />
                <x-qruser.field type="textarea" name="reply" :value="$text" />
                <x-qruser.status variant="success">{{ $text }}</x-qruser.status>
                <x-qruser.alert variant="warning" hidden>{{ $text }}</x-qruser.alert>
                <x-qruser.empty>{{ $text }}</x-qruser.empty>
                <x-qruser.pagination :pages="$pages" />
            </x-qruser.card>
            BLADE, [
            'text' => '<script>unsafe</script>',
            'value' => '"quoted"',
            'url' => 'javascript:unsafe()',
            'pages' => new HtmlString('<li class="page-item"><a href="?page=2">2</a></li>'),
        ], deleteCachedView: true);

        $this->assertStringContainsString('<div class="card qr-card" id="example">', $html);
        $this->assertStringContainsString('qr-button btn btn-outline-primary btn-sm', $html);
        $this->assertStringContainsString('type="submit" disabled', $html);
        $this->assertStringContainsString('aria-disabled="true" role="link" tabindex="-1"', $html);
        $this->assertStringContainsString('class="qr-button legacy" type="button"', $html);
        $this->assertStringContainsString('for="field"', $html);
        $this->assertStringContainsString('class="qr-field form-control" id="field" name="search"', $html);
        $this->assertStringContainsString('value="&quot;quoted&quot;"', $html);
        $this->assertStringContainsString('<textarea class="qr-field form-control" name="reply">&lt;script&gt;unsafe&lt;/script&gt;</textarea>', $html);
        $this->assertStringContainsString('badge qr-status badge-success', $html);
        $this->assertStringContainsString('alert alert-warning qr-alert', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('no-data qr-empty', $html);
        $this->assertStringContainsString('pagination pagination-sm qr-pagination', $html);
        $this->assertStringContainsString('<li class="page-item"><a href="?page=2">2</a></li>', $html);
        $this->assertStringNotContainsString('<script>unsafe</script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
