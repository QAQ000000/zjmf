<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminPromotionSettingsContractTest extends TestCase
{
    use ProductEditDatabase;

    public function test_legacy_promotion_page_reads_and_saves_the_current_setting_names(): void
    {
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'configuration', 'role_user', 'ticket_department', 'user', 'user_token',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'promotion-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('ticket_department')->insert([
            ['id' => 7, 'name' => 'Support'],
            ['id' => 8, 'name' => 'Promotion'],
        ]);
        foreach ([
            'cookie_clientarea_nmae' => 'promotion-test',
            'affiliate_enabled' => '1', 'affiliate_percent' => '5', 'affiliate_payout' => '20',
            'affiliate_links' => '/initial-support', 'affiliate_department' => '7',
            'affiliate_bonusde_posit' => '1', 'affiliate_invited' => '0', 'affiliate_cookie' => '30',
            'affiliate_is_authentication' => '0', 'affiliate_delay_commission' => '3',
            'affiliate_is_reorder' => '0', 'affiliate_is_renew' => '1',
            'affiliate_renew' => '7', 'affiliate_renew_type' => '2',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);

        $url = '/admin/config_general/affiliate';
        $config = $this->getJson($url)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.department_list', [['id' => 7, 'name' => 'Support'], ['id' => 8, 'name' => 'Promotion']])
            ->assertJsonPath('data.config_value.affiliate_bates', '5')
            ->assertJsonPath('data.config_value.affiliate_withdraw', '20')
            ->assertJsonPath('data.config_value.affiliate_url', '/initial-support')
            ->json('data.config_value');
        $changes = [
            'affiliate_bates' => '6.25', 'affiliate_withdraw' => '25',
            'affiliate_department' => '8', 'affiliate_url' => '/help?source=promote&tab=support',
        ];
        $this->postJson($url, array_replace($config, $changes, ['affiliate_department' => '99']))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('configuration', ['setting' => 'affiliate_bates']);

        $this->postJson($url, array_replace($config, $changes))->assertOk()->assertJsonPath('status', 200);
        $saved = $this->getJson($url)->assertOk()->assertJsonPath('status', 200);
        foreach ($changes as $setting => $value) {
            $this->assertDatabaseHas('configuration', compact('setting', 'value'));
            $saved->assertJsonPath('data.config_value.'.$setting, $value);
        }
        $saved->assertJsonPath('data.config_value.affiliate_renew', '7')
            ->assertJsonPath('data.config_value.affiliate_cookie', '30');
    }
}
