<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\AutomaticRenewalDatabase;
use Tests\TestCase;

final class RenewalPromotionMysqlConcurrencyTest extends TestCase
{
    use AutomaticRenewalDatabase;

    public function test_two_customers_competing_for_last_reservation_cannot_both_redeem(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires isolated InnoDB.');
        }
        $this->createProductEditTables(['promo_code', 'currencies', 'user_products', 'user_product_bates', 'plugin']);
        (require database_path('migrations/2026_12_26_000002_add_renewal_promotions.php'))->up();
        DB::table('clients')->insert(['id' => 8, 'currency' => 1]);
        DB::table('clients')->update(['currency' => 1, 'defaultgateway' => 'fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('products')->update(['pay_method' => 'prepayment']);
        DB::table('host')->insert(['id' => 52, 'uid' => 8] + (array) DB::table('host')->sole());
        DB::table('promo_code')->insert(['id' => 1, 'promotion_scope' => 2, 'code' => 'AGAIN', 'type' => 'fixed', 'value' => 1, 'max_times' => 1]);
        $workers = [];
        try {
            DB::transaction(function () use (&$workers) {
                DB::table('promo_code')->lockForUpdate()->first();
                foreach ([7 => 51, 8 => 52] as $uid => $host) {
                    $worker = new Process([PHP_BINARY, '-d', 'disable_functions=', '-d', 'opcache.enable_cli=0', base_path('tests/Fixtures/renewal_promotion_worker.php')], base_path());
                    $worker->setInput(json_encode([DB::connection()->getDatabaseName(), $uid, $host])."\n");
                    $workers[] = $worker;
                    $worker->start();
                    $this->assertTrue($worker->waitUntil(fn () => str_contains($worker->getOutput(), "\n")), $worker->getErrorOutput());
                    $thread = (int) $worker->getOutput();
                    $deadline = microtime(true) + 5;
                    do {
                        $this->assertTrue($worker->isRunning(), $worker->getErrorOutput().$worker->getOutput());
                        $blocked = array_any(DB::select('SHOW FULL PROCESSLIST'), fn ($row) => (int) $row->Id === $thread
                            && preg_match('/from `shd_promo_code`.*for update/i', (string) $row->Info));
                        if ($blocked) {
                            break;
                        }
                        usleep(25000);
                    } while (microtime(true) < $deadline);
                    $this->assertTrue($blocked);
                }
            });
            $outcomes = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $result = json_decode(explode("\n", $worker->getOutput())[1], true, flags: JSON_THROW_ON_ERROR);
                $outcomes[$result['status']] = $result['msg'];
            }
            $this->assertArrayHasKey(200, $outcomes, json_encode($outcomes));
            $this->assertSame('优惠码使用次数已达上限', $outcomes[400] ?? null);
            $this->assertDatabaseCount('promo_code_usage', 1);
            $this->assertEquals(9, DB::table('invoices')->sole()->total);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0.5);
            }
        }
    }
}
