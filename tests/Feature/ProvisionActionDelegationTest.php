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
    public function test_custom_buttons_use_the_current_role_and_keep_standard_actions_separate(): void
    {
        require __DIR__.'/../Fixtures/provision_custom_actions.php';
        $module = new class extends Provision {
            public string $driver = 'nokvm';
            public function __construct() {}
            public function getParams($hostid = 0) { return ['module_type' => $this->driver, 'hostid' => $hostid]; }
            public function checkAndRequire($module = '') { return true; }
        };
        $this->assertSame('snapshot 71', $module->execCustomFunc('CreateSnap', 71)['msg']);
        $this->assertSame('error', $module->execCustomFunc('CreateSnap', 71, 'admin')['status']);
        $this->assertSame('error', $module->execCustomFunc('createsnap', 71)['status']);
        $this->assertSame('error', $module->execCustomFunc(['CreateSnap'], 71)['status']);
        $module->driver = 'bthosts';
        $this->assertSame(['status' => 'success', 'msg' => ''], $module->execCustomFunc('Sync', 71));
        $this->assertSame('success', $module->execCustomFunc('Resource', 71, 'admin')['status']);
        $this->assertSame('error', $module->execCustomFunc('Resource', 71)['status']);
        $this->assertSame('error', $module->execCustomFunc('Sync', 71, 'admin')['status']);
        $module->driver = 'certificatefixture';
        $this->assertSame('error', $module->execCustomFunc('terminateaccount', 71)['status']);
        $this->assertSame('error', $module->execCustomFunc('Sync', 71)['status']);
        $this->assertSame('error', $module->execCustomFunc('Download', 71, 'admin')['status']);
        $this->assertSame('certificate', $module->sslCertCustomButton('Download', ['key' => 'certificate'], 71)['msg']);
    }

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
    public function test_optional_capabilities_and_hidden_button_metadata_do_not_break_details(): void
    {
        eval('namespace { function buttonfixture_ChangePackage($params) {} function buttonfixture_Status($params) {} function buttonfixture_CreateAccount($params) {} function buttonfixture_On($params) {} function buttonfixture_ClientButton($params) { return ["help" => ["name" => "Help"]]; } function buttonfixture_AdminButton($params) { return ["help" => "Help"]; } }');
        $module = new class extends Provision {
            public function __construct() {}
            public function getParams($hostid = 0) { return ['module_type' => 'buttonfixture', 'domainstatus' => 'Pending']; }
            public function checkAndRequire($module = '') { return true; }
        };
        $this->assertSame([
            ['type' => 'default', 'func' => 'create', 'name' => '开通'],
            ['type' => 'default', 'func' => 'on', 'name' => '开机'],
        ], $module->defaultButton(2));
        $this->assertSame([
            'control' => [
                ['type' => 'default', 'func' => 'on', 'name' => '开机'],
                ['type' => 'custom', 'func' => 'help', 'name' => 'Help', 'desc' => ''],
            ], 'console' => [],
        ], $module->clientButtonOutput(2));
        $this->assertSame([['type' => 'custom', 'func' => 'help', 'name' => 'Help']], $module->adminButton(2));
    }

}
