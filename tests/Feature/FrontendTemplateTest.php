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
use think\View;

class FrontendTemplateTest extends TestCase
{
    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = sys_get_temp_dir() . '/zjmf-template-' . bin2hex(random_bytes(8));
        mkdir($this->fixtures);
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
        define('VIEW_TEMPLATE_SUFFIX', 'tpl');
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

            protected function viewOutData($view_tpl_file, $paramsData = [])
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
        file_put_contents($this->fixtures . '/child.tpl', '{$value}');
        file_put_contents(
            $this->fixtures . '/parent.tpl',
            '{foreach $rows as $row}{include file="child.tpl" value="$row.name" /}{/foreach}'
        );

        $view = new View();
        $parent = $this->fixtures . '/parent.tpl';
        $this->assertSame('AliceBob', $view->fetch($parent, [
            'rows' => [['name' => 'Alice'], ['name' => 'Bob']],
        ]));
        $this->assertSame('Carol', $view->fetch($parent, [
            'rows' => [['name' => 'Carol']],
        ]));
    }

    public function test_full_pages_load_layout_assets_once_and_partials_can_opt_out(): void
    {
        file_put_contents($this->fixtures . '/header.tpl', '<html><head>{include file="assets.tpl"}</head><body>');
        file_put_contents($this->fixtures . '/assets.tpl', '<link rel="stylesheet" href="/app.css"><script src="/jquery.js"></script>');
        file_put_contents($this->fixtures . '/footer.tpl', '<script src="/app.js"></script></body></html>');
        file_put_contents($this->fixtures . '/content.tpl', '<main>{$name}</main>');
        $parent = $this->fixtures . '/page.tpl';
        file_put_contents($parent, '{include file="content.tpl"}');
        $view = (new View())->engine(['autoinclude' => true]);

        $html = $view->fetch($parent, ['name' => 'Alice']);
        $this->assertSame(1, substr_count($html, '<html>'));
        $this->assertStringContainsString('/app.css', $html);
        $this->assertLessThan(strpos($html, '<main>'), strpos($html, '/jquery.js'));
        $this->assertStringEndsWith('</body></html>', $html);
        $this->assertStringContainsString('<main>Bob</main>', $view->fetch($parent, ['name' => 'Bob']));
        $this->assertSame('<main>Carol</main>', $view->fetch($parent, ['name' => 'Carol'], ['autoinclude' => false]));
    }

    public function test_explicit_layout_includes_are_not_duplicated(): void
    {
        file_put_contents($this->fixtures . '/header.tpl', '<html><body>');
        file_put_contents($this->fixtures . '/footer.tpl', '</body></html>');
        $parent = $this->fixtures . '/page.tpl';
        file_put_contents($parent, '{include file="header.tpl"}content{include file="footer.tpl"}');

        $view = (new View())->engine(['view_path' => $this->fixtures]);
        $this->assertSame('<html><body>content</body></html>', $view->fetch($parent, [], ['autoinclude' => true]));
    }

    public function test_clientarea_initials_and_phone_mask_filters_render(): void
    {
        $file = $this->fixtures . '/profile.tpl';
        file_put_contents($file, '{$user.name|substr=0,1|upper}|{$user.phone|substr=0,3}***{$user.phone|substr=7}');

        $this->assertSame('A|138***1234', (new View())->fetch($file, [
            'user' => ['name' => 'alice', 'phone' => '13800001234'],
        ]));
    }

    public function test_cached_templates_and_includes_read_the_current_request_context(): void
    {
        file_put_contents($this->fixtures . '/context.tpl', '{$Think.get.page}|{$Think.post.message}|{$Think.request.message}');
        $file = $this->fixtures . '/page.tpl';
        file_put_contents($file, '{include file="context.tpl"}');
        $view = new View();

        $this->app->instance('request', Request::create('/clientarea?page=2', 'POST', ['message' => 'first']));
        $this->assertSame('2|first|first', $view->fetch($file));
        $this->app->instance('request', Request::create('/clientarea?page=3', 'POST', ['message' => 'second']));
        $this->assertSame('3|second|second', $view->fetch($file));
    }

    public function test_template_values_and_reflected_parameters_render_as_text_and_attribute_data(): void
    {
        $file = $this->fixtures . '/safe-output.tpl';
        $sample = '<strong>R&D</strong> "quoted" and \'single\'';
        file_put_contents($file, <<<'TPL'
            <p>{$stored}</p><p>{:strtolower($stored)}</p><input value="{$Think.get.query}"><input value='{$Think.post.query}'><span title="{$stored|attr}">{$stored|esc}</span><b>{$trusted|raw}</b>
            TPL);
        $this->app->instance('request', Request::create('/search?' . http_build_query(['query' => $sample]), 'POST', ['query' => $sample]));

        $html = (new View())->fetch($file, ['stored' => $sample, 'trusted' => '<em>approved</em>']);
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
        $file = $this->fixtures . '/safe-script.tpl';
        file_put_contents($file, <<<'TPL'
            <button data-note="{$value|attr}" onclick="openNote(this.dataset.note)">Edit</button>
            <button onclick="openNote('{$value|js}')">Legacy</button>
            <script>const str = '{$value|js}'; const structured = {:json_encode($data)}; const typed = {$data|json};</script>
            TPL);
        $value = 'sample \' " ` $ <note> &';
        $html = (new View())->fetch($file, ['value' => $value, 'data' => ['label' => $value]]);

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
        $file = $this->fixtures . '/safe-rich-output.tpl';
        file_put_contents($file, <<<'TPL'
            <span data-html="true" data-content="<b>Label</b><br>{$value}"></span><div>{$rich|html}</div><a href="{$unsupported}">Other</a><a href="{$safe}">Allowed</a><a href="{if $menu}#{else}{$unsupported}{/if}">Conditional URL</a>
            TPL);
        $html = (new View())->fetch($file, [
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
        foreach (glob(resource_path('views/clientarea/service*.blade.php')) as $file) {
            $source = file_get_contents($file);
            if (!str_contains($source, 'function editNotesHandleClick')) {
                continue;
            }

            $notesTemplates[] = $file;
            $template = basename($file, '.blade.php');
            $fallback = file_get_contents(public_path('themes/clientarea/QRuser/'.$template.'.tpl'));
            $handler = 'onclick="editNotesHandleClick(this.dataset.hostId, this.dataset.note)"';

            $this->assertStringContainsString('data-host-id="{$list.id|attr}" data-note="{$list.notes|attr}"', $fallback, $file);
            $this->assertStringContainsString('data-host-id="{!! \App\Services\Theme\ThemeOutput::attribute(', $source, $file);
            $this->assertStringContainsString('data-note="{!! \App\Services\Theme\ThemeOutput::attribute(', $source, $file);
            foreach ([$source, $fallback] as $markup) {
                $this->assertStringContainsString($handler, $markup, $file);
                $this->assertSame(substr_count($markup, $handler), substr_count($markup, 'onclick="editNotesHandleClick('), $file);
            }
        }
        $this->assertNotEmpty($notesTemplates);
    }

    public function test_cart_fields_and_status_labels_support_dynamic_array_paths_and_ternaries(): void
    {
        $file = $this->fixtures . '/config.tpl';
        file_put_contents($file, <<<'TPL'
            <input value="{$CartConfig.config_options[$option.id]}" qty_stage="{$option.qty_stage == 0 ? 1 : $option.qty_stage}">|{$Lang['domainstatus_select_'.strtolower($list.domainstatus)]}|{$Register[login_register_custom_require_list][$custom.name]}|{$_fields[$list['id']]}|{$groups.second.0.id}|{$missing.key}
            TPL);

        $this->assertSame('<input value="4" qty_stage="1">|运行中|必填|自定义值|12|', (new View())->fetch($file, [
            'CartConfig' => ['config_options' => [9 => 4]],
            'option' => ['id' => 9, 'qty_stage' => 0],
            'Lang' => ['domainstatus_select_active' => '运行中'],
            'list' => ['id' => 7, 'domainstatus' => 'Active'],
            'Register' => ['login_register_custom_require_list' => ['company' => '必填']],
            'custom' => ['name' => 'company'],
            '_fields' => [7 => '自定义值'],
            'groups' => ['second' => [['id' => 12]]],
        ]));
    }

    public function test_filters_handle_dates_defaults_counts_and_explicit_argument_positions(): void
    {
        $file = $this->fixtures . '/filters.tpl';
        file_put_contents($file, <<<'TPL'
            {$timestamp|date="Y-m-d H:i"}|{$formatted|date='Y-m-d'}|{$rows|count}|{$unsetRows|count}|{$empty|default="默认分组"}|{$zero|default="默认分组"}|{$label|strtolower}|{$label|substr=###,0,1|upper}|{$html|raw}|{$missingProfile.name|substr=0,1|upper}
            TPL);

        $this->assertSame('2026-01-02 03:04|2026-01-02|2|0|默认分组|0|ubuntu|U|<b>hello</b>|', (new View())->fetch($file, [
            'timestamp' => strtotime('2026-01-02 03:04:00'),
            'formatted' => '2026-01-02 03:04:00',
            'rows' => ['a', 'b'],
            'empty' => '',
            'zero' => 0,
            'label' => 'Ubuntu',
            'html' => '<b>hello</b>',
        ]));
    }

    public function test_logical_operators_and_quoted_literals_are_preserved_in_expressions(): void
    {
        $file = $this->fixtures . '/expressions.tpl';
        file_put_contents($file, <<<'TPL'
            {$Verified.certifi_message.type == 'certifi_person' || $Think.get.status == 'closed' ? $Lang.personal_certification : $Lang.enterprise_certification}|{$ViewTicket.feedback_request == '0'?none:flex}|{$enabled ? 'literal?none:flex|$user.name' : 'other'}|{$empty|default='a|b'}|{if isset($Register[login_register_custom_require_list][$custom.name])}required{/if}|{php}$literal = '{$untouched.value}'; echo $literal;{/php}|<script>toastr.error(`请输入${$(_this).attr('qty_stage')}的倍数`);</script>
            TPL);
        $this->app->instance('request', Request::create('/verified?status=closed'));

        $this->assertSame('个人|none|literal?none:flex|$user.name|a|b|required|{$untouched.value}|<script>toastr.error(`请输入${$(_this).attr(\'qty_stage\')}的倍数`);</script>', (new View())->fetch($file, [
            'Verified' => ['certifi_message' => ['type' => 'certifi_business']],
            'Lang' => ['personal_certification' => '个人', 'enterprise_certification' => '企业'],
            'ViewTicket' => ['feedback_request' => '0'],
            'enabled' => true,
            'empty' => null,
            'Register' => ['login_register_custom_require_list' => ['company' => true]],
            'custom' => ['name' => 'company'],
        ]));
    }

    public function test_assignments_and_nullable_loops_support_nested_paths_and_iterators(): void
    {
        $file = $this->fixtures . '/loops.tpl';
        file_put_contents($file, <<<'TPL'
            {assign name="selected" value="1" /}{assign name="rows" value="$CartConfig.option" /}{$selected}|{foreach $missing as $row}unexpected{/foreach}{foreach $CartConfig.missing as $row}unexpected{/foreach}{foreach name="CartConfig.option" item="row" key="key"}{$key}:{$row.name};{/foreach}|{volist name="CartConfig.option" id="row"}{$row.name};{/volist}|{foreach $rows as $row}{$row.name};{/foreach}|{if($load_css='selected.css')}{$load_css}{/if}
            TPL);

        $this->assertSame('1|a:Linux;b:Windows;|Linux;Windows;|Linux;Windows;|selected.css', (new View())->fetch($file, [
            'CartConfig' => ['option' => new \ArrayObject([
                'a' => ['name' => 'Linux'],
                'b' => ['name' => 'Windows'],
            ])],
        ]));
    }

    public function test_template_errors_are_reported_without_leaking_an_output_buffer(): void
    {
        $file = $this->fixtures . '/broken.tpl';
        file_put_contents($file, 'before{php}throw new \RuntimeException("render failed");{/php}after');
        $level = ob_get_level();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('render failed');
        try {
            (new View())->fetch($file);
        } finally {
            $this->assertSame($level, ob_get_level());
        }
    }

    public function test_legacy_include_placeholders_work_in_conditions_and_markup(): void
    {
        file_put_contents(
            $this->fixtures . '/child.tpl',
            '{if [positon]==\'top\'}<span class="[type]">[value]</span>{else}<b>[value]</b>{/if}'
            . '{if [id]==\'[id]\'}[id]{else}none{/if}'
        );
        $parent = $this->fixtures . '/parent.tpl';
        file_put_contents(
            $parent,
            '{include file="child.tpl" positon="top" type="captcha" value="$message" /}'
            . '|{include file="child.tpl" positon="bottom" value="$message" /}'
        );

        $view = new View();
        $this->assertSame('<span class="captcha">Alice</span>none|<b>Alice</b>none', $view->fetch($parent, [
            'message' => 'Alice',
        ]));
        $this->assertSame('<span class="captcha">Bob</span>none|<b>Bob</b>none', $view->fetch($parent, [
            'message' => 'Bob',
        ]));
    }
}
