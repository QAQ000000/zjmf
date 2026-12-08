<?php

namespace Tests\Support;

use App\Services\Bots\BotChannels;
use App\Services\Bots\BotSchema;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

trait BotCoreFixtures
{
    use ProductEditDatabase;

    private const TOKEN = '123456:abcdefghijklmnopqrstuvwxyz123456789';

    private function createBotFixture(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'user', 'role', 'role_user', 'auth_rule',
            'auth_access', 'user_token', 'activity_log', 'admin_log', 'option', 'email_templates']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'bots_fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Client seven', 'status' => 1],
            ['id' => 8, 'username' => 'Client eight', 'status' => 1],
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_login' => 'Admin one', 'user_status' => 1, 'user_type' => 1, 'last_login_time' => time(), 'last_act_time' => time()],
            ['id' => 2, 'user_login' => 'Admin two', 'user_status' => 1, 'user_type' => 1, 'last_login_time' => time(), 'last_act_time' => time()],
        ]);
        DB::table('role')->insert(['id' => 2, 'name' => 'Limited', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        app(BotSchema::class)->ensure();
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake([
            '*getMe' => Http::response(['ok' => true, 'result' => ['id' => 123456, 'is_bot' => true, 'username' => 'FixtureBot']]),
            '*deleteWebhook' => Http::response(['ok' => true, 'result' => true]),
            '*setWebhook' => Http::response(['ok' => true, 'result' => true]),
            '*sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 91]]),
        ]);
        $channels = app(BotChannels::class);
        $channels->save('telegram', ['mode' => 'polling', 'token' => self::TOKEN]);
        $channels->toggle('telegram', true);
        $this->withoutExceptionHandling();
    }

    private function telegramUpdate(string $url, int $updateId = 1, int $externalId = 999): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        return ['update_id' => $updateId, 'message' => ['from' => ['id' => $externalId, 'first_name' => 'Telegram User'],
            'chat' => ['id' => $externalId, 'type' => 'private'], 'text' => '/start '.$query['start']]];
    }

    private function clientToken(int $uid = 7, array $extra = []): string
    {
        $token = ClientJwt::encode(['userinfo' => array_replace(['id' => $uid, 'username' => 'Fixture'], $extra),
            'nbf' => time() - 1, 'exp' => time() + 600, 'ip' => '127.0.0.1']);
        Cache::put('client_user_login_token_'.$token, $uid, 600);
        return $token;
    }

    private function replaceBotHttp(array $responses): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake($responses);
    }
}
