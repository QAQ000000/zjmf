<?php

namespace App\Services\Notifications;

use App\Support\Credentials\CredentialCipher;
use RuntimeException;

final class NotificationQueueCredentials
{
    public static function mail(array $payload, bool $encrypt): array
    {
        foreach (['subject', 'message'] as $field) {
            $payload = self::protect($payload, $field, 'mail', $encrypt);
        }

        return $payload;
    }

    public static function sms(array $payload, bool $encrypt): array
    {
        return self::protect($payload, 'product_passwd', 'sms', $encrypt);
    }

    public static function legacy(string $job, mixed $data, bool $encrypt): mixed
    {
        $channel = match (strtolower(ltrim($job, '\\'))) {
            'app\\queue\\job\\sendmail', 'app\\common\\job\\sendactivationmailbase',
            'app\\common\\job\\sendactivationmaildiy' => 'mail',
            'app\\common\\job\\sendsmsqueue' => 'sms',
            'app\\queue\\job\\sendsms' => 'nested-sms',
            'app\\common\\job\\sendactivationmarketing' => 'marketing',
            default => null,
        };
        if ($channel === null) {
            return $data;
        }

        $json = is_string($data);
        $payload = $json ? json_decode($data, true) : $data;
        if (! is_array($payload)) {
            return $data;
        }
        if ($channel === 'marketing') {
            $channel = match ($payload['queue_type'] ?? null) {
                'email_queue' => 'mail',
                'sms_queue' => 'sms',
                default => null,
            };
        }
        $protected = match ($channel) {
            'mail' => self::mail($payload, $encrypt),
            'sms' => self::sms($payload, $encrypt),
            'nested-sms' => self::smsJob($payload, $encrypt),
            default => $payload,
        };

        return $protected === $payload ? $data : ($json ? json_encode($protected, JSON_THROW_ON_ERROR) : $protected);
    }

    public static function smsJob(array $payload, bool $encrypt): array
    {
        if (is_array($payload['param'] ?? null)) {
            $payload['param'] = self::sms($payload['param'], $encrypt);
        }

        return $payload;
    }

    private static function protect(#[\SensitiveParameter] array $payload, string $field, string $channel, bool $encrypt): array
    {
        $value = $payload[$field] ?? null;
        $purpose = 'notification.queue.'.$channel.'.'.$field;
        if ($encrypt && is_string($value) && $value !== '') {
            $payload[$field] = ['notification_ciphertext' => CredentialCipher::encrypt($value, $purpose)];
        } elseif (! $encrypt && is_array($value) && array_key_exists('notification_ciphertext', $value)) {
            $ciphertext = $value['notification_ciphertext'];
            if (! is_string($ciphertext) || ! CredentialCipher::isEncrypted($ciphertext)) {
                throw new RuntimeException('Invalid encrypted notification field.');
            }
            $payload[$field] = CredentialCipher::decrypt($ciphertext, $purpose);
        }

        return $payload;
    }
}
