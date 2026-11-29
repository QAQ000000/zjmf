<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class RegistrationSettingsValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin']);
        foreach ([
            'clients_profoptional' => 'username',
            'login_register_custom_require' => '[{"name":"username","require":1}]',
            'main_phone' => 'previous-contact',
            'company_email' => 'previous@example.invalid',
            'show_cancel' => '1',
            'unrelated_setting' => 'preserved',
            'cookie_clientarea_nmae' => 'synthetic-clientarea',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        // Retain real admin middleware, action, validator, transformations and writes.
        // Omit unrelated legacy constructor hooks, as in AdminCaptchaSettingsTest.
        $controller = (new \ReflectionClass(ConfigGeneralController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(ConfigGeneralController::class, 'validate'))
            ->setValue($controller, new \app\admin\validate\ConfigGeneralValidate());
        $controller->lang = ['ConfigGen_admin_postGeneral' => 'Synthetic settings: %s'];
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function requestFormats(): array
    {
        return ['JSON' => ['json'], 'form' => ['form']];
    }

    #[DataProvider('requestFormats')]
    public function test_registration_optional_and_required_fields_save_and_read_back(string $format): void
    {
        // These are the four fields accepted by getupClients_profoptional();
        // required flags use the existing name/require registration payload.
        $payload = [
            'Clients_profoptional_list' => '',
            'clients_profoptional' => ['username', 'companyname', 'qq', 'address1'],
            'login_register_custom_require' => [
                ['name' => 'username', 'require' => '1'],
                ['name' => 'companyname', 'require' => '0'],
                ['name' => 'qq', 'require' => '1'],
                ['name' => 'address1', 'require' => '0'],
            ],
        ];
        if ($format === 'form') {
            parse_str(http_build_query($payload), $payload);
        }
        $unrelated = (array) DB::table('configuration')->where('setting', 'unrelated_setting')->first();
        $this->withSession(['ADMIN_ID' => 1]);
        ($format === 'json'
            ? $this->postJson('/admin/config_general/newGeneral', $payload)
            : $this->post('/admin/config_general/newGeneral', $payload,
                ['Content-Type' => 'application/x-www-form-urlencoded']))
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('username,companyname,qq,address1', $this->stored('clients_profoptional'));
        $this->assertSame($payload['login_register_custom_require'],
            json_decode($this->stored('login_register_custom_require'), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($unrelated,
            (array) DB::table('configuration')->where('setting', 'unrelated_setting')->first());
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/getConfigOption', [
            'param' => ['clients_profoptional_list'],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.clients_profoptional_list.clients_profoptional_checked', $payload['clients_profoptional'])
            ->assertJsonPath('data.clients_profoptional_list.login_register_custom_require',
                $payload['login_register_custom_require']);
    }

    public function test_registration_settings_can_clear_all_optional_and_required_fields(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/newGeneral', [
            'clients_profoptional' => [],
            'login_register_custom_require' => [],
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('', $this->stored('clients_profoptional'));
        $this->assertSame('[]', $this->stored('login_register_custom_require'));
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/getConfigOption', [
            'param' => ['clients_profoptional_list'],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.clients_profoptional_list.clients_profoptional_checked', [])
            ->assertJsonPath('data.clients_profoptional_list.login_register_custom_require', []);
    }

    public static function invalidSettings(): array
    {
        return [
            'optional fields must be an array' => ['clients_profoptional', 'username', null],
            'show cancel must use an allowed flag' => ['show_cancel', 2, null],
            'company email must be valid' => ['company_email', 'invalid-email', '发件地址格式错误'],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_return_validation_errors_without_any_database_write(
        string $field, mixed $value, ?string $message
    ): void {
        $before = $this->configurationRows();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->withSession(['ADMIN_ID' => 1])
                ->postJson('/admin/config_general/newGeneral', [
                    // A valid change comes first to prove failure cannot partially save.
                    'main_phone' => 'must-not-be-saved',
                    $field => $value,
                    'login_register_custom_require' => [['name' => 'qq', 'require' => 0]],
                ])->assertOk()->assertJsonPath('status', 400);
            $error = $response->json('msg');
            $this->assertIsString($error);
            $this->assertNotSame('', $error);
            $this->assertStringNotContainsString('scene()', $error);
            $this->assertStringNotContainsString('Argument #', $error);
            if ($message !== null) {
                $this->assertSame($message, $error);
            }
            $this->assertSame($before, $this->configurationRows());
            $this->assertSame(0, DB::table('activity_log')->count());
            $this->assertSame(0, DB::table('admin_log')->count());
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_shared_general_endpoint_saves_unvalidated_contact_and_only_validates_supplied_fields(): void
    {
        // main_phone has no rule/checkArr entry in the legacy validator.
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/newGeneral', [
            'main_phone' => '  synthetic-contact  ',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('synthetic-contact', $this->stored('main_phone'));

        // Missing unrelated required email-transport/general fields must not fail.
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/newGeneral', [
            'company_email' => 'new@example.invalid', 'show_cancel' => 0, 'main_phone' => '',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('new@example.invalid', $this->stored('company_email'));
        $this->assertSame('0', $this->stored('show_cancel'));
        $this->assertSame('', $this->stored('main_phone'));
        $this->assertSame('username', $this->stored('clients_profoptional'));
        $this->assertSame('preserved', $this->stored('unrelated_setting'));
        $this->assertSame(2, DB::table('activity_log')->count());
    }

    public function test_general_settings_reject_unknown_keys_without_partially_saving_the_form(): void
    {
        $before = $this->configurationRows();

        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/newGeneral?request_time=123&languagesys=CN', [
                'main_phone' => 'would-have-changed',
                'unrelated_setting' => 'would-have-changed',
            ])->assertOk()->assertJsonPath('status', 400);

        $this->assertSame($before, $this->configurationRows());
        $this->assertDatabaseMissing('configuration', ['setting' => 'request_time']);
        $this->assertDatabaseMissing('configuration', ['setting' => 'languagesys']);
    }

    public function test_general_settings_save_only_form_data_and_ignore_transport_metadata(): void
    {
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/newGeneral?request_time=123&languagesys=CN', [
                'main_phone' => '',
            ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('', $this->stored('main_phone'));
        $this->assertDatabaseMissing('configuration', ['setting' => 'request_time']);
        $this->assertDatabaseMissing('configuration', ['setting' => 'languagesys']);
    }

    public function test_registration_settings_still_require_an_authenticated_admin(): void
    {
        $before = $this->configurationRows();
        $this->postJson('/admin/config_general/newGeneral', [
            'clients_profoptional' => [], 'admin_id' => 1, 'uid' => 1,
        ])->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, $this->configurationRows());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    private function stored(string $setting): string
    {
        return DB::table('configuration')->where('setting', $setting)->value('value');
    }

    private function configurationRows(): array
    {
        return DB::table('configuration')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting')->unique();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['user', 'usertype', 'description', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['uid', 'create_time', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
