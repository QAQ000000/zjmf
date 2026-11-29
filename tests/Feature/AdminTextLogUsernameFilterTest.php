<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LogRecordController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminTextLogUsernameFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        foreach (['0', '1', 'synthetic-user', 'System'] as $index => $username) {
            DB::table('activity_log')->insert([
                'id' => $index + 1, 'user' => $username,
                'description' => 'Synthetic activity', 'ipaddr' => '192.0.2.1',
            ]);
        }
        foreach (['0', '1', 'synthetic-admin'] as $index => $username) {
            DB::table('admin_log')->insert([
                'id' => $index + 1, 'admin_username' => $username,
                'ipaddress' => '192.0.2.1',
            ]);
        }

        // Keep the real actions and queries while omitting admin authentication hooks.
        $controller = (new \ReflectionClass(LogRecordController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(LogRecordController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function usernameFilters(): array
    {
        return [
            'system log accepts username zero' => ['systemlog', '0', 1, ['0']],
            'system log clearing the filter restores all users' => ['systemlog', '', 3, ['0']],
            'admin log accepts username zero' => ['adminlog', '0', 1, ['0']],
            'admin log clearing the filter restores all admins' => ['adminlog', '', 3, ['0']],
            'cron log username zero excludes System rows' => ['cronsystemlog', '0', 0, []],
            'cron log empty filter returns only System rows' => ['cronsystemlog', '', 1, ['System']],
        ];
    }

    #[DataProvider('usernameFilters')]
    public function test_text_log_username_filters_preserve_zero_and_dropdown_names(
        string $action, string $filter, int $expectedCount, array $expectedUsers
    ): void {
        $url = '/admin/log_record/'.$action.'?'.http_build_query([
            'search_name' => $filter, 'page' => 1, 'limit' => 1,
            'orderby' => 'id', 'sorting' => 'asc',
        ]);
        $response = $this->getReadOnly($url)->assertOk()->assertJsonPath('status', 200);
        $adminLog = $action === 'adminlog';
        $response->assertJsonPath($adminLog ? 'count' : 'data.count', $expectedCount);
        $rows = $response->json($adminLog ? 'data' : 'data.log_list');
        $this->assertSame($expectedUsers, array_column($rows, $adminLog ? 'admin_username' : 'user'));

        // Dropdowns contain all stored names, even when filtering or fetching one row.
        $names = $response->json($adminLog ? 'user_list' : 'data.user_list');
        $this->assertIsArray($names);
        foreach ($names as $name) {
            $this->assertIsString($name);
        }
        $this->assertEqualsCanonicalizing(
            $adminLog ? ['0', '1', 'synthetic-admin'] : ['0', '1', 'synthetic-user', 'System'],
            $names
        );
    }

    public function test_log_deletion_requires_the_cutoff_used_by_the_confirmation_page(): void
    {
        DB::table('admin_log')->where('id', 1)->update(['logintime' => 100]);
        DB::table('admin_log')->where('id', 2)->update(['logintime' => 200]);
        DB::table('admin_log')->where('id', 3)->update(['logintime' => 300]);

        $url = '/admin/log_record/delete_log';
        $this->withSession(['ADMIN_ID' => 1])->deleteJson($url, ['type' => 'admin_log'])
            ->assertJsonPath('status', 400);
        $this->assertSame([1, 2, 3], DB::table('admin_log')->orderBy('id')->pluck('id')->all());

        $this->withSession(['ADMIN_ID' => 1])->deleteJson($url, ['type' => 'admin_log', 'time' => 200])
            ->assertJsonPath('status', 200);
        $this->assertSame([3], DB::table('admin_log')->pluck('id')->all());
    }

    public function test_log_search_and_delete_preview_reject_invalid_time_inputs(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->getJson('/admin/log_record/systemlog?search_time%5B%5D=123')
            ->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/log_record/affirm_delete_log_page?type=admin_log&time=invalid')
            ->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/log_record/affirm_delete_log_page?type=admin_log')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 3);
    }

    public function test_admin_activity_log_keeps_user_text_separate_from_entity_routes(): void
    {
        $note = 'Customer note <em>sample</em> & more. Invoice ID:17, Invoice ID:172. Unknown ID:9';
        foreach ([1 => 'systemlog', 4 => 'cronsystemlog'] as $id => $route) {
            DB::table('activity_log')->where('id', $id)->update(['description' => $note]);
            $response = $this->getReadOnly('/admin/log_record/'.$route.'?page=1&limit=10&search_desc=sample')
                ->assertOk()->assertJsonPath('status', 200);
            $record = $response->json('data.log_list.0');
            $this->assertSame(htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $record['new_desc']);
            $this->assertSame([
                ['text' => 'Customer note <em>sample</em> & more. '],
                ['text' => 'Invoice ID:17', 'to' => ['path' => '/bill-detail', 'query' => ['id' => 17]]],
                ['text' => ', '],
                ['text' => 'Invoice ID:172', 'to' => ['path' => '/bill-detail', 'query' => ['id' => 172]]],
                ['text' => '. Unknown ID:9'],
            ], $record['description_parts']);
        }
    }

    private function getReadOnly(string $url): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => 1])->getJson($url);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('user');
            $table->string('description');
            $table->string('ipaddr');
            foreach (['uid', 'create_time', 'port'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('admin_username');
            $table->string('ipaddress');
            $table->integer('logintime')->default(0);
            $table->integer('port')->default(0);
        });
    }
}
