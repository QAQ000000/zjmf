<?php

namespace Tests\Feature;

use App\Services\Logic\Contract;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminContractTemplatesBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminContractTemplateQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private const NOTES = ['不提示', '消息中心推送', '产品内页提示'];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'contract', 'contract_pdf', 'products']);
        DB::statement('ALTER TABLE shd_contract_pdf ADD KEY host (host_id), ADD KEY uid (uid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            foreach ([false, true] as $shared) {
                yield "$size shared=$shared" => [$size, $shared];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_the_authenticated_template_route_has_fixed_queries_and_matches_the_old_json(int $size, bool $shared): void
    {
        foreach (range(1, $size) as $id) {
            $pid = $shared ? 11 : 1000 + $id;
            if (!$shared || $id === 1) {
                DB::table('products')->insert(['id' => $pid, 'name' => 'Product &amp; '.$pid]);
            }
            $this->template($id, (string) $pid);
            foreach ([0, 1, 2, 3, 4, 5, 6] as $status) {
                DB::table('contract_pdf')->insert(['contract_id' => $id, 'uid' => $status % 2 ? 7 : 8, 'status' => $status]);
            }
        }
        [$actual, $queries] = $this->read(['limit' => 100]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->assertSame($this->legacy(), $actual);
            $this->assertCount(2 + 3 * $size, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame($size, $actual['data']['total']);
        $this->assertCount($size, $actual['data']['contracts']);
        foreach ($actual['data']['contracts'] as $row) {
            $pid = $shared ? 11 : 1000 + $row['id'];
            $this->assertSame(4, $row['signed']);
            $this->assertSame(1, $row['sign']);
            $this->assertSame($this->link((string) $pid, 'Product & '.$pid), $row['product_name']);
        }
        $this->assertCount(1, $this->reads($queries, 'contract_pdf'));
        $this->assertCount(1, $this->reads($queries, 'products'));
        $this->assertCount(7, $queries);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $core = (new Contract())->templateList(['limit' => 100], self::NOTES);
            $coreQueries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame($actual['data'], $core);
        $this->assertCount(4, $coreQueries);
        fwrite(STDERR, "admin contract templates n=$size shared=$shared: HTTP=".count($queries)." core=4\n");
    }

    public function test_csv_order_duplicates_html_decoding_and_mysql_id_comparison_are_preserved(): void
    {
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'One &amp; &quot;two&quot;'],
            ['id' => 12, 'name' => ''],
        ]);
        $this->template(1, '12,011, 11 ,11,999');
        $this->template(2, '11&#44;12');
        $this->template(3, '11x,1.1e1,11.0,11.5,,11x');
        $this->template(4, '');
        [$actual] = $this->read(['limit' => 100, 'order' => 'id', 'sort' => 'ASC']);
        $this->assertSame($this->legacy(), $actual);
        $rows = array_column($actual['data']['contracts'], null, 'id');
        $this->assertSame(implode(',', [$this->link('12', ''), $this->link('011', 'One & "two"'),
            $this->link(' 11 ', 'One & "two"'), $this->link('11', 'One & "two"')]), $rows[1]['product_name']);
        $this->assertSame($this->link('11&#44;12', 'One & "two"'), $rows[2]['product_name']);
        $this->assertSame('', $rows[4]['product_name']);
        $this->assertSame('Template & "1"', $rows[1]['name']);
        $this->assertSame('消息中心推送', $rows[1]['notes']);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('product_id', $row);
        }
    }

    public function test_many_products_in_one_template_use_one_lookup_and_preserve_every_link(): void
    {
        $links = [];
        foreach (range(1, 20) as $id) {
            DB::table('products')->insert(['id' => $id, 'name' => 'Product '.$id]);
            $links[] = $this->link((string) $id, 'Product '.$id);
        }
        $this->template(1, implode(',', range(1, 20)));

        [$actual, $queries] = $this->read(['limit' => 100]);

        $this->assertSame($this->legacy(), $actual);
        $this->assertSame(implode(',', $links), $actual['data']['contracts'][0]['product_name']);
        $this->assertCount(7, $queries);
        $this->assertCount(1, $this->reads($queries, 'products'));
    }

    public function test_filters_pagination_and_empty_pages_only_read_current_page_relations(): void
    {
        foreach (range(1, 6) as $id) {
            $this->template($id, (string) (100 + $id));
            DB::table('products')->insert(['id' => 100 + $id, 'name' => 'Product '.$id]);
        }
        [$actual, $queries] = $this->read(['page' => 2, 'limit' => 2, 'order' => 'id', 'sort' => 'ASC']);
        $this->assertSame($this->legacy(), $actual);
        $this->assertSame([3, 4], array_column($actual['data']['contracts'], 'id'));
        $this->assertSame([3, 4, 1, 2, 3, 4, 5], $this->reads($queries, 'contract_pdf')[0]['bindings']);
        $this->assertSame(['103', '104'], $this->reads($queries, 'products')[0]['bindings']);
        [$filtered] = $this->read(['status' => 0, 'keyword' => 'Template', 'limit' => 100]);
        $this->assertSame($this->legacy(), $filtered);
        $this->assertSame([6, 4, 2], array_column($filtered['data']['contracts'], 'id'));
        [$empty, $emptyQueries] = $this->read(['page' => 99, 'limit' => 2]);
        $this->assertSame($this->legacy(), $empty);
        $this->assertSame(6, $empty['data']['total']);
        $this->assertSame([], $empty['data']['contracts']);
        $this->assertCount(0, $this->reads($emptyQueries, 'contract_pdf'));
        $this->assertCount(0, $this->reads($emptyQueries, 'products'));
    }

    public function test_each_call_refreshes_status_counts_and_product_names(): void
    {
        $this->template(1, '11');
        DB::table('products')->insert(['id' => 11, 'name' => 'Before']);
        $service = new Contract();
        $before = $service->templateList([], self::NOTES)['contracts'][0];
        DB::table('contract_pdf')->insert(['contract_id' => 1, 'status' => 2]);
        DB::table('products')->where('id', 11)->update(['name' => 'After']);
        $after = $service->templateList([], self::NOTES)['contracts'][0];
        $this->assertSame(0, $before['sign']);
        $this->assertSame(1, $after['sign']);
        $this->assertSame($this->link('11', 'Before'), $before['product_name']);
        $this->assertSame($this->link('11', 'After'), $after['product_name']);
    }

    public function test_user_input_cannot_replace_the_admin_session(): void
    {
        $this->template(1, '');
        $this->getJson('/admin/contract/tpl?admin_id=1&uid=1')->assertOk()->assertJsonPath('status', 405);
    }

    private function template(int $id, string $pids): void
    {
        DB::table('contract')->insert(['id' => $id, 'name' => 'Template &amp; &quot;'.$id.'&quot;',
            'product_id' => $pids, 'status' => $id % 2, 'notes' => $id % 3, 'create_time' => $id]);
    }

    private function read(array $input): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
                ->getJson('/admin/contract/tpl?'.http_build_query($input))->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function legacy(): array
    {
        return (new AdminContractTemplatesBeforeBatch(new \think\Request(request())))->tpl()->getData(true);
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            str_contains($query['query'], 'from `shd_'.$table.'`')));
    }

    private function link(string $pid, string $name): string
    {
        return '<a class="el-link el-link--primary is-underline" href="#/edit-product?id='.$pid.'"><span class="el-link--inner" style="display: block;">'.$name.'</span></a>';
    }
}
