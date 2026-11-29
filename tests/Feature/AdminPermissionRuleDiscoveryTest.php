<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EmailTemplateController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminPermissionRuleDiscoveryTest extends TestCase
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
        DB::table('auth_rule')->insert([
            [
                'id' => 7000,
                'name' => 'APP\\ADMIN\\CONTROLLER\\EMAILTEMPLATECONTROLLER::SENDEMAIL',
                'title' => 'Synthetic existing permission',
                'pid' => 4321,
                'is_display' => 1,
                'status' => 0,
                'app' => 'admin',
                'type' => 'admin_url',
                'url' => '/synthetic-preserved',
            ],
            [
                'id' => 7001,
                'name' => 'unrelated-synthetic-permission',
                'title' => 'Unrelated permission',
                'pid' => 0,
                'is_display' => 1,
                'status' => 1,
                'app' => 'admin',
                'type' => 'admin_url',
                'url' => '/synthetic-unrelated',
            ],
        ]);

        $controller = new class extends EmailTemplateController
        {
            public function __construct() {}

            protected function getAction($module, $controller)
            {
                // Use real filesystem discovery and action parsing for one known
                // controller, keeping this DB regression independent of other modules.
                return $controller === 'EmailTemplateController'
                    ? parent::getAction($module, $controller) : [];
            }
        };
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(EmailTemplateController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_repeated_permission_discovery_preserves_existing_rules_and_does_not_insert_duplicates(): void
    {
        $existing = DB::table('auth_rule')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->withSession(['ADMIN_ID' => 1])
                ->postJson('/admin/email_template/send_email')
                ->assertOk()->assertJsonPath('status', 200);
            $actions = array_column($response->json('data'), 'action');
            $this->assertContains('sendEmail', $actions);
            $this->assertContains('sendEmail1', $actions);

            $firstScan = DB::table('auth_rule')->orderBy('id')->get()
                ->map(fn ($row) => (array) $row)->all();
            $this->assertGreaterThan(count($existing), count($firstScan));
            $this->assertSame($existing, array_slice($firstScan, 0, count($existing)));

            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/email_template/send_email')
                ->assertOk()->assertJsonPath('status', 200);
            $secondScan = DB::table('auth_rule')->orderBy('id')->get()
                ->map(fn ($row) => (array) $row)->all();
            $this->assertSame($firstScan, $secondScan);
            $this->assertCount(count($secondScan), array_unique(array_map(
                fn ($row) => strtolower($row['name']), $secondScan
            )));

            // SQLite accepts backslashes in raw literals, while MySQL consumes
            // them. Verify bound values as well as idempotence to catch that bug.
            $lookups = array_filter(DB::getQueryLog(), fn ($query) =>
                str_contains(strtolower($query['query']), 'lower(name)'));
            $this->assertNotEmpty($lookups);
            foreach ($lookups as $query) {
                $this->assertMatchesRegularExpression('/lower\(name\)\s*=\s*\?/i', $query['query']);
                $this->assertCount(1, $query['bindings']);
                $this->assertStringStartsWith('app\\admin\\controller\\emailtemplatecontroller::',
                    $query['bindings'][0]);
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    private function createTables(): void
    {
        Schema::create('auth_rule', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'app', 'type', 'title', 'url'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('pid')->default(0);
            $table->integer('is_display')->default(0);
        });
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
    }
}
