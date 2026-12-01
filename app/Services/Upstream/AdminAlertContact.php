<?php

namespace App\Services\Upstream;

use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class AdminAlertContact
{
    public const FIELDS = ['mobile', 'other_contact_type', 'other_contact'];

    public function __construct(private readonly ExpiryWebhook $webhook) {}

    public function changes(array $input, array $current = []): array
    {
        $changes = array_intersect_key($input, array_flip(self::FIELDS));
        $validator = Validator::make($changes, [
            'mobile' => ['string', 'max:20', 'regex:/\A(?:\+?[0-9]{7,15}|\+?[0-9]{1,4}-[0-9]{5,14})\z/'],
            'other_contact_type' => ['string', 'in:text,'.implode(',', ExpiryWebhook::TYPES)],
            'other_contact' => ['string', 'max:2048'],
        ]);
        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->errors()->first());
        }
        if (array_key_exists('other_contact', $changes) || array_key_exists('other_contact_type', $changes)) {
            $type = $changes['other_contact_type'] ?? $current['other_contact_type'] ?? '';
            $target = $changes['other_contact'] ?? $current['other_contact'] ?? '';
            if ($target !== '' && $type === '') {
                throw new InvalidArgumentException('请选择其他联系方式类型');
            }
            if ($target !== '' && in_array($type, ExpiryWebhook::TYPES, true)) {
                $this->webhook->endpoint($target);
            }
        }

        return $changes;
    }

    public static function ready(array $admin): array
    {
        return [
            'email' => (bool) filter_var($admin['user_email'] ?? '', FILTER_VALIDATE_EMAIL),
            'sms' => self::mobile((string) ($admin['mobile'] ?? '')) !== '',
            'webhook' => in_array($admin['other_contact_type'] ?? '', ExpiryWebhook::TYPES, true)
                && ($admin['other_contact'] ?? '') !== '',
        ];
    }

    public static function mobile(string $value): string
    {
        if (!preg_match('/\A(?:\+?[0-9]{7,15}|\+?[0-9]{1,4}-[0-9]{5,14})\z/', $value)) {
            return '';
        }

        return str_replace('-', '', $value);
    }

    public static function summary(array $admin): array
    {
        $mobile = self::mobile((string) ($admin['mobile'] ?? ''));

        return [
            'mobile' => $mobile === '' ? '' : '****'.substr($mobile, -4),
            'other_contact_type' => $admin['other_contact_type'] ?? '',
            'other_contact' => ($admin['other_contact'] ?? '') === '' ? '' : '已配置',
            'notification_channels' => self::ready($admin),
        ];
    }
}
