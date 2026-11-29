<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LogRecordController;
use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminApiLogUsernameFilterTest extends TestCase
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
        $this->createFixtures();

        foreach ([LogRecordController::class, ZjmfFinanceApiController::class] as $class) {
            // Keep the actual routes, actions and admin middleware; omit unrelated
            // legacy constructor hooks which update the administrator's activity.
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    public static function apiLogRequests(): iterable
    {
        $scenarios = [
            'missing uid lists all labels' => [[], 8, [8, 7, 6, 5, 4, 3, 2, 1]],
            'zero uid filters its own logs' => [['uid' => '0'], 2, [2, 1]],
            'customer filter preserves all dropdown choices' => [['uid' => '7', 'page' => 2, 'limit' => 1], 2, [5]],
            'empty uid means all logs' => [['uid' => ''], 8, [8, 7, 6, 5, 4, 3, 2, 1]],
            'pagination preserves all dropdown choices' => [['page' => 2, 'limit' => 2], 8, [6, 5]],
        ];

        foreach (['finance', 'resource'] as $route) {
            foreach ($scenarios as $name => [$params, $count, $ids]) {
                yield $route.' '.$name => [$route, $params, $count, $ids];
            }
        }
    }

    public function test_admin_api_log_text_is_preserved_beside_a_controlled_product_reference(): void
    {
        $message = 'Request from <em>sample</em>. Product ID:31';
        DB::table('api_resource_log')->where('id', 8)->update(['description' => $message]);

        foreach (['/admin/log_record/api_log' => 'list', '/admin/zjmf_finance_api/logs' => 'logs'] as $route => $key) {
            $this->withSession(['ADMIN_ID' => 1])->getJson($route.'?page=1&limit=50')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.'.$key.'.0.description', 'Request from &lt;em&gt;sample&lt;/em&gt;. Product ID:31')
                ->assertJsonPath('data.'.$key.'.0.description_parts', [
                    ['text' => 'Request from <em>sample</em>. '],
                    ['text' => 'Product ID:31', 'to' => ['path' => '/edit-product', 'query' => ['id' => 31]]],
                ]);
        }
    }

    #[DataProvider('apiLogRequests')]
    public function test_api_log_labels_filters_and_history_are_consistent(
        string $route,
        array $params,
        int $expectedCount,
        array $expectedIds,
    ): void {
        $originalLogs = $this->rows('api_resource_log');
        $originalClients = $this->rows('clients');
        $expectedLabels = [
            0 => '未关联客户（UID:0）',
            1 => '1',
            2 => '0',
            7 => 'synthetic-customer',
            8 => '未关联客户（UID:8）',
            99 => '未关联客户（UID:99）',
        ];
        $logOwners = array_column($originalLogs, 'uid', 'id');
        $finance = $route === 'finance';
        $path = $finance ? '/admin/zjmf_finance_api/logs' : '/admin/log_record/api_log';
        $params = array_replace([
            'page' => 1, 'limit' => 50,
            'order' => 'a.id', 'sort' => 'DESC', 'orderby' => 'a.id', 'sorting' => 'DESC',
        ], $params);
        DB::enableQueryLog();

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson($path.'?'.http_build_query($params))
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', $expectedCount);

        $logs = $response->json('data.'.($finance ? 'logs' : 'list'));
        $this->assertSame($expectedIds, array_column($logs, 'id'));
        foreach ($logs as $log) {
            $uid = $logOwners[$log['id']];
            $this->assertSame($uid, $log['uid']);
            $this->assertSame($expectedLabels[$uid], $log['username']);
            $this->assertSame('Synthetic API request', $log['description']);
        }

        $users = $response->json('data.'.($finance ? 'user_list' : 'user'));
        $this->assertCount(count($expectedLabels), $users);
        $labels = [];
        foreach ($users as $user) {
            $this->assertSame($finance ? ['uid', 'username'] : ['id', 'username'], array_keys($user));
            $id = $user[$finance ? 'uid' : 'id'];
            $this->assertIsInt($id);
            $labels[$id] = $user['username'];
        }
        ksort($labels);
        $this->assertSame($expectedLabels, $labels);

        $this->assertSame($originalLogs, $this->rows('api_resource_log'));
        $this->assertSame($originalClients, $this->rows('clients'));
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
    }

    private function rows(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function createFixtures(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-administrator']);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('username')->nullable();
        });
        DB::table('clients')->insert([
            ['id' => 1, 'username' => '1'],
            ['id' => 2, 'username' => '0'],
            ['id' => 7, 'username' => 'synthetic-customer'],
            ['id' => 8, 'username' => ''],
        ]);
        Schema::create('api_resource_log', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('create_time');
            $table->string('description');
            $table->string('ip');
            $table->integer('port');
        });
        foreach ([0, 0, 1, 2, 7, 7, 8, 99] as $index => $uid) {
            DB::table('api_resource_log')->insert([
                'id' => $index + 1, 'uid' => $uid, 'create_time' => 1700000000 + $index,
                'description' => 'Synthetic API request', 'ip' => '127.0.0.1', 'port' => 0,
            ]);
        }
    }
}
