<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CreditLimitController;
use App\Http\LegacyRequest;
use App\Services\Billing\Home\CreditStatementDetails;
use App\Services\Billing\Home\CreditStatements;
use App\Services\Clients\Admin\CreditInvoiceQueries;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CreditStatementQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'invoices', 'invoice_items',
            'host', 'products', 'accounts', 'credit', 'customfields', 'customfieldsvalues', 'user',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'credit-query-budget'],
            ['setting' => 'company_name', 'value' => 'Statement Cloud'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other customer', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '¥', 'suffix' => '元']);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Product', 'type' => 'other', 'groupid' => 9]);
        DB::table('invoices')->insert(['id' => 201, 'uid' => 7, 'status' => 'Paid', 'type' => 'credit_limit',
            'subtotal' => '100.17', 'total' => '90.03', 'payment' => 'bank']);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public static function sizes(): array
    {
        return [[1], [20], [100]];
    }

    #[DataProvider('sizes')]
    public function test_item_queries_do_not_grow_with_statement_size(int $size): void
    {
        $this->child(101);
        DB::table('customfields')->insert(['id' => 41, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Field', 'showorder' => 1]);
        foreach (range(1, $size) as $id) {
            DB::table('host')->insert(['id' => $id, 'uid' => 7, 'productid' => 11]);
            DB::table('invoice_items')->insert(['invoice_id' => 101, 'uid' => 7, 'rel_id' => $id,
                'type' => 'host', 'description' => 'Original', 'description2' => 'Override', 'amount' => '0.17']);
            DB::table('customfieldsvalues')->insert(['fieldid' => 41, 'relid' => $id, 'value' => 'Value '.$id]);
        }
        [$data, $queries] = $this->measure('/credit_limit/user_invoice_detail?id=201&limit=100');
        $items = $data['invoices'][0]['invoice_items'];
        $this->assertCount($size, $items);
        $this->assertSame(range($size, 1), array_column($items, 'hid'));
        $this->assertSame("Override\nField=Value ".$size, $items[0]['description']);
        $this->assertSame('0.17', $items[0]['amount']);
        $this->assertSame(9, $items[0]['groupid']);
        // Cold driver discovery adds one schema check and one shared lifecycle read at every size.
        $this->assertCount(16, $queries);
        $this->assertCount(1, $this->reads($queries, 'driver_lifecycles'));
        foreach (['host', 'customfields', 'customfieldsvalues', 'invoice_items', 'accounts', 'credit'] as $table) {
            $this->assertCount(1, $this->reads($queries, $table), $table);
        }
    }

    #[DataProvider('sizes')]
    public function test_child_queries_are_batched_and_pagination_limits_related_reads(int $size): void
    {
        DB::table('host')->insert(['id' => 1, 'uid' => 7, 'productid' => 11]);
        foreach (range(1, $size) as $id) {
            $this->child(1000 + $id);
            DB::table('invoice_items')->insert(['invoice_id' => 1000 + $id, 'uid' => 7, 'rel_id' => 1, 'type' => 'host']);
            DB::table('accounts')->insert(['invoice_id' => 1000 + $id, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '1.25']);
            DB::table('credit')->insert(['uid' => 7, 'relid' => 0, 'description' => 'Credit Applied to Invoice #'.(1000 + $id), 'amount' => '-0.25']);
        }
        [$data, $queries] = $this->measure('/credit_limit/user_invoice_detail?id=201&limit=100&sort=asc');
        $this->assertCount($size, $data['invoices']);
        $this->assertSame(range(1001, 1000 + $size), array_column($data['invoices'], 'id'));
        $this->assertSame($size, $data['count']);
        $this->assertSame(1, $data['page']);
        foreach ($data['invoices'] as $invoice) {
            $this->assertCount(1, $invoice['invoice_items']);
            $this->assertCount(2, $invoice['accounts']);
            $this->assertSame('Bank', $invoice['accounts'][0]['gateway']);
            $this->assertSame('-0.25', $invoice['accounts'][1]['amount_in']);
        }
        // The same two driver metadata reads are shared across all statement children.
        $this->assertCount(15, $queries);
        $this->assertCount(1, $this->reads($queries, 'driver_lifecycles'));
        foreach (['invoice_items', 'accounts', 'credit'] as $table) {
            $this->assertCount(1, $this->reads($queries, $table), $table);
        }
        [$page, $pageQueries] = $this->measure('/credit_limit/user_invoice_detail?id=201&limit=1&page='.$size.'&sort=asc');
        $this->assertSame([1000 + $size], array_column($page['invoices'], 'id'));
        $this->assertSame($size, $page['count']);
        $this->assertCount(1, $this->reads($pageQueries, 'driver_lifecycles'));
        foreach (['invoice_items', 'accounts', 'credit'] as $table) {
            $sql = $this->reads($pageQueries, $table)[0]['query'];
            $this->assertStringContainsString('in ('.(1000 + $size).')', $sql);
        }
    }

    public function test_pagination_is_stable_with_equal_sort_values_and_empty_pages(): void
    {
        foreach (range(101, 112) as $id) {
            $this->child($id);
        }
        [$first] = $this->measure('/credit_limit/user_invoice_detail?id=201&order=subtotal&sort=asc&limit=5');
        [$second] = $this->measure('/credit_limit/user_invoice_detail?id=201&order=subtotal&sort=asc&limit=5&page=2');
        $this->assertSame([101, 102, 103, 104, 105], array_column($first['invoices'], 'id'));
        $this->assertSame([106, 107, 108, 109, 110], array_column($second['invoices'], 'id'));
        [$empty, $queries] = $this->measure('/credit_limit/user_invoice_detail?id=201&page=99&limit=5');
        $this->assertSame([], $empty['invoices']);
        $this->assertSame(12, $empty['count']);
        $this->assertCount(0, $this->reads($queries, 'invoice_items'));
    }

    public function test_statement_requires_authentication_ownership_and_invoice_permission(): void
    {
        $this->child(101);
        DB::table('invoices')->insert(['id' => 102, 'invoice_id' => 201, 'uid' => 8, 'status' => 'Paid', 'type' => 'product']);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 101, 'uid' => 7, 'description' => 'Owned item'],
            ['invoice_id' => 101, 'uid' => 8, 'description' => 'Foreign item'],
        ]);
        $this->getJson('/credit_limit/user_invoice_detail?id=201&uid=8')->assertJsonPath('status', 405);
        [$data] = $this->measure('/credit_limit/user_invoice_detail?id=201&uid=8');
        $this->assertSame([101], array_column($data['invoices'], 'id'));
        $this->assertSame(['Owned item'], array_column($data['invoices'][0]['invoice_items'], 'description'));
        $this->getJson('/credit_limit/user_invoice_detail?id=201', $this->authorization(8))->assertJsonPath('status', 400);
        DB::table('contacts')->insert(['id' => 40, 'uid' => 7, 'status' => 1, 'username' => 'Contact', 'permissions' => 'profile']);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'username' => 'Billing', 'permissions' => 'invoices']);
        $contact = static fn (int $id) => ['Authorization' => 'Bearer '.createJwt([
            'id' => 7, 'username' => 'Owner', 'contactid' => $id,
        ])];
        $this->getJson('/credit_limit/user_invoice_detail?id=201', $contact(40))
            ->assertJsonPath('status', 403)->assertJsonMissingPath('data');
        $this->getJson('/credit_limit/user_invoice_detail?id=201', $contact(41))
            ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.invoices')->assertJsonPath('data.invoices.0.id', 101);
    }

    public function test_projection_preserves_historical_fields_and_credit_description_matching(): void
    {
        $request = LegacyRequest::create('/statement-fixture');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        DB::table('host')->insert(['id' => 1, 'uid' => 7, 'productid' => 11]);
        DB::table('customfields')->insert([
            ['id' => 41, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Zero', 'showorder' => 1],
            ['id' => 42, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Hidden', 'showorder' => 0],
            ['id' => 43, 'type' => 'product', 'relid' => 11, 'fieldname' => 'Missing', 'showorder' => 1],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['id' => 1, 'fieldid' => 41, 'relid' => 1, 'value' => '0'],
            ['id' => 2, 'fieldid' => 41, 'relid' => 1, 'value' => 'Later duplicate'],
            ['id' => 3, 'fieldid' => 42, 'relid' => 1, 'value' => 'Do not show'],
        ]);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 101, 'uid' => 7, 'rel_id' => 1, 'type' => 'host', 'description' => 'Original', 'description2' => 'Override'],
            ['invoice_id' => 101, 'uid' => 7, 'rel_id' => 1, 'type' => 'renew', 'description' => 'Renew', 'description2' => 'Ignore'],
            ['invoice_id' => 101, 'uid' => 7, 'rel_id' => 999, 'type' => 'host', 'description' => 'Deleted', 'description2' => 'Ignore'],
            ['invoice_id' => 101, 'uid' => 7, 'rel_id' => 0, 'type' => 'unknown', 'description' => 'Unknown', 'description2' => 'Ignore'],
        ]);
        $descriptions = ['Credit Applied to Invoice #101', 'Credit Removed from Invoice #101', 'Credit Applied to Renew Invoice #101',
            'Prefix Credit Applied to Invoice #101', 'credit applied to invoice #101', 'Credit Applied to Invoice #1101',
            'Credit Applied to Invoice #0101', 'Credit Applied to Invoice #101 extra'];
        foreach ($descriptions as $description) {
            DB::table('credit')->insert(['uid' => 7, 'description' => $description, 'amount' => '-0.17']);
        }
        DB::table('accounts')->insert(['invoice_id' => 101, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '7.23']);
        $data = (new CreditLimitController())->getInvoicesDetail(101);
        $this->assertSame((new FrozenCreditStatementDetails())->getInvoicesDetail(101), $data);
        $this->assertNull($data['detail']);
        $this->assertSame(['Deleted', "Override\nZero=0\nMissing=", 'Renew', 'Unknown'], array_column($data['invoice_items'], 'description'));
        $this->assertSame([0, 1, 1, 0], array_column($data['invoice_items'], 'hid'));
        $this->assertCount(6, $data['accounts']);
        $this->assertSame(['Bank', lang('CREDITLIMIT_CREDIT_APPLIED'), lang('CREDITLIMIT_CREDIT_REMOVED'),
            lang('CREDITLIMIT_CREDIT_APPLIED_RENEW'), null, null], array_column($data['accounts'], 'gateway'));
        $this->assertSame([], app(CreditStatementDetails::class)->read([], 7));
    }

    public function test_all_seven_statement_views_keep_payment_precedence_and_read_only_gateway_titles(): void
    {
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Later bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('invoices')->where('id', 201)->update(['use_credit_limit' => 1, 'payment' => 'gone']);
        DB::table('invoice_items')->insert(['invoice_id' => 201, 'uid' => 7, 'description' => 'Statement']);
        $samples = [
            101 => ['Paid', 'bank', '5.00', 1, '信用额'],
            102 => ['Paid', 'bank', '5.00', 0, '余额支付'],
            103 => ['Paid', 'bank', '1.20', 0, '部分余额支付+Bank'],
            104 => ['Paid', 'bank', '0.00', 0, 'Bank'],
            105 => ['Paid', 'gone', '1.20', 0, null],
            106 => ['Unpaid', 'bank', '5.00', 1, 'Bank'],
            107 => ['Cancelled', 'bank', '1.20', 0, 'Bank'],
            108 => ['Refunded', 'gone', '0.00', 0, null],
        ];
        foreach ($samples as $id => [$status, $gateway, $credit, $useLimit]) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'invoice_id' => 201, 'type' => 'credit_limit',
                'status' => $status, 'paid_time' => 1700000000, 'due_time' => 2000000000, 'use_credit_limit' => $useLimit,
                'subtotal' => '5.00', 'total' => '5.00', 'credit' => $credit, 'payment' => $gateway]);
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'uid' => 7, 'description' => 'Item '.$id]);
        }
        DB::table('accounts')->insert(['invoice_id' => 103, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '3.80']);
        $path = new class
        {
            public int $reads = 0;

            public function __toString(): string
            {
                $this->reads++;

                return public_path('plugins');
            }
        };
        config(['zjmf.paths.plugins' => $path]);
        $request = LegacyRequest::create('/statement-fixture', 'GET', ['id' => 201, 'sort' => 'asc']);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $legacy = new \think\Request($request);
        $home = new CreditStatements($legacy);
        $admin = new CreditInvoiceQueries;
        $views = [];
        foreach (['list', 'userInvoice', 'creditLimitInvoice', 'creditLimitUsed'] as $method) {
            $views['home.'.$method] = $home->{$method}();
            if ($method !== 'creditLimitUsed') {
                $input = $method === 'creditLimitInvoice' ? $legacy->withInput(['invoice_id' => 201]) : $legacy;
                $views['admin.'.$method] = $admin->{$method}($input, $admin->searchFilters(...));
            }
        }
        foreach ($views as $name => $response) {
            $data = is_array($response) ? $response : $response->getData(true);
            $this->assertSame(200, $data['status'], $name);
            $data = $data['data'] ?? $data;
            $rows = array_column($data['invoices'], null, 'id');
            $ids = match (true) {
                str_ends_with($name, '.list') => [101, 106, 201],
                str_ends_with($name, '.userInvoice') => [...array_keys($samples), 201],
                default => array_keys($samples),
            };
            $this->assertSame($ids, array_keys($rows), $name);
            foreach (array_intersect_key($samples, $rows) as $id => [$status, , , , $payment]) {
                $row = $rows[$id];
                $this->assertSame($payment, $row['payment'], $name.'.'.$id);
                $this->assertSame(in_array($status, ['Unpaid', 'Cancelled'], true) ? '' : 1700000000, $row['paid_time']);
                $this->assertSame('¥5.00元', $row['subtotal']);
                $this->assertSame('5.00', $row['sub']);
                $this->assertSame('信用额', $row['type']);
            }
            if ($name === 'home.creditLimitInvoice') {
                $this->assertSame('', $data['detail']['payment_zh']);
                $this->assertSame('Bank', $rows[103]['accounts'][0]['gateway']);
            }
            if ($name === 'admin.userInvoice') {
                $this->assertSame('5.00', $rows[103]['paid_amount']);
                $this->assertSame('0.00', $rows[108]['paid_amount']);
            }
        }
        $this->assertSame(0, $path->reads);
    }

    public function test_detail_handles_unknown_item_types_and_admin_paid_amount_sort_keeps_its_tie_breaker(): void
    {
        $this->child(101);
        DB::table('invoices')->where('id', 101)->update(['type' => 'legacy']);
        [$data] = $this->measure('/credit_limit/user_invoice_detail?id=201');
        $this->assertSame('', $data['invoices'][0]['type']);
        $this->assertSame('Bank', $data['detail']['payment_zh']);

        foreach ([202 => ['Paid', '100.17'], 203 => ['Paid', '7.02'], 204 => ['Unpaid', '1000.00']] as $id => [$status, $amount]) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'type' => 'credit_limit', 'status' => $status,
                'subtotal' => $amount, 'total' => $amount, 'payment' => 'bank', 'credit_limit_prepayment' => $id === 202 ? 1 : 0]);
        }
        $admin = new CreditInvoiceQueries;
        $this->app->instance('request', LegacyRequest::create('/statement-fixture?sort=desc&order=paid_amount&limit=3'));
        $response = $admin->userInvoice(new \think\Request, $admin->searchFilters(...));
        $data = is_array($response) ? $response : $response->getData(true);
        $this->assertSame(4, $data['count']);
        $this->assertSame([202, 201, 203], array_column($data['invoices'], 'id'));
        $this->assertSame(['100.17', '100.17', '7.02'], array_column($data['invoices'], 'paid_amount'));
        $this->assertSame(['Prepayment', 'Paid', 'Paid'], array_column($data['invoices'], 'payment_status'));
    }

    private function child(int $id): void
    {
        DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'invoice_id' => 201, 'status' => 'Paid',
            'type' => 'product', 'subtotal' => '1.25', 'total' => '1.25', 'payment' => 'bank']);
    }

    private function measure(string $url): array
    {
        app(SiteDataCache::class)->clear();
        $headers = $this->authorization();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson($url, $headers)->assertOk()->assertJsonPath('status', 200);
            return [$response->json('data'), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/is', $query['query']) === 1));
    }

    private function authorization(int $uid = 7): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => $uid, 'username' => 'Owner'])];
    }
}

