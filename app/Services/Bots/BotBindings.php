<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class BotBindings
{
    public function __construct(private readonly BotChannels $channels, private readonly BotDriverRegistry $drivers) {}

    public static function defaults(string $ownerType): array
    {
        return array_fill_keys($ownerType === 'client' ? ['invoice', 'ticket', 'product', 'security', 'account']
            : ['order', 'ticket', 'product', 'security'], true);
    }

    public static function preferences(string $ownerType, string $stored): array
    {
        return array_map('boolval', json_decode($stored, true) ?: []) + self::defaults($ownerType);
    }

    public static function activeOwner(string $type, int $id): bool
    {
        return $id > 0 && match ($type) {
            'client' => DB::table('clients')->where('id', $id)->where('status', 1)->exists(),
            'admin' => DB::table('user')->where('id', $id)->where('user_type', 1)->where('user_status', 1)->exists(),
            default => false,
        };
    }

    public function listing(string $type, int $id): array
    {
        if (!BotSchema::available()) return [];
        $bindings = DB::table('bot_bindings')->where('owner_type', $type)->where('owner_id', $id)->get()->keyBy('channel_id');
        return DB::table('bot_channels')->orderBy('id')->get()->filter(static fn ($channel) => $channel->enabled || isset($bindings[$channel->id]))
            ->map(static function ($channel) use ($bindings, $type): array {
                $binding = $bindings[$channel->id] ?? null;
                return ['platform' => $channel->platform, 'label' => $channel->label, 'enabled' => (bool) $channel->enabled,
                    'binding' => $binding ? ['id' => $binding->id, 'display_name' => $binding->display_name,
                        'enabled' => (bool) $binding->enabled, 'preferences' => self::preferences($type, $binding->preferences)] : null];
            })->values()->all();
    }

    public function challenge(string $platform, string $type, int $id): array
    {
        $this->channels->requireSchema();
        return DB::transaction(function () use ($platform, $type, $id): array {
            $channel = $this->enabledChannel($platform);
            if (!self::activeOwner($type, $id)) throw new InvalidArgumentException('账号不可用');
            if ($this->bindingQuery($channel->id, $type, $id)->exists()) throw new InvalidArgumentException('请先解除现有绑定');
            $secret = bin2hex(random_bytes(24));
            $challenge = ['id' => bin2hex(random_bytes(16)), 'channel_id' => $channel->id, 'owner_type' => $type,
                'owner_id' => $id, 'token_hash' => hash('sha256', $secret), 'channel_revision' => $channel->revision,
                'status' => 'pending', 'expires_at' => time() + 600, 'created_at' => time()];
            DB::table('bot_challenges')->where('channel_id', $channel->id)->where('owner_type', $type)->where('owner_id', $id)->delete();
            DB::table('bot_challenges')->insert($challenge);
            return ['id' => $challenge['id'], 'expires_at' => $challenge['expires_at'],
                'url' => $this->drivers->get($platform)->bindingUrl($channel->username, $secret)];
        });
    }

    public function status(string $challengeId, string $type, int $id): array
    {
        $this->channels->requireSchema();
        $row = $this->challengeQuery($challengeId, $type, $id)->first();
        if (!$row) throw new InvalidArgumentException('绑定请求不存在');
        $channel = DB::table('bot_channels')->find($row->channel_id);
        $status = $row->status;
        if ($status !== 'confirmed') {
            if ($row->expires_at <= time()) $status = 'expired';
            elseif (!$channel || !$channel->enabled || $channel->revision !== $row->channel_revision) $status = 'cancelled';
        }
        return ['id' => $row->id, 'status' => $status, 'display_name' => $row->display_name, 'expires_at' => $row->expires_at];
    }

    public function confirm(string $challengeId, string $type, int $id): void
    {
        $this->channels->requireSchema();
        $initial = $this->challengeQuery($challengeId, $type, $id)->first();
        if (!$initial) throw new InvalidArgumentException('绑定请求不存在');
        DB::transaction(function () use ($challengeId, $type, $id, $initial): void {
            $channel = DB::table('bot_channels')->where('id', $initial->channel_id)->lockForUpdate()->first();
            $row = $this->challengeQuery($challengeId, $type, $id)->lockForUpdate()->first();
            if (!$channel || !$channel->enabled || !$row || $row->expires_at <= time()
                || $row->channel_revision !== $channel->revision || !self::activeOwner($type, $id)) {
                throw new InvalidArgumentException('绑定请求已失效，请重新绑定');
            }
            if ($row->status === 'confirmed') return;
            if ($row->status !== 'verified' || $row->external_id === '') throw new InvalidArgumentException('请先在机器人中完成验证');
            if ($this->bindingQuery($channel->id, $type, $id)->exists()
                || DB::table('bot_bindings')->where('channel_id', $channel->id)->where('owner_type', $type)->where('external_id', $row->external_id)->exists()) {
                throw new InvalidArgumentException('此账号已存在绑定，请先解绑');
            }
            DB::table('bot_bindings')->insert(['channel_id' => $channel->id, 'owner_type' => $type, 'owner_id' => $id,
                'external_id' => $row->external_id, 'chat_id' => $row->chat_id, 'display_name' => $row->display_name,
                'preferences' => json_encode(self::defaults($type), JSON_THROW_ON_ERROR), 'created_at' => time(), 'updated_at' => time()]);
            DB::table('bot_challenges')->where('id', $row->id)->update(['status' => 'confirmed']);
        });
    }

    public function update(string $platform, string $type, int $id, array $input): void
    {
        $this->channels->requireSchema();
        DB::transaction(function () use ($platform, $type, $id, $input): void {
            $channel = DB::table('bot_channels')->where('platform', $platform)->lockForUpdate()->first();
            $row = $channel ? $this->bindingQuery($channel->id, $type, $id)->lockForUpdate()->first() : null;
            if (!$row) throw new InvalidArgumentException('机器人尚未绑定');
            $current = self::preferences($type, $row->preferences);
            $preferences = array_replace($current, array_map('boolval', $input['preferences'] ?? []));
            $enabled = (bool) ($input['enabled'] ?? $row->enabled);
            if ($enabled === (bool) $row->enabled && $preferences === $current) return;
            $this->bindingQuery($channel->id, $type, $id)->update(['enabled' => $enabled,
                'preferences' => json_encode($preferences, JSON_THROW_ON_ERROR), 'revision' => $row->revision + 1, 'updated_at' => time()]);
        });
    }

    public function delete(string $platform, string $type, int $id): void
    {
        $this->channels->requireSchema();
        DB::transaction(function () use ($platform, $type, $id): void {
            $channel = DB::table('bot_channels')->where('platform', $platform)->lockForUpdate()->first();
            if (!$channel) return;
            $this->bindingQuery($channel->id, $type, $id)->delete();
            DB::table('bot_challenges')->where('channel_id', $channel->id)->where('owner_type', $type)->where('owner_id', $id)->delete();
        });
    }

    private function enabledChannel(string $platform): object
    {
        $channel = DB::table('bot_channels')->where('platform', $platform)->lockForUpdate()->first();
        if (!$channel || !$channel->enabled || !$channel->token) throw new InvalidArgumentException('机器人渠道未启用');
        return $channel;
    }

    private function bindingQuery(int $channelId, string $type, int $id)
    {
        return DB::table('bot_bindings')->where('channel_id', $channelId)->where('owner_type', $type)->where('owner_id', $id);
    }

    private function challengeQuery(string $challengeId, string $type, int $id)
    {
        return DB::table('bot_challenges')->where('id', $challengeId)->where('owner_type', $type)->where('owner_id', $id);
    }
}
