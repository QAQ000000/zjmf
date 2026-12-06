<?php

namespace Tests\Feature;

use App\Services\Logic\AffiliateCommissionCalculator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AffiliateCommissionCalculationTest extends TestCase
{
    private const REFERRER = 7;

    private const BUYER = 8;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createTables();

        foreach ([
            'affiliate_enabled' => '1',
            'affiliate_type' => '2',
            'affiliate_bates' => '7.00',
            'affiliate_is_renew' => '1',
            'affiliate_renew_type' => '2',
            'affiliate_renew' => '4.00',
            'affiliate_is_reorder' => '1',
            'affiliate_reorder_type' => '2',
            'affiliate_reorder' => '5.00',
        ] as $setting => $value) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => $value]);
        }
        DB::table('clients')->insert([['id' => self::BUYER], ['id' => 9]]);
        DB::table('affiliates')->insert([
            ['id' => 1, 'uid' => self::REFERRER, 'balance' => 60],
            ['id' => 2, 'uid' => self::BUYER, 'balance' => 100],
        ]);
        DB::table('affiliates_user_setting')->insert(['uid' => self::REFERRER]);
        DB::table('products')->insert(['id' => 31, 'name' => 'Synthetic compute']);
        DB::table('host')->insert([
            ['id' => 41, 'uid' => self::BUYER, 'productid' => 31, 'domain' => 'compute-one', 'domainstatus' => 'Active'],
            ['id' => 42, 'uid' => 9, 'productid' => 31, 'domain' => 'compute-two', 'domainstatus' => 'Active'],
        ]);
        DB::table('affiliates_products_setting')->insert([
            'pid' => 31, 'affiliate_enabled' => 1, 'affiliate_bates' => 12.5,
            'affiliate_is_renew' => 1, 'affiliate_renew' => 10,
        ]);
    }

    public function test_renewal_keeps_four_decimal_precision_until_after_the_ladder_bonus(): void
    {
        DB::table('affiliates_user_setting')->where('uid', self::REFERRER)->update([
            'affiliate_is_renew' => 1, 'affiliate_renew' => 7.57,
        ]);
        $invoice = $this->createInvoice(101, 'renew', 13.18);
        $this->addItems(101, ['renew' => 13.18]);
        $ladder = ['turnover' => ['turnover' => 1, 'bates' => '0.03']];

        $summary = dealCommissionaff([$invoice], $ladder, self::REFERRER)[0];
        $detail = dealCommissionaffs([$invoice], $ladder, self::REFERRER)[0];

        $this->assertSame(1.0, $detail['commission']);
        $this->assertSame($detail['commission'], $summary['commission']);
        $this->assertSame(7.57, (float) $summary['commission_bates']);
        $this->assertSame(2, (int) $summary['commission_bates_type']);
        $this->assertSame(['续费' => '1.00'], array_column($detail['child'], 'commission', 'type'));
        $this->assertArrayNotHasKey('child', $summary);
    }

    public function test_commission_detail_keeps_the_product_label_and_link_separate(): void
    {
        $calculator = app(AffiliateCommissionCalculator::class);
        $item = $calculator->itemDetail([
            'type' => 'renew', 'amount' => '100.00', 'name' => 'Compute <em>sample</em>',
            'domain' => 'test & fixture', 'hostid' => 41, 'uid' => 8, 'domainstatus' => 'Active',
        ], 2, [], 10);

        $this->assertSame('Compute <em>sample</em>(test & fixture)', $item['names_label']);
        $this->assertSame('续费-', $item['names_prefix']);
        $this->assertSame(['hostid' => 41, 'uid' => 8], $item['names_link']);
        $this->assertSame('续费-Compute &lt;em&gt;sample&lt;/em&gt;(test &amp; fixture)', $item['names']);
        $this->assertSame('10.00', $item['commission']);
    }

    public function test_product_renewal_excludes_previous_invoices_and_non_commission_lines(): void
    {
        $this->createInvoice(100, 'renew', 500);
        $this->addItems(100, ['renew' => 500]);
        $invoice = $this->createInvoice(101, 'renew', 110);
        $this->addItems(101, ['renew' => 100, 'promo' => -20, 'upgrade' => 30]);
        $ladder = ['turnover' => ['turnover' => 1, 'bates' => '2.00']];

        $summary = dealCommissionaff([$invoice], $ladder, self::REFERRER)[0];
        $detail = dealCommissionaffs([$invoice], $ladder, self::REFERRER)[0];

        $this->assertSame(9.6, $detail['commission']);
        $this->assertSame($detail['commission'], $summary['commission']);
        $this->assertSame(['续费' => '12.00', '优惠码' => '-2.40'], array_column($detail['child'], 'commission', 'type'));
        $this->assertSame(['9.6000', '9.6000'], [
            getProductCommission($invoice['id'], $invoice['type'], self::BUYER, $invoice['create_time'], $ladder, 101)['sum'],
            getProductCommissionInvoice($invoice['id'], $invoice['type'], self::BUYER, $invoice['create_time'], $ladder, 101)['sum'],
        ]);
    }

    public function test_first_order_uses_product_rate_and_a_prior_refunded_order_makes_it_a_reorder(): void
    {
        $first = $this->createInvoice(101, 'product', 80);
        $this->addItems(101, ['host' => 60, 'setup' => 25, 'promo' => -5]);
        $this->createInvoice(102, 'product', 80, ['uid' => 9, 'status' => 'Refunded']);
        $repeat = $this->createInvoice(103, 'product', 80, ['uid' => 9]);
        $this->addItems(103, ['host' => 60, 'setup' => 25, 'promo' => -5], 42);

        $summary = dealCommissionaff([$first, $repeat], [], self::REFERRER);
        $detail = dealCommissionaffs([$first, $repeat], [], self::REFERRER);

        $this->assertSame(['product', 'product2'], array_column($detail, 'type'));
        $this->assertSame([10.0, 4.0], array_column($detail, 'commission'));
        $this->assertSame(array_column($detail, 'commission'), array_column($summary, 'commission'));
        $this->assertSame([12.5, 5.0], array_map('floatval', array_column($detail, 'commission_bates')));
        $this->assertSame(['产品' => '7.50', '初装' => '3.13', '优惠码' => '-0.63'], array_column($detail[0]['child'], 'commission', 'type'));
        $this->assertSame(['产品' => '3.00', '初装' => '1.25', '优惠码' => '-0.25'], array_column($detail[1]['child'], 'commission', 'type'));
    }

    public function test_referrer_overrides_use_the_same_rate_for_invoice_and_detail(): void
    {
        DB::table('affiliates_user_setting')->where('uid', self::REFERRER)->update([
            'affiliate_enabled' => 1, 'affiliate_type' => 1, 'affiliate_bates' => 9,
            'affiliate_is_renew' => 1, 'affiliate_renew_type' => 2, 'affiliate_renew' => 2,
            'affiliate_is_reorder' => 1, 'affiliate_reorder_type' => 2, 'affiliate_reorder' => 30,
        ]);
        $first = $this->createInvoice(101, 'product', 80);
        $repeat = $this->createInvoice(102, 'product', 80);
        foreach ([101, 102] as $invoiceId) {
            $this->addItems($invoiceId, ['host' => 60, 'setup' => 25, 'promo' => -5]);
        }

        $summary = dealCommissionaff([$first, $repeat], [], self::REFERRER);
        $detail = dealCommissionaffs([$first, $repeat], [], self::REFERRER);

        $this->assertSame(['product', 'product2'], array_column($detail, 'type'));
        $this->assertSame([9.0, 24.0], array_column($detail, 'commission'));
        $this->assertSame(array_column($detail, 'commission'), array_column($summary, 'commission'));
        $this->assertSame(['产品' => '9.00', '初装' => '0.00', 'promo' => '0.00'], array_column($detail[0]['child'], 'commission', 'type'));
        $this->assertSame(['产品' => '18.00', '初装' => '7.50', 'promo' => '-1.50'], array_column($detail[1]['child'], 'commission', 'type'));
    }

    public static function projections(): array
    {
        return ['summary' => ['dealCommissionaff'], 'with invoice items' => ['dealCommissionaffs']];
    }

    #[DataProvider('projections')]
    public function test_pending_refunds_reduce_only_the_matching_rows_and_are_capped(string $project): void
    {
        DB::table('affiliates_user_setting')->where('uid', self::REFERRER)->update([
            'affiliate_is_renew' => 1, 'affiliate_renew' => 20,
        ]);
        $first = $this->createInvoice(101, 'renew', 100);
        $second = $this->createInvoice(102, 'renew', 50);
        DB::table('accounts')->insert([
            ['invoice_id' => 101, 'amount_out' => 40, 'refund' => 1],
            ['invoice_id' => 102, 'amount_out' => 60, 'refund' => 1],
            ['invoice_id' => 101, 'amount_out' => 30, 'refund' => 0],
        ]);
        DB::table('credit')->insert([
            ['uid' => self::BUYER, 'relid' => 101, 'amount' => -5, 'description' => 'Credit Removed from Invoice #101'],
            ['uid' => self::BUYER, 'relid' => 101, 'amount' => 15, 'description' => 'Manual credit adjustment'],
        ]);

        $rows = $project([$first, $second], [], self::REFERRER);

        $this->assertSame([101, 102], array_column($rows, 'invoiceid'));
        $this->assertSame([11.0, 0.0], array_map('floatval', array_column($rows, 'commission')));
        $this->assertSame([9.0, 10.0], array_map('floatval', array_column($rows, 'refounds')));
        $this->assertSame([0, 0, 0], DB::table('accounts')->orderBy('id')->pluck('aff_refund')->all());
        $this->assertSame([0, 0], DB::table('credit')->orderBy('id')->pluck('aff_refund')->all());
    }

    #[DataProvider('projections')]
    public function test_approved_snapshots_project_unprocessed_refunds_without_mutating_the_ledgers_or_balances(string $project): void
    {
        DB::table('affiliates_user_setting')->where('uid', self::REFERRER)->update([
            'affiliate_is_renew' => 1, 'affiliate_renew' => 99,
        ]);
        $first = $this->createInvoice(101, 'renew', 100, [
            'is_aff' => 1, 'aff_commission' => 40, 'aff_commmission_bates' => 10, 'aff_commmission_bates_type' => 2,
        ]);
        $second = $this->createInvoice(102, 'renew', 100, [
            'is_aff' => 1, 'aff_commission' => 25, 'aff_commmission_bates' => 20, 'aff_commmission_bates_type' => 2,
        ]);
        DB::table('invoice_items')->insert([
            'invoice_id' => 102, 'rel_id' => 41, 'type' => 'renew', 'amount' => 100,
            'is_aff' => 1, 'aff_commission' => 32, 'aff_commmission_bates' => 19, 'aff_commmission_bates_type' => 2,
        ]);
        DB::table('accounts')->insert([
            ['invoice_id' => 102, 'amount_out' => 15, 'refund' => 1, 'aff_refund' => 1],
            ['invoice_id' => 102, 'amount_out' => 20, 'refund' => 1, 'aff_refund' => 0],
        ]);
        DB::table('credit')->insert([
            'uid' => self::BUYER, 'relid' => 102, 'amount' => -5, 'description' => 'Credit Removed from Invoice #102',
        ]);

        $rows = $project([$first, $second], [], self::REFERRER);

        $this->assertSame(['60.00', '100.00'], DB::table('affiliates')->orderBy('id')->pluck('balance')->all());
        $this->assertSame(['40.00', '25.00'], DB::table('invoices')->orderBy('id')->pluck('aff_commission')->all());
        $this->assertSame([1, 0], DB::table('accounts')->orderBy('id')->pluck('aff_refund')->all());
        $this->assertSame([0], DB::table('credit')->pluck('aff_refund')->all());
        $this->assertSame([101, 102], array_column($rows, 'invoiceid'));
        $this->assertSame([40.0, 20.0], array_map('floatval', array_column($rows, 'commission')));
        $this->assertSame([40.0, 20.0], array_map('floatval', array_column($rows, 'aff_commission')));
        $this->assertSame([10.0, 20.0], array_map('floatval', array_column($rows, 'commission_bates')));
        $this->assertArrayNotHasKey('refounds', $rows[0]);
        $this->assertSame('金额-40.00,佣金-8.00', $rows[1]['refound']);
        if ($project === 'dealCommissionaffs') {
            $this->assertSame('32.00', $rows[1]['child'][0]['commission']);
            $this->assertSame(19.0, (float) $rows[1]['child'][0]['commission_bates']);
            $this->assertSame(2, (int) $rows[1]['child'][0]['commission_bates_type']);
        }
        $this->assertSame($rows, $project([$first, $second], [], self::REFERRER));
    }

    private function createInvoice(int $id, string $type, float $subtotal, array $overrides = []): array
    {
        $invoice = array_replace([
            'id' => $id, 'uid' => self::BUYER, 'status' => 'Paid', 'create_time' => $id * 100,
            'type' => $type, 'subtotal' => $subtotal, 'is_aff' => 0, 'aff_commission' => 0,
            'aff_commmission_bates' => 0, 'aff_commmission_bates_type' => 0,
        ], $overrides);
        DB::table('invoices')->insert($invoice);

        $orderId = null;
        if ($type === 'product') {
            $orderId = $id + 100;
            DB::table('orders')->insert([
                'id' => $orderId, 'uid' => $invoice['uid'], 'invoiceid' => $id, 'create_time' => $invoice['create_time'],
            ]);
        }

        return array_replace($invoice, ['invoiceid' => $id, 'id' => $orderId]);
    }

    private function addItems(int $invoiceId, array $items, int $hostId = 41): void
    {
        foreach ($items as $type => $amount) {
            DB::table('invoice_items')->insert([
                'invoice_id' => $invoiceId, 'rel_id' => $hostId, 'type' => $type, 'amount' => $amount,
            ]);
        }
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->string('value');
        });
        foreach (['affiliates_user_setting' => 'uid', 'affiliates_products_setting' => 'pid'] as $name => $key) {
            Schema::create($name, function (Blueprint $table) use ($key): void {
                $table->id();
                $table->integer($key);
                foreach (['enabled', 'is_renew', 'is_reorder'] as $field) {
                    $table->integer('affiliate_'.$field)->default(0);
                }
                foreach (['type', 'renew_type', 'reorder_type'] as $field) {
                    $table->integer('affiliate_'.$field)->default(2);
                }
                foreach (['bates', 'renew', 'reorder'] as $field) {
                    $table->decimal('affiliate_'.$field, 12, 2)->default(0);
                }
            });
        }
        Schema::create('clients', fn (Blueprint $table) => $table->id());
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('productid');
            $table->string('domain');
            $table->string('domainstatus');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('invoiceid');
            $table->integer('create_time');
        });
        foreach (['invoices', 'invoice_items'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->integer('uid')->default(0);
                $table->string('type');
                $table->integer('is_aff')->default(0);
                $table->integer('aff_sure_time')->default(0);
                $table->decimal('aff_commission', 12, 2)->default(0);
                $table->decimal('aff_commmission_bates', 12, 2)->default(0);
                $table->integer('aff_commmission_bates_type')->default(0);
                if ($name === 'invoices') {
                    $table->string('status');
                    $table->integer('create_time');
                    $table->decimal('subtotal', 12, 2);
                } else {
                    $table->integer('invoice_id');
                    $table->integer('rel_id');
                    $table->decimal('amount', 12, 2);
                }
            });
        }
        Schema::create('affiliates', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->decimal('balance', 12, 2);
            $table->integer('updated_time')->default(0);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->decimal('amount_out', 12, 2);
            $table->integer('refund');
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('relid');
            $table->decimal('amount', 12, 2);
            $table->string('description');
            $table->integer('aff_refund')->default(0);
        });
    }
}
