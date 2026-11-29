<?php

namespace Tests\Feature;

use App\Services\Logic\DcimUpgradeException;
use App\Services\Logic\PhysicalDcimPayload;
use PHPUnit\Framework\TestCase;

class PhysicalDcimPayloadTest extends TestCase
{
    public function test_rental_creation_keeps_component_order_and_legacy_os_and_port_fields(): void
    {
        $payload = PhysicalDcimPayload::rentalCreation('41', [
            'uid' => 7,
            'dcim_os' => '19',
            'configoptions' => ['server_group' => '3', 'ip_num' => '2', 'ip_group' => '5', 'bw' => '11,22', 'bwt' => '512'],
            'customfields' => ['端口' => '2201'],
        ], 'user-', 'fixture-token', 4);

        $this->assertSame([
            'hostid' => '41', 'server_group' => '3', 'os' => '19', 'user_id' => 'user-7', 'remote_user_id' => 7,
            'token' => 'fixture-token', 'ip_customid' => 4, 'ip_num' => [5 => '2'], 'in_bw' => '11', 'out_bw' => '22',
            'limit_traffic' => '512', 'port' => '2201',
        ], $payload);
    }

    public function test_rental_upgrade_keeps_direction_intent_order_and_sentinel_behavior(): void
    {
        $this->assertSame([
            'inBwSetting' => ['num' => '22', 'server_id' => 71],
            'outBwSetting' => ['num' => '11', 'server_id' => 71],
        ], PhysicalDcimPayload::rentalUpgradeBandwidth('11,22', 71));
        $this->assertSame([], PhysicalDcimPayload::rentalUpgradeBandwidth('NO_CHANGE', 71));
        $this->assertSame(['ip_num' => 'NO_CHANGE', 'id' => 71], PhysicalDcimPayload::rentalUpgradeIp(['ip_num' => 'NO_CHANGE'], 71));
        $this->assertSame(['ip_num' => [2 => '8', 5 => '3'], 'id' => 71], PhysicalDcimPayload::rentalUpgradeIp(['ip_num' => '8_2,3_5'], 71));
    }

    public function test_invalid_rental_upgrade_bandwidth_is_a_business_rejection(): void
    {
        $this->expectException(DcimUpgradeException::class);
        $this->expectExceptionMessage('带宽配置无效');

        PhysicalDcimPayload::rentalUpgradeBandwidth('11,', 71);
    }

    public function test_bms_creation_supplies_defaults_for_missing_legacy_config_fields(): void
    {
        $this->assertSame([
            'name' => 'legacy-host', 'type' => 2, 'size' => 50, 'name3' => '1234', 'group_id' => 0,
            'os_id' => 0, 'password' => 'fixture', 'ip_num' => 0, 'ip_group_id' => null, 'backup_num' => 2, 'snap_num' => 2,
        ], PhysicalDcimPayload::bmsCreation([
            'domain' => 'legacy-host', 'user_info' => ['email' => '', 'phonenumber' => '1234'],
        ], 'fixture'));
    }

    public function test_bms_upgrade_keeps_limit_order_and_paths_for_each_disk_action(): void
    {
        $config = ['backup_num' => '3', 'snap_num' => '5', 'unused' => '9', 'ip_num' => '2', 'data_disk_size' => '20'];
        $this->assertSame([
            'limits' => ['backup_num' => '3', 'snap_num' => '5'], 'ip' => ['num' => '2'], 'data_disk_size' => '20',
        ], PhysicalDcimPayload::bmsUpgrade($config, $config));
        $this->assertSame(['limits' => []], PhysicalDcimPayload::bmsUpgrade($config, []));
        $this->assertSame(['path' => '/bms/source/71/disk', 'data' => ['size' => '20', 'ceph_id' => 9], 'method' => 'POST'],
            PhysicalDcimPayload::bmsUpgradeDisk('/bms/source/71', [['type' => 0, 'ceph_id' => '9']], '20'));
        $this->assertSame(['path' => '/bms/disk/17', 'data' => ['size' => '20'], 'method' => 'PUT'],
            PhysicalDcimPayload::bmsUpgradeDisk('/bms/source/71', [['type' => '1', 'id' => '17']], '20'));
    }

    public function test_detail_projection_converts_rental_traffic_and_distinguishes_empty_and_missing_bms_ips(): void
    {
        $rental = PhysicalDcimPayload::rentalCreationDetails([
            'osusername' => 'root', 'ospassword' => 'fixture', 'limit_traffic' => 1536, 'decimal' => 1024,
        ], false, 300);
        $this->assertSame(1, $rental['bwlimit']);
        $this->assertSame('', $rental['assignedips']);
        $this->assertSame([
            'fields' => ['bwlimit' => 210, 'bwusage' => 12.13], 'used_percent' => 10.0,
        ], PhysicalDcimPayload::rentalUpgradeTrafficDetails([
            'status' => 'success', 'type' => 'all', 'limit' => 200, 'temp_traffic' => 10,
            'data' => ['month' => ['all' => '12.125GB', 'used_percent' => '10%']],
        ], 'month'));
        $this->assertSame(['dedicatedip' => '', 'assignedips' => ''], PhysicalDcimPayload::rentalUpgradeIpDetails([
            'status' => 'success', 'data' => [],
        ], false));

        $detail = ['name' => 'legacy-host', 'username' => 'root', 'password' => 'fixture'];
        $this->assertSame(['domain' => 'legacy-host', 'username' => 'root', 'password' => 'fixture'], PhysicalDcimPayload::bmsUpgradeDetails($detail));
        $this->assertSame('', PhysicalDcimPayload::bmsUpgradeDetails($detail + ['float_ip' => []])['assignedips']);
        $this->assertSame('', PhysicalDcimPayload::bmsCreationDetails($detail)['assignedips']);
    }
}
