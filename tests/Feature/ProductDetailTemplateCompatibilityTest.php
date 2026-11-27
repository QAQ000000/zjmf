<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\View;

// Other legacy page tests define process-wide admin theme constants.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ProductDetailTemplateCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->with('template_after_servicedetail_suspended', ['hostid' => 71])->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
        $this->app->instance('request', Request::create('/servicedetail?id=71'));
    }

    public static function renewalCycles(): array
    {
        return [
            'monthly enabled' => ['monthly', 'Paid', 1, true, false],
            'monthly unchecked' => ['monthly', 'Paid', 0, true, false],
            'trial disabled' => ['ontrial', 'Paid', 1, true, true],
            'free hidden' => ['free', 'Paid', 0, false, false],
            'one-time hidden' => ['onetime', 'Paid', 0, false, false],
            'unpaid hidden' => ['monthly', 'Unpaid', 0, false, false],
        ];
    }

    #[DataProvider('renewalCycles')]
    public function test_cloud_detail_renders_the_correct_automatic_renewal_switch(
        string $cycle, string $status, int $initiative, bool $visible, bool $disabled
    ): void {
        $vars = $this->detailVariables('dcimcloud', $cycle, $status, $initiative);
        $view = $this->detailView();
        // Render the actual parent and included product template twice to exercise the cache.
        for ($render = 0; $render < 2; $render++) {
            $xpath = $this->xpath($view->fetch('servicedetail', $vars));
            $switches = $xpath->query('//input[@id="automaticRenewal"]');
            $this->assertCount($visible ? 1 : 0, $switches);
            if ($visible) {
                $switch = $switches->item(0);
                $this->assertInstanceOf(DOMElement::class, $switch);
                $this->assertSame($disabled, $switch->hasAttribute('disabled'));
                $this->assertSame((bool) $initiative, $switch->hasAttribute('checked'));
            }
        }
    }

    public static function consoleButtons(): array
    {
        $cases = [];
        foreach (['dcim', 'server', 'other', 'cloud'] as $type) {
            foreach ([0, 1, 2] as $count) {
                $cases[$type.' '.$count.' console buttons'] = [$type, $count];
            }
        }
        return $cases;
    }

    #[DataProvider('consoleButtons')]
    public function test_product_console_buttons_render_as_single_or_dropdown_actions(string $type, int $count): void
    {
        $vars = $this->detailVariables($type);
        $vars['Detail']['module_button']['control'][] = [
            'func' => 'poweron', 'type' => 'default', 'name' => 'Power on', 'desc' => 'Power on',
        ];
        for ($index = 0; $index < $count; $index++) {
            $vars['Detail']['module_button']['console'][] = [
                'func' => 'test_console_'.$index, 'type' => 'console', 'name' => 'Console '.$index,
            ];
        }
        $view = $this->detailView();
        for ($render = 0; $render < 2; $render++) {
            $xpath = $this->xpath($view->fetch('servicedetail', $vars));
            $actions = $xpath->query('//a[starts-with(@data-func,"test_console_")]');
            $this->assertCount($count, $actions);
            foreach ($actions as $action) {
                $this->assertSame($count > 1, str_contains($action->getAttribute('class'), 'dropdown-item'));
                $this->assertSame('console', $action->getAttribute('data-type'));
            }
        }
    }

    private function detailView(): View
    {
        return (new View())->engine([
            'view_path' => public_path('themes/clientarea/default'), 'autoinclude' => false,
        ]);
    }

    private function detailVariables(string $type, string $cycle = 'monthly', string $status = 'Paid', int $initiative = 1): array
    {
        return [
            'Ver' => 'test', 'Lang' => [], 'ErrorMsg' => '', 'ForceContract' => [],
            'Detail' => [
                'host_data' => [
                    'id' => 71, 'type' => $type, 'domainstatus' => 'Active',
                    'billingcycle' => $cycle, 'status' => $status, 'initiative_renew' => $initiative,
                    'assignedips' => [], 'regdate' => 1, 'nextduedate' => 1,
                ],
                'module_button' => ['control' => [], 'console' => []],
                'config_options' => [], 'custom_field_data' => [],
            ],
            'Renew' => ['host' => ['billingcycle' => $cycle, 'status' => $status]],
            'Cancel' => ['cancelist' => [], 'host_cancel' => []],
        ];
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        return new DOMXPath($document);
    }
}
