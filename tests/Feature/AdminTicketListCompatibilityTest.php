<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminTicketListCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        $this->createTables();
        $this->seedFixtures();
        $this->withoutExceptionHandling();
    }

    public function test_admin_ticket_list_executes_four_element_where_tuples_and_content_search(): void
    {
        $session = [
            'ADMIN_ID' => 1,
            'token' => 'admin-ticket-session-token',
            'AUTH_ROLE_IDS_1' => '1',
        ];

        $defaultResponse = $this->withSession($session)
            ->getJson('/admin/list_ticket')
            ->assertOk()
            ->assertJsonPath('status', 200);

        $this->assertSame([11], array_column($defaultResponse->json('data.list'), 'id'));

        $filteredResponse = $this->withSession($session)
            ->getJson('/admin/list_ticket?dptid=3&status=2&content=Needle')
            ->assertOk()
            ->assertJsonPath('status', 200);

        $this->assertSame([12], array_column($filteredResponse->json('data.list'), 'id'));
    }

    public function test_admin_ticket_search_handles_product_and_client_filter(): void
    {
        $response = $this->withSession([
            'ADMIN_ID' => 1,
            'token' => 'admin-ticket-session-token',
            'AUTH_ROLE_IDS_1' => '1',
        ])->getJson('/admin/client_ticket?productid=5&uid=7&page=1&limit=10')
            ->assertOk()
            ->assertJsonPath('status', 200);

        $this->assertSame([11], array_column($response->json('data.ticket_data'), 'id'));
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->string('user_login')->default('');
            $table->integer('user_status')->default(1);
            $table->integer('last_login_time')->default(0);
            $table->integer('last_act_time')->default(0);
            $table->integer('is_sale')->default(0);
            $table->integer('sale_is_use')->default(0);
            $table->integer('only_mine')->default(0);
            $table->integer('cat_ownerless')->default(0);
            $table->integer('all_sale')->default(0);
        });
        Schema::create('user_token', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id');
            $table->string('token');
            $table->string('device_type')->default('web');
            $table->integer('expire_time')->default(0);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->id();
            $table->integer('role_id');
            $table->integer('user_id');
        });
        Schema::create('auth_rule', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->default('');
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('options', function (Blueprint $table): void {
            $table->id();
            $table->string('option_name');
            $table->text('option_value');
            $table->integer('autoload')->default(1);
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->default('');
            $table->string('email')->default('');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid')->default(0);
            $table->integer('productid')->default(0);
        });
        Schema::create('ticket_department', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->default('');
        });
        Schema::create('ticket_department_admin', function (Blueprint $table): void {
            $table->id();
            $table->integer('admin_id');
            $table->integer('dptid');
        });
        Schema::create('ticket_status', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->default('');
            $table->string('color')->default('#000000');
        });
        Schema::create('ticket', function (Blueprint $table): void {
            $table->id();
            $table->string('tid')->default('');
            $table->integer('uid')->default(0);
            $table->integer('dptid')->default(0);
            $table->integer('host_id')->default(0);
            $table->integer('hostid')->default(0);
            $table->integer('merged_ticket_id')->default(0);
            $table->integer('status')->default(1);
            $table->integer('flag')->default(0);
            $table->integer('handle')->default(0);
            $table->integer('admin_unread')->default(0);
            $table->integer('is_deliver')->default(0);
            $table->integer('is_receive')->default(0);
            $table->string('priority')->default('medium');
            $table->string('email')->default('');
            $table->string('name')->default('');
            $table->string('title')->default('');
            $table->text('content');
            $table->integer('create_time')->default(0);
            $table->integer('last_reply_time')->default(0);
        });
        Schema::create('ticket_reply', function (Blueprint $table): void {
            $table->id();
            $table->integer('tid');
            $table->integer('admin_id')->default(0);
            $table->integer('is_receive')->default(0);
            $table->integer('source')->default(0);
            $table->integer('create_time')->default(0);
            $table->text('content');
        });
    }

    private function seedFixtures(): void
    {
        $now = time();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'admin', 'user_status' => 1, 'last_login_time' => $now]);
        DB::table('user_token')->insert([
            'user_id' => 1, 'token' => 'admin-ticket-session-token', 'device_type' => 'web', 'expire_time' => $now + 3600,
        ]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'cancellation_time', 'value' => '1'],
            ['setting' => 'per_page_limit', 'value' => '50'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Alice', 'email' => 'alice@example.invalid'],
            ['id' => 8, 'username' => 'Bob', 'email' => 'bob@example.invalid'],
        ]);
        DB::table('host')->insert([
            ['id' => 51, 'uid' => 7, 'productid' => 5],
            ['id' => 52, 'uid' => 7, 'productid' => 6],
            ['id' => 53, 'uid' => 8, 'productid' => 5],
        ]);
        DB::table('ticket_department')->insert([
            ['id' => 3, 'name' => 'Support'],
            ['id' => 4, 'name' => 'Sales'],
        ]);
        DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 3]);
        DB::table('ticket_status')->insert([
            ['id' => 1, 'title' => 'Pending', 'color' => '#ff0000'],
            ['id' => 2, 'title' => 'Replied', 'color' => '#00ff00'],
        ]);
        DB::table('ticket')->insert([
            [
                'id' => 11, 'tid' => '100011', 'uid' => 7, 'dptid' => 3, 'host_id' => 51, 'hostid' => 51,
                'merged_ticket_id' => 0, 'status' => 1, 'title' => 'Pending ticket', 'content' => 'First ticket body',
                'create_time' => $now - 100, 'last_reply_time' => $now - 50,
            ],
            [
                'id' => 12, 'tid' => '100012', 'uid' => 7, 'dptid' => 3, 'host_id' => 52, 'hostid' => 52,
                'merged_ticket_id' => 0, 'status' => 2, 'title' => 'Replied ticket', 'content' => 'Needle in ticket',
                'create_time' => $now - 90, 'last_reply_time' => $now - 40,
            ],
            [
                'id' => 13, 'tid' => '100013', 'uid' => 8, 'dptid' => 4, 'host_id' => 53, 'hostid' => 53,
                'merged_ticket_id' => 0, 'status' => 2, 'title' => 'Unauthorized dept', 'content' => 'Needle outside dept',
                'create_time' => $now - 80, 'last_reply_time' => $now - 30,
            ],
            [
                'id' => 14, 'tid' => '100014', 'uid' => 7, 'dptid' => 3, 'host_id' => 51, 'hostid' => 51,
                'merged_ticket_id' => 11, 'status' => 1, 'title' => 'Merged ticket', 'content' => 'Needle inside merged',
                'create_time' => $now - 70, 'last_reply_time' => $now - 20,
            ],
        ]);
    }
}
