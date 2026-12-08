<?php

namespace App\Services\Upstream;

use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class AdminAlertContact
{
    public const FIELDS = ['mobile'];

    public function changes(array $input): array
    {
        $changes = array_intersect_key($input, array_flip(self::FIELDS));
        $validator = Validator::make($changes, [
            'mobile' => ['string', 'max:20', 'regex:/\A(?:\+?[0-9]{7,15}|\+?[0-9]{1,4}-[0-9]{5,14})\z/'],
        ]);
        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->errors()->first());
        }

        return $changes;
    }

    public static function ready(array $admin): array
    {
        return [
            'email' => (bool) filter_var($admin['user_email'] ?? '', FILTER_VALIDATE_EMAIL),
            'sms' => self::mobile((string) ($admin['mobile'] ?? '')) !== '',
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
            'notification_channels' => self::ready($admin),
        ];
    }
}
