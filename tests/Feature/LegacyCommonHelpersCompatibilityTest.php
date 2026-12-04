<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegacyCommonHelpersCompatibilityTest extends TestCase
{
    public function test_values2keys_preserves_array_pointer_behavior_and_key_mapping(): void
    {
        $values = [
            'first' => ' alpha ',
            'blank' => ' ',
            'zero' => ' 0 ',
            'last' => ' beta ',
            'duplicate' => 'beta',
        ];

        $this->assertSame(['alpha' => 1, 0 => 1, 'beta' => 1], values2keys($values));
        $this->assertSame('first', key($values));

        next($values);
        $this->assertSame([0 => 'mapped', 'beta' => 'mapped'], values2keys($values, 'mapped'));
        $this->assertSame('blank', key($values));

        end($values);
        next($values);
        $this->assertSame(['alpha' => 1, 0 => 1, 'beta' => 1], values2keys($values));
        $this->assertNull(key($values));
        $this->assertSame([], values2keys([]));
    }

    public static function operatingSystemIcons(): iterable
    {
        yield 'Windows' => ['Windows', 1];
        yield 'CentOS' => ['CentOS', 2];
        yield 'Ubuntu' => ['UBUNTU', 3];
        yield 'Debian' => ['Debian', 4];
        yield 'ESXi' => ['ESXi', 5];
        yield 'XenServer' => ['XenServer', 6];
        yield 'FreeBSD' => ['FreeBSD', 7];
        yield 'Fedora' => ['Fedora', 8];
        yield 'unknown' => ['Rocky', ''];
        yield 'empty' => ['', ''];
        yield 'numeric' => [0, ''];
        yield 'whitespace remains significant' => [' Windows ', ''];
    }

    #[DataProvider('operatingSystemIcons')]
    public function test_os_icons_preserve_ids_and_the_empty_fallback(mixed $os, int|string $expected): void
    {
        $this->assertSame($expected, getOsSvg($os));
    }

    public function test_create_linkstrings_preserves_raw_certification_parameters(): void
    {
        $this->assertSame(
            "name=O'Reilly\\Co +?#&document=AB=12&34&empty=",
            createLinkstrings(['name' => "O'Reilly\\Co +?#", 'document' => 'AB=12&34', 'empty' => '']),
        );
        $this->assertSame('', createLinkstrings([]));
    }
}
