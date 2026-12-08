<?php

namespace Tests\Support;

use App\Services\Bots\BotSchema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

trait BotNotificationFixture
{
    use ProductEditDatabase;

    protected function createBotNotificationFixture(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
        $this->createProductEditTables(['configuration', 'clients', 'user', 'host', 'products', 'orders',
            'invoices', 'invoice_items', 'currencies', 'email_templates', 'ticket', 'ticket_reply']);
        app(BotSchema::class)->ensure();
        DB::table('configuration')->insert([
            ['setting' => 'company_name', 'value' => '测试云'],
            ['setting' => 'language', 'value' => 'zh-cn'], ['setting' => 'domain', 'value' => 'https://example.test'],
            ['setting' => 'system_url', 'value' => 'https://example.test'], ['setting' => 'logo_url', 'value' => '/logo.png'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => '测试客户', 'status' => 1, 'language' => 'zh-cn', 'currency' => 1]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'admin', 'user_type' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '￥', 'suffix' => '元']);
        DB::table('products')->insert(['id' => 2, 'name' => '测试产品']);
        DB::table('orders')->insert(['id' => 3, 'uid' => 7, 'invoiceid' => 4, 'amount' => '20.66']);
        DB::table('invoices')->insert(['id' => 4, 'uid' => 7, 'status' => 'Paid', 'total' => '20.66', 'paid_time' => 1700000000]);
        DB::table('host')->insert(['id' => 5, 'uid' => 7, 'productid' => 2, 'orderid' => 3, 'domainstatus' => 'Active',
            'password' => cmf_encrypt('p<a>&密🔒'), 'username' => 'root', 'billingcycle' => 'monthly']);
        DB::table('email_templates')->insert(['id' => 100, 'type' => 'product', 'name' => '测试通知', 'name_en' => 'BotNotice',
            'subject' => '{PRODUCT_NAME}', 'message' => '<p>{USERNAME}</p><p>密码：{PRODUCT_PASSWD}</p>', 'disabled' => 1]);
        $this->channelId = DB::table('bot_channels')->insertGetId(['platform' => 'telegram', 'label' => 'Telegram',
            'enabled' => 1, 'bot_id' => '123', 'username' => 'fixture_bot', 'token' => Crypt::encryptString('123:fixture'),
            'webhook_secret' => Crypt::encryptString('secret'), 'created_at' => time(), 'updated_at' => time()]);
        $this->bindingId = DB::table('bot_bindings')->insertGetId(['channel_id' => $this->channelId, 'owner_type' => 'client',
            'owner_id' => 7, 'external_id' => '1007', 'chat_id' => '1007', 'display_name' => 'Fixture',
            'preferences' => json_encode(['invoice' => true, 'ticket' => true, 'product' => true]),
            'created_at' => time(), 'updated_at' => time()]);
    }

    protected int $channelId;
    protected int $bindingId;
}
