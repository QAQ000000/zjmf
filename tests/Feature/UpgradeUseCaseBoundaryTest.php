<?php

namespace Tests\Feature;

use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UpgradeUseCaseBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->createProductEditTables([
            'configuration', 'clients', 'products', 'host', 'host_config_options',
            'product_config_options', 'product_config_options_sub', 'orders', 'upgrades',
            'run_maping', 'user_products', 'user_product_bates',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Upgrade boundary fixture']);
        DB::table('products')->insert(['id' => 11, 'api_type' => 'normal', 'type' => 'other']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'amount' => 10, 'billingcycle' => 'monthly']);
        DB::table('orders')->insert(['id' => 61, 'uid' => 7]);
        DB::table('upgrades')->insert([
            'id' => 81, 'uid' => 7, 'relid' => 51, 'order_id' => 61, 'type' => 'configoptions',
            'original_value' => '91=>94', 'new_value' => '95', 'recurring_change' => 3.25,
            'status' => 'Pending', 'paid' => 'N',
        ]);
        DB::table('product_config_options')->insert(['id' => 91, 'option_type' => 1, 'option_name' => 'size|Size']);
        DB::table('product_config_options_sub')->insert([
            ['id' => 94, 'config_id' => 91, 'option_name' => 'small|Small'],
            ['id' => 95, 'config_id' => 91, 'option_name' => 'large|Large'],
        ]);
        DB::table('host_config_options')->insert(['relid' => 51, 'configid' => 91, 'optionid' => 94]);
    }

    public function test_local_paid_upgrade_commits_before_the_overridable_completion_and_never_reapplies_a_pending_change(): void
    {
        $upgrade = new class extends Upgrade {
            public array $completionCalls = [];
            public function completePaidUpgrade(int $upgradeId, int $hostId, bool $isAdmin = false): array
            {
                $this->completionCalls[] = [$upgradeId, $hostId, $isAdmin, DB::transactionLevel()];
                return ['status' => 409, 'msg' => 'Fixture remote completion pending'];
            }
        };

        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertSame([[81, 51, false, 0]], $upgrade->completionCalls);
        $this->assertDatabaseHas('host', ['id' => 51, 'amount' => 13.25]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 51, 'configid' => 91, 'optionid' => 95]);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'paid' => 'Y', 'status' => 'Pending']);
        $record = DB::table('run_maping')->sole();
        $this->assertSame(0, $record->status);
        $state = json_decode($record->active_type_param, true);
        $this->assertSame(81, $state['paid_operation_id']);
        $this->assertSame([['configoptions' => ['size' => 'small']], 1, 0], $state['arguments']);

        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertCount(1, $upgrade->completionCalls);
        $this->assertDatabaseHas('host', ['id' => 51, 'amount' => 13.25]);
        $this->assertDatabaseCount('run_maping', 1);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_failure_to_record_paid_progress_rolls_back_configuration_amount_and_payment_state(): void
    {
        DB::unprepared("CREATE TRIGGER reject_upgrade_progress BEFORE INSERT ON run_maping BEGIN SELECT RAISE(ABORT, 'fixture progress write rejected'); END");
        $upgrade = new class extends Upgrade {
            public int $completionCalls = 0;
            public function completePaidUpgrade(int $upgradeId, int $hostId, bool $isAdmin = false): array
            {
                $this->completionCalls++;
                return ['status' => 200];
            }
        };
        try {
            $upgrade->doUpgrade(81);
            $this->fail('Expected a missing durable upgrade record to abort the transaction');
        } catch (\RuntimeException $error) {
            $this->assertSame('Unable to record paid upgrade', $error->getMessage());
        }

        $this->assertSame(0, $upgrade->completionCalls);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('host', ['id' => 51, 'amount' => 10]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 51, 'configid' => 91, 'optionid' => 94]);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'paid' => 'N', 'status' => 'Pending']);
        $this->assertDatabaseEmpty('run_maping');
    }
}
