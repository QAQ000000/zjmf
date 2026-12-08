<?php

namespace Tests\Feature;

use App\Services\Bots\BotBindings;
use App\Services\Bots\BotChannels;
use App\Services\Bots\BotPoller;
use App\Services\Bots\BotTransportException;
use App\Services\Bots\TelegramDriver;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Support\BotCoreFixtures;
use Tests\TestCase;

final class BotPollingTransportTest extends TestCase
{
    use BotCoreFixtures;

    protected function setUp(): void { parent::setUp(); $this->createBotFixture(); }

    public function test_polling_persists_each_processed_offset_and_restart_resumes_it(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        $updates = [$this->telegramUpdate($challenge['url'], 7), ['update_id' => 8, 'message' => ['text' => 'irrelevant']]];
        Http::fake(['*getUpdates' => Http::sequence()->push(['ok' => true, 'result' => $updates])->push(['ok' => true, 'result' => []])]);
        $this->assertSame(2, app(BotPoller::class)->once('telegram'));
        $this->assertSame(9, app(BotChannels::class)->get('telegram')->offset);
        $this->artisan('zjmf:bots:poll', ['platform' => 'telegram', '--once' => true])->assertSuccessful();
        Http::assertSent(static fn ($request) => str_ends_with($request->url(), '/getUpdates') && $request['offset'] === 9
            && $request['timeout'] === 25 && $request['limit'] === 100);
        $this->assertDatabaseCount('bot_updates', 2);
    }

    public function test_a_failed_update_does_not_advance_offset_and_retries_in_order(): void
    {
        $updates = [['update_id' => 10], ['update_id' => 11]];
        Http::fake(['*getUpdates' => Http::response(['ok' => true, 'result' => $updates])]);
        $this->rejectDatabaseWrite('fail_bot_update', 'INSERT', 'shd_bot_updates', 'Synthetic update failure', 'NEW.update_id = 11');
        try { app(BotPoller::class)->once('telegram'); $this->fail('Expected update failure.'); }
        catch (\Illuminate\Database\QueryException) {}
        $this->assertSame(11, app(BotChannels::class)->get('telegram')->offset);
        $this->assertDatabaseCount('bot_updates', 1);
        DB::unprepared('DROP TRIGGER fail_bot_update');
        $this->assertSame(2, app(BotPoller::class)->once('telegram'));
        $this->assertSame(12, app(BotChannels::class)->get('telegram')->offset);
        $this->assertDatabaseCount('bot_updates', 2);
    }

    public function test_stopped_polling_and_late_response_after_mode_change_do_not_write_progress(): void
    {
        Http::fake(['*getUpdates' => function () {
            DB::table('bot_channels')->update(['mode' => 'webhook', 'revision' => DB::raw('revision + 1')]);
            return Http::response(['ok' => true, 'result' => [['update_id' => 51]]]);
        }]);
        $this->assertSame(0, app(BotPoller::class)->once('telegram'));
        $this->assertDatabaseCount('bot_updates', 0);
        $this->assertSame(0, app(BotChannels::class)->get('telegram')->offset);
        $this->assertSame(0, app(BotPoller::class)->once('telegram'));
        Http::assertSentCount(1);
    }

    public function test_telegram_transport_checks_business_status_and_sanitizes_provider_errors(): void
    {
        $this->replaceBotHttp(['*sendMessage' => Http::response(['ok' => false, 'error_code' => 429,
            'description' => 'Do not expose '.self::TOKEN, 'parameters' => ['retry_after' => 17]], 429)]);
        try { app(TelegramDriver::class)->send(self::TOKEN, '999', 'Test'); $this->fail('Expected provider failure.'); }
        catch (BotTransportException $error) {
            $this->assertSame(429, $error->status);
            $this->assertSame(17, $error->retryAfter);
            $this->assertStringNotContainsString(self::TOKEN, $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    public function test_token_rotation_preserves_same_bot_progress_and_refuses_replacing_a_bound_bot(): void
    {
        $channel = app(BotChannels::class)->get('telegram');
        DB::table('bot_channels')->where('id', $channel->id)->update(['offset' => 20]);
        DB::table('bot_bindings')->insert(['channel_id' => $channel->id, 'owner_type' => 'client', 'owner_id' => 7,
            'external_id' => '999', 'chat_id' => '999', 'display_name' => 'Saved', 'preferences' => '{}', 'created_at' => time(), 'updated_at' => time()]);
        $channels = app(BotChannels::class);
        $channels->toggle('telegram', false);
        $replacement = '123456:another_token_abcdefghijklmnopqrstuvwxyz';
        $channels->save('telegram', ['mode' => 'polling', 'token' => $replacement]);
        $this->assertSame($replacement, Crypt::decryptString($channels->get('telegram')->token));
        $this->assertSame(20, $channels->get('telegram')->offset);
        $this->assertDatabaseCount('bot_bindings', 1);
        $this->replaceBotHttp(['*getMe' => Http::response(['ok' => true, 'result' => ['id' => 654321, 'is_bot' => true, 'username' => 'OtherBot']])]);
        try { $channels->save('telegram', ['mode' => 'polling', 'token' => $replacement]); $this->fail('Replacing a bound bot must fail.'); }
        catch (InvalidArgumentException) { $this->assertSame('123456', $channels->get('telegram')->bot_id); }
    }

    public function test_a_second_process_connection_cannot_poll_while_the_owner_holds_the_named_lock(): void
    {
        $connection = DB::connection();
        $config = $connection->getConfig();
        $other = new \PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'],
            $config['username'], $config['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $key = 'zjmf:bot:'.sha1($connection->getDatabaseName().'|'.$connection->getTablePrefix().'|telegram');
        $statement = $other->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$key]);
        $this->assertSame(1, (int) $statement->fetchColumn());
        Http::fake([]);
        try {
            $this->artisan('zjmf:bots:poll', ['platform' => 'telegram', '--once' => true])
                ->expectsOutput('Another bot polling process is running.')->assertSuccessful();
            Http::assertNothingSent();
        } finally {
            $statement = $other->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$key]);
        }
    }

    public function test_single_poll_failure_reports_a_failing_exit_and_keeps_the_persistent_offset(): void
    {
        $this->replaceBotHttp(['*getUpdates' => Http::response(['ok' => false, 'error_code' => 401], 401)]);
        $this->artisan('zjmf:bots:poll', ['platform' => 'telegram', '--once' => true])->assertFailed();
        $this->assertSame(0, app(BotChannels::class)->get('telegram')->offset);
        $this->assertDatabaseCount('bot_updates', 0);
    }
}
