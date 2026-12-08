<?php

namespace Tests\Feature;

use App\Jobs\SendBotJob;
use App\Services\Bots\BotDelivery;
use App\Services\Bots\BotPublisher;
use App\Services\Bots\BotTemplates;
use App\Services\Bots\BotText;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BotNotificationFixture;
use Tests\TestCase;

final class BotTemplateAndDeliveryTest extends TestCase
{
    use BotNotificationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBotNotificationFixture();
        Queue::fake();
        Http::preventStrayRequests();
    }

    private function publish(string $occurrence = 'fixture:1', array $context = []): int
    {
        app(BotPublisher::class)->publish('product', '测试通知', 'product', 5, 'client', 7, $occurrence,
            $context + ['client_id' => 7, 'host_id' => 5]);

        return (int) DB::table('bot_deliveries')->orderByDesc('id')->value('id');
    }

    public function test_mail_disabled_and_missing_email_do_not_disable_robot_and_password_stays_literal(): void
    {
        $id = $this->publish();
        $row = DB::table('bot_deliveries')->find($id);
        $text = Crypt::decryptString($row->content);
        $this->assertStringContainsString('测试产品', $text);
        $this->assertStringContainsString('测试客户', $text);
        $this->assertStringContainsString('p<a>&密🔒', $text);
        $this->assertStringNotContainsString('p<a>', $row->content);
        Queue::assertPushedOn('bots', SendBotJob::class);
        Http::assertNothingSent();
    }

    public function test_override_inherits_language_and_reset_immediately_follows_current_mail_text(): void
    {
        $templates = app(BotTemplates::class);
        DB::table('clients')->where('id', 7)->update(['language' => 'english']);
        DB::table('email_templates')->insert(['id' => 101, 'name' => 'English fixture', 'name_en' => 'BotNotice',
            'type' => 'product', 'language' => 'english', 'subject' => 'English', 'message' => 'Mail',
            'bot_message' => 'Bot {USERNAME}', 'disabled' => 1]);
        $row = $templates->find('BotNotice', 'product', 'client', 7, []);
        $this->assertSame(101, $row->id);
        $this->assertStringContainsString('Bot 测试客户', $templates->render($row, 'product', 5, 'client', 7, []));
        DB::table('email_templates')->where('id', 101)->update(['bot_message' => '', 'message' => 'Changed mail']);
        $row = $templates->find('BotNotice', 'product', 'client', 7, []);
        $this->assertStringContainsString('Changed mail', $templates->render($row, 'product', 5, 'client', 7, []));
        DB::table('email_templates')->where('id', 101)->update(['bot_disabled' => 1]);
        $this->assertSame(100, $templates->find('BotNotice', 'product', 'client', 7, [])->id);
        DB::table('email_templates')->where('id', 100)->update(['bot_disabled' => 1]);
        $this->assertNull($templates->find('BotNotice', 'product', 'client', 7, []));
    }

    public function test_invoice_override_uses_whole_invoice_cents_instead_of_colliding_host_id(): void
    {
        $row = (object) ['subject' => 'Invoice {INVOICE_ID}', 'message' => '{INVOICE_TOTAL_FEE}|{ORDER_ID}', 'bot_message' => ''];
        $text = app(BotTemplates::class)->render($row, 'invoice', 4, 'client', 7,
            ['invoice_id' => 4, 'variables' => ['{INVOICE_ID}' => 4, '{INVOICE_TOTAL_FEE}' => '￥20.66元', '{ORDER_ID}' => 3]]);
        $this->assertSame("Invoice 4\n\n￥20.66元|3", $text);
        DB::table('host')->insert(['id' => 4, 'uid' => 999, 'password' => cmf_encrypt('unrelated-secret'), 'domain' => 'foreign.example']);
        $row->message = '{HOSTNAME}|{PRODUCT_PASSWD}|{INVOICE_TOTAL_FEE}';
        $text = app(BotTemplates::class)->render($row, 'invoice', 4, 'client', 7,
            ['invoice_id' => 4, 'variables' => ['{INVOICE_ID}' => 4, '{INVOICE_TOTAL_FEE}' => '￥20.66元']]);
        $this->assertStringNotContainsString('unrelated-secret', $text);
        $this->assertStringNotContainsString('foreign.example', $text);
    }

    public function test_conversion_preserves_links_lines_entities_and_unicode_and_splits_by_telegram_units(): void
    {
        $text = BotText::plain('<style>secret</style><p>你好 &amp; welcome</p><p><a href="https://example.test/bill">账单</a><br>下一行</p>');
        $this->assertStringNotContainsString('secret', $text);
        $this->assertStringContainsString('你好 & welcome', $text);
        $this->assertStringContainsString('账单 (https://example.test/bill)', $text);
        $this->assertMatchesRegularExpression('/账单.*\n下一行/u', $text);
        $this->assertSame('规格 <CPU> & 内存', BotText::plain('<p>规格 &lt;CPU&gt; &amp; 内存</p>'));
        $this->assertSame('规格 <CPU> & 内存', BotText::plain('&lt;p&gt;规格 &amp;lt;CPU&amp;gt; &amp;amp; 内存&lt;/p&gt;'));
        $variables = app(BotTemplates::class)->variables('general');
        $this->assertCount(count(array_unique(array_column($variables, 'variable'))), $variables);
        $long = str_repeat('你😀', 5000);
        $parts = BotText::parts($long);
        $this->assertSame($long, implode('', $parts));
        foreach ($parts as $part) {
            $this->assertLessThanOrEqual(4000, strlen(mb_convert_encoding($part, 'UTF-16LE', 'UTF-8')) / 2);
        }
    }

    public function test_duplicate_business_occurrence_is_recorded_once_and_rollback_never_queues(): void
    {
        $id = $this->publish();
        $this->assertSame($id, $this->publish());
        $this->assertDatabaseCount('bot_deliveries', 1);
        Queue::assertPushed(SendBotJob::class, 1);
        DB::beginTransaction();
        $this->publish('rolled-back');
        Queue::assertPushed(SendBotJob::class, 1);
        DB::rollBack();
        $this->assertDatabaseCount('bot_deliveries', 1);
    }

    public function test_pending_delivery_rechecks_binding_and_never_retargets_after_unbind(): void
    {
        $id = $this->publish();
        DB::table('bot_bindings')->where('id', $this->bindingId)->delete();
        app(BotDelivery::class)->deliver($id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'skipped']);
        Http::assertNothingSent();
    }

    public function test_pausing_channel_or_changing_subscription_invalidates_queued_delivery(): void
    {
        $id = $this->publish();
        DB::table('bot_channels')->where('id', $this->channelId)->increment('revision');
        app(BotDelivery::class)->deliver($id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'skipped']);
        $id = $this->publish('second');
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"product":false}']);
        app(BotDelivery::class)->deliver($id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'skipped']);
        Http::assertNothingSent();
    }

    public function test_success_is_not_sent_twice_and_failures_do_not_expose_credentials(): void
    {
        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true, 'result' => ['message_id' => 10]])
            ->push(['ok' => false, 'error_code' => 403, 'description' => 'secret 123:fixture'], 403)]);
        $id = $this->publish();
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'sent', 'attempts' => 1]);
        $id = $this->publish('blocked');
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        $row = DB::table('bot_deliveries')->find($id);
        $this->assertSame('failed', $row->status);
        $this->assertStringNotContainsString('123:fixture', $row->last_error);
    }

    public function test_rate_limit_retry_keeps_segment_progress_and_stops_after_three_attempts(): void
    {
        DB::table('email_templates')->where('id', 100)->update(['message' => str_repeat('字', 5000)]);
        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true, 'result' => ['message_id' => 1]])
            ->push(['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 9]], 429)
            ->push(['ok' => true, 'result' => ['message_id' => 2]])]);
        $id = $this->publish();
        $this->assertSame(9, app(BotDelivery::class)->deliver($id));
        $this->assertSame(1, DB::table('bot_deliveries')->find($id)->part);
        DB::table('bot_deliveries')->where('id', $id)->update(['next_attempt_at' => 0]);
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        Http::assertSentCount(3);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'sent', 'part' => 2, 'attempts' => 2]);
    }

    public function test_long_messages_continue_in_bounded_batches_without_exhausting_error_budget(): void
    {
        DB::table('email_templates')->where('id', 100)->update(['message' => str_repeat('字', 13000)]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $id = $this->publish();
        $this->assertSame(0, app(BotDelivery::class)->deliver($id));
        Http::assertSentCount(3);
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        Http::assertSentCount(4);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'sent', 'failures' => 0]);
    }

    public function test_three_transient_errors_become_failed_and_do_not_keep_rescheduling(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 503], 503)]);
        $id = $this->publish();
        foreach ([15, 30, null] as $expected) {
            $this->assertSame($expected, app(BotDelivery::class)->deliver($id));
            DB::table('bot_deliveries')->where('id', $id)->update(['next_attempt_at' => 0]);
        }
        $this->assertNull(app(BotDelivery::class)->deliver($id));
        Http::assertSentCount(3);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'failed', 'failures' => 3]);
    }
}
