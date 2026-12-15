<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminCreditClientsBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminCreditClientsBatchQueryTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'clients', 'currencies', 'invoices']);
        DB::statement('ALTER TABLE shd_invoices ADD KEY uid(uid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => 'Y', 'suffix' => 'CNY']);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*\(*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach ([false, true] as $upgraded) {
            foreach ([1, 20, 100] as $size) {
                yield "$size upgraded=$upgraded" => [$size, $upgraded];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_all_sort_branches_keep_old_json_and_page_in_mysql(int $size, bool $upgraded): void
    {
        if ($upgraded) {
            DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(32) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup(uid,delete_time,status,id)");
        }
        $this->seedClients($size);
        foreach (['id', 'amount_to_be_settled', 'credit_limit_unpaid', 'credit_limit_balance', 'payment_status'] as $order) {
            foreach (['desc', 'ASC', 'DESC'] as $sort) {
                $input = ['page' => 1, 'limit' => 1, 'order' => $order, 'sort' => $sort];
                [$old] = $this->read($input, true);
                [$actual, $queries] = $this->read($input);
                $this->assertSame($old->getContent(), $actual->getContent());
                $actual->assertJsonPath('total', $size)->assertJsonCount(1, 'list');
                $this->assertLessThanOrEqual(6, count($queries));
                $this->assertCount(3, $this->clientQueries($queries));
                $pageQuery = $this->clientQueries($queries)[2];
                $this->assertStringContainsString('limit 1 offset 0', $pageQuery['query']);
            }
        }
        fwrite(STDERR, "credit clients N=$size upgraded=$upgraded: HTTP <=6, core=3 with SQL pagination\n");
    }

    public static function engines(): array
    {
        return [['InnoDB', false], ['InnoDB', true], ['MyISAM', false]];
    }

    #[DataProvider('engines')]
    public function test_latest_bill_ties_filters_status_case_and_money_match_the_old_response(string $engine, bool $upgraded): void
    {
        DB::statement('ALTER TABLE shd_invoices ENGINE='.$engine);
        if ($upgraded) {
            DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(32) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup(uid,delete_time,status,id)");
        }
        $this->seedClients(8);
        DB::table('clients')->where('id', 8)->update(['is_open_credit_limit' => 0]);
        DB::table('invoices')->where('uid', 8)->delete();
        DB::table('clients')->where('id', 7)->update(['currency' => 999, 'credit_limit' => '-10.00']);
        // Native SQL does not filter delete_time, invoice type, or historical repayment relationships here.
        foreach ([
            ['id' => 999, 'uid' => 1, 'type' => 'renew', 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '-10.01', 'delete_time' => 1],
            ['id' => 998, 'uid' => 2, 'type' => 'credit_limit', 'status' => 'Unpaid', 'total' => '0.01', 'is_delete' => 1],
            ['id' => 997, 'uid' => 3, 'type' => 'credit_limit', 'status' => 'Paid', 'total' => '7.77', 'use_credit_limit' => 1, 'invoice_id' => 7],
        ] as $row) {
            DB::table('invoices')->insert($row);
        }
        $time = strtotime(date('Y-m-01')) + 100;
        foreach ([['id' => 900, 'uid' => 6, 'status' => 'Paid', 'credit_limit_prepayment' => 1],
            ['id' => 850, 'uid' => 6, 'status' => 'Unpaid'], ['id' => 901, 'uid' => 7, 'status' => 'paid']] as $bill) {
            DB::table('invoices')->insert($bill + ['type' => 'credit_limit', 'create_time' => $time, 'due_time' => time() + 3600]);
        }
        foreach (['', 'Paid', 'Prepayment', 'Unpaid', 'Overdue', 'unknown'] as $status) {
            foreach (['id', 'amount_to_be_settled', 'credit_limit_unpaid', 'credit_limit_balance', 'payment_status'] as $order) {
                foreach ([1, 2, 10] as $page) {
                    $input = ['page' => $page, 'limit' => 3, 'sort' => 'desc', 'order' => $order, 'payment_status' => $status];
                    [$old] = $this->read($input, true);
                    [$actual] = $this->read($input);
                    $this->assertSame($old->getContent(), $actual->getContent());
                }
            }
        }
        foreach (['Customer 1', 'example', '999', 'missing', ' '] as $keyword) {
            [$old] = $this->read(['keywords' => $keyword], true);
            [$actual] = $this->read(['keywords' => $keyword]);
            $this->assertSame($old->getContent(), $actual->getContent());
        }
    }

    public function test_history_includes_closed_limits_and_excludes_unused_limits(): void
    {
        $this->seedClients(4);
        DB::table('clients')->whereIn('id', [1, 2])->update(['is_open_credit_limit' => 0]);
        DB::table('invoices')->where('uid', 1)->where('type', 'credit_limit')->delete();
        DB::table('invoices')->where('uid', 1)->update(['status' => 'Refunded']);
        DB::table('invoices')->where('uid', 2)->where('type', 'product')->delete();
        DB::table('invoices')->where('uid', 3)->delete();
        DB::table('invoices')->where('uid', 4)->where('type', 'credit_limit')->update(['delete_time' => 1]);
        DB::table('invoices')->where('uid', 4)->where('type', 'product')->update(['status' => 'Unpaid']);

        [$response] = $this->read(['order' => 'id', 'sort' => 'asc']);

        $response->assertJsonPath('total', 2)->assertJsonPath('list.0.id', 1)->assertJsonPath('list.1.id', 2);
        $response->assertJsonPath('list.1.credit_limit_unpaid', '2.17');
    }

    public function test_empty_page_and_anonymous_requests_do_not_load_client_rows(): void
    {
        [$old] = $this->read([], true);
        [$actual, $queries] = $this->read([]);
        $this->assertSame($old->getContent(), $actual->getContent());
        $actual->assertJsonCount(0, 'list')->assertJsonPath('total', 0);
        $this->assertCount(3, $this->clientQueries($queries));
        $this->flushSession();
        $this->getJson('/admin/credit_limit/client_list')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_more_than_500_latest_timestamp_ties_keep_native_selection_and_sql_pagination(): void
    {
        $this->seedClients(501);
        $bills = [];
        foreach (range(1, 501) as $uid) {
            $bills[] = ['uid' => $uid, 'type' => 'credit_limit', 'create_time' => strtotime(date('Y-m-01')) + 100,
                'status' => 'Paid', 'credit_limit_prepayment' => 1, 'due_time' => time() + 3600];
            $bills[] = ['uid' => $uid, 'type' => 'credit_limit', 'create_time' => strtotime(date('Y-m-01')) + 100,
                'status' => 'Unpaid', 'credit_limit_prepayment' => 0, 'due_time' => time() - 3600];
        }
        DB::table('invoices')->insert($bills);
        $input = ['page' => 2, 'limit' => 1, 'order' => 'payment_status', 'sort' => 'desc'];
        [$old] = $this->read($input, true);
        [$actual, $queries] = $this->read($input);
        $this->assertSame($old->getContent(), $actual->getContent());
        $actual->assertJsonPath('total', 501)->assertJsonCount(1, 'list');
        $this->assertLessThanOrEqual(8, count($queries));
        $this->assertCount(1, array_filter($queries, static fn ($q) => str_contains($q['query'], 'union all')));
        $this->assertStringContainsString('limit 1 offset 1', end($queries)['query']);
    }

    private function seedClients(int $size): void
    {
        foreach (array_reverse(range(1, $size)) as $id) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Customer '.$id, 'email' => 'customer'.$id.'@example.test',
                'phonenumber' => '999'.$id, 'currency' => 1, 'is_open_credit_limit' => 1, 'credit_limit' => '100.00']);
            DB::table('invoices')->insert([
                ['uid' => $id, 'type' => 'product', 'status' => 'Paid', 'use_credit_limit' => 1, 'invoice_id' => 0,
                    'total' => ($id % 4).'.11', 'create_time' => 1, 'due_time' => 1],
                ['uid' => $id, 'type' => 'credit_limit', 'status' => 'Unpaid', 'use_credit_limit' => 0, 'invoice_id' => 0,
                    'total' => ($id % 3).'.17', 'create_time' => strtotime(date('Y-m-01')), 'due_time' => time() + ($id % 2 ? -3600 : 3600)],
            ]);
        }
    }

    private function read(array $input, bool $legacy = false): array
    {
        $route = Route::getRoutes()->match(Request::create('/admin/credit_limit/client_list'));
        $original = $route->getAction();
        if ($legacy) {
            $action = AdminCreditClientsBeforeBatch::class.'@clientList';
            $route->setAction(array_replace($original, ['uses' => $action, 'controller' => $action]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
                ->getJson('/admin/credit_limit/client_list?'.http_build_query($input))->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function clientQueries(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($q) => str_contains($q['query'], 'from `shd_clients`')));
    }
}
