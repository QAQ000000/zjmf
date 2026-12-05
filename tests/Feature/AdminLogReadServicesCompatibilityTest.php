<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LogRecordController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminLogReadServicesCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'activity_log', 'admin_log', 'notify_log',
            'email_log', 'message_log', 'system_message', 'api_resource_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client']);
        DB::table('activity_log')->insert([
            ['id' => 1, 'user' => 'Operator', 'create_time' => 100],
            ['id' => 2, 'user' => 'Operator', 'create_time' => 101],
            ['id' => 3, 'user' => 'System', 'create_time' => 100],
            ['id' => 4, 'user' => 'System', 'create_time' => 101],
        ]);
        foreach (['admin_log', 'email_log', 'message_log', 'system_message', 'api_resource_log'] as $table) {
            $timeColumn = $table === 'admin_log' ? 'logintime' : 'create_time';
            DB::table($table)->insert([['id' => 1, $timeColumn => 100], ['id' => 2, $timeColumn => 101]]);
        }
        $controller = (new \ReflectionClass(LogRecordController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(LogRecordController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function cleanupTypes(): iterable
    {
        foreach (['system_log', 'cron_system_log', 'admin_log', 'email_log', 'sms_log', 'system_message_log', 'api_log'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('cleanupTypes')]
    public function test_cleanup_preview_counts_the_inclusive_cutoff_without_deleting_rows(string $type): void
    {
        $before = $this->logRows();
        DB::enableQueryLog();
        $this->getJson('/admin/log_record/delete_log_page?type='.$type)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        $this->getJson('/admin/log_record/affirm_delete_log_page?'.http_build_query(['type' => $type, 'time' => 100]))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 1);
        $this->getJson('/admin/log_record/affirm_delete_log_page?type='.$type)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
        $this->assertSame($before, $this->logRows());
    }

    public function test_preview_rejects_invalid_cutoffs_and_keeps_the_page_type_fallback(): void
    {
        $this->getJson('/admin/log_record/delete_log_page?type=unknown')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.count', 2);
        foreach ([['type' => 'unknown'], ['type' => ['admin_log']]] as $params) {
            $this->getJson('/admin/log_record/affirm_delete_log_page?'.http_build_query($params))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '日志类型错误');
        }
        foreach ([-1, '100.5', '253402300800', '1700000000000'] as $time) {
            $this->getJson('/admin/log_record/affirm_delete_log_page?'.http_build_query(['type' => 'admin_log', 'time' => $time]))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '日志时间格式错误');
        }
    }

    public function test_system_message_time_range_is_inclusive_and_preserves_attachment_request_host(): void
    {
        DB::table('system_message')->where('id', 1)->update([
            'uid' => 7, 'title' => 'Fixture notice', 'content' => '&lt;b&gt;Notice&lt;/b&gt;',
            'attachment' => 'one^report.txt,two', 'read_time' => 0,
        ]);
        DB::table('system_message')->where('id', 2)->update(['uid' => 7, 'read_time' => 200]);
        $this->getJson('/admin/log_record/system_message_log?'.http_build_query([
            'search_time' => [100, 100], 'read_type' => 0, 'uid' => 7, 'username' => 'Fixture',
        ]))->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.list.0.id', 1)
            ->assertJsonPath('data.list.0.content', '<b>Notice</b>')
            ->assertJsonPath('data.list.0.attachment.0.name', 'report.txt')
            ->assertJsonPath('data.list.0.attachment.1.name', null);

        $controller = app(LogRecordController::class);
        $input = Request::create('/admin/log_record/system_message_log', 'GET', ['uid' => 7, 'read_type' => 0]);
        $inputRequest = new class($input) extends ThinkRequest {
            protected function req(): Request
            {
                return $this->laravelRequest;
            }
        };
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, $inputRequest);
        $hostRequest = new class(Request::create('https://download.example.test/log-preview')) extends ThinkRequest {
            protected function req(): Request
            {
                return $this->laravelRequest;
            }
        };
        $response = $controller->getSystemMessageLog($hostRequest)->getData(true);
        $this->assertSame(1, $response['data']['count']);
        $this->assertStringContainsString('://download.example.test', $response['data']['list'][0]['attachment'][0]['path']);

        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        foreach ([[101, 100], [0, -1], ['bad', 0], ['unexpected' => 100], 'bad'] as $range) {
            $this->getJson('/admin/log_record/system_message_log?'.http_build_query(['search_time' => $range]))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '日志时间格式错误');
        }
    }

    public function test_log_timestamp_boundaries_keep_seconds_milliseconds_and_missing_values_distinct(): void
    {
        $controller = app(LogRecordController::class);
        $timestamp = new \ReflectionMethod($controller, 'logTimestamp');
        foreach ([
            [null, false, 0], ['', true, 0], [0, false, 0], ['0', true, 0],
            [1700000000, false, 1700000000], ['1700000000000', true, 1700000000],
            ['1700000000000', false, null], [253402300799, false, 253402300799],
            ['253402300799999', true, 253402300799], ['253402300800000', true, null],
            [true, true, null], [1.5, true, null], [[100], true, null], ['100.5', false, null], [-1, false, null],
        ] as [$value, $milliseconds, $expected]) {
            $this->assertSame($expected, $timestamp->invoke($controller, $value, $milliseconds));
        }
    }

    private function logRows(): array
    {
        $rows = [];
        foreach (['activity_log', 'admin_log', 'email_log', 'message_log', 'system_message', 'api_resource_log'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
        }
        return $rows;
    }
}
