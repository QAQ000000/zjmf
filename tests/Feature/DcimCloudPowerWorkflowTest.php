<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use ErrorException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimCloudPowerWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['host', 'products', 'servers']);
        DB::table('products')->insert([
            ['id' => 21, 'type' => 'dcimcloud', 'api_type' => 'normal'],
            ['id' => 22, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api'],
            ['id' => 23, 'type' => 'dcim', 'api_type' => 'normal'],
        ]);
        DB::table('servers')->insert([
            'id' => 6, 'server_type' => 'dcimcloud', 'hostname' => 'module.example.invalid',
            'password' => aesPasswordEncode('fixture-password'),
        ]);
        DB::table('host')->insert([
            ['id' => 41, 'uid' => 7, 'productid' => 21, 'serverid' => 6, 'dcimid' => 91],
            ['id' => 42, 'uid' => 7, 'productid' => 21, 'serverid' => 6, 'dcimid' => 0],
            ['id' => 43, 'uid' => 7, 'productid' => 21, 'serverid' => 9, 'dcimid' => 91],
            ['id' => 44, 'uid' => 7, 'productid' => 21, 'serverid' => 9, 'dcimid' => 0],
            ['id' => 45, 'uid' => 7, 'productid' => 22, 'serverid' => 6, 'dcimid' => 91],
            ['id' => 46, 'uid' => 7, 'productid' => 23, 'serverid' => 6, 'dcimid' => 91],
        ]);
    }

    public static function actions(): iterable
    {
        yield 'start' => ['on', 'on', '开机成功', '开机失败'];
        yield 'shutdown' => ['off', 'off', '关机成功', '关机失败'];
        yield 'restart' => ['reboot', 'reboot', '发起重启成功', '重启失败'];
        yield 'hard shutdown' => ['hardOff', 'hardoff', '发起硬关机成功', '硬关机失败'];
        yield 'hard restart' => ['hardReboot', 'hard_reboot', '发起硬重启成功', '硬重启失败'];
    }

    public static function actionNames(): iterable
    {
        foreach (self::actions() as $name => [$action]) {
            yield $name => [$action];
        }
    }

    #[DataProvider('actionNames')]
    public function test_power_action_checks_host_and_server_before_cloud_id(string $action): void
    {
        foreach ([
            [99, lang('ID_ERROR'), []],
            [45, lang('ID_ERROR'), []],
            [46, lang('ID_ERROR'), []],
            [43, '操作失败', [['server', 9]]],
            [44, '操作失败', [['server', 9]]],
            [42, '云主机ID错误', [['server', 6]]],
        ] as [$id, $message, $calls]) {
            $cloud = $this->cloud(['status' => 'success']);
            $cloud->is_admin = true;

            $this->assertSame(['status' => 400, 'msg' => $message], $cloud->$action($id));
            $this->assertSame($calls, $cloud->calls);
        }
    }

    #[DataProvider('actions')]
    public function test_power_action_keeps_supplier_path_and_result(string $action, string $path, string $success, string $failure): void
    {
        foreach ([
            [false, 'success', 200, $success],
            [true, 'success', 200, $success],
            [false, true, 200, $success],
            [false, 'error', 400, $failure],
            [false, 200, 400, $failure],
            [true, 'error', 400, 'Fixture admin prefix: '.$failure],
        ] as [$admin, $supplierStatus, $status, $message]) {
            $cloud = $this->cloud(['status' => $supplierStatus, 'msg' => 'Fixture supplier diagnostic', 'data' => ['extra' => 1]]);
            $cloud->is_admin = $admin;
            $cloud->log_prefix_error = 'Fixture admin prefix: ';

            $this->assertSame(['status' => $status, 'msg' => $message], $cloud->$action(41));
            $this->assertSame([['server', 6], ['supplier', '/clouds/91/'.$path, [], 30, 'POST', true]], $cloud->calls);
        }
    }

    #[DataProvider('actions')]
    public function test_only_admin_failure_reads_missing_supplier_message(string $action, string $path, string $success, string $failure): void
    {
        $cloud = $this->cloud(['status' => 'success']);
        $cloud->is_admin = true;
        $this->assertSame(['status' => 200, 'msg' => $success], $cloud->$action(41));

        $cloud = $this->cloud(['status' => 'error']);
        $this->assertSame(['status' => 400, 'msg' => $failure], $cloud->$action(41));

        $cloud->is_admin = true;
        $cloud->calls = [];
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Undefined array key "msg"');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING);
        try {
            $cloud->$action(41);
        } finally {
            restore_error_handler();
            $this->assertSame([['server', 6], ['supplier', '/clouds/91/'.$path, [], 30, 'POST', true]], $cloud->calls);
        }
    }

    private function cloud(array $response): DcimCloud
    {
        return new class($response) extends DcimCloud
        {
            public array $calls = [];

            public function __construct(private array $response) {}

            public function setUrl($serverid)
            {
                $this->calls[] = ['server', $serverid];
                parent::setUrl($serverid);
            }

            public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
            {
                $this->calls[] = ['supplier', $action, $data, $timeout, $request, $relogin];

                return $this->response;
            }
        };
    }
}
