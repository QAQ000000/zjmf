<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AdminCustomPrefixTest extends TestCase
{
    public function test_configured_prefix_serves_language_bootstrap_and_plugin_theme_urls(): void
    {
        $fixture = sys_get_temp_dir().'/zjmf-admin-prefix-'.bin2hex(random_bytes(8));
        mkdir($fixture, 0700);
        try {
            $languages = $this->request($fixture, 'community/configLang', 'guest');
            $this->assertEqualsCanonicalizing(['CN', 'US', 'HK'], array_column(json_decode($languages, true)['data'], 'display_flag'));
            $client = json_decode($this->request($fixture, 'community/clientConfigLang', 'guest'), true);
            $this->assertSame(200, $client['status']);

            $html = $this->request($fixture, 'plugins?languagesys=CN', 'admin');
            $this->assertStringContainsString('Fixture browser addon', $html);
            $this->assertStringContainsString('/backoffice/themes/default/assets/js/jquery.min.js', $html);
            $this->assertStringContainsString('/backoffice/#/edit-person', $html);
            $this->assertStringContainsString("window.directory = 'backoffice'", $html);
        } finally {
            File::deleteDirectory($fixture);
        }
    }

    private function request(string $fixture, string $path, string $role): string
    {
        $process = new Process([PHP_BINARY, base_path('resources/admin/tests/laravel-plugin-fixture.php'),
            $fixture, '/backoffice/'.$path, $role], base_path(), ['ADMIN_PATH' => 'backoffice']);
        $process->mustRun();
        $response = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(200, $response['status'], $process->getErrorOutput());

        return $response['body'];
    }
}
