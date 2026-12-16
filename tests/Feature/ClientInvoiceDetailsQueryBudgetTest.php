<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientInvoiceDetailsQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'invoices', 'invoice_items',
            'host', 'products', 'accounts', 'credit', 'customfields', 'customfieldsvalues', 'menu_active', 'menus', 'nav',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'invoice-query-fixture'],
            ['setting' => 'company_name', 'value' => 'Fixture billing company'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Invoice owner', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '¥', 'suffix' => '元']);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'One product', 'type' => 'other'],
            ['id' => 22, 'name' => 'Second product', 'type' => 'other'],
            ['id' => 33, 'name' => 'No navigation product', 'type' => 'other'],
        ]);
        DB::table('invoices')->insert([
            ['id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'payment' => 'bank', 'subtotal' => '100.17', 'total' => '90.03', 'credit' => '10.14'],
            ['id' => 102, 'uid' => 8, 'status' => 'Paid', 'type' => 'product', 'payment' => 'bank', 'subtotal' => '50.00', 'total' => '50.00', 'credit' => '0.00'],
        ]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([
            ['id' => 10, 'nav_type' => 0, 'relid' => '', 'son' => [
                ['id' => 19, 'nav_type' => 2, 'relid' => '11', 'order' => 99],
                ['id' => 18, 'nav_type' => 2, 'relid' => '11,22', 'order' => 1],
            ]],
        ], JSON_THROW_ON_ERROR)]);
        DB::table('nav')->insert([
            ['id' => 10, 'nav_type' => 0, 'url' => '', 'plugin' => ''],
            ['id' => 19, 'nav_type' => 2, 'url' => 'service?groupid=19', 'plugin' => ''],
            ['id' => 18, 'nav_type' => 2, 'url' => 'service?groupid=18', 'plugin' => ''],
        ]);
        $this->withoutExceptionHandling();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public static function sizes(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            yield $size.' hosts sharing one product' => [$size, false];
            yield $size.' hosts with distinct products' => [$size, true];
        }
    }

    #[DataProvider('sizes')]
    public function test_queries_stay_fixed_for_1_20_100_host_items_and_distinct_products(int $size, bool $distinctProducts): void
    {
        $products = $hosts = $items = $fields = $values = [];
        foreach (range(1, $size) as $id) {
            $productId = $distinctProducts ? 100 + $id : 11;
            $fieldId = $distinctProducts ? 1000 + $id : 41;
            if ($distinctProducts) {
                $products[] = ['id' => $productId, 'name' => 'Product '.$id, 'type' => 'other'];
                $fields[] = ['id' => $fieldId, 'type' => 'product', 'relid' => $productId, 'fieldname' => 'Field', 'showorder' => 1];
            }
            $hosts[] = ['id' => $id, 'uid' => 7, 'productid' => $productId, 'domain' => 'node-'.$id, 'dedicatedip' => '192.0.2.1'];
            $items[] = ['invoice_id' => 101, 'uid' => 7, 'rel_id' => $id, 'type' => 'host', 'description' => 'Product (period)', 'amount' => '0.17'];
            $values[] = ['fieldid' => $fieldId, 'relid' => $id, 'value' => 'Value '.$id];
        }
        if ($distinctProducts) {
            DB::table('products')->insert($products);
            DB::table('menus')->where('id', 1)->update(['nav_list' => json_encode([
                ['id' => 19, 'nav_type' => 2, 'relid' => implode(',', range(101, 100 + $size)), 'order' => 99],
                ['id' => 18, 'nav_type' => 2, 'relid' => implode(',', range(101, 100 + $size)), 'order' => 1],
            ], JSON_THROW_ON_ERROR)]);
        } else {
            $fields[] = ['id' => 41, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Field', 'showorder' => 1];
        }
        DB::table('host')->insert($hosts);
        DB::table('invoice_items')->insert($items);
        DB::table('customfields')->insert($fields);
        DB::table('customfieldsvalues')->insert($values);
        [$response, $cold] = $this->measure();
        $rows = $response['data']['invoice_items'];
        $this->assertCount($size, $rows);
        $this->assertSame(range($size, 1), array_column($rows, 'hid'));
        $this->assertSame(array_fill(0, $size, 19), array_column($rows, 'groupid'));
        $this->assertSame('Product -node-'.$size.'(192.0.2.1)(period)' . "\nField=Value ".$size, $rows[0]['description']);
        // Cold driver discovery reads schema readiness and the shared lifecycle registry once.
        $this->assertCount(20, $cold, implode("\n", array_column($cold, 'query')));
        $this->assertCount(1, $this->reads($cold, 'driver_lifecycles'));
        foreach (['host', 'nav', 'customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(1, $this->reads($cold, $table), $table);
        }
        foreach ($cold as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(?:insert|update|delete|replace)\b/i', $query['query']);
        }
        [$hotResponse, $hot] = $this->measure(false);
        $this->assertSame($response, $hotResponse);
        $this->assertCount(0, $this->reads($hot, 'nav'));
        $this->assertCount(0, $this->reads($hot, 'driver_lifecycles'));
        $this->assertCount(12, $hot, implode("\n", array_column($hot, 'query')));
        if ($size <= 20) {
            $this->assertLegacyResponseMatches($response);
        }
    }

    public function test_projection_preserves_mixed_types_descriptions_fields_and_first_matching_navigation(): void
    {
        DB::table('host')->insert([
            ['id' => 1, 'uid' => 7, 'productid' => 11, 'domain' => 'alpha', 'dedicatedip' => '192.0.2.1'],
            ['id' => 2, 'uid' => 7, 'productid' => 22, 'domain' => 'beta', 'dedicatedip' => ''],
            ['id' => 3, 'uid' => 7, 'productid' => 33, 'domain' => 'gamma', 'dedicatedip' => '192.0.2.3'],
        ]);
        Schema::table('customfieldsvalues', static fn (Blueprint $table) => $table->text('value')->nullable()->change());
        DB::table('customfields')->insert([
            ['id' => 41, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Zero', 'showorder' => 1, 'adminonly' => 1, 'showinvoice' => 0],
            ['id' => 42, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Hidden', 'showorder' => 0, 'adminonly' => 0, 'showinvoice' => 1],
            ['id' => 43, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Missing', 'showorder' => 1, 'adminonly' => 0, 'showinvoice' => 1],
            ['id' => 44, 'type' => 'product', 'relid' => 22, 'fieldname' => 'Second', 'showorder' => 1, 'adminonly' => 0, 'showinvoice' => 1],
            ['id' => 45, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Null', 'showorder' => 1, 'adminonly' => 0, 'showinvoice' => 1],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['id' => 1, 'fieldid' => 41, 'relid' => 1, 'value' => '0'],
            ['id' => 2, 'fieldid' => 41, 'relid' => 1, 'value' => 'Later duplicate must not win'],
            ['id' => 3, 'fieldid' => 41, 'relid' => 2, 'value' => 'Other host value'],
            ['id' => 4, 'fieldid' => 44, 'relid' => 2, 'value' => 'B'],
            ['id' => 5, 'fieldid' => 44, 'relid' => 1, 'value' => 'Wrong product value'],
            ['id' => 6, 'fieldid' => 45, 'relid' => 1, 'value' => null],
        ]);
        $lines = [
            ['id' => 1, 'rel_id' => 1, 'type' => 'host', 'description' => "Original (period)\nPreserved line", 'description2' => 'Override (custom)'],
            ['id' => 2, 'rel_id' => 1, 'type' => 'renew', 'description' => "Renew (raw)\nPreserved line", 'description2' => 'Do not use'],
            ['id' => 3, 'rel_id' => 1, 'type' => 'upgrade', 'description' => 'Upgrade (raw)', 'description2' => 'Do not use'],
            ['id' => 4, 'rel_id' => 2, 'type' => 'host', 'description' => 'Beta custom', 'description2' => ''],
            ['id' => 5, 'rel_id' => 3, 'type' => 'host', 'description' => 'Gamma', 'description2' => ''],
            ['id' => 6, 'rel_id' => 999, 'type' => 'host', 'description' => 'Deleted original', 'description2' => 'Deleted override'],
            ['id' => 7, 'rel_id' => 0, 'type' => 'host', 'description' => 'No relation', 'description2' => '0'],
            ['id' => 8, 'rel_id' => 1, 'type' => 'host', 'description' => 'Zero override', 'description2' => '0'],
        ];
        foreach ($lines as $line) {
            DB::table('invoice_items')->insert($line + ['invoice_id' => 101, 'uid' => 7, 'amount' => '1.25']);
        }
        [$response, $queries] = $this->measure();
        $this->assertLegacyResponseMatches($response);
        $rows = $response['data']['invoice_items'];
        $this->assertCount(8, $rows);
        $byType = collect($rows)->groupBy('type');
        $this->assertSame("Renew (raw)\nPreserved line", $byType['renew'][0]['description']);
        $this->assertSame('Upgrade (raw)', $byType['upgrade'][0]['description']);
        $this->assertSame(19, $byType['renew'][0]['groupid']);
        $descriptions = array_column($rows, 'description');
        $this->assertContains("Override -alpha(192.0.2.1)(custom)\nZero=0\nMissing=\nNull=", $descriptions);
        $this->assertContains("Zero override-alpha(192.0.2.1)\nZero=0\nMissing=\nNull=", $descriptions);
        $this->assertContains("Beta custom-beta\nSecond=B", $descriptions);
        $this->assertContains("Gamma-gamma(192.0.2.3)\n", $descriptions);
        $this->assertContains("Deleted override\n", $descriptions);
        $this->assertContains("No relation\n", $descriptions);
        $this->assertStringNotContainsString('Hidden=', json_encode($response, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Wrong product value', json_encode($response, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Later duplicate', json_encode($response, JSON_THROW_ON_ERROR));
        foreach ($rows as $row) {
            $this->assertSame(match ($row['hid']) { 1 => 19, 2 => 18, default => 1 }, $row['groupid']);
        }
        foreach (['host', 'customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(1, $this->reads($queries, $table));
        }
    }

    public function test_rows_without_navigation_or_custom_fields_keep_legacy_fallbacks_without_empty_in_queries(): void
    {
        DB::table('menu_active')->delete();
        DB::table('host')->insert(['id' => 1, 'uid' => 7, 'productid' => 11, 'domain' => 'simple', 'dedicatedip' => '']);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'uid' => 7, 'rel_id' => 1, 'type' => 'host', 'description' => 'Simple']);
        [$response, $queries] = $this->measure();
        $this->assertSame("Simple-simple\n", $response['data']['invoice_items'][0]['description']);
        $this->assertSame(1, $response['data']['invoice_items'][0]['groupid']);
        $this->assertLegacyResponseMatches($response);
        $this->assertCount(0, $this->reads($queries, 'nav'));
        $this->assertCount(0, $this->reads($queries, 'customfieldsvalues'));
        DB::table('invoice_items')->delete();
        [$empty, $queries] = $this->measure();
        $this->assertSame([], $empty['data']['invoice_items']);
        $this->assertLegacyResponseMatches($empty);
        $this->assertCount(0, $this->reads($queries, 'host'));
        $this->assertCount(0, $this->reads($queries, 'customfields'));
    }

    public function test_real_authentication_and_owner_filters_block_input_uid_and_cross_customer_invoice_items(): void
    {
        DB::table('contacts')->insert(['id' => 40, 'uid' => 7, 'username' => 'Contact', 'status' => 1, 'permissions' => 'invoices']);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 101, 'uid' => 7, 'type' => 'other', 'description' => 'Owner line'],
            ['invoice_id' => 101, 'uid' => 8, 'type' => 'other', 'description' => 'Wrong owner line'],
            ['invoice_id' => 102, 'uid' => 8, 'type' => 'other', 'description' => 'Private other invoice'],
        ]);
        $this->getJson('/get_invoices_detail?id=101&uid=7')->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');
        $other = ['Authorization' => 'Bearer '.createJwt(['id' => 8, 'username' => 'Other owner'])];
        $this->getJson('/get_invoices_detail?id=101&uid=7', $other)->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $contact = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'contactid' => 40, 'username' => 'Contact'])];
        $this->getJson('/get_invoices_detail?id=102&uid=8', $contact)->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->getJson('/get_invoices_detail?id=101', $contact)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data.invoice_items')->assertJsonPath('data.invoice_items.0.description', 'Owner line');
        foreach (['delete_time', 'is_delete'] as $field) {
            DB::table('invoices')->where('id', 101)->update([$field => 1]);
            $this->getJson('/get_invoices_detail?id=101', $this->headers())->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
            DB::table('invoices')->where('id', 101)->update([$field => 0]);
        }
    }

    public static function paymentStates(): iterable
    {
        yield 'paid balance' => ['Paid', 0];
        yield 'refunded balance' => ['Refunded', 0];
        yield 'paid credit limit' => ['Paid', 1];
        yield 'unpaid credit limit' => ['Unpaid', 1];
    }

    #[DataProvider('paymentStates')]
    public function test_financial_status_amount_types_and_receipt_sets_are_unchanged(string $status, int $creditLimit): void
    {
        DB::table('invoices')->where('id', 101)->update(['status' => $status, 'use_credit_limit' => $creditLimit]);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'uid' => 7, 'type' => 'other', 'description' => 'Manual line', 'amount' => '100.17']);
        DB::table('accounts')->insert([
            ['id' => 1, 'invoice_id' => 101, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '90.03', 'amount_out' => '0.00', 'fees' => '0.17', 'pay_time' => 100, 'delete_time' => 0],
            ['id' => 2, 'invoice_id' => 101, 'uid' => 7, 'gateway' => 'unknown', 'amount_in' => '0.00', 'amount_out' => '1.11', 'fees' => '0.00', 'pay_time' => 200, 'delete_time' => 0],
            ['id' => 3, 'invoice_id' => 101, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '999.00', 'amount_out' => '0.00', 'fees' => '0.00', 'pay_time' => 300, 'delete_time' => 1],
        ]);
        DB::table('credit')->insert([
            ['id' => 1, 'uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => '10.14', 'create_time' => 150],
            ['id' => 2, 'uid' => 7, 'relid' => 101, 'description' => 'Credit Removed from Invoice #101', 'amount' => '-1.11', 'create_time' => 250],
            ['id' => 3, 'uid' => 7, 'relid' => 102, 'description' => 'Credit Applied to Invoice #102', 'amount' => '999.00', 'create_time' => 350],
        ]);
        $before = DB::table('invoices')->where('id', 101)->first();
        [$response] = $this->measure();
        $this->assertLegacyResponseMatches($response);
        $detail = $response['data']['detail'];
        $this->assertSame($status, $detail['status']);
        $this->assertSame('100.17', $detail['subtotal']);
        $this->assertSame('90.03', $detail['total']);
        $this->assertSame('10.14', $detail['credit']);
        $this->assertSame('Bank', $detail['payment_zh']);
        $this->assertSame($creditLimit, $detail['use_credit_limit']);
        $receipts = $response['data']['accounts'];
        $this->assertSame('90.03', $receipts[0]['amount_in']);
        $this->assertSame('1.11', $receipts[1]['amount_out']);
        $this->assertSame('Bank', $receipts[0]['gateway']);
        $this->assertSame('unknown', $receipts[1]['gateway']);
        $this->assertSame('余额支付', $receipts[2]['gateway']);
        $this->assertSame('已移除余额', $receipts[3]['gateway']);
        $this->assertCount($creditLimit && in_array($status, ['Paid', 'Refunded']) ? 5 : 4, $receipts);
        $this->assertEquals($before, DB::table('invoices')->where('id', 101)->first());
    }

    private function assertLegacyResponseMatches(array $response): void
    {
        // Use the same authenticated request and database, but the frozen pre-optimization method.
        $this->assertSame(7, (int) request()->attributes->get('uid'));
        $legacy = new LegacyClientInvoiceDetailsFixture(new \think\Request());
        $expected = json_decode($legacy->getInvoicesDetail()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $expected['data']['detail'] += ['refunded_amount' => '0.00', 'partially_refunded' => false];
        $this->assertSame($expected, $response);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Invoice owner'])];
    }

    private function measure(bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        $headers = $this->headers();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->getJson('/get_invoices_detail?id=101', $headers)->assertOk()->assertJsonPath('status', 200)->json();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        return [$response, $queries];
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            preg_match('/^select\b.*?\bfrom\s+[`"]shd_'.preg_quote($table, '/').'[`"](?:\s|$)/is', $query['query']) === 1));
    }
}

