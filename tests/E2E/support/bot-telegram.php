<?php

use Illuminate\Support\Facades\Http;

// Only the official Telegram HTTP boundary is simulated; application routes stay real.
return static function (): void {
    $root = (string) getenv('ZJMF_E2E_ROOT');
    if (!str_starts_with($root, '/tmp/zjmf-e2e-') || !is_file($root.'/.e2e-owned.json')
        || !is_file($root.'/telegram-stub.json')) {
        return;
    }
    Http::preventStrayRequests();
    Http::fake(['https://api.telegram.org/*' => static function ($request) use ($root) {
        $method = basename((string) parse_url($request->url(), PHP_URL_PATH));
        $payload = $request->data();
        file_put_contents($root.'/telegram-calls.jsonl', json_encode(compact('method', 'payload'), JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        $stub = json_decode((string) file_get_contents($root.'/telegram-stub.json'), true, flags: JSON_THROW_ON_ERROR);
        $result = match ($method) {
            'getMe' => ['id' => 123456789, 'is_bot' => true, 'username' => 'e2e_catalog_bot', 'first_name' => 'E2E Bot'],
            'deleteWebhook', 'setWebhook' => true,
            'getUpdates' => array_values(array_filter($stub['updates'] ?? [], static fn ($row) => $row['update_id'] >= ($payload['offset'] ?? 0))),
            'sendMessage' => ['message_id' => 500 + count(file($root.'/telegram-calls.jsonl')),
                'chat' => ['id' => (int) ($payload['chat_id'] ?? 0), 'type' => 'private'], 'text' => $payload['text'] ?? ''],
            default => throw new RuntimeException('Unexpected Telegram method '.$method),
        };

        return Http::response(['ok' => true, 'result' => $result], 200);
    }]);
};
