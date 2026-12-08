<?php

namespace App\Services\Bots\Contracts;

interface BotDriver
{
    public function key(): string;
    public function bindingUrl(string $username, string $secret): string;
    public function bindingMessage(array $update, string $username): ?array;
    public function identity(string $token): array;
    public function send(string $token, string $chatId, string $text): array;
    public function receive(string $token, int $offset): array;
    public function configure(string $token, string $mode, string $url, string $secret): void;
}
