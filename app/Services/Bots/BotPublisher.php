<?php

namespace App\Services\Bots;

use App\Jobs\SendBotJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

final class BotPublisher
{
    public function publish(string $category, string $templateName, string $type, int $relid,
        string $ownerType, int $ownerId, string $occurrence, array $context = []): void
    {
        try {
            $key = 'bots.publisher-schema.'.DB::connection()->getDatabaseName().'.'.DB::connection()->getTablePrefix();
            $attributes = request()->attributes;
            if (!$attributes->has($key)) {
                $attributes->set($key, Schema::hasTable('bot_channels'));
            }
            if (!$attributes->get($key)) {
                return;
            }
            $bindings = $this->bindings($ownerType, $ownerId)->get()->filter(
                static fn ($binding) => BotBindings::preferences($binding->owner_type, $binding->preferences)[$category] ?? false);
            if ($bindings->isEmpty() || !app(BotAudience::class)->allows($ownerType, $ownerId, $category, $context)) {
                return;
            }
            $template = app(BotTemplates::class)->find($templateName, $type, $ownerType, $ownerId, $context);
            if ($template === null) {
                return;
            }
            $content = app(BotTemplates::class)->render($template, $type, $relid, $ownerType, $ownerId, $context);
            foreach ($bindings as $binding) {
                $this->record($binding, $category, $templateName, $occurrence, $context, $content);
            }
        } catch (Throwable $error) {
            // A robot outage must not change a payment or provisioning outcome.
            Log::warning('Robot notification could not be prepared.', ['exception_type' => $error::class]);
        }
    }

    public function test(string $ownerType, int $ownerId, string $platform): int
    {
        app(BotChannels::class)->requireSchema();
        $binding = $this->bindings($ownerType, $ownerId)->where('c.platform', $platform)->first();
        if ($binding === null || !app(BotAudience::class)->allows($ownerType, $ownerId, 'test', [])) {
            throw new InvalidArgumentException('请先绑定并启用该渠道');
        }

        return $this->record($binding, 'test', '测试通知', bin2hex(random_bytes(16)), [], '机器人通知测试成功');
    }

    private function bindings(string $ownerType, int $ownerId)
    {
        return DB::table('bot_bindings as b')->join('bot_channels as c', 'c.id', '=', 'b.channel_id')
            ->where('b.owner_type', $ownerType)->where('b.owner_id', $ownerId)
            ->where('b.enabled', 1)->where('c.enabled', 1)
            ->select('b.*', 'c.platform', 'c.revision as channel_revision');
    }

    private function record(object $binding, string $category, string $name, string $occurrence, array $context, string $content): int
    {
        $hash = hash('sha256', $binding->id.'|'.$category.'|'.$name.'|'.$occurrence);
        $now = time();
        DB::table('bot_deliveries')->insertOrIgnore([
            'dedupe_hash' => $hash, 'binding_id' => $binding->id, 'binding_revision' => $binding->revision,
            'channel_id' => $binding->channel_id, 'channel_revision' => $binding->channel_revision,
            'platform' => $binding->platform, 'owner_type' => $binding->owner_type, 'owner_id' => $binding->owner_id,
            'category' => $category, 'event_key' => mb_substr($occurrence, 0, 191), 'template_name' => $name,
            'payload' => Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            'content' => Crypt::encryptString($content), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = (int) DB::table('bot_deliveries')->where('dedupe_hash', $hash)->value('id');
        DB::afterCommit(fn () => $this->enqueue($id));

        return $id;
    }

    public function enqueue(int $id): void
    {
        try {
            $claimed = DB::table('bot_deliveries')->where('id', $id)->whereIn('status', ['pending', 'queued', 'sending'])
                ->where('next_attempt_at', '<=', time())->where('lease_until', '<=', time())
                ->update(['status' => 'queued', 'lease_until' => time() + 180, 'updated_at' => time()]);
            if ($claimed) {
                Queue::push(new SendBotJob($id), '', 'bots');
            }
        } catch (Throwable $error) {
            Log::warning('Robot notification queue is unavailable.', ['exception_type' => $error::class]);
        }
    }

    public function recover(): void
    {
        if (!Schema::hasTable('bot_deliveries')) {
            return;
        }
        DB::table('bot_deliveries')->whereIn('status', ['pending', 'queued', 'sending'])
            ->where('next_attempt_at', '<=', time())->where('lease_until', '<=', time())
            ->select('id')->chunkById(100, function ($batch): void {
                foreach ($batch as $row) {
                    $this->enqueue($row->id);
                }
            });
    }
}
