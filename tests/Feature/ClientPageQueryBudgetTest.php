<?php

namespace Tests\Feature;

use App\Support\ClientRequestRecord;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientPageQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();

        $tables = [
            'configuration', 'clients', 'system_message', 'hook', 'hook_plugin', 'plugin',
            'certifi_person', 'certifi_company', 'client_groups', 'developer', 'customfields',
            'customfieldsvalues', 'user', 'menu_active', 'menus', 'nav', 'friendly_links', 'cart_session',
        ];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        Schema::create('options', static fn (Blueprint $table) => $table->id());

        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'query-budget-client'],
            ['setting' => 'company_name', 'value' => 'Query Budget Cloud'],
            ['setting' => 'domain', 'value' => 'http://localhost'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
            ['setting' => 'second_verify_action_home_type', 'value' => ''],
            ['setting' => 'buy_product_must_bind_phone', 'value' => '1'],
            ['setting' => 'company_email', 'value' => ''],
            ['setting' => 'company_profile', 'value' => ''],
            ['setting' => 'main_address', 'value' => ''],
            ['setting' => 'main_phone', 'value' => ''],
            ['setting' => 'company_qq', 'value' => ''],
            ['setting' => 'beta_version', 'value' => 'fixture'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Fixture Client', 'status' => 1],
            ['id' => 8, 'username' => 'Other Client', 'status' => 1],
        ]);
        DB::table('system_message')->insert([
            ['uid' => 7, 'type' => 1, 'read_time' => 0, 'delete_time' => 0],
            ['uid' => 7, 'type' => 1, 'read_time' => 0, 'delete_time' => 0],
            ['uid' => 7, 'type' => 2, 'read_time' => 1, 'delete_time' => 0],
            ['uid' => 7, 'type' => 3, 'read_time' => 0, 'delete_time' => 1],
            ['uid' => 7, 'type' => 4, 'read_time' => 0, 'delete_time' => 0],
            ['uid' => 7, 'type' => 5, 'read_time' => 0, 'delete_time' => 0],
            ['uid' => 8, 'type' => 1, 'read_time' => 0, 'delete_time' => 0],
        ]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_signed_in_page_reads_shared_configuration_client_and_unread_totals_once(): void
    {
        config(['app.debug' => true]);
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        app(SiteDataCache::class)->clear();
        DB::enableQueryLog();

        $this->get('/security', ['Authorization' => 'Bearer '.$jwt])->assertOk()
            ->assertSee('Fixture Client')
            ->assertSee('console.info("[ZJMF] 页面性能"', escape: false);

        $setting = \Tests\Support\RenderedViewData::first()['Setting'];
        $this->assertSame('Query Budget Cloud', $setting['company_name']);
        $this->assertSame(3, $setting['unread_num']);
        $this->assertSame([
            ['id' => 1, 'name' => 'work_order_message', 'unread_num' => 2],
            ['id' => 2, 'name' => 'product_news', 'unread_num' => 0],
            ['id' => 3, 'name' => 'on_site_news', 'unread_num' => 0],
            ['id' => 4, 'name' => 'event_news', 'unread_num' => 1],
        ], $setting['unread_nav']);
        foreach (['configuration', 'clients', 'system_message'] as $table) {
            $queries = $this->selects($table);
            $this->assertCount(1, $queries, implode("\n", array_column($queries, 'query')));
        }
        $this->assertEmpty($this->selects('hook_plugin'));
        $this->assertEmpty($this->selects('hook'));
    }

    public function test_current_client_projection_observes_writes_and_does_not_hide_new_status_on_next_request(): void
    {
        Route::get('/api/__test/client-record/current', function () {
            $before = ClientRequestRecord::read(7)['status'];
            DB::table('clients')->where('id', 7)->update(['status' => 2]);

            return response()->json(['before' => $before, 'after' => ClientRequestRecord::read(7)['status']]);
        })->middleware('zjmf.check');
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Fixture Client'])];

        $this->getJson('/api/__test/client-record/current', $headers)
            ->assertOk()->assertExactJson(['before' => 1, 'after' => 2]);
        $this->getJson('/api/__test/client-record/current', $headers)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('before');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_native_layout_skips_full_profile_collections_and_retired_marketplace_reads(): void
    {
        DB::table('customfields')->insert(['id' => 31, 'type' => 'client', 'fieldname' => 'User field']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 31, 'relid' => 7, 'value' => 'Owned value']);
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7])];
        DB::enableQueryLog();
        $this->get('/security', $headers)->assertOk()->assertSee('Fixture Client');
        $this->assertCount(0, $this->selects('developer'));
        $this->assertCount(0, $this->selects('client_groups'));
        $this->assertCount(0, $this->selects('customfieldsvalues'));
        // Only the shared depot definition is loaded; client custom fields are not.
        $this->assertCount(1, $this->selects('customfields'));
        DB::flushQueryLog();
        $this->getJson('/user_info', $headers)->assertOk()->assertJsonPath('developer', [])
            ->assertJsonStructure(['user', 'customs', 'gateways', 'client_group'])
            ->assertJsonPath('customs.0.value', 'Owned value');
        $this->assertCount(0, $this->selects('developer'));
        $this->assertCount(1, $this->selects('client_groups'));
        $this->assertCount(2, $this->selects('customfields'));
    }

    public function test_certification_reuse_keeps_first_row_display_and_any_approved_authorization_semantics(): void
    {
        DB::table('certifi_company')->insert([
            ['auth_user_id' => 7, 'status' => 3, 'auth_real_name' => 'Pending'],
            ['auth_user_id' => 7, 'status' => 1, 'auth_real_name' => 'Approved'],
        ]);
        Route::get('/api/__test/client/certification', function () {
            $profile = app(\App\Services\Clients\ClientProfile::class);
            return response()->json(['display' => $profile->certificate(7), 'approved' => checkCertify(7), 'repeat' => checkCertify(7)]);
        });
        DB::enableQueryLog();
        $this->getJson('/api/__test/client/certification')->assertJsonPath('display.status', 2)->assertJsonPath('approved', true);
        $this->assertCount(1, $this->selects('certifi_company'));
        $this->assertCount(1, $this->selects('certifi_person'));
        DB::beginTransaction();
        DB::table('certifi_company')->update(['status' => 3]);
        $this->assertFalse(checkCertify(7));
        DB::rollBack();
        $this->assertTrue(checkCertify(7));
    }

    public function test_public_depot_is_shared_and_invalidated_after_direct_value_changes(): void
    {
        DB::table('customfields')->insert(['id' => 31, 'type' => 'depot', 'fieldname' => 'Address']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 31, 'value' => 'Before']);
        Route::get('/api/__test/site/depot', static fn () => response()->json(app(\App\Services\Theme\SiteViewData::class)->getDepot()));
        $this->getJson('/api/__test/site/depot')->assertExactJson(['Address' => 'Before']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/__test/site/depot')->assertExactJson(['Address' => 'Before']);
        $this->assertCount(0, $this->selects('customfields'));
        $this->assertCount(0, $this->selects('customfieldsvalues'));
        DB::table('customfieldsvalues')->where('fieldid', 31)->update(['value' => 'After']);
        $this->getJson('/api/__test/site/depot')->assertExactJson(['Address' => 'After']);
    }

    public function test_reading_the_cart_does_not_create_or_refresh_its_persistent_row(): void
    {
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 5)->default(1);
            $table->integer('default')->default(1);
        });
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('clients')->where('id', 7)->update(['currency' => 1]);
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7])];
        $this->getJson('/cart/get_shop_data', $headers)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cart_products', []);
        $this->assertSame(0, DB::table('cart_session')->count());
        DB::table('cart_session')->insert(['uid' => 7, 'update_time' => 12, 'expire_time' => 34,
            'cart_data' => json_encode(['uid' => 7, 'products' => [], 'promo' => ''])]);
        $before = (array) DB::table('cart_session')->sole();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/cart/get_shop_data', $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($before, (array) DB::table('cart_session')->sole());
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/^(?:insert|update|delete)\b.*\bshd_cart_session\b/i', $query['query']);
        }
    }

    private function selects(string $table): array
    {
        return array_values(array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^select\b.*\bfrom\s+["`]?shd_'.$table.'\b/i', $query['query']) === 1));
    }
}
