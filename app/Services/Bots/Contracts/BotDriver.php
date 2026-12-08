<?php

namespace App\Services\Bots\Contracts;

/**
 * Platform I/O for the current v1 adapter contract.
 * See docs/bot-channel-extension-standard.md for shapes, limits and acceptance.
 * Business events, persistence, authorization and delivery retries remain shared.
 */
interface BotDriver
{
    /** Stable key matching the explicit BotDriverRegistry entry. */
    public function key(): string;

    /** HTTPS binding address; secret is the website-generated 48-character hex challenge. */
    public function bindingUrl(string $username, string $secret): string;

    /**
     * Return null for irrelevant or unverified messages; identifiers are opaque strings.
     * @return array{secret: string, external_id: string, chat_id: string, display_name: string}|null
     */
    public function bindingMessage(array $update, string $username): ?array;

    /**
     * v1 requires a nonempty id/username and is_bot=true; BotChannels validates identity.
     * @return array{id: int|string, username: string, is_bot: bool}
     */
    public function identity(string $token): array;

    /**
     * Return only after platform acceptance; failures must throw BotTransportException.
     * The shared delivery worker currently ignores the result; this is not a read receipt.
     * @return array<string, mixed>
     */
    public function send(string $token, string $chatId, string $text): array;

    /**
     * Ordered batch with nonnegative integer update_id; [] means no updates.
     * The shared receiver commits deduplication and offset; the driver must not advance it.
     * @return list<array{update_id: int}>
     */
    public function receive(string $token, int $offset): array;

    /** Configure the selected polling/webhook mode; throw on platform rejection. */
    public function configure(string $token, string $mode, string $url, string $secret): void;
}
