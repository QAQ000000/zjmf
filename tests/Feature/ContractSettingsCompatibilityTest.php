<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContractController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ContractSettingsCompatibilityTest extends TestCase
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
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-contract-admin']);
        DB::table('currencies')->insert(['code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        foreach ([
            'contract_institutions' => 'Original company', 'contract_number' => '8',
            'contract_postcode_fee' => '9.5', 'unrelated_setting' => 'keep-me',
            'cookie_clientarea_nmae' => 'synthetic-contract-clientarea',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('contract_pdf')->insert([
            ['id' => 41, 'status' => 2, 'pdf_address' => 'synthetic-41.pdf'],
            ['id' => 42, 'status' => 2, 'pdf_address' => 'synthetic-42.pdf'],
            ['id' => 43, 'status' => 5, 'pdf_address' => 'unrelated-43.pdf'],
        ]);
        config(['contract_get' => '/synthetic-contract/']);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        // Keep the real routes, admin.check, settings helpers and audit writes.
        // Skip the legacy admin/edition constructor hooks for these isolated fixtures.
        $controller = (new \ReflectionClass(ContractController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $controller->lang = ['Contract_setting' => 'Synthetic contract settings: %s'];
        $this->app->instance(ContractController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function requestFormats(): array
    {
        return ['JSON' => ['json'], 'form' => ['form']];
    }

    #[DataProvider('requestFormats')]
    public function test_settings_save_and_read_back_zero_and_empty_values_with_real_audit_logs(string $format): void
    {
        $expected = [
            'contract_open' => '1', 'contract_institutions' => 'Synthetic company',
            'contract_address' => 'Synthetic street', 'contract_username' => 'Synthetic contact',
            'contract_email' => 'contract@example.invalid', 'contract_phonenumber' => '123456789',
            'contract_consignee_address' => 'Synthetic delivery address', 'contract_postcode' => '001234',
            'contract_postcode_fee' => '12.5', 'contract_number_custom' => '1', 'contract_number' => '12',
            'contract_number_prefix' => 'SYN', 'contract_pdf_logo' => 'synthetic-logo.png',
            'contract_company_logo' => 'synthetic-stamp.png',
        ];
        $payload = array_replace($expected, [
            'contract_open' => '01', 'contract_postcode_fee' => '12.50', 'contract_number' => '012',
            'unknown_field' => 'must-not-save', 'unrelated_setting' => 'must-not-overwrite',
            'contract_limit_custom' => '1', 'contract_limit' => '30',
        ]);
        $this->saveSettings($format, $payload);

        foreach ($expected as $setting => $value) {
            $this->assertSame($value, $this->stored($setting), $setting);
        }
        $this->assertSame('keep-me', $this->stored('unrelated_setting'));
        $this->assertSame(0, DB::table('configuration')->whereIn('setting', [
            'unknown_field', 'contract_limit_custom', 'contract_limit',
        ])->count());
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/setting')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.currency', ['code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        foreach ($expected as $setting => $value) {
            $this->assertSame(in_array($setting, ['contract_pdf_logo', 'contract_company_logo'], true)
                ? 'http://localhost/synthetic-contract/'.$value : $value,
                $response->json('data.'.$setting), $setting);
        }
        $log = DB::table('activity_log')->first();
        $this->assertNotNull($log);
        $this->assertSame('synthetic-contract-admin', $log->user);
        $this->assertSame('Admin', $log->usertype);
        $this->assertSame(1, $log->activeid);
        $this->assertStringContainsString('单位名称由Original company改为Synthetic company;', $log->description);

        $cleared = array_fill_keys(array_keys($expected), '');
        $cleared = array_replace($cleared, [
            'contract_open' => '0', 'contract_postcode_fee' => '0',
            'contract_number_custom' => '0', 'contract_number' => '8',
        ]);
        $this->saveSettings($format, array_replace($cleared, ['contract_postcode_fee' => '0.00']));

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/contract/setting')
            ->assertOk()->assertJsonPath('status', 200);
        foreach ($cleared as $setting => $value) {
            $this->assertSame($value, $this->stored($setting), $setting);
            $this->assertSame($value, $response->json('data.'.$setting), $setting);
        }
        $this->assertSame('keep-me', $this->stored('unrelated_setting'));
        $this->assertSame(2, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function invalidNumberLengths(): array
    {
        return ['too short' => [7], 'too long' => [26]];
    }

    #[DataProvider('invalidNumberLengths')]
    public function test_invalid_number_lengths_do_not_write_settings_or_logs(int $length): void
    {
        $before = $this->settingsSnapshot();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/contract/setting', [
            'contract_number' => $length, 'contract_institutions' => 'must-not-save',
        ])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '合同编号长度至少8位,至多25位');

        $this->assertSame($before, $this->settingsSnapshot());
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function batchActions(): array
    {
        $cases = [];
        foreach (['cancel', 'check', 'delete'] as $action) {
            $cases[$action.' array IDs'] = [$action, ['41.9', '42suffix'], [41, 42]];
            $cases[$action.' scalar ID'] = [$action, '41suffix', [41]];
        }
        return $cases;
    }

    #[DataProvider('batchActions')]
    public function test_batch_actions_convert_ids_and_only_change_selected_contracts(string $action, array|string $ids, array $selected): void
    {
        $before = $this->contractsSnapshot();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/contract/'.$action, ['ids' => $ids])
            ->assertOk()->assertJsonPath('status', 200);

        $expected = $before;
        foreach ($selected as $id) {
            if ($action === 'delete') {
                unset($expected[$id]);
            } else {
                $expected[$id]['status'] = $action === 'cancel' ? 0 : 1;
            }
        }
        $this->assertSame($expected, $this->contractsSnapshot());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public static function actions(): array
    {
        return ['cancel' => ['cancel'], 'check' => ['check'], 'delete' => ['delete']];
    }

    #[DataProvider('actions')]
    public function test_empty_ids_are_rejected_without_changing_any_contract(string $action): void
    {
        $before = $this->contractsSnapshot();
        foreach ([[], ['ids' => []], ['ids' => ''], ['ids' => null]] as $payload) {
            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/contract/'.$action, $payload)
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($before, $this->contractsSnapshot());
        }
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_settings_and_batch_routes_require_an_admin_session(): void
    {
        $settings = $this->settingsSnapshot();
        $contracts = $this->contractsSnapshot();
        $this->getJson('/admin/contract/setting?admin_id=1&uid=1')
            ->assertOk()->assertJsonPath('status', 405);
        foreach (['setting', 'cancel', 'check', 'delete'] as $action) {
            $this->postJson('/admin/contract/'.$action, [
                'admin_id' => 1, 'uid' => 1, 'contract_number' => 12,
                'contract_institutions' => 'must-not-save', 'ids' => [41, 42],
            ])->assertOk()->assertJsonPath('status', 405);
        }
        $this->assertSame($settings, $this->settingsSnapshot());
        $this->assertSame($contracts, $this->contractsSnapshot());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    private function saveSettings(string $format, array $payload): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        ($format === 'json'
            ? $this->postJson('/admin/contract/setting', $payload)
            : $this->post('/admin/contract/setting', $payload))
            ->assertOk()->assertJsonPath('status', 200);
    }

    private function stored(string $setting): ?string
    {
        return DB::table('configuration')->where('setting', $setting)->value('value');
    }

    private function settingsSnapshot(): array
    {
        return DB::table('configuration')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function contractsSnapshot(): array
    {
        return DB::table('contract_pdf')->orderBy('id')->get()->keyBy('id')
            ->map(fn ($row) => (array) $row)->all();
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
        Schema::create('currencies', function (Blueprint $table) {
            foreach (['code', 'prefix', 'suffix'] as $column) {
                $table->string($column);
            }
            $table->integer('default')->default(0);
        });
        Schema::create('contract_pdf', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->string('pdf_address');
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
