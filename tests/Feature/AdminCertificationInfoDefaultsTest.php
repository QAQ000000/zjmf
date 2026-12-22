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

    public static function missingCertificationDetails(): iterable
    {
        yield 'personal history only' => [1];
        yield 'company history only' => [2];
    }

    #[DataProvider('missingCertificationDetails')]
    public function test_certification_history_without_details_preserves_the_unverified_response(int $type): void
    {
        $this->createProductEditTables(['certifi_person', 'certifi_company']);
        DB::table('certifi_log')->insert(['uid' => 7, 'type' => $type]);

        $response = $this->getJson('/admin/certifi_person_detail/7')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['status' => 0], $response->json('certifi_message'));
        $this->assertSame([0, 1], $response->json('card_type'));
    }

    public function test_rejected_company_certification_falls_back_to_existing_personal_details(): void
    {
        $this->createProductEditTables(['certifi_person', 'certifi_company']);
        DB::table('certifi_log')->insert(['uid' => 7, 'type' => 3]);
        $details = [
            'auth_user_id' => 7, 'auth_real_name' => 'Fixture &amp; Name', 'auth_card_type' => 1,
            'auth_card_number' => 'fixture', 'img_one' => '', 'img_two' => '', 'img_three' => '',
            'certify_id' => '', 'auth_fail' => '', 'create_time' => 1, 'update_time' => 1,
        ];
        DB::table('certifi_company')->insert($details + ['status' => 2, 'company_name' => 'Fixture', 'company_organ_code' => 'fixture']);

        $uri = '/admin/certifi_person_detail/7';
        $response = $this->getJson($uri)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['status' => 2, 'type' => 2], $response->json('certifi_message'));

        DB::table('certifi_person')->insert($details + ['status' => 1]);
        $this->getJson($uri)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('certifi_message.status', 1)
            ->assertJsonPath('certifi_message.type', 1)
            ->assertJsonPath('certifi_message.name', 'Fixture & Name');
    }

    #[DataProvider('missingCertificationDetails')]
    public function test_manual_submission_keeps_omitted_materials_and_logs_the_saved_values(int $type): void
    {
        $this->createProductEditTables(['certifi_person', 'certifi_company', 'host']);
        DB::table('configuration')->where('setting', 'artificial_auto_send_msg')->update(['value' => '0']);
        $table = $type === 1 ? 'certifi_person' : 'certifi_company';
        $input = [
            'uid' => 7, 'type' => $type, 'certifi_type' => 'artificial', 'auth_real_name' => 'Fixture',
            'idcard' => 'fixture-id', 'auth_card_type' => 0, 'status' => 2,
            'company_name' => 'Company', 'company_organ_code' => 'fixture-code',
        ];
        $this->postJson('/admin/authorSubmit', $input)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas($table, ['auth_user_id' => 7, 'auth_card_type' => 0, 'bank' => '', 'phone' => '', 'status' => 3]);
        $this->assertDatabaseHas('certifi_log', ['uid' => 7, 'card_type' => 0, 'bank' => '', 'phone' => '']);

        $materials = ['bank' => 'fixture-bank', 'phone' => 'fixture-phone', 'img_one' => 'front.png'];
        DB::table($table)->where('auth_user_id', 7)->update($materials);
        unset($input['auth_card_type']);
        $input['status'] = 1;
        $this->postJson('/admin/authorSubmit', $input)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas($table, $materials + ['auth_card_type' => 0, 'status' => 1]);
        $this->assertDatabaseHas('certifi_log', [
            'uid' => 7, 'type' => $type, 'bank' => 'fixture-bank', 'phone' => 'fixture-phone',
            'card_type' => 0, 'status' => 1, 'pic' => $type === 1 ? 'front.png,' : 'front.png,,,',
        ]);

        $input['status'] = 2;
        $input[$type === 1 ? 'auth_card_type' : 'card_type'] = 1;
        $this->postJson('/admin/authorSubmit', $input + ['bank' => '', 'phone' => 'changed'])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas($table, ['bank' => '', 'phone' => 'changed', 'auth_card_type' => 1, 'status' => 3]);
        $this->assertDatabaseCount($table, 1);
        $this->assertDatabaseCount('certifi_log', 3);
    }

    public function test_manual_edit_preserves_existing_identity_when_frontend_sends_blank_identity_fields(): void
    {
        $this->createProductEditTables(['certifi_person', 'certifi_company', 'host']);
        DB::table('certifi_person')->insert([
            'auth_user_id' => 7, 'auth_real_name' => 'Original Name', 'auth_card_number' => 'fixture-id',
            'auth_card_type' => 1, 'status' => 2, 'img_one' => '', 'img_two' => '',
            'create_time' => 1, 'update_time' => 1,
        ]);

        $this->postJson('/admin/authorSubmit', [
            'uid' => 7, 'type' => 1, 'certifi_type' => 'artificial', 'idcard' => '',
            'auth_real_name' => '', 'auth_card_type' => 1, 'status' => 2,
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('certifi_person', [
            'auth_user_id' => 7, 'auth_card_number' => 'fixture-id', 'auth_real_name' => 'Original Name',
        ]);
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
