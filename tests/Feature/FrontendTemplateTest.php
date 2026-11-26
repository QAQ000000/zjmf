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
        define('VIEW_TEMPLATE_DEFAULT', 'default');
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
