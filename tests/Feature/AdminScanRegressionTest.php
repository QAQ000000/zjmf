<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminScanRegressionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'user', 'user_token', 'role', 'role_user', 'auth_access', 'configuration', 'activity_log', 'admin_log',
            'knowledge_base', 'knowledge_base_cats', 'knowledge_base_links', 'knowledge_base_tags',
            'downloadcats', 'clients', 'currencies', 'invoices', 'invoice_items', 'plugin', 'promo_code',
            'credit', 'email_templates', 'message_log', 'customfields', 'product_config_options', 'product_config_options_sub',
            'ticket_department', 'servers', 'server_groups',
        ]);
        DB::table('user')->insert([
            'id' => 1, 'user_login' => 'scan-admin', 'user_status' => 1,
            'last_login_time' => time(), 'last_act_time' => time(),
        ]);
        DB::table('role')->insert(['id' => 1, 'name' => 'Super admin', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->withoutMiddleware(\App\Http\Middleware\PreventBrowserRequestForgery::class);
    }

    public function test_name_list_returns_json_instead_of_debug_output(): void
    {
        $response = $this->getJson('/admin/namelist?value=Client')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('ClientID', $response->json('data')[0]['c.id']);
    }

    public function test_knowledge_article_create_and_empty_tag_edit_succeed(): void
    {
        DB::table('knowledge_base_cats')->insert(['id' => 11, 'name' => 'Guides', 'hidden' => 0]);
        $created = $this->postJson('/admin/knowledge_base/add_article', ['cid' => 11, 'title' => 'Article'])
            ->assertOk()->assertJsonPath('status', 200);
        $articleId = (int) $created->json('aid');

        $this->postJson('/admin/knowledge_base/edit_article_post', [
            'id' => $articleId, 'title' => 'Updated article', 'article' => 'Contents', 'categories' => [11],
            'views' => 0, 'useful' => 0, 'hidden' => 0, 'login_view' => 0, 'host_view' => 0,
            'order' => 0, 'tag' => '', 'public_by' => 'Admin', 'public_time' => '2026-12-18',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('knowledge_base', ['id' => $articleId, 'title' => 'Updated article']);
        $this->assertDatabaseCount('knowledge_base_tags', 0);
    }

    public function test_download_categories_keep_parent_and_optional_description(): void
    {
        DB::table('downloadcats')->insert([
            ['id' => 10, 'parentid' => 0, 'name' => 'Parent A'],
            ['id' => 20, 'parentid' => 0, 'name' => 'Parent B'],
        ]);
        $this->postJson('/admin/downloads/create', ['id' => 10, 'name' => 'Child'])
            ->assertOk()->assertJsonPath('status', 200);
        $childId = (int) DB::table('downloadcats')->where('name', 'Child')->value('id');
        $this->assertDatabaseHas('downloadcats', ['id' => $childId, 'parentid' => 10, 'description' => '']);

        $this->postJson('/admin/downloads/update', [
            'id' => $childId, 'name' => 'Child updated', 'parentcategory' => 20, 'hidden' => 0,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('downloadcats', [
            'id' => $childId, 'parentid' => 20, 'name' => 'Child updated', 'description' => '',
        ]);
    }

    public function test_invoice_creation_requires_an_existing_client(): void
    {
        DB::table('plugin')->insert(['module' => 'gateways', 'name' => 'FixturePay', 'status' => 1]);
        $this->postJson('/admin/add_user_invoice', ['uid' => 999999])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('USER_NOT'));
        $this->postJson('/admin/add_recharge_invoice/999999', ['amount' => 10])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('USER_NOT'));
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);

        DB::table('clients')->insert(['id' => 9, 'username' => 'Client', 'currency' => 1]);
        $this->postJson('/admin/add_user_invoice', ['uid' => '9'])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['uid' => 9, 'payment' => 'FixturePay']);
    }

    public function test_missing_server_group_cannot_reassign_servers(): void
    {
        DB::table('servers')->insert(['id' => 7, 'gid' => 3, 'type' => 'fixture']);
        $this->postJson('/admin/edit_server_groups_post', [
            'id' => 999999, 'group_name' => 'Missing', 'mode' => 1, 'sid' => [7],
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('ID_ERROR'));
        $this->assertDatabaseHas('servers', ['id' => 7, 'gid' => 3]);
    }

    public function test_currency_format_defaults_on_create_and_preserves_legacy_empty_values(): void
    {
        $add = '/admin/currency/add_currency';
        $edit = '/admin/currency/edit_currency_post';
        $this->postJson($add, ['code' => 'USD', 'rate' => 7, 'format' => 5])->assertJsonPath('status', 400);
        $this->postJson($add, ['code' => 'USD', 'rate' => 7])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('currencies', ['code' => 'USD', 'format' => '1']);
        $this->postJson($edit, ['id' => 1, 'rate' => 2, 'format' => ''])->assertJsonPath('status', 200);
        $this->postJson($edit, ['id' => 1, 'rate' => 3, 'format' => 'bad'])->assertJsonPath('status', 400);
        $this->assertDatabaseHas('currencies', ['id' => 1, 'format' => '', 'rate' => 2]);
        $this->postJson($edit, ['id' => 1, 'format' => '4'])->assertJsonPath('status', 200);
        $this->postJson($edit, ['id' => 1, 'format' => ''])->assertJsonPath('status', 400);
        $this->postJson($edit, ['id' => 1, 'rate' => 4])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('currencies', ['id' => 1, 'format' => '4', 'rate' => 4]);
    }

    public function test_recharge_invoice_accepts_omitted_notes(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'addfunds_minimum', 'value' => '1'],
            ['setting' => 'addfunds_maximum', 'value' => '100'],
        ]);
        DB::table('clients')->insert([
            'id' => 9, 'username' => 'Client', 'currency' => 1, 'defaultgateway' => 'FixturePay',
        ]);
        DB::table('plugin')->insert([
            'id' => 9, 'module' => 'gateways', 'name' => 'FixturePay', 'title' => 'Fixture pay', 'status' => 1,
        ]);

        $this->postJson('/admin/add_recharge_invoice/9', ['amount' => 10])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['uid' => 9, 'type' => 'recharge', 'notes' => '']);
    }

    public function test_noop_credit_update_is_success_and_missing_row_is_an_error(): void
    {
        DB::table('clients')->insert(['id' => 9, 'username' => 'Client', 'currency' => 1]);
        DB::table('credit')->insert(['id' => 51, 'uid' => 9, 'description' => 'Same']);

        $this->putJson('/admin/credit/51', ['description' => 'Same'])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', lang('UPDATE SUCCESS'));
        $this->putJson('/admin/credit/999999', ['description' => 'Missing'])
            ->assertOk()->assertJsonPath('status', 400);
    }

    public function test_role_edit_accepts_omitted_optional_remark(): void
    {
        DB::table('role')->insert(['id' => 2, 'name' => 'Support', 'remark' => '', 'status' => 1]);

        $response = $this->postJson('/admin/rbac/edit', [
            'id' => 2, 'name' => 'Support updated', 'status' => 1, 'auth' => [],
        ])->assertOk();
        $this->assertSame(200, $response->json('status'), $response->getContent());

        $this->assertDatabaseHas('role', ['id' => 2, 'name' => 'Support updated', 'remark' => '']);
    }

    public function test_optional_get_parameters_and_empty_lists_do_not_raise_errors(): void
    {
        $this->getJson('/admin/options/edit_config/999999')->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/log_record/smslogm')->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/log_record/delete_log_page')->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/email_template/email_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('email_list', []);
        $this->getJson('/admin/config_certifi/setting')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.certifi_business_author_path_url', '');
    }

    public function test_promotion_page_accepts_preformatted_dates(): void
    {
        DB::table('promo_code')->insert([
            'id' => 71, 'code' => 'DATED', 'type' => 'percent', 'value' => 10,
            'start_time' => 1700000000, 'expiration_time' => 1800000000,
        ]);

        $this->get('/admin/configpromotions')->assertOk();
    }

    public function test_promotion_update_accepts_omitted_value_and_upgrades(): void
    {
        DB::table('promo_code')->insert([
            'id' => 72, 'code' => 'PARTIAL', 'type' => 'percent', 'value' => 10,
            'start_time' => 0, 'expiration_time' => 0, 'upgrades' => 0, 'is_discount' => 0,
        ]);

        $this->postJson('/admin/save_promo_code', [
            'id' => 72, 'code' => 'PARTIAL', 'is_discount' => 1,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('promo_code', ['id' => 72, 'value' => 10, 'upgrades' => 0, 'is_discount' => 1]);
    }

    public function test_affiliate_validation_failure_does_not_partially_save(): void
    {
        DB::table('ticket_department')->insert(['id' => 7, 'name' => 'Support']);
        foreach ([
            'affiliate_enabled' => '1', 'affiliate_bonusde_posit' => '1', 'affiliate_invited' => '0',
            'affiliate_bates' => '5', 'affiliate_type' => '1', 'affiliate_cookie' => '30',
            'affiliate_withdraw' => '20', 'affiliate_is_authentication' => '0',
            'affiliate_delay_commission' => '3', 'affiliate_is_reorder' => '0',
            'affiliate_reorder' => '0', 'affiliate_reorder_type' => '1', 'affiliate_is_renew' => '1',
            'affiliate_renew' => '7', 'affiliate_renew_type' => '2', 'affiliate_department' => '7',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $payload = $this->getJson('/admin/config_general/affiliate')->assertOk()->json('data.config_value');
        $payload['affiliate_bates'] = '9';
        unset($payload['affiliate_renew_type']);
        $before = DB::table('configuration')->orderBy('setting')->pluck('value', 'setting')->all();

        $this->postJson('/admin/config_general/affiliate', $payload)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->orderBy('setting')->pluck('value', 'setting')->all());
    }
}
