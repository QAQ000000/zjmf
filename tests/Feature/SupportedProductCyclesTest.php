<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\HostController;
use App\Http\LegacyRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class SupportedProductCyclesTest extends TestCase
{
    use ProductEditDatabase;

    private const LONG_CYCLES = [
        'monthly', 'quarterly', 'semiannually', 'annually', 'biennially', 'triennially',
        'fourly', 'fively', 'sixly', 'sevenly', 'eightly', 'ninely', 'tenly',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['products', 'pricing']);
    }

    public function test_recurring_cycles_keep_display_order_zero_prices_and_the_pack_switch(): void
    {
        $this->seedRecurringProduct([
            'ontrial' => 0, 'hour' => '0.00', 'day' => 1, 'monthly' => '-0.01', 'biennially' => -1,
        ] + array_fill_keys(self::LONG_CYCLES, '0.00'));

        $longCycles = array_values(array_diff(self::LONG_CYCLES, ['monthly', 'biennially']));
        $this->assertSame($this->expectedCycles(['hour', 'day', ...$longCycles], [
            'hour' => ['cycle' => 3],
            'day' => ['cycle' => 4],
        ]), getSupportedCycles(17, 1));
        $this->assertSame($this->expectedCycles($longCycles), getSupportedCycles(17, 1, '0'));
        $this->assertSame([], getSupportedCycles(999, 1));
    }

    public function test_missing_columns_keep_warning_order_and_weak_zero_comparison(): void
    {
        Schema::table('pricing', fn ($table) => $table->dropColumn(['ontrial', 'monthly', 'annually']));
        $this->seedRecurringProduct(['hour' => -1, 'day' => -1]);
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            if ($level !== E_WARNING || !str_starts_with($message, 'Undefined array key ')) {
                return false;
            }
            $warnings[] = $message;
            return true;
        });
        try {
            $result = getSupportedCycles(17, 1);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([
            'Undefined array key "ontrial"',
            'Undefined array key "monthly"',
            'Undefined array key "annually"',
        ], $warnings);
        $this->assertSame($this->expectedCycles(self::LONG_CYCLES), $result);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_host_previews_keep_short_cycle_renewal_and_long_cycle_choices(): void
    {
        $this->createProductEditTables(['clients', 'currencies', 'host']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => 'CNY ', 'suffix' => ' per term']);
        $this->seedRecurringProduct([
            'ontrial' => 0, 'day' => 0, 'monthly' => 0, 'annually' => 12,
        ] + array_fill_keys(self::LONG_CYCLES, -1));
        DB::table('products')->where('id', 17)->update(['name' => 'Example host']);
        DB::table('host')->insert([
            'id' => 71, 'uid' => 7, 'productid' => 17, 'billingcycle' => 'day',
            'amount' => 2, 'nextduedate' => 1796097600, 'domainstatus' => 'Active', 'dedicatedip' => '',
        ]);

        $controller = (new ReflectionClass(HostController::class))->newInstanceWithoutConstructor();
        $common = ['hostname_desc' => 'Example host', 'expire_date' => 1796097600, 'domainstatus' => 'Active'];
        $storedAmount = DB::connection()->getDriverName() === 'mysql' ? '2.00' : 2;
        foreach ([
            'hourdayrenew' => ['postHourDayRenew', ['status' => 200, 'data' => $common + [
                'renewal_time' => '4'.config('billing_cycle.day'), 'cost' => $storedAmount, 'cost_desc' => 'CNY '.$storedAmount.' per term',
            ]]],
            'cycletomonyear' => ['postCycleToMonYear', ['status' => 406, 'data' => $common + [
                'cycle_desc_data' => $this->expectedCycles(['monthly', 'annually'])['cycle_desc_data'],
                'cost' => 0, 'cost_desc' => 'CNY 0 per term',
            ]]],
        ] as $route => [$action, $expected]) {
            $request = LegacyRequest::create('/host/'.$route, 'POST', [
                'host_id' => 71, 'settlement' => 0, 'change_cycle' => '',
            ]);
            $request->attributes->set('uid', 7);
            $this->app->instance('request', $request);
            $response = $controller->$action(new Request($request));
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame($expected, $response->getData(true));
            $request->request->set('host_id', 999);
            $this->assertSame(['status' => 406, 'msg' => '产品未找到'], $controller
                ->$action(new Request($request))->getData(true));
        }
    }

    private function seedRecurringProduct(array $prices): void
    {
        DB::table('products')->insert([
            'id' => 17,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_hour_cycle' => 3, 'pay_day_cycle' => 4]),
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 17, 'currency' => 1] + $prices);
    }

    private function expectedCycles(array $cycles, array $conditions = []): array
    {
        return [
            'cycle_desc_data' => array_map(static fn ($cycle) => ['name' => $cycle, 'desc' => config('coupon_cycle')[$cycle]], $cycles),
            'cycle_data' => $cycles,
            'cycle_condition' => $conditions,
        ];
    }
}
