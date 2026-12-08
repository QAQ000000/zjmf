<?php

namespace Tests\Feature;

use App\Jobs\BotReplyJob;
use App\Services\Bots\BotBindings;
use App\Services\Bots\BotChannels;
use App\Services\Bots\BotSchema;
use App\Services\Bots\BotUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\Support\BotCoreFixtures;
use Tests\TestCase;

final class BotBindingWorkflowTest extends TestCase
{
    use BotCoreFixtures;

    protected function setUp(): void { parent::setUp(); $this->createBotFixture(); }

    public function test_private_start_only_verifies_and_the_website_must_confirm_once(): void
    {
        $bindings = app(BotBindings::class);
        $challenge = $bindings->challenge('telegram', 'client', 7);
        $channel = app(BotChannels::class)->get('telegram');
        $update = $this->telegramUpdate($challenge['url']);
        $this->assertTrue(app(BotUpdates::class)->handle($channel, $update, 'polling'));
        $this->assertSame('verified', $bindings->status($challenge['id'], 'client', 7)['status']);
        $this->assertDatabaseCount('bot_bindings', 0);
        $bindings->confirm($challenge['id'], 'client', 7);
        $bindings->confirm($challenge['id'], 'client', 7);
        $this->assertDatabaseCount('bot_bindings', 1);
        $row = DB::table('bot_bindings')->sole();
        $this->assertEquals(['invoice' => true, 'ticket' => true, 'product' => true], json_decode($row->preferences, true));
        $this->assertSame('999', $row->external_id);
        $this->assertSame('confirmed', $bindings->status($challenge['id'], 'client', 7)['status']);
        $this->assertTrue(app(BotUpdates::class)->handle($channel, $update, 'polling'));
        Queue::assertPushed(BotReplyJob::class, 1);
        $this->assertDatabaseCount('bot_updates', 1);
        $this->assertSame(2, app(BotChannels::class)->get('telegram')->offset);
        $this->assertSame('Telegram User', $bindings->listing('client', 7)[0]['binding']['display_name']);
    }

