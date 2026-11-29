<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RbacController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request as LaravelRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminRoleSaveCompatibilityTest extends TestCase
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
        $this->seedFixtures();

        // Keep admin.check, the real actions, validators, helpers and DB writes;
        // omit unrelated legacy constructor hooks from this isolated regression.
        $controller = (new \ReflectionClass(RbacController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $controller->lang = [
            'Rabc_admin_editRole' => 'Synthetic role %s: %s',
            'Rabc_admin_addRole' => 'Synthetic role %s created',
        ];
        $this->app->instance(RbacController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function requestFormats(): array
    {
        return ['JSON' => ['json'], 'form' => ['form']];
    }

    #[DataProvider('requestFormats')]
    public function test_role_edit_saves_real_permissions_and_reads_them_back(string $format): void
    {
        $unrelatedRole = (array) DB::table('role')->find(3);
        $unrelatedAccess = $this->accessFor(3);
        $this->saveRole($format, '/admin/rbac/edit', [
            'id' => 2, 'name' => 'Saved role', 'remark' => '', 'status' => 0,
            'auth' => [10, 11, 12, 13, 14, -900, 'zjmf-permission-group:root', 'zjmf-permission-group:0'],
            'unexpected' => 'must not become a SQL column',
        ])->assertOk()->assertJsonPath('status', 200);

        $role = (array) DB::table('role')->find(2);
        $this->assertSame('Saved role', $role['name']);
        $this->assertSame('', $role['remark']);
        $this->assertSame(0, $role['status']);
        $this->assertSame('10,11,12,13,14', $role['auth_role']);
        $this->assertGreaterThan(0, $role['update_time']);
        $this->assertSame([10, 11, 12, 13, 14], array_column($this->accessFor(2), 'rule_id'));
        $this->assertSame(DB::table('auth_rule')->orderBy('id')->pluck('name')->all(),
            array_column($this->accessFor(2), 'rule_name'));
        $this->assertSame(['admin_url'], array_values(array_unique(array_column($this->accessFor(2), 'type'))));
        $this->assertSame($unrelatedRole, (array) DB::table('role')->find(3));
        $this->assertSame($unrelatedAccess, $this->accessFor(3));

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/rbac/2')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('role.name', 'Saved role')
            ->assertJsonPath('role.remark', '')
            ->assertJsonPath('role.status', 0);
        $this->assertEqualsCanonicalizing([10, 11, 12, 13, 14], $response->json('auth_select'));
        $this->assertCount(1, DB::table('activity_log')->get());
    }

    #[DataProvider('requestFormats')]
    public function test_role_edit_can_clear_all_permissions(string $format): void
    {
        $unrelatedAccess = $this->accessFor(3);
        $this->saveRole($format, '/admin/rbac/edit', [
            'id' => 2, 'name' => 'Cleared role', 'remark' => '', 'status' => 1,
            // URL-encoded forms represent no checked values with an empty value.
            'auth' => $format === 'json' ? [] : [''],
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('', DB::table('role')->where('id', 2)->value('auth_role'));
        $this->assertSame([], $this->accessFor(2));
        $this->assertSame($unrelatedAccess, $this->accessFor(3));
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/rbac/2')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('auth_select', []);
    }

    #[DataProvider('requestFormats')]
    public function test_role_creation_uses_the_same_comma_field_selection(string $format): void
    {
        $this->saveRole($format, '/admin/rbac', [
            'name' => 'Created role', 'remark' => '', 'status' => 0,
            'auth' => [11, 13, 'zjmf-permission-group:0'],
            'unexpected' => 'ignored',
        ])->assertOk()->assertJsonPath('status', 200);
        $role = DB::table('role')->where('name', 'Created role')->first();
        $this->assertNotNull($role);
        $this->assertSame('', $role->remark);
        $this->assertSame(0, $role->status);
        $this->assertSame('11,13', $role->auth_role);
        $this->assertSame([11, 13], array_column($this->accessFor($role->id), 'rule_id'));
    }

    public function test_role_save_still_requires_an_authenticated_admin_session(): void
    {
        $roles = DB::table('role')->orderBy('id')->get()->all();
        $access = DB::table('auth_access')->orderBy('id')->get()->all();
        $this->postJson('/admin/rbac/edit', [
            'id' => 2, 'name' => 'Input admin', 'remark' => '', 'status' => 1,
            'auth' => [10], 'admin_id' => 1, 'uid' => 1,
        ])->assertOk()->assertJsonPath('status', 405);
        $this->assertEquals($roles, DB::table('role')->orderBy('id')->get()->all());
        $this->assertEquals($access, DB::table('auth_access')->orderBy('id')->get()->all());
    }

    public function test_create_and_edit_pages_keep_all_real_permissions_and_label_unnamed_actions(): void
    {
        $rules = DB::table('auth_rule')->orderBy('id')->get()->all();
        foreach (['/admin/rbac/role_page', '/admin/rbac/2'] as $url) {
            $tree = $this->withSession(['ADMIN_ID' => 1])->getJson($url)
                ->assertOk()->assertJsonPath('status', 200)->json('auths');
            $nodes = $this->flattenTree($tree);
            $real = array_filter($nodes, fn ($node) => is_numeric($node['id']) && $node['id'] > 0);
            $this->assertEqualsCanonicalizing([10, 11, 12, 13, 14], array_column($real, 'id'));
            foreach ($nodes as $node) {
                $this->assertNotSame('', trim($node['title']));
            }
            $indexed = array_column($nodes, null, 'id');
            $this->assertSame('Hidden action', $indexed[11]['title']);
            $this->assertSame('SyntheticController::index', $indexed[12]['title']);
            $this->assertSame('SyntheticController::edit', $indexed[13]['title']);
            $this->assertSame('SyntheticController::inspect', $indexed[14]['title']);
            $this->assertSame(13, $indexed[12]['sublevel'][0]['id']);
            $this->assertSame(14,
                $indexed['zjmf-permission-group:root']['sublevel'][0]['sublevel'][0]['id']);
            $this->assertArrayHasKey('zjmf-permission-group:0', $indexed);
        }
        $this->assertEquals($rules, DB::table('auth_rule')->orderBy('id')->get()->all());
    }

    public function test_only_preserves_tp5_field_lists_defaults_and_falsey_values(): void
    {
        $this->app->instance('request', LaravelRequest::create('/synthetic', 'POST', [
            'id' => 2, 'remark' => '', 'status' => 0, 'enabled' => false, 'auth' => [],
            'nullable' => null, 'profile' => ['name' => 'Nested'], 'profile.name' => 'Literal',
        ]));
        $request = new ThinkRequest();
        $this->assertSame(['id' => 2, 'remark' => '', 'status' => 0, 'enabled' => false, 'auth' => []],
            $request->only('id,remark,status,enabled,auth,missing,nullable'));
        $this->assertSame(['id' => 2, 'auth' => []], $request->only(['id', 'auth']));
        $this->assertSame([
            'id' => 2, 'nullable' => false, 'missing_zero' => 0, 'missing_empty' => '', 'missing_array' => [],
        ], $request->only([
            'id' => 99, 'nullable' => false, 'missing_zero' => 0, 'missing_empty' => '',
            'missing_array' => [], 'missing_null' => null,
        ]));
        $this->assertSame(['profile.name' => 'Literal'], $request->only('profile.name,id/d, id'));
    }

    #[DataProvider('requestFormats')]
    public function test_only_selects_the_requested_input_source(string $format): void
    {
        $request = $format === 'json'
            ? LaravelRequest::create('/synthetic?email=query&query_only=1', 'POST', [], [], [],
                ['CONTENT_TYPE' => 'application/json'], json_encode(['email' => 'body', 'auth' => []]))
            : LaravelRequest::create('/synthetic?email=query&query_only=1', 'POST', ['email' => 'body', 'auth' => []]);
        $this->app->instance('request', $request);
        $shim = new ThinkRequest();
        $this->assertSame(['email' => 'query', 'query_only' => '1'], $shim->only('email,query_only,auth', 'get'));
        $this->assertSame(['email' => 'body', 'auth' => []], $shim->only('email,query_only,auth', 'post'));
        $this->assertSame(['email' => 'body', 'query_only' => '1', 'auth' => []], $shim->only('email,query_only,auth'));
        $this->assertSame('body', $shim->post('email'));
        $this->assertSame(['email' => 'body', 'auth' => []], $shim->post(['email', 'auth/a']));
        $this->assertSame('fallback', $shim->post('query_only', 'fallback'));
        if ($format === 'json') {
            $request->request->replace(['email' => 'native']);
            $this->assertSame(['email' => 'native'], $shim->only('email,auth', 'post'));
        }
    }

    private function saveRole(string $format, string $url, array $payload): TestResponse
    {
        $this->withSession(['ADMIN_ID' => 1]);
        if ($format === 'json') {
            return $this->postJson($url, $payload);
        }
        // Model the values PHP parses from an actual URL-encoded request body.
        parse_str(http_build_query($payload), $form);
        return $this->post($url, $form, ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    private function accessFor(int $roleId): array
    {
        return DB::table('auth_access')->where('role_id', $roleId)->orderBy('rule_id')->get()
            ->map(fn ($row) => (array) $row)->all();
    }

    private function flattenTree(array $tree): array
    {
        $nodes = [];
        foreach ($tree as $node) {
            $nodes[] = $node;
            array_push($nodes, ...$this->flattenTree($node['sublevel'] ?? []));
        }
        return $nodes;
    }

    private function seedFixtures(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin', 'user_email' => 'admin@example.invalid']);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-clientarea'],
            ['setting' => 'second_verify_admin', 'value' => '0'],
        ]);
        DB::table('role')->insert([
            ['id' => 2, 'name' => 'Previous role', 'remark' => 'Previous remark', 'status' => 1, 'auth_role' => '12'],
            ['id' => 3, 'name' => 'Unrelated role', 'remark' => 'Keep', 'status' => 1, 'auth_role' => '10'],
        ]);
        DB::table('auth_rule')->insert([
            ['id' => 10, 'pid' => 0, 'is_display' => 1, 'name' => 'synthetic/menu', 'title' => 'Menu'],
            ['id' => 11, 'pid' => 10, 'is_display' => 0, 'name' => 'app\\admin\\controller\\SyntheticController::save', 'title' => 'Hidden action'],
            ['id' => 12, 'pid' => 0, 'is_display' => 0, 'name' => 'app\\admin\\controller\\SyntheticController::index', 'title' => ''],
            ['id' => 13, 'pid' => 12, 'is_display' => 0, 'name' => 'app\\admin\\controller\\SyntheticController::edit', 'title' => ''],
            ['id' => 14, 'pid' => 0, 'is_display' => 0, 'name' => 'app\\admin\\controller\\SyntheticController::inspect', 'title' => ''],
        ]);
        DB::table('auth_access')->insert([
            ['role_id' => 2, 'rule_id' => 12, 'rule_name' => 'app\\admin\\controller\\SyntheticController::index', 'type' => 'admin_url'],
            ['role_id' => 3, 'rule_id' => 10, 'rule_name' => 'synthetic/menu', 'type' => 'admin_url'],
        ]);
    }

    private function createTables(): void
    {
        Schema::create('role', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'remark', 'auth_role'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('update_time')->default(0);
        });
        Schema::create('auth_rule', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('pid')->default(0);
            $table->integer('is_display')->default(0);
            $table->integer('status')->default(1);
            $table->string('name');
            $table->string('title')->default('');
        });
        Schema::create('auth_access', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('role_id');
            $table->integer('rule_id');
            $table->string('rule_name');
            $table->string('type');
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('role_id');
            $table->integer('user_id');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['user_login', 'user_nickname', 'user_email'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['user', 'usertype', 'description', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['uid', 'create_time', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
