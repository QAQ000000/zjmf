<?php

namespace Tests\Feature;

use App\Services\Settings\UnpaidOrderCancellationPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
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

    public function test_legacy_settings_are_migrated_to_the_same_policy_as_a_fresh_install(): void
    {
        foreach (['cron_order_unpaid_time_high' => '0', 'cron_order_unpaid_time' => '7',
            'cron_order_unpaid_action' => 'Delete', 'unrelated_setting' => 'keep'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $previous = DB::table('configuration')->where('setting', '<>', 'unrelated_setting')->orderBy('setting')->get()->all();
        $policy = new UnpaidOrderCancellationPolicy();
        $this->assertSame(UnpaidOrderCancellationPolicy::VALUES, $policy->pendingValues());

        (require database_path('migrations/2026_12_17_000003_apply_unpaid_order_cancellation_policy.php'))->up();

        $policy->verify();
        foreach (UnpaidOrderCancellationPolicy::VALUES as $setting => $value) {
            $this->assertDatabaseHas('configuration', compact('setting', 'value'));
        }
        $this->assertDatabaseHas('configuration', ['setting' => 'unrelated_setting', 'value' => 'keep']);
        $record = DB::table('configuration_policy_history')->sole();
        $this->assertEquals($previous, json_decode($record->previous_values));
        $this->assertSame([], $policy->pendingValues());
    }

    public function test_repeated_upgrade_does_not_override_later_admin_changes(): void
    {
        $policy = new UnpaidOrderCancellationPolicy();
        $policy->apply();
        DB::table('configuration')->where('setting', 'cron_order_unpaid_time_high')->update(['value' => '0']);
        DB::table('configuration')->where('setting', 'cron_order_unpaid_time')->update(['value' => '14']);
        $before = DB::table('configuration')->orderBy('setting')->get()->all();
        $record = DB::table('configuration_policy_history')->sole();

        $policy->apply();
        $policy->verify();

        $this->assertEquals($before, DB::table('configuration')->orderBy('setting')->get()->all());
        $this->assertEquals($record, DB::table('configuration_policy_history')->sole());
        $this->assertDatabaseCount('configuration_policy_history', 1);
    }

    public function test_failed_configuration_write_rolls_back_the_history_marker_and_can_retry(): void
    {
        $this->rejectDatabaseWrite('reject_order_policy', 'INSERT', 'configuration', 'Synthetic policy write failure');
        try {
            (new UnpaidOrderCancellationPolicy())->apply();
            $this->fail('A failed configuration write must abort the policy.');
        } catch (\Illuminate\Database\QueryException) {
        }
        $this->assertDatabaseCount('configuration', 0);
        $this->assertDatabaseCount('configuration_policy_history', 0);
        DB::statement('DROP TRIGGER reject_order_policy');
        (new UnpaidOrderCancellationPolicy())->apply();
        $this->assertDatabaseCount('configuration', 3);
    }

    public function test_pending_policy_preview_is_read_only_and_verification_requires_a_record(): void
    {
        $this->assertFalse(Schema::hasTable('configuration_policy_history'));
        $this->assertSame(UnpaidOrderCancellationPolicy::VALUES, (new UnpaidOrderCancellationPolicy())->pendingValues());
        $this->assertFalse(Schema::hasTable('configuration_policy_history'));
        $this->expectException(RuntimeException::class);
        (new UnpaidOrderCancellationPolicy())->verify();
    }
}
