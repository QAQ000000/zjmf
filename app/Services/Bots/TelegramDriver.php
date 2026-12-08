<?php

namespace App\Services\Bots;

use App\Services\Bots\Contracts\BotDriver;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

class TelegramDriver implements BotDriver
{
    public function key(): string { return 'telegram'; }

    public function bindingUrl(string $username, string $secret): string
    {
        return 'https://t.me/'.$username.'?start='.$secret;
    }

    public function bindingMessage(array $update, string $username): ?array
    {
        $message = $update['message'] ?? null;
        if (!is_array($message)) return null;
        $from = $message['from'] ?? [];
        $chat = $message['chat'] ?? [];
        if (!is_array($from) || !is_array($chat) || !is_string($message['text'] ?? null)
            || ($chat['type'] ?? '') !== 'private' || !empty($from['is_bot']) || !is_int($from['id'] ?? null)
            || !is_int($chat['id'] ?? null) || $from['id'] !== $chat['id'] || $from['id'] <= 0
            || !preg_match('/\A\/start(?:@'.preg_quote($username, '/').')? ([a-f0-9]{48})\z/iD', $message['text'], $matches)) return null;
        $name = trim(implode(' ', array_filter([$from['first_name'] ?? '', $from['last_name'] ?? ''], 'is_string')));
        return ['secret' => $matches[1], 'external_id' => (string) $from['id'], 'chat_id' => (string) $chat['id'],
            'display_name' => mb_substr($name !== '' ? $name : (is_string($from['username'] ?? null) ? $from['username'] : (string) $from['id']), 0, 255)];
    }

    public function identity(string $token): array
    {
        if (!preg_match('/\A[0-9]{5,20}:[A-Za-z0-9_-]{20,200}\z/D', $token)) {
            throw new InvalidArgumentException('Telegram Token 格式无效');
        }
        return $this->call($token, 'getMe');
    }

    public function send(string $token, string $chatId, string $text): array
    {
        return $this->call($token, 'sendMessage', ['chat_id' => $chatId, 'text' => $text, 'link_preview_options' => ['is_disabled' => true]]);
    }

    public function receive(string $token, int $offset): array
    {
        return $this->call($token, 'getUpdates', ['offset' => $offset, 'timeout' => 25, 'limit' => 100,
            'allowed_updates' => ['message']], 35);
    }

    public function configure(string $token, string $mode, string $url, string $secret): void
    {
        $this->call($token, $mode === 'webhook' ? 'setWebhook' : 'deleteWebhook', $mode === 'webhook'
            ? ['url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message'], 'drop_pending_updates' => false]
            : ['drop_pending_updates' => false]);
    }

    protected function call(string $token, string $method, array $payload = [], int $timeout = 10): array
    {
        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(5)->timeout($timeout)
                ->withOptions(['allow_redirects' => false])->post('https://api.telegram.org/bot'.$token.'/'.$method, $payload);
            $data = $response->json();
        } catch (Throwable) {
            throw new BotTransportException();
        }
        if (!$response->successful() || !is_array($data) || ($data['ok'] ?? null) !== true) {
            throw new BotTransportException((int) ($data['error_code'] ?? $response->status()),
                max(0, (int) ($data['parameters']['retry_after'] ?? 0)));
        }
        return is_array($data['result'] ?? null) ? $data['result'] : [];
    }
}
