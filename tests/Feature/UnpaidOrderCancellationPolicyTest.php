<?php

namespace Tests\Feature;

use App\Services\Settings\UnpaidOrderCancellationPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class UnpaidOrderCancellationPolicyTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration']);
    }

    public function test_migration_preserves_legacy_settings_until_explicit_application(): void
    {
        foreach (['cron_order_unpaid_time_high' => '0', 'cron_order_unpaid_time' => '7',
            'cron_order_unpaid_action' => 'Delete', 'unrelated_setting' => 'keep'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $previous = DB::table('configuration')->where('setting', '<>', 'unrelated_setting')->orderBy('setting')->get()->all();
        $policy = new UnpaidOrderCancellationPolicy();

        (require database_path('migrations/2026_12_17_000003_apply_unpaid_order_cancellation_policy.php'))->up();

        $this->assertFalse($policy->applied());
        $this->assertEquals($previous, DB::table('configuration')->where('setting', '<>', 'unrelated_setting')->orderBy('setting')->get()->all());
        $this->artisan('zjmf:apply-unpaid-order-cancellation --days=5 --apply')->assertSuccessful();
        $this->assertTrue($policy->applied());
        $this->assertDatabaseHas('configuration', ['setting' => 'cron_order_unpaid_time', 'value' => '5']);
        foreach ($policy->values(5) as $setting => $value) {
            $this->assertDatabaseHas('configuration', compact('setting', 'value'));
        }
        $this->assertDatabaseHas('configuration', ['setting' => 'unrelated_setting', 'value' => 'keep']);
        $record = DB::table('configuration_policy_history')->sole();
        $this->assertEquals($previous, json_decode($record->previous_values));
        $this->assertSame($policy->values(5), json_decode($record->applied_values, true));
    }

    public function test_repeated_upgrade_does_not_override_later_admin_changes(): void
    {
        $policy = new UnpaidOrderCancellationPolicy();
        $policy->apply(1);
        DB::table('configuration')->where('setting', 'cron_order_unpaid_time_high')->update(['value' => '0']);
        DB::table('configuration')->where('setting', 'cron_order_unpaid_time')->update(['value' => '14']);
        $before = DB::table('configuration')->orderBy('setting')->get()->all();
        $record = DB::table('configuration_policy_history')->sole();

        $this->assertFalse($policy->apply(3));

        $this->assertEquals($before, DB::table('configuration')->orderBy('setting')->get()->all());
        $this->assertEquals($record, DB::table('configuration_policy_history')->sole());
        $this->assertDatabaseCount('configuration_policy_history', 1);
    }

    public function test_failed_configuration_write_rolls_back_the_history_marker_and_can_retry(): void
    {
        $this->rejectDatabaseWrite('reject_order_policy', 'INSERT', 'configuration', 'Synthetic policy write failure');
        try {
            (new UnpaidOrderCancellationPolicy())->apply(1);
            $this->fail('A failed configuration write must abort the policy.');
        } catch (\Illuminate\Database\QueryException) {
        }
        $this->assertDatabaseCount('configuration', 0);
        $this->assertDatabaseCount('configuration_policy_history', 0);
        DB::statement('DROP TRIGGER reject_order_policy');
        (new UnpaidOrderCancellationPolicy())->apply(1);
        $this->assertDatabaseCount('configuration', 3);
    }

    public function test_preview_and_invalid_input_do_not_write(): void
    {
        $this->artisan('zjmf:apply-unpaid-order-cancellation --days=7')->expectsOutputToContain('requested_values')->assertSuccessful();
        foreach (['', ' --days=0', ' --days=-1', ' --days=1.5'] as $option) {
            $this->artisan('zjmf:apply-unpaid-order-cancellation --apply'.$option)->assertExitCode(2);
        }
        $this->assertFalse(Schema::hasTable('configuration_policy_history'));
        $this->assertDatabaseCount('configuration', 0);
    }
}
