<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserManageController;
use App\Services\Logic\AdminClientService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class ClientStatusDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));
        }
        DB::table('user')->insert(['id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1]);
        DB::table('invoices')->insert(['id' => 1, 'uid' => 7, 'status' => 'Unpaid', 'delete_time' => 0, 'subtotal' => 10]);

        // Preserve the real actions while omitting constructor hooks unrelated to status display.
        $controller = (new \ReflectionClass(UserManageController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(UserManageController::class, 'clients'))->setValue($controller, $this->app->make(AdminClientService::class));
        $this->app->instance(UserManageController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function clientStatuses(): array
    {
        return [
            'disabled summary' => ['summary', 0, '停用'],
            'enabled summary' => ['summary', 1, '正常'],
            'closed summary' => ['summary', 2, '关闭'],
            'disabled profile' => ['profile', 0, '停用'],
            'enabled profile' => ['profile', 1, '正常'],
        ];
    }

    #[DataProvider('clientStatuses')]
    public function test_client_status_labels_reach_the_real_admin_response(string $action, int $status, string $label): void
    {
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'status-test-client', 'status' => $status,
            'api_open' => 0, 'currency' => 1, 'create_time' => 1700000000,
        ]);
        $originalClient = (array) DB::table('clients')->find(7);
        DB::enableQueryLog();

        $url = $action === 'summary' ? '/admin/summary?client_id=7' : '/admin/profile/7';
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson($url)
            ->assertOk()->assertJson(['status' => 200]);

        if ($action === 'summary') {
            $response->assertJsonPath('other_info.status', $label)
                ->assertJsonPath('summary.api_open', 0);
        } else {
            $response->assertJsonPath('profile.status', $status)
                ->assertJsonPath('client_status.0.status', '停用')
                ->assertJsonPath('client_status.1.status', '正常')
                ->assertJsonPath('client_status.'.$status.'.status', $label);
        }

        $this->assertSame($originalClient, (array) DB::table('clients')->find(7));
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_client_summary_omits_missing_oauth_drivers_and_preserves_bindings(): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'fixture', 'currency' => 1]);
        foreach (['missingfixture', 'weixin'] as $order => $name) {
            DB::table('plugin')->insert([
                'module' => 'oauth', 'name' => $name, 'title' => $name, 'config' => '{}', 'status' => 1, 'order' => $order,
            ]);
            DB::table('clients_oauth')->insert(['uid' => 7, 'type' => $name, 'oauth' => '{"username":"fixture"}']);
        }
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/summary?client_id=7')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'plugins_oauth')
            ->assertJsonPath('plugins_oauth.0.dirName', 'weixin')->assertJsonPath('plugins_oauth.0.username', 'fixture')
            ->assertJsonPath('plugins_oauth.0.oauth', 'bind');
        $this->assertDatabaseCount('clients_oauth', 2);
    }

    public function test_client_summary_combines_due_host_totals_with_the_legacy_filters(): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'status-test-client', 'currency' => 1]);
        $now = time();
        foreach ([
            [1, 7, $now - 60, 'Active', 10],
            [2, 7, $now - 60, 'Pending', 20],
            [3, 7, $now + 86400, 'Active', 30],
            [4, 7, $now + 605000, 'Active', 40],
            [5, 7, 0, 'Active', 50],
            [6, 8, $now - 60, 'Active', 60],
        ] as [$id, $uid, $due, $status, $amount]) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => $uid, 'productid' => 1, 'nextduedate' => $due,
                'domainstatus' => $status, 'firstpaymentamount' => $amount,
            ]);
        }
        DB::table('invoices')->insert([
            ['id' => 2, 'uid' => 7, 'status' => 'Unpaid', 'delete_time' => 1, 'subtotal' => 90],
            ['id' => 3, 'uid' => 8, 'status' => 'Unpaid', 'delete_time' => 0, 'subtotal' => 80],
        ]);

        DB::enableQueryLog();
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/summary?client_id=7')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('being_due_host', ['count' => 3, 'total' => '￥60.00'])
            ->assertJsonPath('due_host', ['count' => 1, 'total' => '￥10.00'])
            ->assertJsonPath('invoices.unpaid.num', 1)
            ->assertJsonPath('invoices.unpaid.total', '￥10.00');
        $dueQueries = array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/\bfrom\s+[`"]host[`"]\s/i', $query['query']) === 1 && str_contains($query['query'], 'nextduedate'));
        $this->assertCount(1, $dueQueries);
    }

    private function createTables(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach ([
                'status', 'api_open', 'currency', 'create_time', 'lastlogin', 'sale_id', 'groupid',
                'sex', 'phone_code', 'marketing_emails_opt_in', 'send_close',
            ] as $column) {
                $table->integer($column)->default(0);
            }
            foreach ([
                'username', 'companyname', 'country', 'province', 'city', 'address1', 'know_us',
                'phonenumber', 'email', 'lastloginip', 'host', 'qq', 'notes', 'profession',
                'signature', 'postcode', 'defaultgateway', 'language',
            ] as $column) {
                $table->string($column)->default('');
            }
            $table->decimal('credit', 10, 2)->default(0);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('user_nickname')->default('status-test-admin');
            $table->unsignedTinyInteger('user_status')->default(1);
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('client_groups', function (Blueprint $table) {
            $table->integer('id');
            $table->string('group_name');
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        foreach ([
            'affiliates_user' => ['uid', 'affid'],
            'affiliates_user_temp' => ['uid', 'affid_uid'],
            'affiliates' => ['id', 'uid'],
            'certifi_person' => ['auth_user_id', 'status'],
            'certifi_company' => ['auth_user_id', 'status'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->integer($column);
                }
            });
        }
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id');
            $table->string('code');
            $table->string('prefix');
            $table->string('suffix');
            $table->integer('default');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('uid');
            $table->string('status');
            $table->integer('delete_time');
            $table->decimal('subtotal', 10, 2);
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->integer('uid');
            $table->integer('delete_time');
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2);
            }
        });
        Schema::create('host', function (Blueprint $table) {
            foreach (['id', 'uid', 'productid', 'nextduedate'] as $column) {
                $table->integer($column);
            }
            $table->decimal('firstpaymentamount', 10, 2);
            $table->string('domainstatus');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id');
            $table->string('type');
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->integer('uid');
            $table->string('status');
        });
        Schema::create('contacts', function (Blueprint $table) {
            $table->integer('uid');
            $table->string('username');
            $table->string('email');
        });
        Schema::create('customfields', function (Blueprint $table) {
            $table->integer('id');
            foreach (['type', 'fieldname', 'fieldtype', 'description', 'fieldoptions', 'regexpr'] as $column) {
                $table->string($column);
            }
            $table->integer('required');
            $table->integer('sortorder');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table) {
            $table->integer('fieldid');
            $table->integer('relid');
            $table->string('value');
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->string('module');
            $table->string('name');
            $table->string('title');
            $table->string('config');
            $table->integer('status');
            $table->integer('order');
        });
        Schema::create('clients_oauth', function (Blueprint $table) {
            $table->integer('uid');
            $table->string('type');
            $table->string('oauth');
        });
    }
}
