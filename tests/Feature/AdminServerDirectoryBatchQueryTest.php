<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminServerDirectoryBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminServerDirectoryBatchQueryTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'server_groups', 'servers', 'host']);
        DB::statement('ALTER TABLE shd_servers ADD KEY gid(gid)');
        DB::statement('ALTER TABLE shd_host ADD KEY serverid(serverid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request')->shouldNotReceive('downstreamRequest');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([1, 20, 100] as $size) {
                yield "$engine $size" => [$engine, $size];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_group_capacity_and_server_usage_match_before_batch_with_fixed_reads(string $engine, int $size): void
    {
        foreach (['servers', 'server_groups', 'host'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        $this->seedDirectory($size);
        foreach (['groups_list', 'servers_list'] as $path) {
            [$old] = $this->read($path, ['page' => 1, 'limit' => 100], true);
            [$actual, $queries] = $this->read($path, ['page' => 1, 'limit' => 100]);
            $this->assertSame($old->getContent(), $actual->getContent());
            $this->assertCount(min(50, $size), $actual->json('data'));
            $this->assertCount(1, $this->reads($queries, 'host'));
            if ($path === 'groups_list') {
                $this->assertCount(1, $this->reads($queries, 'servers'));
                $this->assertLessThanOrEqual(7, count($queries));
            }
            fwrite(STDERR, "$path $engine N=$size HTTP=".count($queries)."\n");
        }
    }

    public function test_group_totals_include_all_server_types_and_host_statuses_but_skip_zero_and_orphan_servers(): void
    {
        $this->seedDirectory(4);
        DB::table('servers')->insert([
            ['id' => 90, 'gid' => 4, 'name' => 'Disabled non-normal', 'disabled' => 1, 'server_type' => 'other', 'max_accounts' => 7],
            ['id' => 91, 'gid' => 4, 'name' => 'Negative capacity', 'disabled' => 1, 'server_type' => 'normal', 'max_accounts' => -3],
        ]);
        DB::table('host')->insert([
            ['serverid' => 90, 'domainstatus' => 'Cancelled'],
            ['serverid' => 91, 'domainstatus' => 'Pending'],
            ['serverid' => 9999, 'domainstatus' => 'Active'],
            ['serverid' => 0, 'domainstatus' => 'Active'],
        ]);
        DB::table('server_groups')->insert(['id' => 100, 'name' => 'Other type group', 'system_type' => 'other']);
        DB::table('server_groups')->insert(['id' => 101, 'name' => 'Empty normal group', 'system_type' => 'normal', 'mode' => 2]);
        foreach (['groups_list', 'servers_list'] as $path) {
            foreach ([['page' => 1, 'limit' => 50], ['page' => 2, 'limit' => 2], ['page' => 99, 'limit' => 2],
                ['page' => 1, 'limit' => 50, 'gid' => 4, 'search' => 'server']] as $input) {
                [$old] = $this->read($path, $input, true);
                [$actual, $queries] = $this->read($path, $input);
                $this->assertSame($old->getContent(), $actual->getContent());
                if ($actual->json('data') === []) {
                    $this->assertCount(0, $this->reads($queries, 'host'));
                }
            }
        }
        [$groups] = $this->read('groups_list', ['page' => 1, 'limit' => 50]);
        $byId = array_column($groups->json('data'), null, 'id');
        $this->assertSame('0/0', $byId[101]['open_num']);
        $this->assertSame('3/104', $byId[4]['open_num']);
    }

    public function test_empty_and_unauthenticated_directories_keep_the_original_response(): void
    {
        foreach (['groups_list', 'servers_list'] as $path) {
            [$old] = $this->read($path, ['page' => 1, 'limit' => 10], true);
            [$actual, $queries] = $this->read($path, ['page' => 1, 'limit' => 10]);
            $this->assertSame($old->getContent(), $actual->getContent());
            $actual->assertJsonCount(0, 'data')->assertJsonPath('count', 0);
            $this->assertCount(0, $this->reads($queries, 'host'));
        }
        $this->flushSession();
        $this->getJson('/admin/groups_list?page=1&limit=10')->assertOk()->assertJsonPath('status', 405);
    }

    private function seedDirectory(int $size): void
    {
        foreach (array_reverse(range(1, $size)) as $id) {
            DB::table('server_groups')->insert(['id' => $id, 'name' => 'Group '.$id, 'system_type' => 'normal', 'mode' => $id % 2 + 1]);
            DB::table('servers')->insert(['id' => $id, 'gid' => $id, 'name' => 'Server '.$id, 'type' => 'fixture',
                'max_accounts' => 100, 'server_type' => 'normal']);
            DB::table('host')->insert(['serverid' => $id, 'domainstatus' => 'Active']);
        }
    }

    private function read(string $path, array $input, bool $legacy = false): array
    {
        $uri = '/admin/'.$path;
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy) {
            $action = AdminServerDirectoryBeforeBatch::class.'@'.($path === 'groups_list' ? 'groupsList' : 'serverList');
            $route->setAction(array_replace($original, ['uses' => $action, 'controller' => $action]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson($uri.'?'.http_build_query($input))
                ->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($q) => str_contains($q['query'], 'from `shd_'.$table.'`')));
    }
}
