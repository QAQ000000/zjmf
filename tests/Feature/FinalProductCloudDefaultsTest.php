<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\Logic\DcimCloud;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FinalProductCloudDefaultsTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/final_cloud_provision.php';
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->text('pay_type')->nullable();
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type')->default('product');
            $table->integer('currency')->default(1);
            $table->integer('relid');
            foreach (['onetime', 'osetupfee', 'hour', 'hsetupfee', 'day', 'dsetupfee', 'monthly', 'msetupfee', 'quarterly', 'qsetupfee', 'ontrial', 'ontrialfee'] as $column) {
                $table->decimal($column, 12, 2)->nullable();
            }
        });
    }

    public static function unusablePayTypes(): iterable
    {
        foreach ([null, '', '{', 'null', 'false', '12', '"recurring"', '[]', '{}', '{"pay_type":null}',
            '{"pay_type":[]}', '{"pay_type":"missing"}'] as $index => $json) {
            yield 'invalid pay type '.$index => [$json];
        }
    }

    #[DataProvider('unusablePayTypes')]
    public function test_invalid_pay_type_never_yields_a_paid_or_free_cycle(?string $json): void
    {
        DB::table('products')->insert(['id' => 7, 'pay_type' => $json]);
        $this->prices();
        $model = new Product();
        $this->assertSame([], $model->getProductCycle(7, 1));
        foreach (['free', 'onetime', 'monthly', 'ontrial'] as $cycle) {
            $this->assertFalse($model->checkProductPrice(7, $cycle, 1));
        }
    }

    public function test_missing_product_is_not_created_by_an_orphan_price_row(): void
    {
        $this->prices();
        $model = new Product();
        $this->assertSame([], $model->getProductCycle(7, 1));
        $this->assertFalse($model->checkProductPrice(7, 'monthly', 1));
        $this->assertSame(0, DB::table('products')->count());
    }

    public static function unpricedCycles(): iterable
    {
        yield 'absent pricing row' => [null];
        yield 'null monthly price' => [['monthly' => null, 'msetupfee' => '2.25']];
        yield 'disabled monthly price' => [['monthly' => '-1.00', 'msetupfee' => '2.25']];
        yield 'empty monthly price' => [['monthly' => '', 'msetupfee' => '2.25']];
        yield 'invalid monthly price' => [['monthly' => 'bad', 'msetupfee' => '2.25']];
        yield 'missing setup price' => [['monthly' => '13.55', 'msetupfee' => null]];
    }

    #[DataProvider('unpricedCycles')]
    public function test_recurring_cycles_require_a_price_row_and_a_numeric_price(?array $row): void
    {
        DB::table('products')->insert(['id' => 7, 'pay_type' => '{"pay_type":"recurring"}']);
        if ($row !== null) {
            DB::table('pricing')->insert($row + ['relid' => 7]);
        }
        $model = new Product();
        $this->assertSame([], $model->getProductCycle(7, 1));
        $this->assertFalse($model->checkProductPrice(7, 'monthly', 1));
    }

    public function test_valid_recurring_and_zero_prices_keep_their_amounts_and_exclude_metadata_columns(): void
    {
        DB::table('products')->insert(['id' => 7, 'pay_type' => '{"pay_type":"recurring"}']);
        $this->prices();
        DB::table('pricing')->where('relid', 7)->update(['quarterly' => 0, 'qsetupfee' => 0]);
        $model = new Product();
        $cycles = $model->getProductCycle(7, 1, amounts1: '13.55');
        $this->assertSame(['monthly', 'quarterly'], array_column($cycles, 'billingcycle'));
        $this->assertEquals('13.55', $cycles[0]['price']);
        $this->assertEquals('2.25', $cycles[0]['setup_fee']);
        $this->assertSame('13.55', $cycles[0]['amount']);
        $this->assertEquals(0, $cycles[1]['price']);
        $this->assertTrue($model->checkProductPrice(7, 'monthly', 1));
        $this->assertTrue($model->checkProductPrice(7, 'quarterly', 1));
        foreach (['currency', 'relid', 'id', 'missing', 'onetime', 'ontrial', 'free'] as $cycle) {
            $this->assertFalse($model->checkProductPrice(7, $cycle, 1));
        }
        $this->assertFalse($model->checkProductPrice(7, null, 1));
    }

    public function test_one_time_free_and_trial_contracts_are_preserved_without_enabling_unpriced_trials(): void
    {
        $model = new Product();
        DB::table('products')->insert([
            'id' => 7, 'pay_type' => '{"pay_type":"onetime","pay_ontrial_status":1,"pay_ontrial_cycle":2}',
        ]);
        $this->assertFalse($model->checkProductPrice(7, 'onetime', 1));
        $this->assertFalse($model->checkProductPrice(7, 'ontrial', 1));
        $this->prices();
        DB::table('pricing')->where('relid', 7)->update(['onetime' => '24.75', 'osetupfee' => '1.25', 'ontrial' => '3.55', 'ontrialfee' => 0]);
        $cycles = $model->getProductCycle(7, 1);
        $this->assertSame(['onetime', 'ontrial'], array_column($cycles, 'billingcycle'));
        $this->assertEquals('24.75', $cycles[0]['price']);
        $this->assertEquals('3.55', $cycles[1]['price']);
        $this->assertTrue($model->checkProductPrice(7, 'onetime', 1));
        $this->assertTrue($model->checkProductPrice(7, 'ontrial', 1));
        DB::table('products')->where('id', 7)->update(['pay_type' => '{"pay_type":"free"}']);
        DB::table('pricing')->delete();
        $free = $model->getProductCycle(7, 1);
        $this->assertSame(['free'], array_column($free, 'billingcycle'));
        $this->assertSame('0.00', $free[0]['price']);
        $this->assertTrue($model->checkProductPrice(7, 'free', 1));
    }

    public static function directModes(): array
    {
        return [['hour', 'hsetupfee', true], ['day', 'dsetupfee', true], ['monthly', 'msetupfee', false]];
    }

    #[DataProvider('directModes')]
    public function test_configured_direct_cycle_modes_are_preserved(
        string $cycle, string $setup, bool $canPurchase
    ): void
    {
        DB::table('products')->insert([
            'id' => 7, 'pay_type' => json_encode(['pay_type' => $cycle, "pay_{$cycle}_cycle" => 2]),
        ]);
        DB::table('pricing')->insert(['relid' => 7, $cycle => '13.55', $setup => '2.25']);
        $model = new Product();
        $cycles = $model->getProductCycle(7, 1);
        $this->assertSame([$cycle], array_column($cycles, 'billingcycle'));
        $this->assertEquals('13.55', $cycles[0]['price']);
        $this->assertEquals('2.25', $cycles[0]['setup_fee']);
        $this->assertSame($canPurchase, $model->checkProductPrice(7, $cycle, 1));
        $this->assertFalse($model->checkProductPrice(7, 'quarterly', 1));
    }

    public static function serverReferences(): array
    {
        return [[['serverid' => 81, 'id' => 82], 81], [['id' => 82], 82], [[], 0]];
    }

    #[DataProvider('serverReferences')]
    public function test_cloud_server_reference_preserves_legacy_priority_and_optional_fields(array $ids, int $expected): void
    {
        $cloud = new DcimCloud();
        $cloud->setUrlByServer($ids + ['hostname' => 'cloud.example.invalid']);
        $this->assertSame($expected, $cloud->serverid);
        $this->assertSame('http://cloud.example.invalid', $cloud->url);
        $this->assertSame('', $cloud->username);
        $this->assertSame(aesPasswordDecode(''), $cloud->password);
    }

    public static function configOptions(): iterable
    {
        yield 'missing' => [[]];
        foreach ([null, '', 'legacy', 1, false, [], ['type' => 'host']] as $index => $value) {
            yield 'empty or scalar '.$index => [['configoptions' => $value]];
        }
    }

    #[DataProvider('configOptions')]
    public function test_cloud_module_menu_accepts_missing_or_nonarray_configuration(array $parameters): void
    {
        \app\common\model\HostModel::$parameters = $parameters + ['dcimid' => 51];
        $this->assertSame(['security_groups', 'setting'], array_column((new DcimCloud())->moduleClientArea(7), 'key'));
    }

    public function test_cloud_menu_keeps_numeric_zero_limits_and_hides_disabled_or_irrelevant_options(): void
    {
        \app\common\model\HostModel::$parameters = ['dcimid' => 51, 'configoptions' => [
            'snap_num' => '0', 'backup_num' => '2', 'nat_acl_limit' => 0, 'nat_web_limit' => '0', 'type' => 'host',
        ]];
        $cloud = new DcimCloud();
        $this->assertSame(['snapshot', 'security_groups', 'setting', 'nat_acl', 'nat_web'], array_column($cloud->moduleClientArea(7), 'key'));
        $this->assertSame('快照/备份', $cloud->moduleClientArea(7)[0]['name']);
        \app\common\model\HostModel::$parameters['configoptions'] = ['snap_num' => -1, 'backup_num' => 'bad', 'nat_acl_limit' => 1, 'type' => 'loadBalancer'];
        $this->assertSame(['security_groups', 'setting'], array_column($cloud->moduleClientArea(7), 'key'));
    }

    private function prices(): void
    {
        DB::table('pricing')->insert(['relid' => 7, 'monthly' => '13.55', 'msetupfee' => '2.25']);
    }
}
