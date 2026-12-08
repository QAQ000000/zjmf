<?php

namespace Tests\Feature;

use App\Services\Bots\BotBindings;
use App\Services\Bots\BotDelivery;
use App\Services\Bots\BotPublisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BotNotificationFixture;
use Tests\TestCase;

final class BotNotificationPreferencesTest extends TestCase
{
    use BotNotificationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBotNotificationFixture();
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['*sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        DB::table('email_templates')->insert(['id' => 101, 'type' => 'general', 'name' => '安全通知',
            'subject' => '操作提醒', 'message' => '客户 {USERNAME}，操作已完成。', 'disabled' => 1]);
    }

    public static function addedClientCategories(): array
    {
        return [['security'], ['account']];
    }

    public function test_legacy_bindings_read_new_defaults_without_writing_or_reenabling_explicit_opt_out(): void
    {
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"invoice":false,"security":false}']);
        $before = DB::table('bot_bindings')->find($this->bindingId);
        $preferences = app(BotBindings::class)->listing('client', 7)[0]['binding']['preferences'];
        $this->assertSame(['invoice' => false, 'security' => false, 'ticket' => true, 'product' => true, 'account' => true], $preferences);
        $this->assertEquals($before, DB::table('bot_bindings')->find($this->bindingId));
        app(BotBindings::class)->update('telegram', 'client', 7, ['preferences' => ['account' => false]]);
        $stored = json_decode(DB::table('bot_bindings')->value('preferences'), true);
        $this->assertFalse($stored['invoice']);
        $this->assertFalse($stored['security']);
        $this->assertFalse($stored['account']);
        $this->assertTrue($stored['product']);
    }

    #[DataProvider('addedClientCategories')]
    public function test_legacy_binding_receives_new_categories_without_rebinding(string $category): void
    {
        $this->publish($category);
        $delivery = DB::table('bot_deliveries')->sole();
        app(BotDelivery::class)->deliver($delivery->id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $delivery->id, 'category' => $category, 'status' => 'sent']);
        Http::assertSentCount(1);
    }

    #[DataProvider('addedClientCategories')]
    public function test_explicit_category_opt_out_prevents_new_delivery(string $category): void
    {
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => json_encode([$category => false])]);
        $this->publish($category);
        $this->assertDatabaseCount('bot_deliveries', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('addedClientCategories')]
    public function test_category_opt_out_is_rechecked_before_delivery(string $category): void
    {
        $this->publish($category);
        $delivery = DB::table('bot_deliveries')->sole();
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => json_encode([$category => false])]);
        app(BotDelivery::class)->deliver($delivery->id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $delivery->id, 'status' => 'skipped']);
        Http::assertNothingSent();
    }

    private function publish(string $category): void
    {
        app(BotPublisher::class)->publish($category, '安全通知', 'general', 7, 'client', 7, 'preferences:'.$category, ['client_id' => 7]);
    }
}
