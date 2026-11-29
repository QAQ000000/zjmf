<?php

namespace Tests\Feature;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class RequestOrderValidationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role_user', 'clients']);
        DB::unprepared(<<<'SQL'
            CREATE TABLE option (option_name TEXT, option_value TEXT);
            CREATE TABLE options (option_name TEXT, option_value TEXT);
            CREATE TABLE activity_log (id INTEGER PRIMARY KEY, uid INTEGER, activeid INTEGER, type INTEGER,
                type_data_id INTEGER, create_time INTEGER, port INTEGER, usertype TEXT,
                description TEXT, user TEXT, ipaddr TEXT);
            CREATE TABLE message_template (id INTEGER PRIMARY KEY, range_type INTEGER, title TEXT,
                template_id TEXT, content TEXT, status INTEGER, sms_operator TEXT);
            CREATE TABLE client_care (id INTEGER PRIMARY KEY, name TEXT, "trigger" TEXT, time INTEGER,
                method TEXT, email_template_id INTEGER, message_template_id INTEGER, range_type INTEGER,
                status INTEGER, create_time INTEGER, update_time INTEGER);
            CREATE TABLE email_templates (id INTEGER PRIMARY KEY, name TEXT);
            SQL);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        DB::table('configuration')->insert(['setting' => 'sms_operator', 'value' => 'fixture']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'sorting-test-cookie']);
        foreach ([1 => 'Zulu', 2 => 'Alpha', 3 => 'Echo'] as $id => $label) {
            DB::table('activity_log')->insert([
                'id' => $id, 'uid' => 7, 'activeid' => 7, 'type' => 2, 'type_data_id' => 42,
                'create_time' => 200 - $id, 'port' => 443, 'usertype' => 'Client',
                'description' => $label, 'user' => 'test-user', 'ipaddr' => '192.0.2.'.$id,
            ]);
            DB::table('message_template')->insert([
                'id' => $id, 'title' => $label, 'range_type' => $id % 2, 'sms_operator' => 'fixture',
            ]);
            DB::table('client_care')->insert([
                'id' => $id, 'name' => $label, 'trigger' => 'register_no_order', 'time' => 10,
                'method' => 'email', 'email_template_id' => $id, 'message_template_id' => $id,
            ]);
            DB::table('email_templates')->insert(['id' => $id, 'name' => 'Template '.$id]);
        }
    }

    public function test_builder_accepts_only_identifier_sort_segments(): void
    {
        $query = ThinkDbBridge::name('activity_log')->alias('logs')
            ->order('display label')->order('logs.description ASC, id DESC');

        $orders = $query->getBuilder()->orders;
        $this->assertCount(2, $orders);
        $this->assertSame(['asc', 'desc'], array_column($orders, 'direction'));
        $this->assertSame([2, 3, 1], $query->column('id'));

        $this->assertSame([3, 2, 1], ThinkDbBridge::name('activity_log')->order(['`id`' => 'DESC'])->column('id'));
    }

    public function test_openapi_uses_safe_default_for_unknown_fields_or_directions(): void
    {
        $token = createJwt(['id' => 7, 'username' => 'test-user']);
        foreach ([
            '/openapi/hosts/42/logs' => 'data.list',
            '/openapi/log/system' => 'data.log',
        ] as $path => $list) {
            $response = $this->getJson($path, ['Authorization' => 'JWT '.$token])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertSame([3, 2, 1], array_column($response->json($list), 'id'));
            foreach ([
                ['description', 'ASC', [2, 3, 1]],
                ['create_time', 'up', [1, 2, 3]],
                ['display_label', 'DESC', [3, 2, 1]],
                [['id'], ['ascending'], [3, 2, 1]],
            ] as [$field, $direction, $expected]) {
                $url = $path.'?'.http_build_query([
                    'orderby' => $field, 'sorting' => $direction, 'page' => 1, 'limit' => 20,
                ]);
                $response = $this->getJson($url, ['Authorization' => 'JWT '.$token])
                    ->assertOk()->assertJsonPath('status', 200);
                $this->assertSame($expected, array_column($response->json($list), 'id'));
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_keeps_supported_sort_fields_and_rejects_malformed_order_parameters(): void
    {
        config(['app.page_size' => 10, 'app.client_care_trigger' => []]);
        Mockery::mock('overload:app\\admin\\model\\PluginModel')
            ->shouldReceive('getList')->with('sms')->andReturn([]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        foreach ([
            '/admin/config_message/template_list' => ['title', 'templates', 'id', [1, 2, 3]],
            '/admin/client_care/care_list' => ['name', 'care_list', 'care_id', [3, 2, 1]],
        ] as $path => [$field, $list, $id, $default]) {
            $response = $this->getJson($path)->assertOk()->assertJsonPath('status', 200);
            $this->assertSame($default, array_column($response->json($list), $id));
            $response = $this->getJson($path.'?'.http_build_query(['order' => $field, 'order_method' => 'ASC']))
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertSame([2, 3, 1], array_column($response->json($list), $id));
            foreach ([['order' => 'display_label'], ['order' => [$field]], ['order_method' => 'up'], ['order_method' => ['ASC']]] as $query) {
                $this->getJson($path.'?'.http_build_query($query))->assertOk()->assertJsonPath('status', 400);
            }
        }

        $response = $this->getJson('/admin/config_message/template_list?order=type&order_method=desc')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([1, 1, 0], array_column($response->json('templates'), 'range_type'));
    }
}
