<?php

namespace App\Services\Bots;

use App\Services\Http\PublicHttpEndpoint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class BotChannels
{
    public function __construct(private readonly BotDriverRegistry $drivers) {}

    public function get(string $platform): ?object
    {
        return BotSchema::available() ? DB::table('bot_channels')->where('platform', $platform)->first() : null;
    }

    public function all(): array
    {
        $rows = BotSchema::available() ? DB::table('bot_channels')->get()->keyBy('platform') : collect();
        $result = [];
        foreach ($this->drivers->all() as $platform => $metadata) {
            $row = $rows[$platform] ?? null;
            $result[] = ['platform' => $platform, 'label' => $row->label ?? $metadata['label'],
                'configured' => !empty($row->token), 'enabled' => (bool) ($row->enabled ?? false),
                'mode' => $row->mode ?? 'polling', 'bot_id' => $row->bot_id ?? '', 'username' => $row->username ?? '',
                'webhook_url' => $row->webhook_url ?? '', 'revision' => $row->revision ?? 0];
        }
        return $result;
    }

    public function save(string $platform, array $input): void
    {
        $this->requireSchema();
        $driver = $this->drivers->get($platform);
        $before = $this->get($platform);
        if ($before?->enabled) {
            throw new InvalidArgumentException('请先停用渠道再修改配置');
        }
        $token = trim((string) ($input['token'] ?? ''));
        $identity = $token !== '' ? $driver->identity($token) : null;
        if ($identity !== null && (empty($identity['id']) || empty($identity['username']) || empty($identity['is_bot']))) {
            throw new InvalidArgumentException('机器人身份无效');
        }
        DB::transaction(function () use ($platform, $input, $token, $identity, $before): void {
            $row = DB::table('bot_channels')->where('platform', $platform)->lockForUpdate()->first();
            if ($row?->enabled || ($row->revision ?? null) !== ($before->revision ?? null)) {
                throw new InvalidArgumentException('渠道配置已变化，请刷新重试');
            }
            $botId = (string) ($identity['id'] ?? $row->bot_id ?? '');
            $replacement = $row && $botId !== $row->bot_id;
            if ($replacement && DB::table('bot_bindings')->where('channel_id', $row->id)->exists()) {
                throw new InvalidArgumentException('更换机器人前请先解除现有绑定');
            }
            $data = ['label' => $this->drivers->all()[$platform]['label'], 'mode' => $input['mode'],
                'webhook_url' => $input['webhook_url'] ?? $row->webhook_url ?? '', 'bot_id' => $botId,
                'username' => $identity['username'] ?? $row->username ?? ''];
            if ($token !== '' && (!$row?->token || !hash_equals(Crypt::decryptString($row->token), $token))) $data['token'] = Crypt::encryptString($token);
            if (!$row || $replacement) {
                $data['webhook_secret'] = Crypt::encryptString(bin2hex(random_bytes(32)));
                $data['offset'] = 0;
            }
            if ($row && array_diff_assoc($data, (array) $row) === []) return;
            $data += ['updated_at' => time(), 'revision' => ($row->revision ?? 0) + 1];
            if ($row) DB::table('bot_channels')->where('id', $row->id)->update($data);
            else DB::table('bot_channels')->insert($data + ['platform' => $platform, 'created_at' => time()]);
        });
    }

    public function toggle(string $platform, bool $enabled): void
    {
        $this->requireSchema();
        $driver = $this->drivers->get($platform);
        DB::transaction(function () use ($platform, $enabled, $driver): void {
            $row = DB::table('bot_channels')->where('platform', $platform)->lockForUpdate()->first();
            if (!$row || ($enabled && (!$row->token || !$row->bot_id))) {
                throw new InvalidArgumentException('请先配置机器人');
            }
            if ((bool) $row->enabled === $enabled) return;
            if ($enabled) {
                if ($row->mode === 'webhook' && !$this->validWebhook($row->webhook_url)) {
                    throw new InvalidArgumentException('Webhook 需要公网 HTTPS 地址');
                }
                $driver->configure(Crypt::decryptString($row->token), $row->mode, $row->webhook_url,
                    Crypt::decryptString($row->webhook_secret));
            }
            DB::table('bot_channels')->where('id', $row->id)->update(['enabled' => $enabled,
                'revision' => $row->revision + 1, 'updated_at' => time()]);
        });
    }

    public function requireSchema(): void
    {
        if (!BotSchema::available()) throw new InvalidArgumentException('请先升级机器人模块数据库');
    }

    private function validWebhook(string $url): bool
    {
        try {
            if (parse_url($url, PHP_URL_SCHEME) !== 'https') return false;
            app(PublicHttpEndpoint::class)->inspect($url);
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
