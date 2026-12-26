<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimCloudPanelResponseTest extends TestCase
{
    use ProductEditDatabase;

    private const FAILURE = ['status' => 'error', 'msg' => 'internal connection details'];

    private const EMPTY_PAGE = ['status' => 'success', 'data' => ['data' => []]];

    private DcimCloud $cloud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['host', 'products', 'host_config_options', 'product_config_options', 'product_config_options_sub']);
        DB::table('products')->insert(['id' => 11, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 61, 'dcimid' => 71]);
        $this->cloud = new class extends DcimCloud
        {
            public array $calls = [];

            public array $responses = [];

            public function __construct() {}

            public function setUrl($serverid)
            {
                $this->serverid = $serverid;
            }

            public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
            {
                $this->calls[] = [$action, $data];
                if ($request !== 'GET' || $this->serverid !== 61 || ! isset($this->responses[$action])) {
                    throw new \LogicException('Unexpected request '.$action);
                }

                return $this->responses[$action];
            }
        };
    }

    private function seedOptions(array $options): void
    {
        $id = 0;
        foreach ($options as $name => $qty) {
            DB::table('product_config_options')->insert(['id' => ++$id, 'option_name' => $name, 'option_type' => 4]);
            DB::table('host_config_options')->insert(['relid' => 51, 'configid' => $id, 'qty' => $qty]);
        }
    }

    private function renderPanel(string $key, string $template): string
    {
        $root = sys_get_temp_dir().'/dcim-panel-'.bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $path = $root.'/'.$key.'.blade.php';
        try {
            file_put_contents($path, $template);
            (new ReflectionProperty(DcimCloud::class, 'dir'))->setValue($this->cloud, $root);

            return $this->cloud->moduleClientAreaDetail(51, $key, '/custom');
        } finally {
            unlink($path);
            rmdir($root);
        }
    }

    public static function brokenPages(): iterable
    {
        yield 'upstream failure' => [self::FAILURE];
        yield 'failed with stale data' => [['status' => 'error', 'data' => ['data' => []]]];
        yield 'missing list' => [['status' => 'success', 'data' => []]];
        yield 'wrong list type' => [['status' => 'success', 'data' => ['data' => 'invalid']]];
        yield 'malformed row' => [['status' => 'success', 'data' => ['data' => [false]]]];
    }

    #[DataProvider('brokenPages')]
    public function test_snapshot_errors_are_not_successful_empty_lists(array $response): void
    {
        $this->cloud->responses = [
            '/clouds/71' => ['status' => 'success', 'data' => ['type' => 'host']],
            '/clouds/71/snapshots' => $response,
        ];
        $html = $this->cloud->moduleClientAreaDetail(51, 'snapshot', '/custom');
        $this->assertStringContainsString('加载失败', $html);
        $this->assertStringNotContainsString(self::FAILURE['msg'], $html);
        foreach ([$this->cloud->moduleClientAreaDetail(51, 'snapshot', '', true), $this->cloud->listSnapBackup(51)] as $result) {
            $this->assertSame(400, $result['status']);
            $this->assertArrayNotHasKey('data', $result);
            $this->assertNotSame(self::FAILURE['msg'], $result['msg']);
        }
    }

    public function test_empty_page_keeps_missing_snapshot_limits_disabled_and_hyperv_restrictions(): void
    {
        $this->seedOptions(['backup_num' => 0]);
        $this->cloud->responses = [
            '/clouds/71' => ['status' => 'success', 'data' => ['disk' => []]],
            '/clouds/71/snapshots' => self::EMPTY_PAGE,
        ];
        $result = $this->cloud->moduleClientAreaDetail(51, 'snapshot', '', true);
        $this->assertSame(200, $result['status']);
        $this->assertSame([], $result['data']['list']);
        $this->assertSame('host', $result['data']['host_type']);
        $this->assertSame(-1, $result['data']['snap_num']);
        $this->assertFalse($result['data']['support_snap']);
        $this->assertTrue($result['data']['support_backup']);
        $this->assertCount(2, $this->cloud->calls);
        $this->assertSame(200, $this->cloud->listSnapBackup(51)['status']);
        DB::table('product_config_options')->update(['option_name' => 'snap_num']);
        $this->cloud->responses['/clouds/71']['data']['type'] = 'hyperv';
        $data = $this->cloud->moduleClientAreaDetail(51, 'snapshot', '', true)['data'];
        $this->assertSame(0, $data['snap_num']);
        $this->assertFalse($data['support_snap']);
        $this->assertFalse($data['support_backup']);
    }

    public function test_detail_failure_or_missing_ids_stop_dependent_requests(): void
    {
        foreach ([self::FAILURE, ['status' => 'success', 'data' => ['type' => 'host']]] as $response) {
            $this->cloud->responses = ['/clouds/71' => $response];
            foreach (['setting', 'security_groups'] as $key) {
                $this->assertStringContainsString('加载失败', $this->cloud->moduleClientAreaDetail(51, $key, '/custom'));
            }
        }
        $this->cloud->responses['/clouds/71'] = self::FAILURE;
        $this->assertSame(400, $this->cloud->moduleClientAreaDetail(51, 'snapshot', '', true)['status']);
        $this->assertCount(5, $this->cloud->calls);
    }

    public function test_iso_groups_and_entries_must_be_valid_before_rendering(): void
    {
        $this->cloud->responses['/clouds/71'] = ['status' => 'success', 'data' => ['node_id' => 17]];
        foreach ([[[]], [['info' => false]], [['info' => [['id' => 1]]]], [['info' => [['name' => 'OS']]]]] as $groups) {
            $this->cloud->responses['/node_isos'] = ['status' => 'success', 'data' => $groups];
            $this->assertStringContainsString('加载失败', $this->cloud->moduleClientAreaDetail(51, 'setting', '/custom'));
        }
        $this->cloud->responses['/node_isos'] = ['status' => 'success', 'data' => []];
        $this->assertSame('0:无', $this->renderPanel('setting', '{{ count($iso) }}:{{ $iso2[0]["name"] }}'));
    }

    public function test_security_groups_use_the_default_type_and_optional_protocol_fallback(): void
    {
        $this->cloud->responses = [
            '/clouds/71' => ['status' => 'success', 'data' => ['user_id' => 22]],
            '/security_groups' => self::EMPTY_PAGE,
            '/security_group_rule_protocols' => self::FAILURE,
        ];
        $this->assertSame('0:all:', $this->renderPanel('security_groups', '{{ count($list) }}:{{ $protocols[0]["value"] }}:{{ $used }}'));
        $this->assertSame(['/security_groups', ['list_type' => 'all', 'user' => 22, 'type' => 'host']], $this->cloud->calls[1]);
        $this->cloud->responses['/security_groups'] = self::FAILURE;
        $this->assertStringContainsString('加载失败', $this->cloud->moduleClientAreaDetail(51, 'security_groups', '/custom'));
        $this->assertCount(5, $this->cloud->calls);
    }

    public function test_nat_and_shared_site_lists_and_summaries_handle_empty_or_incomplete_data_independently(): void
    {
        $this->seedOptions(['nat_acl_limit' => 0, 'nat_web_limit' => 1]);
        foreach (['nat_acl', 'nat_web'] as $key) {
            $this->cloud->responses['/clouds/71/'.$key] = self::FAILURE;
            $this->assertStringContainsString('加载失败', $this->cloud->moduleClientAreaDetail(51, $key, '/custom'));
            $this->cloud->responses['/clouds/71/'.$key] = self::EMPTY_PAGE;
            $this->assertSame('0:', $this->renderPanel($key, '{{ count($list) }}:{{ $nat_host_ip }}'));
        }
        $this->assertSame(['nat_acl' => '', 'nat_web' => ''], $this->cloud->getNatInfo(51));
        $this->cloud->responses['/clouds/71/nat_acl']['data']['data'] = [['ext_port' => 4321]];
        $this->cloud->responses['/clouds/71/nat_web']['data']['data'] = [['domain' => 'example.invalid']];
        $this->assertSame(['nat_acl' => '', 'nat_web' => 'example.invalid'], $this->cloud->getNatInfo(51));
        $this->cloud->responses['/clouds/71/nat_acl']['data']['nat_host_ip'] = '192.0.2.1';
        $this->cloud->responses['/clouds/71/nat_web'] = self::FAILURE;
        $this->assertSame(['nat_acl' => '192.0.2.1:4321', 'nat_web' => ''], $this->cloud->getNatInfo(51));
    }
}
