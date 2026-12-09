<?php

namespace App\Services\Security;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Services\Notifications\Email\TemplateRepository;

class LoginCodeDelivery
{
    public const TEMPLATE = '登录验证码';

    public function send(string $scope, array $account, string $channel, string $code, bool $second = false): bool
    {
        if ($channel === 'phone' && $scope === 'client') {
            $prefix = ltrim((string) $account['phone_code'], '+');
            $phone = $prefix === '86' ? $account['phonenumber'] : $prefix.'-'.$account['phonenumber'];
            $result = app(Sms::class)->sendSms(8, $phone, ['code' => $code], false, $account['id']);

            return (int) ($result['status'] ?? 0) === 200;
        }
        $email = app(Email::class);
        $admin = $scope === 'admin';
        $address = $account[$admin ? 'user_email' : 'email'];
        if ($second) {
            $result = $email->sendEmailCode($address, $code, $admin, $account['id']);
        } else {
            $template = app(TemplateRepository::class)->byName(self::TEMPLATE, 'general', $account['id']);
            if (! $template) {
                return false;
            }
            $replace = ['{CODE}' => $code, '{USERNAME}' => htmlspecialchars($account[$admin ? 'user_login' : 'username'], ENT_QUOTES),
                '{SYSTEM_COMPANYNAME}' => htmlspecialchars((string) configuration('company_name'), ENT_QUOTES)];
            $previous = $email->is_admin;
            try {
                $email->is_admin = $admin;
                $result = $email->sendEmailDirct($address, strtr(htmlspecialchars_decode($template['subject'], ENT_QUOTES), $replace),
                    strtr(htmlspecialchars_decode($template['message'], ENT_QUOTES), $replace));
            } finally {
                $email->is_admin = $previous;
            }
        }

        return $result === true || (is_array($result) && ($result['status'] ?? null) === 'success');
    }
}
