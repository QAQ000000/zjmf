<?php

namespace Tests\Feature;

use app\admin\validate\MenuValidate;
use app\admin\validate\ZjmfFinanceApiValidate;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Validate;

class LegacyValidationRuleCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    public static function builtInRules(): iterable
    {
        yield 'mobile' => ['mobile', '13912345678', '12012345678'];
        yield 'Chinese, letters and separators' => ['chsDash', '网关-CNY_2', '网关 CNY'];
        yield 'letters and separators' => ['alphaDash', 'gateway-CNY_2', '网关-CNY'];
        yield 'letters' => ['alpha', 'CNY', '人'];
        yield 'letters and digits' => ['alphaNum', 'Epay123', 'Epay_123'];
        yield 'text fields reject structured input' => ['string', 'backup.example.invalid', ['unexpected' => 'value']];
    }

    #[DataProvider('builtInRules')]
    public function test_legacy_builtin_rules_validate_input_and_keep_the_rule_message(
        string $rule, string $valid, mixed $invalid,
    ): void {
        $validator = Validate::make(['field' => $rule], ['field.'.$rule => 'Invalid value']);

        $this->assertTrue($validator->check(['field' => $valid]));
        $this->assertTrue($validator->check(['field' => '']));
        $this->assertFalse($validator->check(['field' => $invalid]));
        $this->assertSame('Invalid value', $validator->getError());
    }

    public function test_admin_password_update_checks_confirmation_before_saving(): void
    {
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'auth_rule', 'activity_log', 'admin_log']);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();

        $existingPassword = cmf_password('OldPassword123!');
        DB::table('user')->insert([
            'id' => 1, 'user_login' => 'root', 'user_pass' => $existingPassword,
            'user_email' => 'admin@example.test', 'language' => 'zh-cn', 'user_type' => 1,
            'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('user_token')->insert(['user_id' => 1, 'device_type' => 'web', 'token' => 'initial-token']);
        $payload = ['id' => 1, 'original_pass' => 'OldPassword123!', 'user_pass' => 'NewPassword456!'];

        $this->withSession(['ADMIN_ID' => 1, 'token' => 'initial-token'])
            ->postJson('/admin/user/edit_self_info', $payload + ['re_user_pass' => 'DifferentPassword7!'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '两次密码不一致');
        $this->assertDatabaseHas('user', ['id' => 1, 'user_pass' => $existingPassword]);
        $this->assertDatabaseHas('user_token', ['user_id' => 1, 'token' => 'initial-token']);

        $this->postJson('/admin/user/edit_self_info', $payload + ['re_user_pass' => $payload['user_pass']])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertTrue(cmf_compare_password($payload['user_pass'], DB::table('user')->where('id', 1)->value('user_pass')));
        $this->assertDatabaseMissing('user_token', ['user_id' => 1, 'token' => 'initial-token']);
    }

    public static function validatorsWithUniqueNames(): iterable
    {
        yield 'menu' => [MenuValidate::class, 'menu', ['type' => 'client'], '菜单名称已存在'];
        yield 'upstream' => [ZjmfFinanceApiValidate::class, 'zjmf_finance_api', [
            'hostname' => 'https://supplier.example.test', 'username' => 'fixture', 'password' => 'fixture',
        ], '名称已存在'];
    }

    #[DataProvider('validatorsWithUniqueNames')]
    public function test_unique_rules_use_prefixed_tables_and_are_removed_for_edit(
        string $validatorClass, string $table, array $fields, string $message,
    ): void {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('shd_');
        Schema::create($table, static function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('name');
        });
        DB::table($table)->insert(['name' => 'Existing name']);

        $validator = new $validatorClass();
        $this->assertFalse($validator->check($fields + ['name' => 'Existing name']));
        $this->assertSame($message, $validator->getError());
        $this->assertTrue($validator->check($fields + ['name' => 'New name']));
        $this->assertTrue($validator->scene('edit')->check($fields + ['name' => 'Existing name']));
    }

    public function test_upstream_hostname_rule_remains_active_in_edit_scene(): void
    {
        $validator = (new ZjmfFinanceApiValidate())->scene('edit');
        $fields = ['name' => 'Supplier', 'username' => 'fixture', 'password' => 'fixture'];

        $this->assertTrue($validator->check($fields + ['hostname' => 'http://supplier.example.test']));
        $this->assertTrue($validator->check($fields + ['hostname' => 'https://supplier.example.test']));
        foreach (['supplier.example.test', 'ftp://supplier.example.test', ['https://supplier.example.test']] as $hostname) {
            $this->assertFalse($validator->check($fields + ['hostname' => $hostname]));
            $this->assertSame('接口地址必须以http://或https://开头', $validator->getError());
        }
    }

    public function test_interflow_model_can_be_loaded_without_optional_before_required_deprecation(): void
    {
        $lint = new Process([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-l',
            app_path('Compat/Legacy/admin/model/InterflowKeywordModel.php')]);
        $lint->mustRun();

        $this->assertSame('', $lint->getErrorOutput());
    }
}
