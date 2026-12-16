<?php

namespace App\Services\Bots;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BotSchema
{
    public const TABLES = ['bot_channels', 'bot_bindings', 'bot_challenges', 'bot_updates'];

    public static function available(): bool
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) return false;
        }
        return true;
    }

    public function ensure(): void
    {
        if (!Schema::hasTable('bot_channels')) {
            Schema::create('bot_channels', static function (Blueprint $table): void {
                $table->id();
                $table->string('platform', 32)->unique();
                $table->string('label', 80);
                $table->boolean('enabled')->default(false);
                $table->string('mode', 16)->default('polling');
                $table->string('bot_id', 64)->default('');
                $table->string('username', 80)->default('');
                $table->text('token')->nullable();
                $table->text('webhook_secret')->nullable();
                $table->string('webhook_url', 2048)->default('');
                $table->unsignedInteger('revision')->default(1);
                $table->unsignedBigInteger('offset')->default(0);
                $table->unsignedInteger('created_at');
                $table->unsignedInteger('updated_at');
            });
        }
        if (!Schema::hasTable('bot_bindings')) {
            Schema::create('bot_bindings', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('channel_id');
                $table->string('owner_type', 8);
                $table->unsignedInteger('owner_id');
                $table->string('external_id', 64);
                $table->string('chat_id', 64);
                $table->string('display_name', 255);
                $table->json('preferences');
                $table->boolean('enabled')->default(true);
                $table->unsignedInteger('revision')->default(1);
                $table->unsignedInteger('created_at');
                $table->unsignedInteger('updated_at');
                $table->unique(['channel_id', 'owner_type', 'owner_id'], 'bot_binding_owner');
                $table->unique(['channel_id', 'owner_type', 'external_id'], 'bot_binding_external');
            });
        }
        if (!Schema::hasTable('bot_challenges')) {
            Schema::create('bot_challenges', static function (Blueprint $table): void {
                $table->string('id', 48)->primary();
                $table->unsignedBigInteger('channel_id');
                $table->string('owner_type', 8);
                $table->unsignedInteger('owner_id');
                $table->char('token_hash', 64)->unique();
                $table->unsignedInteger('channel_revision');
                $table->string('status', 16)->default('pending');
                $table->string('external_id', 64)->default('');
                $table->string('chat_id', 64)->default('');
                $table->string('display_name', 255)->default('');
                $table->unsignedInteger('expires_at')->index();
                $table->unsignedInteger('created_at');
                $table->index(['channel_id', 'owner_type', 'owner_id'], 'bot_challenge_owner');
            });
        }
        if (!Schema::hasTable('bot_updates')) {
            Schema::create('bot_updates', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('channel_id');
                $table->string('bot_id', 64);
                $table->unsignedBigInteger('update_id');
                $table->unsignedInteger('created_at');
                $table->unique(['channel_id', 'bot_id', 'update_id'], 'bot_update_identity');
            });
        }
        app(BotTemplateSchema::class)->ensure();
        app(BotNotificationDefaults::class)->ensure();
        app(BotDeliverySchema::class)->ensure();
        $this->permissions();
    }

    public function verify(): void
    {
        foreach (['bot_channels' => ['platform', 'mode', 'token', 'webhook_secret', 'revision', 'offset'],
            'bot_bindings' => ['channel_id', 'owner_type', 'owner_id', 'external_id', 'chat_id', 'preferences', 'revision'],
            'bot_challenges' => ['token_hash', 'channel_revision', 'status', 'expires_at'],
            'bot_updates' => ['channel_id', 'bot_id', 'update_id']] as $table => $columns) {
            if (!Schema::hasColumns($table, $columns)) {
                throw new RuntimeException('Robot module database structure is incomplete.');
            }
        }
        foreach ([['bot_channels', ['platform']], ['bot_bindings', ['channel_id', 'owner_type', 'owner_id']],
            ['bot_bindings', ['channel_id', 'owner_type', 'external_id']],
            ['bot_updates', ['channel_id', 'bot_id', 'update_id']]] as [$table, $columns]) {
            if (!collect(Schema::getIndexes($table))->contains(static fn ($index) => $index['unique'] && $index['columns'] === $columns)) {
                throw new RuntimeException('Robot module database constraint is missing.');
            }
        }
        app(BotDeliverySchema::class)->verify();
        app(BotTemplateSchema::class)->verify();
    }

    private function permissions(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }
        $common = ['app' => 'admin', 'type' => 'admin_url', 'status' => 1];
        $optional = Schema::hasColumn('auth_rule', 'order') ? ['order' => 730] : [];
        $menu = app(NotificationChannelMenu::class);
        $groupId = $menu->parentId() ?? 1913;
        foreach ([['BotChannelsController', '机器人渠道', '/bot-channels', ['index' => '查看机器人渠道', 'save' => '配置机器人渠道', 'toggle' => '启停机器人渠道', 'test' => '测试机器人渠道']],
            ['BotDeliveriesController', '机器人通知日志', '/bot-deliveries', ['index' => '查看机器人通知日志']]] as [$controller, $title, $url, $actions]) {
            $name = 'app\\admin\\controller\\'.$controller;
            DB::table('auth_rule')->updateOrInsert(['name' => $name], $common + ['pid' => $groupId,
                'title' => $title, 'url' => $url, 'is_display' => 1] + $optional
                + \App\Services\System\AdminNavigationMetadata::columns($name, $url));
            $parent = DB::table('auth_rule')->where('name', $name)->value('id');
            foreach ($actions as $action => $label) {
                DB::table('auth_rule')->updateOrInsert(['name' => $name.'::'.$action], $common + [
                    'pid' => $parent, 'title' => $label, 'is_display' => 0]
                    + \App\Services\System\AdminNavigationMetadata::columns($name.'::'.$action));
            }
        }
        $menu->apply();
        app(SiteDataCache::class)->clear();
    }
}
