<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CreditController;
use App\Http\Controllers\Admin\CreditLimitController;
use App\Http\Controllers\Admin\UserRemarkController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminTypedInputWorkflowsTest extends TestCase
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
        DB::table('user')->insert(['id' => 1]);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);
        foreach ([7, 8] as $id) {
            DB::table('clients')->insert([
                'id' => $id, 'credit' => 100, 'is_open_credit_limit' => 0,
                'credit_limit' => 250, 'bill_generation_date' => 5,
                'bill_repayment_period' => 9, 'repayment_date' => 1700000000,
            ]);
        }
        foreach ([CreditController::class, CreditLimitController::class, UserRemarkController::class] as $class) {
            // Exercise the actual route, AdminCheck, action and persistence helpers.
            // Constructor hooks unrelated to typed input are omitted.
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    public function test_credit_save_parses_customer_and_decimal_amount_and_keeps_the_ledger(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/credit', [
            'uid' => '7', 'amount' => '12.75', 'description' => '  Synthetic topup  ',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(112.75, (float) DB::table('clients')->where('id', 7)->value('credit'));
        $entry = (array) DB::table('credit')->sole();
        $this->assertSame(7, $entry['uid']);
        $this->assertSame(12.75, (float) $entry['amount']);
        $this->assertSame(112.75, (float) $entry['balance']);
        $this->assertSame('Synthetic topup', $entry['description']);
        $this->assertSame(100.0, (float) DB::table('clients')->where('id', 8)->value('credit'));
    }

    public function test_credit_reduce_parses_decimal_amount_and_records_the_negative_change(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/credit/reduce', [
            'uid' => '7', 'amount' => '7.25', 'description' => '  Synthetic adjustment  ',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(92.75, (float) DB::table('clients')->where('id', 7)->value('credit'));
        $entry = (array) DB::table('credit')->sole();
        $this->assertSame(7, $entry['uid']);
        $this->assertSame(-7.25, (float) $entry['amount']);
        $this->assertSame(92.75, (float) $entry['balance']);
        $this->assertSame('Synthetic adjustment', $entry['description']);
        $this->assertSame(100.0, (float) DB::table('clients')->where('id', 8)->value('credit'));
    }

    public function test_manual_adjustments_reject_nonpositive_amounts_and_missing_customers_without_a_ledger_entry(): void
    {
        foreach (['/admin/credit', '/admin/credit/reduce'] as $path) {
            foreach ([[7, '-3'], [7, '0'], [99, '3'], [7, ['3']]] as [$uid, $amount]) {
                $this->withSession(['ADMIN_ID' => 1])->postJson($path, ['uid' => $uid, 'amount' => $amount])
                    ->assertOk()->assertJsonPath('status', 400);
            }
        }

        $this->assertEquals(100, DB::table('clients')->find(7)->credit);
        $this->assertSame(0, DB::table('credit')->count());
    }

    public function test_credit_limit_save_and_partial_zero_update_preserve_omitted_dates(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/credit_limit', [
            'uid' => '7', 'credit_limit' => '512.50',
            'bill_generation_date' => '20', 'bill_repayment_period' => '7',
        ])->assertOk()->assertJsonPath('status', 200);
        $saved = (array) DB::table('clients')->find(7);
        $this->assertSame(1, $saved['is_open_credit_limit']);
        $this->assertSame(512.5, (float) $saved['credit_limit']);
        $this->assertSame(20, $saved['bill_generation_date']);
        $this->assertSame(7, $saved['bill_repayment_period']);

        $this->putJson('/admin/credit_limit', ['uid' => '7', 'credit_limit' => '0', 'admin_id' => 999])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '信用额修改成功');

        $changed = (array) DB::table('clients')->find(7);
        $this->assertSame(0.0, (float) $changed['credit_limit']);
        foreach (['bill_generation_date', 'bill_repayment_period', 'repayment_date', 'credit_limit_create_time'] as $field) {
            $this->assertSame($saved[$field], $changed[$field], $field);
        }
        $entry = (array) DB::table('credit_limit')->sole();
        $this->assertSame(7, $entry['uid']);
        $this->assertSame(1, $entry['handle_id']);
        $this->assertSame('Change Credit Limit', $entry['type']);
        $this->assertSame(250.0, (float) DB::table('clients')->where('id', 8)->value('credit_limit'));
    }

    public function test_credit_limit_rejects_out_of_range_generation_days_without_updating_other_fields(): void
    {
        foreach (['POST', 'PUT'] as $method) {
            foreach ([-1, 32, 'invalid', 1.5, ['1']] as $day) {
                $this->withSession(['ADMIN_ID' => 1])->json($method, '/admin/credit_limit', [
                    'uid' => 7, 'credit_limit' => 500, 'bill_generation_date' => $day,
                ])->assertOk()->assertJsonPath('status', 400);
            }
        }

        $client = DB::table('clients')->find(7);
        $this->assertEquals(250, $client->credit_limit);
        $this->assertSame(5, (int) $client->bill_generation_date);
        $this->assertSame(0, DB::table('credit_limit')->count());

        foreach (['01' => 1, '31' => 31, '0' => 0] as $input => $day) {
            $this->putJson('/admin/credit_limit', ['uid' => 7, 'bill_generation_date' => (string) $input])
                ->assertOk()->assertJsonPath('status', 200);
            $updated = DB::table('clients')->find(7);
            $this->assertSame($day, (int) $updated->bill_generation_date);
            $this->assertSame($client->bill_repayment_period, $updated->bill_repayment_period);
        }
    }

    public function test_customer_remark_save_and_update_parse_flags_and_keep_the_admin_from_session(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/user_remark', [
            'uid' => '7', 'stick' => '1', 'remark' => '<synthetic>', 'admin_id' => 999,
        ])->assertStatus(201)->assertJsonPath('status', 201);
        $saved = (array) DB::table('remark')->sole();
        $this->assertSame(7, $saved['uid']);
        $this->assertSame(1, $saved['stick']);
        $this->assertSame(1, $saved['admin_id']);
        $this->assertSame('&lt;synthetic&gt;', $saved['remark']);
        DB::table('remark')->insert([
            'uid' => 8, 'remark' => 'Other customer', 'stick' => 1, 'admin_id' => 1, 'create_time' => 1700000000,
        ]);

        $this->putJson('/admin/user_remark/'.$saved['id'], [
            'stick' => '0', 'remark' => '<updated>', 'uid' => 8, 'admin_id' => 999,
        ])->assertStatus(203)->assertJsonPath('status', 203);

        $changed = (array) DB::table('remark')->find($saved['id']);
        $this->assertSame(7, $changed['uid']);
        $this->assertSame(0, $changed['stick']);
        $this->assertSame(1, $changed['admin_id']);
        $this->assertSame('&lt;updated&gt;', $changed['remark']);
        $this->assertSame('Other customer', DB::table('remark')->where('uid', 8)->value('remark'));
    }

    public function test_input_identity_does_not_bypass_admin_authentication_for_any_write(): void
    {
        foreach (['/admin/credit', '/admin/credit/reduce', '/admin/credit_limit', '/admin/user_remark'] as $path) {
            $this->postJson($path, ['uid' => 7, 'admin_id' => 1, 'ADMIN_ID' => 1, 'amount' => 10])
                ->assertOk()->assertJsonPath('status', 405);
        }

        $this->assertSame(100.0, (float) DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertSame(0, DB::table('credit_limit')->count());
        $this->assertSame(0, DB::table('remark')->count());
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->decimal('credit', 10, 2)->default(0);
            $table->decimal('credit_limit', 10, 2)->default(0);
            foreach (['is_open_credit_limit', 'bill_generation_date', 'bill_repayment_period', 'repayment_date', 'credit_limit_create_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('credit', function (Blueprint $table) {
            $table->increments('id');
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->text('description');
            $table->text('notes');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2);
        });
        Schema::create('credit_limit', function (Blueprint $table) {
            $table->increments('id');
            $table->text('description');
            $table->string('type');
            $table->string('ip');
            foreach (['uid', 'create_time', 'handle_id'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('remark', function (Blueprint $table) {
            $table->increments('id');
            $table->text('remark');
            foreach (['stick', 'uid', 'admin_id', 'create_time'] as $column) {
                $table->integer($column);
            }
        });
    }
}
