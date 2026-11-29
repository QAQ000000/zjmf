<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloudConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DcimCloudConfigurationTest extends TestCase
{
    public static function memoryOptions(): iterable
    {
        yield 'old host has no option metadata' => [[], '2048', 2048];
        yield 'select translated from gigabytes' => [['option_type' => 1, 'sub_option' => '4,GB|4 GB'], 4, 4096];
        yield 'radio translated from megabytes' => [['option_type' => 8, 'sub_option' => '512,MB|512 MB'], 8, 512];
        yield 'quantity has gigabyte unit' => [['option_type' => 9, 'sub_option' => '1,g|GB', 'qty' => 3], 1, 3072];
        yield 'quantity has no explicit unit' => [['option_type' => 17, 'sub_option' => '1|MB', 'qty' => 768], 1, 768];
        yield 'select has no explicit unit' => [['option_type' => 1, 'sub_option' => '2|legacy'], '1024', 1024];
    }

    #[DataProvider('memoryOptions')]
    public function test_memory_option_conversion(array $option, mixed $configured, int $memory): void
    {
        self::assertSame($memory, DcimCloudConfiguration::memory($option, $configured));
    }

    public static function diskOptions(): iterable
    {
        yield 'select with storage pool' => [1, '40,9|Disk', ['40', '9'], true, 9];
        yield 'type 13 with storage pool' => [13, '60,11', ['60', '11'], false, 11];
        yield 'type 14 stores the pool before the label' => [14, '13|Disk', ['13'], true, 13];
        yield 'type 14 without a label retains the pool token for upgrade' => [14, '14', ['14'], false, 14];
        yield 'select without storage pool' => [1, '40', ['40'], false, null];
    }

    #[DataProvider('diskOptions')]
    public function test_disk_option_conversion(int $type, string $option, array $parts, bool $hasLabel, ?int $store): void
    {
        self::assertSame([
            'type' => $type,
            'parts' => $parts,
            'has_label' => $hasLabel,
            'store' => $store,
        ], DcimCloudConfiguration::diskOption(['option_type' => $type, 'sub_option' => $option]));
    }

    public function test_disk_io_keeps_field_order_and_defaults_unspecified_limits(): void
    {
        self::assertSame([
            'read_bytes_sec' => 20,
            'write_bytes_sec' => 0,
            'read_iops_sec' => 3,
            'write_iops_sec' => 0,
        ], DcimCloudConfiguration::diskIo('20,-1,3'));
    }

    public function test_empty_addresses_and_main_ip_only_yield_empty_assigned_ips(): void
    {
        self::assertSame('', DcimCloudConfiguration::addresses(['ip' => [], 'ipv6' => []]));
        self::assertSame('', DcimCloudConfiguration::addresses([
            'mainip' => '192.0.2.10', 'ip' => [['ipaddress' => '192.0.2.10']],
        ]));
        self::assertSame('192.0.2.11(edge，test),2001:db8::1', DcimCloudConfiguration::addresses([
            'mainip' => '192.0.2.10', 'client_show_ip_remark' => 1,
            'ip' => [['ipaddress' => '192.0.2.11', 'remark' => 'edge,test']],
            'ipv6' => [['ipv6' => '2001:db8::1']],
        ]));
    }
}
