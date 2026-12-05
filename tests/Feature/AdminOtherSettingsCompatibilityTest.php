<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminOtherSettingsCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id'); $table->string('setting')->unique(); $table->text('value');
            $table->integer('create_time')->default(0); $table->integer('update_time')->default(0);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $name) { $table->integer($name)->default(0); }
        });
        DB::table('user')->insert(['id' => 1]);
        foreach ([
            'clients_profoptional' => 'username', 'clients_profuneditable' => 'companyname',
            'show_cancel' => '1', 'aff_report' => '1', 'display_errors' => '1',
            'sql_error_reporting' => '1', 'hooks_debug_mode' => '1',
            'per_page_limit' => '50', 'unrelated_setting' => 'preserve',
        ] as $setting => $value) { DB::table('configuration')->insert(compact('setting', 'value')); }
        $controller = (new \ReflectionClass(ConfigGeneralController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(ConfigGeneralController::class, 'validate'))
            ->setValue($controller, new \app\admin\validate\ConfigGeneralValidate());
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function formats(): array { return ['JSON' => ['json'], 'form' => ['form']]; }

    #[DataProvider('formats')]
    public function test_lists_and_boolean_settings_save_and_read_back(string $format): void
    {
        $payload = [
            'clients_profoptional' => ['username', 'qq', 'unknown-field'],
            'clients_profuneditable' => ['companyname', 'address1'],
            'show_cancel' => '1', 'aff_report' => '0', 'display_errors' => '1',
            'sql_error_reporting' => '0', 'hooks_debug_mode' => '0',
            'unrelated_setting' => ['must-not-save'],
        ];
        $this->save($format, $payload)->assertOk()->assertJsonPath('status', 200);
        foreach ([
            'clients_profoptional' => 'username,qq', 'clients_profuneditable' => 'companyname,address1',
            'show_cancel' => '1', 'aff_report' => '0', 'display_errors' => '1',
            'sql_error_reporting' => '0', 'hooks_debug_mode' => '1', 'unrelated_setting' => 'preserve',
        ] as $name => $value) { $this->assertSame($value, $this->stored($name)); }
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/config_general/other')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonMissingPath('data.config_value.hooks_debug_mode')
            ->assertJsonPath('data.config_value.clients_profoptional_checked', ['username', 'qq'])
            ->assertJsonPath('data.config_value.clients_profuneditable_checked', ['companyname', 'address1']);
    }

    #[DataProvider('formats')]
    public function test_both_lists_can_be_cleared_and_unchecked_flags_become_zero(string $format): void
    {
        $payload = ['clients_profoptional' => [], 'clients_profuneditable' => []];
        if ($format === 'form') { parse_str(http_build_query($payload), $payload); }
        $this->save($format, $payload)->assertOk()->assertJsonPath('status', 200);
        foreach (['clients_profoptional', 'clients_profuneditable'] as $name) { $this->assertSame('', $this->stored($name)); }
        foreach (['show_cancel', 'aff_report', 'display_errors', 'sql_error_reporting'] as $name) {
            $this->assertSame('0', $this->stored($name));
        }
        $this->assertSame('1', $this->stored('hooks_debug_mode'));
        $this->assertSame('preserve', $this->stored('unrelated_setting'));
    }

    public static function malformedSettings(): array
    {
        return [
            'optional scalar' => ['clients_profoptional', 'username'],
            'locked scalar' => ['clients_profuneditable', 'companyname'],
            'optional nested array' => ['clients_profoptional', [['username']]],
            'locked nested array' => ['clients_profuneditable', [['companyname']]],
            'optional boolean value' => ['clients_profoptional', [true]],
            'locked object shape' => ['clients_profuneditable', ['field' => 'companyname']],
            'flag array' => ['show_cancel', ['1']], 'invalid flag' => ['aff_report', '2'],
        ];
    }

    #[DataProvider('malformedSettings')]
    public function test_malformed_shapes_are_rejected_before_any_setting_changes(string $field, mixed $value): void
    {
        $before = DB::table('configuration')->orderBy('id')->get()->toJson();
        $this->save('json', array_replace([
            'clients_profoptional' => ['qq'], 'clients_profuneditable' => ['address1'], 'show_cancel' => '0',
        ], [$field => $value]))->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->orderBy('id')->get()->toJson());
    }

    public function test_other_settings_keep_the_admin_login_requirement(): void
    {
        $before = DB::table('configuration')->orderBy('id')->get()->toJson();
        $this->postJson('/admin/config_general/other', ['uid' => 1, 'admin_id' => 1])
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, DB::table('configuration')->orderBy('id')->get()->toJson());
    }

    private function save(string $format, array $payload): \Illuminate\Testing\TestResponse
    {
        $this->withSession(['ADMIN_ID' => 1]);
        return $format === 'json' ? $this->postJson('/admin/config_general/other', $payload)
            : $this->post('/admin/config_general/other', $payload);
    }

    private function stored(string $setting): string
    {
        return DB::table('configuration')->where('setting', $setting)->value('value');
    }
}
