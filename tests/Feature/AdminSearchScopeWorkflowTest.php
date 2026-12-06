<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\IndexController;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminSearchScopeWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'certifi_company', 'certifi_person', 'certifi_log',
            'wechat_user', 'client_groups', 'host',
        ]);
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('substring_index', static function ($value, $delimiter, $count) {
                return $delimiter === '' ? '' : implode($delimiter, array_slice(explode($delimiter, (string) $value), 0, $count));
            }, 3);
        }
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        for ($id = 1; $id <= 3; $id++) {
            DB::table('clients')->insert([
                'id' => $id, 'username' => 'Scoped '.$id, 'status' => 1, 'create_time' => 100 + $id,
            ]);
            DB::table('certifi_company')->insert(['auth_user_id' => $id, 'status' => 1]);
            DB::table('certifi_person')->insert(['auth_user_id' => $id, 'status' => 1]);
        }
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function salesScopes(): iterable
    {
        yield 'administrator sees all' => [['id' => 1], [], 3, [3], [2]];
        yield 'sales scope filters both count and pages' => [['id' => 2, 'is_sale' => 1], [1, 3], 2, [3], [1]];
        yield 'empty sales scope does not fall back to all clients' => [['id' => 2, 'is_sale' => 1], [], 0, [], []];
    }

    #[DataProvider('salesScopes')]
    public function test_client_search_preserves_sales_scope_counts_and_page_order(
        array $user, array $allowed, int $count, array $firstPage, array $secondPage,
    ): void {
        $this->bindSearchController($user, $allowed);
        $payload = ['table' => 'Client', 'key' => 'username', 'value' => 'Scoped', 'limit' => 1];
        $first = $this->postJson('/admin/searchfornamelist', $payload + ['uid' => 99, 'admin_id' => 99])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', $count)
            ->assertJsonPath('action', 'searchfornameList');
        $this->assertSame($firstPage, array_column($first->json('list'), 'id'));
        $second = $this->postJson('/admin/searchfornamelist', $payload + ['page' => 2])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', $count);
        $this->assertSame($secondPage, array_column($second->json('list'), 'id'));
    }

    public function test_global_client_search_reuses_the_existing_sales_visibility(): void
    {
        $this->bindSearchController(['id' => 2, 'is_sale' => 1], [2]);
        $response = $this->getJson('/admin/searchlist1?value=Scoped')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([2], array_column($response->json('data.0.Ticket.list'), 'id'));

        $this->getJson('/admin/searchlist1?value=missing')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.0.Ticket.list', []);
    }

    private function bindSearchController(array $user, array $allowed): void
    {
        $controller = (new \ReflectionClass(IndexController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->getUserCtol = (object) ['user' => $user, 'str' => $allowed];
        $controller->data = ['Client' => [['ab_name' => 'username', 'name' => 'cli.username', 'type' => 1]]];
        $this->app->instance(IndexController::class, $controller);
    }
}
