<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserManageController;
use App\Services\Logic\AdminClientService;
use App\Services\PluginManager;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminUserManageMissingDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private UserManageController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'host', 'products', 'currencies',
            'activity_log', 'admin_log', 'plugin', 'certifi_log', 'certifi_person',
            'certifi_company', 'clients_track_record', 'clients_track_remark',
        ]);
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'is_sale' => 0, 'only_mine' => 0, 'user_login' => 'fixture-admin'],
            ['id' => 2, 'user_status' => 1, 'is_sale' => 1, 'only_mine' => 1, 'user_login' => 'fixture-sale'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'sale_id' => 2, 'username' => 'Owned client', 'currency' => 1, 'notes' => 'Owned notes', 'track_status' => 1],
            ['id' => 8, 'sale_id' => 3, 'username' => 'Other client', 'currency' => 1, 'notes' => 'Other notes', 'track_status' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture product', 'type' => 'hosting']);
        foreach ([7, 8] as $uid) {
            DB::table('host')->insert([
                'id' => $uid * 10, 'uid' => $uid, 'productid' => 11, 'amount' => '13.55',
                'firstpaymentamount' => '11.25', 'billingcycle' => 'monthly', 'domainstatus' => 'Active',
            ]);
            DB::table('certifi_log')->insert(['id' => $uid * 10 + 1, 'uid' => $uid, 'status' => 1]);
        }
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->bindController($this->app->make(AdminClientService::class));
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function missingIdentifiers(): array
    {
        return [
            'host customer' => ['GET', '/admin/hostbyuid', [], 400],
            'host customer zero' => ['GET', '/admin/hostbyuid?uid=0', [], 400],
            'referral customer zero' => ['GET', '/admin/profile/getclients/0', [], 400],
            'certificate history' => ['GET', '/admin/cerify_history_log', [], 400],
            'removed certificate history' => ['GET', '/admin/cerify_history_log?id=999', [], 400],
            'certificate download' => ['GET', '/admin/certifi_download', [], 400],
            'certificate download type' => ['GET', '/admin/certifi_download?id=71', [], 400],
            'removed certificate download' => ['GET', '/admin/certifi_download?id=999&type=0', [], 400],
            'personal certificate' => ['GET', '/admin/certifi_person_download', [], 400],
            'personal certificate type' => ['GET', '/admin/certifi_person_download?client_id=7', [], 400],
            'tracking customer' => ['GET', '/admin/track_record', [], 400],
            'tracking removed customer' => ['GET', '/admin/track_record?uid=999', [], 400],
            'tracking status customer' => ['POST', '/admin/track_status', [], 400],
            'tracking status' => ['POST', '/admin/track_status', ['uid' => 7], 400],
            'notes customer' => ['GET', '/admin/get_client_notes', [], 400],
            'notes removed customer' => ['GET', '/admin/get_client_notes?uid=999', [], 400],
            'notes write customer' => ['POST', '/admin/post_client_notes', [], 400],
            'notes omitted value' => ['POST', '/admin/post_client_notes', ['uid' => 7], 400],
            'sales binding identifiers' => ['POST', '/admin/bind_sale', [], 400],
            'certificate status type' => ['POST', '/admin/certifi_status', ['uid' => 7, 'status' => 1], 400],
            'certificate missing record' => ['POST', '/admin/certifi_status', ['uid' => 7, 'status' => 1, 'type' => 1], 400],
        ];
    }

    #[DataProvider('missingIdentifiers')]
    public function test_required_identifiers_or_missing_records_return_business_errors_without_modifying_customers(
        string $method, string $path, array $payload, int $status,
    ): void {
        $original = DB::table('clients')->orderBy('id')->get()->toArray();
        $this->json($method, $path, $payload)->assertOk()->assertJsonPath('status', $status);
        $this->assertEquals($original, DB::table('clients')->orderBy('id')->get()->toArray());
    }

    public function test_host_list_defaults_currency_and_pagination_without_changing_amounts(): void
    {
        $this->getJson('/admin/hostbyuid?uid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('total', 1)->assertJsonPath('hosts.0.hid', 70)
            ->assertJsonPath('hosts.0.amount', '¥13.55元');
        $this->assertEquals('13.55', DB::table('host')->where('id', 70)->value('amount'));
        $this->getJson('/admin/hostbyuid?uid=999')->assertOk()->assertJsonPath('hosts', []);
    }

    public function test_missing_currency_and_unknown_host_dictionary_entries_do_not_destroy_the_amount(): void
    {
        DB::table('currencies')->delete();
        DB::table('host')->where('id', 70)->update(['billingcycle' => 'legacy', 'domainstatus' => 'legacy']);
        $this->getJson('/admin/hostbyuid?uid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('hosts.0.amount', '13.55')->assertJsonPath('hosts.0.billingcycle', '')
            ->assertJsonPath('hosts.0.domainstatus', '');
    }

    public static function hostPagination(): array
    {
        return ['default normal' => [false, false], 'explicit normal' => [false, true],
            'default ticket' => [true, false], 'explicit ticket' => [true, true]];
    }

    #[DataProvider('hostPagination')]
    public function test_host_pagination_defaults_before_integer_conversion_and_keeps_explicit_values(bool $ticket, bool $explicit): void
    {
        config(['page' => 2, 'limit' => 7]);
        $service = Mockery::mock(AdminClientService::class);
        $service->shouldReceive($ticket ? 'ticketHostPage' : 'hostPage')->once()->withArgs(function (...$arguments) use ($ticket, $explicit): bool {
            $this->assertSame(7, $arguments[0]);
            $offset = $ticket ? 2 : 1;
            $this->assertSame($explicit ? 3 : 2, $arguments[$offset]);
            $this->assertSame($explicit ? 5 : 7, $arguments[$offset + 1]);
            return true;
        })->andReturn([0, []]);
        $this->bindController($service);
        $this->getJson('/admin/hostbyuid?uid=7'.($ticket ? '&source=ticket' : '').($explicit ? '&page=3&limit=5' : ''))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('hosts', []);
    }

    public function test_ticket_host_projection_keeps_the_related_host_and_currency(): void
    {
        $this->getJson('/admin/hostbyuid?uid=7&source=ticket&hostid=70')->assertOk()
            ->assertJsonPath('hosts.0.related', 1)->assertJsonPath('hosts.0.amount', '¥13.55元')
            ->assertJsonPath('hosts.0.firstpaymentamount', '¥11.25元');
    }

    public function test_referral_lookup_without_username_keeps_the_existing_customer_exclusion(): void
    {
        $this->getJson('/admin/profile/getclients/7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 8);
    }

    public function test_log_list_defaults_optional_customer_and_order_without_reading_another_customers_logs(): void
    {
        DB::table('activity_log')->insert(['uid' => 7, 'description' => 'Owned log']);
        $this->getJson('/admin/log_record')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.log_list', [])->assertJsonPath('data.count', 0);
        $this->getJson('/admin/log_record?uid=7')->assertOk()->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.log_list.0.description', 'Owned log');
    }

    public static function certificationPagination(): array
    {
        return ['default list' => [false, false], 'explicit list' => [false, true],
            'default history' => [true, false], 'explicit history' => [true, true]];
    }

    #[DataProvider('certificationPagination')]
    public function test_certification_pages_keep_safe_default_and_explicit_page_metadata(bool $history, bool $explicit): void
    {
        config(['page' => 2, 'limit' => 7]);
        $this->getJson('/admin/'.($history ? 'cerify_history_log?id=71' : 'cerify_log_list?').($explicit ? '&page=3&limit=5' : ''))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.page', $explicit ? 3 : 2)
            ->assertJsonPath('data.limit', $explicit ? 5 : 7);
    }

    public static function salesRestrictedActions(): array
    {
        return [
            ['GET', '/admin/hostbyuid?uid=8', []],
            ['GET', '/admin/track_record?uid=8', []],
            ['GET', '/admin/get_client_notes?uid=8', []],
            ['POST', '/admin/track_status', ['uid' => 8, 'track_status' => 2]],
            ['POST', '/admin/post_client_notes', ['uid' => 8, 'notes' => 'must not change']],
            ['GET', '/admin/cerify_history_log?id=81', []],
            ['GET', '/admin/certifi_download?id=81&type=0', []],
            ['GET', '/admin/log_record?uid=8', []],
            ['GET', '/admin/certifi_person_download?client_id=8', []],
            ['GET', '/admin/profile/getclients/8', []],
        ];
    }

    #[DataProvider('salesRestrictedActions')]
    public function test_sales_scope_still_rejects_another_customers_records_before_reading_or_writing(
        string $method, string $path, array $payload,
    ): void {
        $this->withSession(['ADMIN_ID' => 2]);
        $this->controller->user = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0];
        $this->controller->str = [7];
        $this->json($method, $path, $payload)->assertOk()->assertJsonPath('status', 409);
        $this->assertSame('Other notes', DB::table('clients')->where('id', 8)->value('notes'));
        $this->assertSame(1, (int) DB::table('clients')->where('id', 8)->value('track_status'));
    }

    public function test_owned_tracking_notes_and_writes_keep_their_normal_behavior(): void
    {
        $this->withSession(['ADMIN_ID' => 2]);
        $this->controller->user = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0];
        $this->controller->str = [7];
        $this->getJson('/admin/track_record?uid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.list', [])->assertJsonPath('data.track_status', 1);
        $this->getJson('/admin/get_client_notes?uid=7')->assertOk()->assertJsonPath('data.notes', 'Owned notes');
        $this->postJson('/admin/track_status', ['uid' => 7, 'track_status' => 2])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/post_client_notes', ['uid' => 7, 'notes' => 'New owned notes'])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('New owned notes', DB::table('clients')->where('id', 7)->value('notes'));
        $this->assertSame(2, (int) DB::table('clients')->where('id', 7)->value('track_status'));
    }

    public function test_input_identity_does_not_replace_the_admin_session(): void
    {
        session()->forget('ADMIN_ID');
        $this->getJson('/admin/hostbyuid?uid=7&admin_id=1')->assertOk()->assertJsonPath('status', 405);
    }

    private function bindController(AdminClientService $service): void
    {
        $this->controller = (new \ReflectionClass(UserManageController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(UserManageController::class, 'clients'))->setValue($this->controller, $service);
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($this->controller, new Request());
        foreach (['getImage' => '/fixture-certificates/', 'saveImage' => '/nonexistent-fixture-certificates/'] as $field => $value) {
            (new \ReflectionProperty(UserManageController::class, $field))->setValue($this->controller, $value);
        }
        $this->controller->user = ['id' => 1];
        $this->app->instance(UserManageController::class, $this->controller);
    }
}
