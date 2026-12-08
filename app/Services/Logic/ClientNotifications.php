<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Support\ThinkDbBridge;

class ClientNotifications
{
    public function remindLogin($data)
    {
        $uid = (int) ($data['id'] ?? 0);
        if ($uid <= 0 || (int) ($data['usertype'] ?? 0) === 3) {
            return false;
        }

        $ip = get_client_ip(0, true);
        app(\App\Services\Bots\BotAccountNotifications::class)->loggedIn('client', $uid, $ip);
        $params = [
            'username' => $data['username'],
            'account' => $data['username'],
            'time' => date('Y-m-d H:i:s'),
            'address' => $ip,
        ];
        if (!empty($data['email_remind'])) {
            $this->sendLoginEmail([
                'relid' => $uid, 'name' => '登录提醒', 'type' => 'general',
                'sync' => true, 'admin' => false, 'ip' => $ip,
            ]);
        }

        $phoneCode = ltrim((string) ($data['phone_code'] ?? ''), '+');
        $phoneNumber = (string) ($data['phonenumber'] ?? '');
        if ((int) $phoneCode <= 0 || $phoneNumber === '' || (int) ($data['is_login_sms_reminder'] ?? 0) !== 1) {
            return;
        }

        $types = array_column(config('message_template_type', []), 'id', 'name');
        $type = $types['login_sms_remind'] ?? null;
        if ($type !== null && $this->isSmsEnabled($type, $phoneNumber, app(Sms::class))) {
            $this->sendLoginSms([
                'type' => $type, 'phone' => $phoneCode === '86' ? $phoneNumber : $phoneCode.'-'.$phoneNumber,
                'param' => $params, 'sync' => false, 'uid' => $uid,
            ]);
        }
    }

    public function smsRecipient($type, $uid, $sms)
    {
        $client = ThinkDbBridge::name('clients')->where('id', $uid)->find();
        return $client && $this->isSmsEnabled($type, (string) ($client['phonenumber'] ?? ''), $sms) ? $client : false;
    }

    private function isSmsEnabled($type, string $phone, $sms): bool
    {
        $rangeType = preg_match('/^((\+86)|(86))?[1][3456789][0-9]{9}$/', $phone) ? 0 : 1;
        if (!($operator = $sms->getSmsOperator($rangeType))) {
            return false;
        }
        $enabled = ThinkDbBridge::name('message_template_link')
            ->where('type', $type)->where('range_type', $rangeType)
            ->where('sms_operator', $operator)->where('is_use', 1)->find();

        return !empty($enabled);
    }

    protected function sendLoginEmail(array $message): void
    {
        SendMailJob::dispatch($message + ['retry_on_delivery_failure' => true]);
    }

    protected function sendLoginSms(array $message): void
    {
        SendSmsJob::dispatch($message + ['retry_on_delivery_failure' => true]);
    }
}
