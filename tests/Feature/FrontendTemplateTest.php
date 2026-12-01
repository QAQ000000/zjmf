<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\UserController;
use App\Http\Controllers\Home\ViewBaseController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;
use Tests\TestCase;
use think\Request as ThinkRequest;
use Illuminate\Support\HtmlString;

class FrontendTemplateTest extends TestCase
{
    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = sys_get_temp_dir() . '/zjmf-template-' . bin2hex(random_bytes(8));
        mkdir($this->fixtures);
        view()->addNamespace('fixture', $this->fixtures);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtures);
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_shared_page_passes_a_legacy_request_with_the_authenticated_identity(): void
    {
        define('VIEW_TEMPLATE_SETTING_NAME', 'clientarea_default_themes');
        define('VIEW_TEMPLATE_DEFAULT', 'QRuser');
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });

        $request = Request::create('/clientarea', 'GET', ['uid' => 42, 'page' => 2]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $user = Mockery::mock(UserController::class);
        $user->shouldReceive('index')->once()->with(Mockery::on(
            fn ($legacy) => $legacy instanceof ThinkRequest
                && $legacy->uid === 7
                && $legacy->param('page') === 2
        ))->andThrow(new RuntimeException('Reached the legacy user action'));
        $this->app->instance(UserController::class, $user);

        $page = new class extends ViewBaseController {
            public $ViewModel;

            public function __construct()
            {
                $this->ViewModel = new class {
                    public function setting(): array
                    {
                        return [];
                    }
                };
            }

            protected function viewOutData($viewFile, $paramsData = [])
            {
                return [];
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Reached the legacy user action');
        $page->view('clientarea');
    }

    public function test_cached_includes_use_each_render_and_loop_variables(): void
    {
        file_put_contents($this->fixtures . '/child.blade.php', '{{ $value }}');
        file_put_contents(
            $this->fixtures . '/parent.blade.php',
            '@foreach ($rows as $row)@include(\'fixture::child\', [\'value\' => $row[\'name\']])@endforeach'
        );


        $parent = $this->fixtures . '/parent.blade.php';
        $this->assertSame('AliceBob', $this->render($parent, [
            'rows' => [['name' => 'Alice'], ['name' => 'Bob']],
        ]));
        $this->assertSame('Carol', $this->render($parent, [
            'rows' => [['name' => 'Carol']],
        ]));
    }

    public function test_full_pages_load_layout_assets_once_and_partials_can_opt_out(): void
    {
        file_put_contents($this->fixtures.'/layout.blade.php', '<html><head><link rel="stylesheet" href="/app.css"><script src="/jquery.js"></script></head><body>@yield(\'content\')<script src="/app.js"></script></body></html>');
        file_put_contents($this->fixtures.'/content.blade.php', '<main>{{ $name }}</main>');
        $page = $this->fixtures.'/page.blade.php';
        file_put_contents($page, "@extends('fixture::layout')@section('content')@include('fixture::content')@endsection");

        $html = $this->render($page, ['name' => 'Alice']);
        $this->assertSame(1, substr_count($html, '<html>'));
        $this->assertSame(1, substr_count($html, '/app.css'));
        $this->assertLessThan(strpos($html, '<main>'), strpos($html, '/jquery.js'));
        $this->assertGreaterThan(strpos($html, '</main>'), strpos($html, '/app.js'));
        $this->assertStringEndsWith('</body></html>', trim($html));
        $this->assertStringContainsString('<main>Bob</main>', $this->render($page, ['name' => 'Bob']));
        $this->assertSame('<main>Carol</main>', view('fixture::content', ['name' => 'Carol'])->render());
    }

    public function test_clientarea_initials_and_phone_mask_filters_render(): void
    {
        $file = $this->fixtures . '/profile.blade.php';
        file_put_contents($file, '{{ strtoupper(substr($user["name"], 0, 1)) }}|{{ substr($user["phone"], 0, 3) }}***{{ substr($user["phone"], 7) }}');

        $this->assertSame('A|138***1234', $this->render($file, [
            'user' => ['name' => 'alice', 'phone' => '13800001234'],
        ]));
    }

    public function test_cached_templates_and_includes_read_the_current_request_context(): void
    {
        file_put_contents($this->fixtures . '/context.blade.php', '{{ request()->query("page") }}|{{ request()->post("message") }}|{{ request()->input("message") }}');
        $file = $this->fixtures . '/page.blade.php';
        file_put_contents($file, '@include(\'fixture::context\')');


        $this->app->instance('request', Request::create('/clientarea?page=2', 'POST', ['message' => 'first']));
        $this->assertSame('2|first|first', $this->render($file));
        $this->app->instance('request', Request::create('/clientarea?page=3', 'POST', ['message' => 'second']));
        $this->assertSame('3|second|second', $this->render($file));
    }

    public function test_template_values_and_reflected_parameters_render_as_text_and_attribute_data(): void
    {
        $file = $this->fixtures . '/safe-output.blade.php';
        $sample = '<strong>R&D</strong> "quoted" and \'single\'';
        file_put_contents($file, <<<'TPL'
            <p>{{ $stored }}</p><p>{{ strtolower($stored) }}</p><input value="{{ request()->query("query") }}"><input value='{{ request()->post('query') }}'><span title="{{ $stored }}">{{ $stored }}</span><b>{{ $trusted }}</b>
            TPL);
        $this->app->instance('request', Request::create('/search?' . http_build_query(['query' => $sample]), 'POST', ['query' => $sample]));

        $html = $this->render($file, ['stored' => $sample, 'trusted' => new HtmlString('<em>approved</em>')]);
        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NOERROR);
        $this->assertSame(0, $doc->getElementsByTagName('strong')->length);
        $this->assertSame($sample, $doc->getElementsByTagName('p')->item(0)->textContent);
        $this->assertSame(strtolower($sample), $doc->getElementsByTagName('p')->item(1)->textContent);
        $this->assertSame($sample, $doc->getElementsByTagName('input')->item(0)->getAttribute('value'));
        $this->assertSame($sample, $doc->getElementsByTagName('input')->item(1)->getAttribute('value'));
        $this->assertSame($sample, $doc->getElementsByTagName('span')->item(0)->getAttribute('title'));
        $this->assertSame($sample, $doc->getElementsByTagName('span')->item(0)->textContent);
        $this->assertSame('approved', $doc->getElementsByTagName('em')->item(0)->textContent);
    }

    public function test_script_strings_json_and_event_data_keep_their_boundaries(): void
    {
        $file = $this->fixtures . '/safe-script.blade.php';
        file_put_contents($file, <<<'TPL'
            <button data-note="{{ $value }}" onclick="openNote(this.dataset.note)">Edit</button>
            <button onclick="openNote('{!! \App\Services\Theme\ThemeOutput::jsFragment($value) !!}')">Legacy</button>
            <script>const str = '{!! \App\Services\Theme\ThemeOutput::jsFragment($value) !!}'; const structured = {!! \Illuminate\Support\Js::encode($data) !!}; const typed = {!! \App\Services\Theme\ThemeOutput::json($data) !!};</script>
            TPL);
        $value = 'sample \' " ` $ <note> &';
        $html = $this->render($file, ['value' => $value, 'data' => ['label' => $value]]);

        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NOERROR);
        $this->assertSame($value, $doc->getElementsByTagName('button')->item(0)->getAttribute('data-note'));
        $this->assertSame('openNote(this.dataset.note)', $doc->getElementsByTagName('button')->item(0)->getAttribute('onclick'));
        $legacy = $doc->getElementsByTagName('button')->item(1)->getAttribute('onclick');
        $this->assertMatchesRegularExpression("/^openNote\\('([^']*)'\\)$/", $legacy);
        $this->assertSame($value, json_decode('"' . substr($legacy, 10, -2) . '"', true, flags: JSON_THROW_ON_ERROR));

        $script = $doc->getElementsByTagName('script')->item(0)->textContent;
        $this->assertStringNotContainsString('<note>', $script);
        $this->assertSame(1, preg_match('/const str = \'([^\']*)\'; const structured = (.+); const typed = (.+);/', $script, $parts));
        $this->assertSame($value, json_decode('"' . $parts[1] . '"', true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['label' => $value], json_decode($parts[2], true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['label' => $value], json_decode($parts[3], true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_legacy_popovers_and_rich_text_keep_only_the_intended_markup(): void
    {
        $file = $this->fixtures . '/safe-rich-output.blade.php';
        file_put_contents($file, <<<'TPL'
            <span data-html="true" data-content="{{ '<b>Label</b><br>'.e($value) }}"></span><div>{!! \App\Services\Theme\ThemeOutput::html($rich) !!}</div><a href="{{ \App\Services\Theme\ThemeOutput::url($unsupported) }}">Other</a><a href="{{ \App\Services\Theme\ThemeOutput::url($safe) }}">Allowed</a><a href="{{ ($menu ?? false) ? '#' : \App\Services\Theme\ThemeOutput::url($unsupported) }}">Conditional URL</a>
            TPL);
        $html = $this->render($file, [
            'value' => '<em>Label data</em>',
            'rich' => '<p><strong>Formatted</strong><iframe title="fixture"></iframe><a href="urn:fixture">Other</a></p>',
            'unsupported' => 'urn:fixture',
            'safe' => '/supporttickets?id=7&view=1',
        ]);
        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NOERROR);

        $popover = $doc->getElementsByTagName('span')->item(0)->getAttribute('data-content');
        $this->assertSame('<b>Label</b><br>&lt;em&gt;Label data&lt;/em&gt;', $popover);
        $this->assertSame(0, $doc->getElementsByTagName('iframe')->length);
        $this->assertSame('Formatted', $doc->getElementsByTagName('strong')->item(0)->textContent);
        $this->assertSame('', $doc->getElementsByTagName('a')->item(0)->getAttribute('href'));
        $this->assertSame('', $doc->getElementsByTagName('a')->item(1)->getAttribute('href'));
        $this->assertSame('/supporttickets?id=7&view=1', $doc->getElementsByTagName('a')->item(2)->getAttribute('href'));
        $this->assertSame('', $doc->getElementsByTagName('a')->item(3)->getAttribute('href'));
    }

    public function test_service_templates_keep_note_values_out_of_the_inline_handler_source(): void
    {
        $notesTemplates = [];
        foreach (glob(resource_path('views/themes/clientarea/QRuser/service*.blade.php')) as $file) {
            $source = file_get_contents($file);
            if (!str_contains($source, 'function editNotesHandleClick')) {
                continue;
            }

            $notesTemplates[] = $file;
            $handler = 'onclick="editNotesHandleClick(this.dataset.hostId, this.dataset.note)"';

            $this->assertStringContainsString('data-host-id="{!! Theme::attribute(', $source, $file);
            $this->assertStringContainsString('data-note="{!! Theme::attribute(', $source, $file);
            $this->assertStringContainsString($handler, $source, $file);
            $this->assertSame(substr_count($source, $handler), substr_count($source, 'onclick="editNotesHandleClick('), $file);
        }
        $this->assertNotEmpty($notesTemplates);
    }

    public function test_template_errors_are_reported_without_leaking_an_output_buffer(): void
    {
        $file = $this->fixtures . '/broken.blade.php';
        file_put_contents($file, 'before@php throw new \RuntimeException("render failed"); @endphp after');
        $level = ob_get_level();

        $this->expectException(\Illuminate\View\ViewException::class);
        $this->expectExceptionMessage('render failed');
        try {
            $this->render($file);
        } finally {
            $this->assertSame($level, ob_get_level());
        }
    }

    public function test_include_arguments_work_in_conditions_and_markup(): void
    {
        file_put_contents($this->fixtures.'/child.blade.php', <<<'BLADE'
            @if($position === 'top')<span class="{{ $type }}">{{ $value }}</span>@else<b>{{ $value }}</b>@endif
            BLADE);
        $parent = $this->fixtures.'/parent.blade.php';
        file_put_contents($parent, <<<'BLADE'
            @include('fixture::child', ['position' => 'top', 'type' => 'captcha', 'value' => $message])|@include('fixture::child', ['position' => 'bottom', 'value' => $message])
            BLADE);

        $this->assertSame('<span class="captcha">Alice</span>|<b>Alice</b>', $this->render($parent, [
            'message' => 'Alice',
        ]));
        $this->assertSame('<span class="captcha">Bob</span>|<b>Bob</b>', $this->render($parent, [
            'message' => 'Bob',
        ]));
    }
    private function render(string $file, array $data = []): string
    {
        return view()->file($file, $data)->render();
    }
}
