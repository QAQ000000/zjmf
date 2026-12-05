<?php

namespace Tests\Feature;

use App\Services\Logic\Provision;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProvisionActionDelegationTest extends TestCase
{
    public function test_magic_actions_keep_mutable_module_parameters_and_admin_error_formatting(): void
    {
        eval('namespace App\Services\Logic; function active_log_final(...$arguments) { $GLOBALS["provision_action_logs"][] = $arguments; }');
        eval('namespace { function provisionactionfixture_Reinstall($params) { $GLOBALS["provision_action_calls"][] = $params; return ["status" => "error", "msg" => "fixture rejection"]; } }');
        $module = new class extends Provision {
            public array $calls = [];
            public function __construct() {}
            public function getParams($hostid = 0)
            {
                $this->calls[] = ['params', $hostid];
                return ['module_type' => 'provisionactionfixture', 'hostid' => $hostid];
            }
            public function checkAndRequire($module = '')
            {
                $this->calls[] = ['module', $module];
                return true;
            }
        };

        $this->assertSame(['status' => 'error', 'msg' => 'fixture rejection'], $module->reinstall(71, 11, 'First OS'));
        $module->is_admin = true;
        $this->assertSame(['status' => 'error', 'msg' => 'provisionactionfixture模块错误:fixture rejection'], $module->reinstall(72, 12, 'Second OS'));
        $this->assertSame([
            ['module_type' => 'provisionactionfixture', 'hostid' => 71, 'reinstall_os' => 11, 'reinstall_os_name' => 'First OS'],
            ['module_type' => 'provisionactionfixture', 'hostid' => 72, 'reinstall_os' => 12, 'reinstall_os_name' => 'Second OS'],
        ], $GLOBALS['provision_action_calls']);
        $this->assertSame([
            ['params', 71], ['module', 'provisionactionfixture'],
            ['params', 72], ['module', 'provisionactionfixture'],
        ], $module->calls);
        $this->assertCount(2, $GLOBALS['provision_action_logs']);
        $this->assertSame([71, 72], array_column($GLOBALS['provision_action_logs'], 3));
    }

    public function test_client_button_projection_keeps_both_original_overrides_and_their_order(): void
    {
        $module = new class extends Provision {
            public array $calls = [];
            public function __construct() {}
            public function defaultButton($hostid = 0, $is_admin = true)
            {
                $this->calls[] = ['default', $hostid, $is_admin];
                return ['control' => [['type' => 'default', 'func' => 'on', 'name' => 'Power']]];
            }
            public function clientButton($hostid = 0)
            {
                $this->calls[] = ['custom', $hostid];
                return [['place' => 'control', 'type' => 'custom', 'func' => 'fixture', 'name' => 'Custom', 'desc' => '']];
            }
        };

        $this->assertSame([
            'control' => [
                ['type' => 'default', 'func' => 'on', 'name' => 'Power'],
                ['type' => 'custom', 'func' => 'fixture', 'name' => 'Custom', 'desc' => ''],
            ],
            'console' => [],
        ], $module->clientButtonOutput(71));
        $this->assertSame([['default', 71, false], ['custom', 71]], $module->calls);
    }
}
