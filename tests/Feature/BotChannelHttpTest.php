<?php

namespace Tests\Feature;

use App\Services\Bots\BotBindings;
use App\Services\Bots\BotChannels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BotCoreFixtures;
use Tests\TestCase;

final class BotChannelHttpTest extends TestCase
{
    use BotCoreFixtures;

    protected function setUp(): void { parent::setUp(); $this->createBotFixture(); }

    public function test_admin_configuration_requires_permission_and_never_discloses_secrets(): void
    {
        $this->getJson('/admin/bots/channels')->assertOk()->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2]])->getJson('/admin/bots/channels')
            ->assertOk()->assertJsonPath('status', 401);
        $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson('/admin/bots/channels')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0.configured', true);
        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
        $this->assertArrayNotHasKey('token', $response->json('data.0'));
        $this->assertArrayNotHasKey('webhook_secret', $response->json('data.0'));
        $stored = app(BotChannels::class)->get('telegram');
        $this->assertNotSame(self::TOKEN, $stored->token);
        $this->assertSame(self::TOKEN, Crypt::decryptString($stored->token));
        $this->putJson('/admin/bots/channels/telegram', ['mode' => 'webhook'])->assertOk()->assertJsonPath('status', 400);
    }

    public function test_clients_must_authenticate_cannot_spoof_owner_and_contacts_or_api_credentials_are_refused(): void
    {
        $this->getJson('/bots/bindings')->assertOk()->assertJsonPath('status', 405);
        $this->withToken($this->clientToken(7))->postJson('/bots/telegram/challenges', ['owner_id' => 8, 'uid' => 8])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(7, DB::table('bot_challenges')->sole()->owner_id);
        foreach ([['contactid' => 10], ['is_api' => 1]] as $extra) {
            $this->withToken($this->clientToken(7, $extra))->getJson('/bots/bindings')->assertOk()->assertJsonPath('status', 403);
        }
        $this->assertDatabaseCount('bot_challenges', 1);
    }

    public function test_admin_self_binding_does_not_require_configuration_permission_and_never_uses_posted_admin_id(): void
    {
        $response = $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2]])
            ->postJson('/admin/me/bots/telegram/challenges', ['admin_id' => 1])->assertOk()->assertJsonPath('status', 200);
        $challengeId = $response->json('data.id');
        $this->assertSame(2, DB::table('bot_challenges')->sole()->owner_id);
        $this->getJson('/admin/me/bots/challenges/'.$challengeId)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson('/admin/me/bots/challenges/'.$challengeId.'/confirm')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_webhook_requires_secret_and_current_mode_then_uses_the_shared_two_step_binding_handler(): void
    {
        $channels = app(BotChannels::class);
        $channel = $channels->get('telegram');
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        $update = $this->telegramUpdate($challenge['url']);
        $this->postJson('/api/bots/telegram/webhook', $update)->assertForbidden();
        $secret = Crypt::decryptString($channel->webhook_secret);
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)->postJson('/api/bots/telegram/webhook', $update)->assertOk();
        $this->assertDatabaseCount('bot_updates', 0);
        DB::table('bot_channels')->where('id', $channel->id)->update(['mode' => 'webhook']);
        $this->postJson('/api/bots/telegram/webhook', $update)->assertOk();
        $this->postJson('/api/bots/telegram/webhook', $update)->assertOk();
        $this->assertDatabaseCount('bot_updates', 1);
        $this->assertDatabaseCount('bot_bindings', 0);
        $this->withToken($this->clientToken())->postJson('/bots/challenges/'.$challenge['id'].'/confirm')->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/bots/bindings')->assertOk()->assertJsonPath('data.0.binding.display_name', 'Telegram User');
        $this->putJson('/bots/telegram/binding', ['preferences' => ['invoice' => false]])->assertOk()->assertJsonPath('status', 200);
        $this->putJson('/bots/telegram/binding', ['preferences' => ['admin' => true]])->assertOk()->assertJsonPath('status', 400);
        $this->deleteJson('/bots/telegram/binding')->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('bot_bindings', 0);
    }

    public function test_http_validation_and_failed_remote_configuration_preserve_disabled_settings(): void
    {
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->putJson('/admin/bots/channels/telegram', ['mode' => 'other', 'token' => 'secret'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/admin/bots/channels/telegram/toggle', ['enabled' => false])->assertOk()->assertJsonPath('status', 200);
        $this->putJson('/admin/bots/channels/telegram', ['mode' => 'polling', 'token' => 'invalid-token'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Telegram Token 格式无效');
        $this->putJson('/admin/bots/channels/telegram', ['mode' => 'polling', 'token' => ''])->assertOk()->assertJsonPath('status', 200);
        $this->replaceBotHttp(['*deleteWebhook' => Http::response(['ok' => false, 'error_code' => 401], 401)]);
        $this->postJson('/admin/bots/channels/telegram/toggle', ['enabled' => true])->assertOk()->assertJsonPath('status', 400);
        $this->assertFalse((bool) app(BotChannels::class)->get('telegram')->enabled);
        $this->putJson('/admin/bots/channels/telegram', ['mode' => 'webhook', 'webhook_url' => 'https://127.0.0.1/private'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/bots/channels/telegram/toggle', ['enabled' => true])->assertOk()->assertJsonPath('status', 400);
    }

    public function test_client_can_disable_security_and_account_without_changing_other_subscriptions(): void
    {
        DB::table('bot_bindings')->insert(['channel_id' => app(BotChannels::class)->get('telegram')->id,
            'owner_type' => 'client', 'owner_id' => 7, 'external_id' => '7', 'chat_id' => '7',
            'preferences' => '{"invoice":false,"ticket":true,"product":true}']);
        $this->withToken($this->clientToken())->getJson('/bots/bindings')->assertOk()
            ->assertJsonPath('data.0.binding.preferences.security', true)->assertJsonPath('data.0.binding.preferences.account', true);
        $this->putJson('/bots/telegram/binding', ['preferences' => ['security' => false, 'account' => false]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/bots/bindings')->assertOk()->assertJsonPath('data.0.binding.preferences.invoice', false)
            ->assertJsonPath('data.0.binding.preferences.security', false)->assertJsonPath('data.0.binding.preferences.account', false)
            ->assertJsonPath('data.0.binding.preferences.product', true);
        $this->putJson('/bots/telegram/binding', ['preferences' => ['order' => true]])->assertOk()->assertJsonPath('status', 400);
    }

    public function test_administrator_can_disable_own_security_without_client_only_subscription_keys(): void
    {
        DB::table('bot_bindings')->insert(['channel_id' => app(BotChannels::class)->get('telegram')->id,
            'owner_type' => 'admin', 'owner_id' => 2, 'external_id' => '2', 'chat_id' => '2',
            'preferences' => '{"order":false,"ticket":true,"product":true}']);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2]])->getJson('/admin/me/bots/bindings')->assertOk()
            ->assertJsonPath('data.0.binding.preferences.security', true);
        $this->putJson('/admin/me/bots/telegram/binding', ['preferences' => ['security' => false]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/me/bots/bindings')->assertOk()->assertJsonPath('data.0.binding.preferences.order', false)
            ->assertJsonPath('data.0.binding.preferences.security', false)->assertJsonPath('data.0.binding.preferences.product', true);
        $this->putJson('/admin/me/bots/telegram/binding', ['preferences' => ['account' => true]])->assertOk()->assertJsonPath('status', 400);
    }

    public function test_missing_schema_keeps_pages_readable_and_rejects_writes_without_lazy_table_creation(): void
    {
        Schema::drop('bot_challenges');
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson('/admin/bots/channels')
            ->assertOk()->assertJsonPath('data.0.configured', false);
        $this->putJson('/admin/bots/channels/telegram', ['mode' => 'polling'])->assertOk()->assertJsonPath('status', 400);
        $this->withToken($this->clientToken())->getJson('/bots/bindings')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/bots/telegram/challenges')->assertOk()->assertJsonPath('status', 400);
        $this->assertFalse(Schema::hasTable('bot_challenges'));
    }
}