    public function test_the_same_platform_user_can_bind_one_client_and_one_admin_but_not_two_clients(): void
    {
        foreach ([['client', 7], ['admin', 1]] as $index => [$type, $id]) {
            $this->bind($type, $id, $index + 10);
        }
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 8);
        app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $this->telegramUpdate($challenge['url'], 20), 'polling');
        try {
            app(BotBindings::class)->confirm($challenge['id'], 'client', 8);
            $this->fail('A Telegram account cannot bind a second client.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('bot_bindings', 2);
        }
        $this->assertSame(['order' => true, 'ticket' => true, 'product' => true],
            json_decode(DB::table('bot_bindings')->where('owner_type', 'admin')->value('preferences'), true));
    }

    public function test_challenge_is_owner_scoped_expires_and_cannot_be_confirmed_before_verification(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        foreach ([fn () => app(BotBindings::class)->status($challenge['id'], 'client', 8),
            fn () => app(BotBindings::class)->confirm($challenge['id'], 'client', 7)] as $operation) {
            try { $operation(); $this->fail('An unverified or unowned challenge must fail.'); }
            catch (InvalidArgumentException) { $this->assertDatabaseCount('bot_bindings', 0); }
        }
        DB::table('bot_challenges')->where('id', $challenge['id'])->update(['expires_at' => time() - 1]);
        app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $this->telegramUpdate($challenge['url']), 'polling');
        $this->assertSame('expired', app(BotBindings::class)->status($challenge['id'], 'client', 7)['status']);
        Queue::assertNothingPushed();
    }

    public function test_group_messages_mismatched_sender_and_malformed_messages_do_not_verify(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        $valid = $this->telegramUpdate($challenge['url']);
        foreach ([['chat' => ['id' => -10, 'type' => 'group']], ['chat' => ['id' => 998, 'type' => 'private']],
            ['text' => ['/start']], ['from' => 'bad'], ['chat' => 'bad'], ['chat' => ['type' => 'private', 'id' => [999]]]] as $index => $override) {
            $update = ['update_id' => 100 + $index, 'message' => array_replace($valid['message'], $override)];
            $this->assertTrue(app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $update, 'polling'));
        }
        $this->assertTrue(app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), ['update_id' => 200, 'message' => 'invalid'], 'polling'));
        $this->assertSame('pending', app(BotBindings::class)->status($challenge['id'], 'client', 7)['status']);
        Queue::assertNothingPushed();
    }

    public function test_a_verified_challenge_cannot_be_replaced_by_another_telegram_user(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        foreach ([41 => 999, 42 => 888] as $updateId => $externalId) {
            app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $this->telegramUpdate($challenge['url'], $updateId, $externalId), 'polling');
        }
        app(BotBindings::class)->confirm($challenge['id'], 'client', 7);
        $this->assertSame('999', DB::table('bot_bindings')->sole()->external_id);
        Queue::assertPushed(BotReplyJob::class, 1);
    }

    public function test_pause_preferences_and_unbind_are_idempotent_and_rebinding_gets_new_identity(): void
    {
        $this->bind('client', 7);
        $first = DB::table('bot_bindings')->sole();
        $service = app(BotBindings::class);
        $service->update('telegram', 'client', 7, ['enabled' => false, 'preferences' => ['invoice' => false]]);
        $updated = DB::table('bot_bindings')->sole();
        $this->assertSame($first->revision + 1, $updated->revision);
        $service->update('telegram', 'client', 7, ['enabled' => false, 'preferences' => ['invoice' => false]]);
        $this->assertEquals($updated, DB::table('bot_bindings')->sole());
        $service->delete('telegram', 'client', 7);
        $service->delete('telegram', 'client', 7);
        $this->bind('client', 7, 2);
        $this->assertGreaterThan($first->id, DB::table('bot_bindings')->sole()->id);
    }

    public function test_stale_channel_revision_and_changed_mode_cannot_process_a_late_response(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        $old = app(BotChannels::class)->get('telegram');
        app(BotChannels::class)->toggle('telegram', false);
        app(BotChannels::class)->save('telegram', ['mode' => 'webhook', 'webhook_url' => 'https://example.test/api/bots/telegram/webhook']);
        $this->assertFalse(app(BotUpdates::class)->handle($old, $this->telegramUpdate($challenge['url']), 'polling'));
        $this->assertDatabaseCount('bot_updates', 0);
        $this->assertSame('cancelled', app(BotBindings::class)->status($challenge['id'], 'client', 7)['status']);
    }

    public function test_a_failed_binding_write_rolls_back_confirmation_and_can_be_retried(): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', 'client', 7);
        app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $this->telegramUpdate($challenge['url']), 'polling');
        $this->rejectDatabaseWrite('fail_bot_binding', 'INSERT', 'shd_bot_bindings', 'Synthetic failure');
        try { app(BotBindings::class)->confirm($challenge['id'], 'client', 7); $this->fail('Expected database failure.'); }
        catch (\Illuminate\Database\QueryException) {}
        $this->assertSame('verified', app(BotBindings::class)->status($challenge['id'], 'client', 7)['status']);
        DB::unprepared('DROP TRIGGER fail_bot_binding');
        app(BotBindings::class)->confirm($challenge['id'], 'client', 7);
        $this->assertDatabaseCount('bot_bindings', 1);
    }

    public function test_schema_is_idempotent_and_retains_bindings_secrets_progress_and_permissions(): void
    {
        $this->bind('client', 7);
        $before = [DB::table('bot_channels')->sole(), DB::table('bot_bindings')->sole()];
        app(BotSchema::class)->ensure();
        app(BotSchema::class)->verify();
        $this->assertEquals($before, [DB::table('bot_channels')->sole(), DB::table('bot_bindings')->sole()]);
        $this->assertSame(2, DB::table('auth_rule')->whereIn('url', ['/bot-channels', '/bot-deliveries'])->count());
    }

    public function test_schema_can_initialize_permissions_before_optional_navigation_migrations(): void
    {
        Schema::table('auth_rule', static fn ($table) => $table->dropColumn('order'));
        DB::table('auth_rule')->whereIn('url', ['/bot-channels', '/bot-deliveries'])->delete();
        app(BotSchema::class)->ensure();
        $this->assertSame(2, DB::table('auth_rule')->whereIn('url', ['/bot-channels', '/bot-deliveries'])->count());
        $this->assertFalse(Schema::hasColumn('auth_rule', 'order'));
    }

    private function bind(string $type, int $id, int $updateId = 1): void
    {
        $challenge = app(BotBindings::class)->challenge('telegram', $type, $id);
        app(BotUpdates::class)->handle(app(BotChannels::class)->get('telegram'), $this->telegramUpdate($challenge['url'], $updateId), 'polling');
        app(BotBindings::class)->confirm($challenge['id'], $type, $id);
    }
}
