<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegacyLogLanguageConfigurationTest extends TestCase
{
    public function test_admin_log_templates_are_available_through_the_legacy_helper(): void
    {
        $dictionary = get_system_langs();
        $this->assertIsArray($dictionary);
        $expected = require resource_path('legacy_config/lang.php');
        $this->assertSame($expected['zh-cn'], $dictionary);
        $this->assertNotSame('', sprintf($dictionary['Ur_admin_addupper'], 42));
        $this->assertStringContainsString('42', sprintf($dictionary['Ur_admin_editupper'], 42, 'test change'));
    }

    public function test_home_log_templates_retain_their_own_dictionary(): void
    {
        $dictionary = home_system_lang();
        $this->assertIsArray($dictionary);
        $expected = require resource_path('legacy_config/home_lang.php');
        $this->assertSame($expected['home_lang']['zh-cn'], $dictionary);
        $this->assertArrayNotHasKey('Ur_admin_addupper', $dictionary);
        $this->assertArrayHasKey('Ur_admin_addupper', get_system_langs());
    }
}
