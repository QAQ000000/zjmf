<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminBaseController;
use App\Http\Controllers\Admin\WithdrawController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IncomeWithdrawalAvailabilityTest extends TestCase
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

        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        // Omit unrelated constructor hooks, keeping the actual routes and AdminCheck.
        $controller = (new \ReflectionClass(WithdrawController::class))->newInstanceWithoutConstructor();
        $this->app->instance(WithdrawController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function endpointMethods(): array
    {
        return ['list' => ['GET'], 'review' => ['POST']];
    }

    #[DataProvider('endpointMethods')]
    public function test_legacy_endpoint_stays_inside_admin_middleware(string $method): void
    {
        $route = Route::getRoutes()->match(Request::create('/admin/withdraw/withdraw', $method));
        $this->assertSame(WithdrawController::class.'@withdraw', $route->getActionName());
        $this->assertContains('admin.check', $route->gatherMiddleware());
        $this->assertTrue(is_subclass_of(WithdrawController::class, AdminBaseController::class));
    }

    #[DataProvider('endpointMethods')]
    public function test_missing_legacy_module_returns_an_explicit_error_without_a_fake_list_or_writes(string $method): void
    {
        DB::enableQueryLog();
        $this->withSession(['ADMIN_ID' => 1])->json($method,
            '/admin/withdraw/withdraw?page=1&limit=100&order=id&sort=desc',
            $method === 'POST' ? ['id' => 17, 'status' => 'Active'] : []
        )->assertOk()->assertJsonPath('status', 501)
            ->assertJsonPath('msg', '当前版本暂不支持收益提现，无法加载或审核提现记录')
            ->assertJsonMissingPath('data');

        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
    }

    #[DataProvider('endpointMethods')]
    public function test_input_cannot_impersonate_a_logged_in_admin(string $method): void
    {
        $this->json($method, '/admin/withdraw/withdraw', [
            'uid' => 1, 'admin_id' => 1, 'ADMIN_ID' => 1,
        ])->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');
    }
}
