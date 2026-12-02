<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminClientRequestWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'zjmf.admin_prefix' => 'admin']);
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'affiliates', 'affiliates_user', 'affiliates_user_temp',
            'auth_access', 'auth_rule', 'certifi_company', 'certifi_person', 'clients', 'configuration',
            'currencies', 'customfields', 'customfieldsvalues',
            'nav_group', 'nav_group_user', 'option', 'plugin', 'role', 'role_user', 'user', 'user_token',
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_login' => 'admin', 'user_nickname' => 'Administrator', 'is_sale' => 0,
                'only_mine' => 0, 'user_status' => 1, 'last_login_time' => time()],
            ['id' => 2, 'user_login' => 'seller', 'user_nickname' => 'Scoped Seller', 'is_sale' => 1,
                'only_mine' => 1, 'user_status' => 1, 'last_login_time' => time()],
        ]);
        DB::table('role')->insertOrIgnore(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert([['role_id' => 1, 'user_id' => 1], ['role_id' => 1, 'user_id' => 2]]);
        DB::table('configuration')->insert([
            ['setting' => 'per_page_limit', 'value' => '20'],
            ['setting' => 'cancellation_time', 'value' => '1'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('plugin')->insert(['name' => 'Fixture', 'title' => 'Fixture', 'module' => 'gateways', 'status' => 1]);
    }

    public function test_customer_creation_preserves_localized_validation_errors_and_plugin_order(): void
    {
        $validationMessage = [];
        $hooks = $this->mock(PluginManager::class);
        $hooks->shouldReceive('hook')->withArgs(fn (string $name) => $name === 'client_details_validate')
            ->twice()->andReturnUsing(function () use (&$validationMessage): array {
                return $validationMessage;
            });
        $hooks->shouldReceive('hook')->andReturn([]);
        $url = '/admin/create_client_post';

        $this->assertLegacyResponse($this->adminJson('POST', $url, ['status' => 1, 'email' => 'bad']), $url,
            'createClientPost', 400, lang('USERMANGE_USERNAME_REQUIRE'));

        $validationMessage = ['客户资料被插件拒绝'];
        $this->assertLegacyResponse($this->adminJson('POST', $url, ['status' => 1]), $url,
            'createClientPost', 400, '客户资料被插件拒绝');
        $this->assertDatabaseEmpty('clients');
    }

    public function test_customer_creation_accepts_query_fallback_and_keeps_empty_optional_fields(): void
    {
        $response = $this->adminJson('POST', '/admin/create_client_post?username=Query&status=0', [
            'username' => 'Body', 'email' => 'customer@example.test', 'password' => '', 'groupid' => 0,
            'defaultgateway' => 'Fixture', 'admin_id' => 2, 'api_open' => 1,
        ]);

        $response->assertContent(json(['status' => 200, 'msg' => lang('ADD SUCCESS')])->getContent());
        $this->assertDatabaseHas('clients', [
            'username' => 'Body', 'status' => 0, 'email' => 'customer@example.test', 'api_open' => 0, 'password' => '',
        ]);
    }

    public function test_customer_profile_keeps_sales_scope_ahead_of_payload_validation(): void
    {
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owned', 'sale_id' => 2, 'status' => 1, 'currency' => 1, 'password' => 'existing-hash'],
            ['id' => 8, 'username' => 'Other', 'sale_id' => 3, 'status' => 1, 'currency' => 1, 'password' => ''],
        ]);
        $url = '/admin/profile_post';
        $this->assertLegacyResponse($this->adminJson('POST', $url, [
            'client_id' => 8, 'username' => ['malformed'], 'admin_id' => 1,
        ], 2), $url, 'profilePost', 409, lang('NOT_USER_ID'), 1);
        $this->assertDatabaseHas('clients', ['id' => 8, 'username' => 'Other']);

        $this->assertLegacyResponse($this->adminJson('POST', $url, ['client_id' => 7, 'status' => 1], 2), $url,
            'profilePost', 400, lang('USERMANGE_USERNAME_REQUIRE'), 1);

        $this->assertLegacyResponse($this->adminJson('POST', $url, [
            'client_id' => 7, 'username' => 'Updated', 'status' => 1, 'email' => 'owned@example.test', 'password' => '',
        ], 2), $url, 'profilePost', 200, lang('UPDATE SUCCESS'), 1);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated', 'password' => 'existing-hash']);
    }

    public function test_customer_profile_requires_an_active_admin_and_its_route_permission(): void
    {
        DB::table('role_user')->where('user_id', 2)->update(['role_id' => 9]);
        $this->adminJson('POST', '/admin/profile_post', ['client_id' => 7, 'admin_id' => 1], 2)
            ->assertJsonPath('status', 401);

        DB::table('user')->where('id', 2)->update(['user_status' => 0]);
        $this->adminJson('POST', '/admin/profile_post', ['client_id' => 7, 'admin_id' => 1], 2)
            ->assertJsonPath('status', 405);
        $this->assertDatabaseEmpty('clients');
    }

    public function test_certification_writes_preserve_their_first_validation_error(): void
    {
        $personalUrl = '/admin/certifi_person_modify';
        $this->assertLegacyResponse($this->adminJson('POST', $personalUrl, [
            'client_id' => 7, 'real_name' => '', 'card_type' => 1, 'idcard' => '',
        ]), $personalUrl, 'certifiPersonModify', 406, '身份证必填');
        $this->assertLegacyResponse($this->adminJson('POST', $personalUrl, [
            'client_id' => 7, 'real_name' => 'Fixture', 'card_type' => 0, 'idcard' => 'invalid',
        ]), $personalUrl, 'certifiPersonModify', 406, lang('CERTIFI_CARD_INVALID'));

        $companyUrl = '/admin/certifi_company_modify';
        $this->assertLegacyResponse($this->adminJson('POST', $companyUrl, [
            'client_id' => 7, 'real_name' => 'Fixture', 'card_type' => 1, 'idcard' => '123456',
            'company_name' => 'Fixture', 'company_organ_code' => '1.2',
        ]), $companyUrl, 'certifiCompanyModify', 406, '营业执照号码为数字');
        $this->assertDatabaseEmpty('certifi_person');
        $this->assertDatabaseEmpty('certifi_company');
    }

    public static function certificationForms(): iterable
    {
        yield 'individual' => ['person', 'certifiPersonModify', ['front.png', 'back.png'], []];
        yield 'company' => ['company', 'certifiCompanyModify', ['front.png', 'back.png', 'license.png'], [
            'company_name' => 'Fixture', 'company_organ_code' => '123456',
        ]];
    }

    #[DataProvider('certificationForms')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_certification_accepts_multipart_images(string $kind, string $action, array $names, array $fields): void
    {
        $directory = sys_get_temp_dir().'/zjmf-admin-certification-'.bin2hex(random_bytes(8)).'/';
        define('App\Services\Logic\UPLOAD_DEFAULT', $directory);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWtQAAAAASUVORK5CYII=');
        $url = '/admin/certifi_'.$kind.'_modify';

        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1'])->withoutExceptionHandling()
                ->post($url, $fields + [
                    'client_id' => 7, 'real_name' => 'Fixture & Client', 'card_type' => 1, 'idcard' => '123456',
                    'idimage' => array_map(static fn ($name) => UploadedFile::fake()->createWithContent($name, $png), $names),
                ])->assertOk();
            $this->assertLegacyResponse($response, $url, $action, 200, lang('UPLOAD SUCCESS'));
            $saved = DB::table('certifi_'.$kind)->sole();
            $this->assertSame('Fixture &amp; Client', $saved->auth_real_name);
            $this->assertSame(3, $saved->status);
            foreach (array_slice(['img_one', 'img_two', 'img_three'], 0, count($names)) as $index => $column) {
                $this->assertStringEndsWith('^'.$names[$index], $saved->{$column});
                $this->assertSame($png, file_get_contents($directory.$saved->{$column}));
            }
        } finally {
            (new Filesystem())->deleteDirectory($directory);
        }
    }

    private function adminJson(string $method, string $url, array $payload, int $adminId = 1): TestResponse
    {
        Route::getRoutes()->match(Request::create($url, $method))->flushController();
        return $this->withSession(['ADMIN_ID' => $adminId, 'AUTH_ROLE_IDS_'.$adminId => '1'])
            ->withoutExceptionHandling()->json($method, $url, $payload)->assertOk();
    }

    private function assertLegacyResponse(
        TestResponse $response, string $url, string $action, int $status, string $message, int $isSale = 0
    ): void {
        $response->assertContent(json([
            'status' => $status,
            'msg' => $message,
            'identify' => sub_strs(url($url)),
            'action' => $action,
            'is_sale' => $isSale,
            'per_page_limit' => '20',
        ])->getContent());
    }
}
