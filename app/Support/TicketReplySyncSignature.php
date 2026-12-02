<?php

namespace App\Support;

use InvalidArgumentException;

final class TicketReplySyncSignature
{
    private const FRESHNESS_SECONDS = 300;

    public static function sign(array $event, string $token): array
    {
        // Older receivers still need their host proof during a sender-first rollout.
        $event = array_replace($event, createSign(['id' => (string) $event['id']], $token), [
            'signed_at' => now()->timestamp,
            'sync_nonce' => bin2hex(random_bytes(16)),
        ]);
        $event['payload_signature'] = self::digest($event, $token)
            ?? throw new InvalidArgumentException('Invalid ticket reply synchronization payload.');

        return $event;
    }

    public static function verify(array $event, string $token): ?array
    {
        $signedAt = self::positiveInteger($event['signed_at'] ?? null);
        $now = now()->timestamp;
        $signature = $event['payload_signature'] ?? null;
        if ($token === '' || $signedAt === null || abs($now - $signedAt) > self::FRESHNESS_SECONDS || !is_string($signature)) {
            return null;
        }
        $expected = self::digest($event, $token);

        return $expected !== null && hash_equals($expected, $signature) ? self::payload($event) : null;
    }

    private static function digest(array $event, string $token): ?string
    {
        $payload = self::payload($event);
        if ($payload === null) {
            return null;
        }
        $payload['content'] = hash('sha256', $payload['content']);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($json) ? hash_hmac('sha256', 'zjmf-ticket-reply-sync-v2:'.$json, $token) : null;
    }

    private static function payload(array $event): ?array
    {
        $id = self::positiveInteger($event['id'] ?? null);
        $tid = $event['tid'] ?? null;
        $rid = $event['rid'] ?? '';
        $replyId = $rid === '' ? null : self::positiveInteger($rid);
        $content = $event['content'] ?? null;
        $nonce = $event['sync_nonce'] ?? null;
        $legacyNonce = $event['rand_str'] ?? null;
        $signedAt = self::positiveInteger($event['signed_at'] ?? null);
        if ($id === null || (!is_int($tid) && !is_string($tid)) || (string) $tid === ''
            || ($rid !== '' && $replyId === null) || !is_string($content) || $content === ''
            || !is_string($nonce) || !preg_match('/\A[0-9a-f]{32}\z/', $nonce)
            || !is_string($legacyNonce) || $legacyNonce === '' || $signedAt === null) {
            return null;
        }
        $attachments = $event['attachment'] ?? [];
        if (is_string($attachments)) {
            $attachments = $attachments === '' ? [] : [$attachments];
        }
        if (!is_array($attachments) || !array_is_list($attachments)) {
            return null;
        }
        foreach ($attachments as $attachment) {
            if (!is_string($attachment)) {
                return null;
            }
        }

        // Form transport converts integers to strings. Canonical fields keep the same digest.
        return [
            'id' => $id,
            'tid' => (string) $tid,
            'rid' => $replyId,
            'content' => $content,
            'attachment' => $attachments,
            'signed_at' => $signedAt,
            'sync_nonce' => $nonce,
            'rand_str' => $legacyNonce,
        ];
    }

    private static function positiveInteger(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $integer === false ? null : $integer;
    }
}
