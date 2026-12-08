<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BotCoreFixtures;
use Tests\TestCase;

final class BotTemplateHttpTest extends TestCase
{
    use BotCoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBotFixture();
        DB::table('email_templates')->insert(['id' => 100, 'type' => 'general', 'name' => 'Shared template',
            'subject' => 'Hello {USERNAME}', 'message' => '<p>Original mail</p>', 'disabled' => 1]);
    }

    public function test_template_management_reuses_existing_mail_edit_permissions(): void
    {
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2]])->getJson('/admin/bots/templates/100')
            ->assertOk()->assertJsonPath('status', 401);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson('/admin/bots/templates/100')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.bot_message', '')
            ->assertJsonPath('data.bot_disabled', false);
    }

    public function test_save_preview_and_reset_keep_mail_body_and_disable_setting_intact(): void
    {
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->putJson('/admin/bots/templates/100', ['bot_message' => 'Robot {USERNAME}', 'bot_disabled' => false])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/bots/templates/100/preview', ['bot_message' => 'Robot {USERNAME}'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('email_templates', ['id' => 100, 'message' => '<p>Original mail</p>',
            'subject' => 'Hello {USERNAME}', 'disabled' => 1, 'bot_message' => 'Robot {USERNAME}']);
        $this->putJson('/admin/bots/templates/100', ['bot_message' => '', 'bot_disabled' => true])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/bots/templates/100/preview', ['bot_message' => ''])
            ->assertOk()->assertJsonPath('data.text', "Hello [客户名]\n\nOriginal mail");
        $this->assertDatabaseHas('email_templates', ['id' => 100, 'bot_message' => '', 'bot_disabled' => 1, 'disabled' => 1]);
    }
}