/** Frozen getInvoicesDetail() from 7291d53dd91dcb93e58f8c41ce13af581e3cd107; parity oracle only. */
final class LegacyClientInvoiceDetailsFixture
{
    public function __construct(private readonly mixed $request) {}

	public function getInvoicesDetail()
	{
		$items = config("invoice_type");
		$uid = request()->uid;
		$params = $this->request->param();
		$id = intval($params["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$tmp = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $id)->where("delete_time", 0)->where("is_delete", 0)->find();
		if (empty($tmp)) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$detail = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("b.username,b.companyname,a.status,a.status as status_zh,a.paid_time,a.payment,a.payment as payment_zh,a.subtotal,a.total,a.credit,a.id,a.url,b.phonenumber,a.create_time,a.use_credit_limit")->leftJoin("clients b", "a.uid = b.id")->where("a.id", $id)->where("a.uid", $uid)->withAttr("status_zh", function ($value, $data) use($invoice_payment_status) {
			return ($invoice_payment_status[$data["status"]] ?? "") ?: "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $data["payment"]) {
					return $v["title"];
				}
				if ($data["subtotal"] == $data["credit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "余额支付";
				}
				if (1 == $data["use_credit_limit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "信用额支付";
				}
			}
			return "";
		})->withAttr("credit", function ($value, $data) {
			return bcsub($data["subtotal"], $data["total"], 2);
		})->find();
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("type,description,description2,amount,type as type_zh,rel_id")->where("invoice_id", $id)->where("uid", $uid)->withAttr("type_zh", function ($value, $data) use($items) {
			return ($items[$data["type"]] ?? "") ?: "";
		})->order("rel_id", "desc")->select()->toArray();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_out,a.fees")->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($value == $v["name"]) {
					return $v["title"];
				}
			}
			return $value;
		})->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
		$credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->field("id,create_time as pay_time,amount as amount_in,description as gateway")->withAttr("gateway", function ($value) use($id) {
			if ($value == "Credit Applied to Invoice #{$id}") {
				return lang("余额支付");
			}
			if ($value == "Credit Removed from Invoice #{$id}") {
				return lang("已移除余额");
			}
			if ($value == "Credit Applied to Renew Invoice #{$id}") {
				return lang("余额支付");
			}
		})->where("description", "like", "%Credit Applied to Invoice #{$id}")->whereOr("description", "like", "%Credit Removed from Invoice #{$id}")->whereOr("description", "like", "%Credit Applied to Renew Invoice #{$id}")->select()->toArray();
		foreach ($credit_log_uses as $k => $v) {
			$v["id"] = "";
			$v["trans_id"] = "";
			$v["fees"] = "";
			array_push($accounts, $v);
		}
		if (1 == $detail["use_credit_limit"] && ($detail["status"] == "Paid" || $detail["status"] == "Refunded")) {
			$credit_limit["id"] = "";
			$credit_limit["trans_id"] = "";
			$credit_limit["fees"] = "";
			$credit_limit["amount_in"] = $detail["subtotal"];
			$credit_limit["gateway"] = "信用额支付";
			$credit_limit["pay_time"] = $detail["paid_time"];
			array_push($accounts, $credit_limit);
		}
		foreach ($invoice_items as &$invoice_item) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.groupid,a.productid")->leftJoin("products b", "a.productid = b.id")->where("a.id", $invoice_item["rel_id"])->find();
			$nav_val = (new \app\common\logic\Menu())->proGetNavId($host["productid"] ?? null);
			$invoice_item["groupid"] = ($nav_val["id"] ?? null) ?: 1;
			$invoice_item["hid"] = ($host["id"] ?? null) ?: 0;
			if ($invoice_item["type"] == "host") {
				$customfields = $host ? \App\Support\ThinkDbBridge::name("customfields")->where(["relid" => $host["productid"], "type" => "product"])->select()->toArray() : [];
				$tmp_arr = [];
				if (!empty($customfields[0])) {
					foreach ($customfields as $v) {
						if ($v["showorder"]) {
							$customfieldsvalues = \App\Support\ThinkDbBridge::name("customfieldsvalues")->where([["fieldid", "=", $v["id"]], ["relid", "=", $host["id"]]])->value("value");
							$tmp_arr[] = "{$v["fieldname"]}={$customfieldsvalues}";
						}
					}
				}
				if (!empty($invoice_item["description2"])) {
					$invoice_item["description"] = $invoice_item["description2"] . "\n" . implode("\n", $tmp_arr);
				} else {
					$invoice_item["description"] .= "\n" . implode("\n", $tmp_arr);
				}
			}
		}
		if ($invoice_items) {
			$host_ids_arr = array_filter($invoice_items, function ($v) {
				return $v["type"] == "host" ? true : false;
			});
			if ($host_ids_arr) {
				$host_ids = array_filter(array_column($host_ids_arr, "rel_id", "id"));
				$host_data = \App\Support\ThinkDbBridge::name("host")->whereIn("id", $host_ids)->select()->toArray();
				if ($host_data) {
					$host_data = array_column($host_data, null, "id");
					foreach ($invoice_items as $key => $m) {
						if ($m["type"] == "host" && isset($host_data[$m["rel_id"]])) {
							$new_des = explode("\n", $m["description"]);
							$new_des_0 = explode("(", $new_des[0]);
							$new_des[0] = $new_des_0[0] . "-" . $host_data[$m["rel_id"]]["domain"];
							$new_des[0] .= $host_data[$m["rel_id"]]["dedicatedip"] ? "(" . $host_data[$m["rel_id"]]["dedicatedip"] . ")" : "";
							if (!empty($new_des_0[1])) {
								$new_des[0] .= "(" . $new_des_0[1];
							}
							$new_des = implode("\n", $new_des);
							$invoice_items[$key]["description"] = $new_des;
						}
					}
				}
			}
		}
		$client_currency = getUserCurrency($uid);
		$data = ["payee" => configuration("company_name"), "detail" => $detail, "invoice_items" => $invoice_items, "currency" => $client_currency, "accounts" => $accounts ?? []];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
