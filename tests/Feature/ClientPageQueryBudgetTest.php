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
            'configuration', 'clients', 'system_message', 'hook_plugin', 'plugin',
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
        $hookQueries = $this->selects('hook_plugin');
        $this->assertNotEmpty($hookQueries);
        $this->assertSame(array_unique(array_column($hookQueries, 'bindings'), SORT_REGULAR), array_column($hookQueries, 'bindings'));
        $this->assertCount(1, array_filter($hookQueries, static fn (array $query): bool => in_array('user_action_log', $query['bindings'], true)));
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

    private function selects(string $table): array
    {
        return array_values(array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^select\b.*\bfrom\s+["`]?shd_'.$table.'\b/i', $query['query']) === 1));
    }
}