/** Frozen detail reader from 6568301; compare historical display and amount types. */
final class FrozenCreditStatementDetails extends CreditLimitController
{
	public function getInvoicesDetail($id)
	{
		$items = config("invoice_type");
		$uid = request()->uid;
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("type,description,description2,amount,type as type_zh,rel_id")->where("invoice_id", $id)->where("uid", $uid)->withAttr("type_zh", function ($value, $data) use($items) {
			return $items[$data["type"]] ?? "";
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
				return lang("CREDITLIMIT_CREDIT_APPLIED");
			}
			if ($value == "Credit Removed from Invoice #{$id}") {
				return lang("CREDITLIMIT_CREDIT_REMOVED");
			}
			if ($value == "Credit Applied to Renew Invoice #{$id}") {
				return lang("CREDITLIMIT_CREDIT_APPLIED_RENEW");
			}
		})->where("description", "like", "%Credit Applied to Invoice #{$id}")->whereOr("description", "like", "%Credit Removed from Invoice #{$id}")->whereOr("description", "like", "%Credit Applied to Renew Invoice #{$id}")->select()->toArray();
		foreach ($credit_log_uses as $k => $v) {
			$v["id"] = "";
			$v["trans_id"] = "";
			$v["fees"] = "";
			array_push($accounts, $v);
		}
		foreach ($invoice_items as &$invoice_item) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.groupid,a.productid")->leftJoin("products b", "a.productid = b.id")->where("a.id", $invoice_item["rel_id"])->find();
			$invoice_item["groupid"] = ($host["groupid"] ?? 0) ?: 1;
			$invoice_item["hid"] = $host["id"] ?? 0;
			if ($invoice_item["type"] == "host" && $host) {
				$customfields = \App\Support\ThinkDbBridge::name("customfields")->where(["relid" => $host["productid"], "type" => "product"])->select()->toArray();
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
		$data = ["detail" => null, "invoice_items" => $invoice_items, "accounts" => $accounts ?? []];
		return $data;
	}
}
