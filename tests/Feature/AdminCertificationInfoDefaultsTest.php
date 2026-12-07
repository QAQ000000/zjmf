<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminCertificationInfoDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private const SETTINGS = [
        'certifi_open' => '1', 'artificial_auto_send_msg' => '1', 'certifi_is_upload' => '1',
        'certifi_business_btn' => '1', 'certifi_business_open' => '1', 'certifi_business_is_upload' => '1',
        'certifi_business_is_author' => '1', 'certifi_business_author_path' => 'fixture.pdf', 'certifi_isbindphone' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'clients', 'plugin', 'certifi_log']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Owner', 'status' => 1]);
        foreach (self::SETTINGS as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->withoutExceptionHandling();
    }

    public function test_complete_configuration_preserves_flags_provider_choices_and_attachment_url(): void
    {
        $response = $this->getJson('/admin/authorInfo?uid=7')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($this->enabledConfig(), $response->json('data.config'));
        $this->assertSame([['name' => '人工审核', 'value' => 'artificial', 'custom_fields' => []]], $response->json('data.person'));
        $this->assertSame($response->json('data.person'), $response->json('data.company'));
        $this->assertDatabaseCount('certifi_log', 0);
    }

    public static function missingSettings(): iterable
    {
        yield 'missing phone binding' => ['certifi_isbindphone', ['certifi_isbindphone' => 0]];
        yield 'missing SMS flag' => ['artificial_auto_send_msg', ['artificial_auto_send_msg' => 0]];
        yield 'missing personal upload' => ['certifi_is_upload', ['certifi_is_upload' => 0]];
        yield 'missing personal open' => ['certifi_open', ['certifi_is_upload' => 0, 'certifi_business_is_upload' => 0]];
        yield 'missing unused business button' => ['certifi_business_btn', []];
        yield 'missing company open' => ['certifi_business_open', ['certifi_business_is_upload' => 1]];
        yield 'missing company upload' => ['certifi_business_is_upload', ['certifi_business_is_upload' => 0]];
        yield 'missing company authorization' => ['certifi_business_is_author', []];
        yield 'missing attachment' => ['certifi_business_author_path', ['certifi_business_author_path' => '']];
    }

    #[DataProvider('missingSettings')]
    public function test_missing_configuration_fields_have_defaults_without_changing_existing_fields(string $setting, array $changes): void
    {
        DB::table('configuration')->where('setting', $setting)->delete();
        $response = $this->getJson('/admin/authorInfo?uid=7')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(array_replace($this->enabledConfig(), $changes), $response->json('data.config'));
        $this->assertDatabaseCount('configuration', count(self::SETTINGS) - 1);
        $this->assertDatabaseCount('certifi_log', 0);
    }

    public function test_fully_missing_configuration_returns_disabled_upload_defaults_without_writes(): void
    {
        DB::table('configuration')->delete();
        $response = $this->getJson('/admin/authorInfo?uid=7')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([
            'artificial_auto_send_msg' => 0, 'certifi_isbindphone' => 0, 'certifi_is_upload' => 0,
            'certifi_business_is_author' => 1, 'certifi_business_author_path' => '', 'certifi_business_is_upload' => 0,
        ], $response->json('data.config'));
        $this->assertDatabaseCount('configuration', 0);
    }

    public function test_explicit_disabled_flags_keep_the_existing_personal_and_company_upload_link(): void
    {
        DB::table('configuration')->where('setting', 'certifi_open')->update(['value' => '2']);
        $response = $this->getJson('/admin/authorInfo?uid=7')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(array_replace($this->enabledConfig(), [
            'certifi_is_upload' => 0, 'certifi_business_is_upload' => 0,
        ]), $response->json('data.config'));
    }

    private function enabledConfig(): array
    {
        return [
            'artificial_auto_send_msg' => '1', 'certifi_isbindphone' => '1', 'certifi_is_upload' => 1,
            'certifi_business_is_author' => 1, 'certifi_business_author_path' => config('author_attachments_url').'fixture.pdf',
            'certifi_business_is_upload' => '1',
        ];
    }
}
