<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

class ClientNotifications
{
    public function remindLogin($data)
    {
        $ip = get_client_ip(0, true);
        $params = [
            'username' => $data['username'],
            'account' => $data['username'],
            'time' => date('Y-m-d H:i:s'),
            'address' => $ip,
        ];
        $resource = ThinkDbBridge::name('clients')->where('usertype', 3)->where('id', $data['id'])->find();
        if (!empty($resource)) {
            return false;
        }

        if (!empty($data['email_remind'])) {
            $this->sendLoginEmail([
                'relid' => $data['id'], 'name' => '登录提醒', 'type' => 'general',
                'sync' => true, 'admin' => false, 'ip' => $ip,
            ]);
        }
        if ($data['phone_code'] > 0 && isset($data['phonenumber'][0]) && $data['is_login_sms_reminder'] == 1) {
            if ($data['phone_code'] == '+86' || $data['phone_code'] == '86') {
                $phone = $data['phonenumber'];
            } elseif (substr($data['phone_code'], 0, 1) == '+') {
                $phone = substr($data['phone_code'], 1).'-'.$data['phonenumber'];
            } else {
                $phone = $data['phone_code'].'-'.$data['phonenumber'];
            }
            $types = array_column(config('message_template_type'), 'id', 'name');
            $sms = app(Sms::class);
            $type = $types[strtolower('login_sms_remind')];
            if ($this->smsRecipient($type, $data['id'], $sms)) {
                $result = $sms->sendSms($type, $phone, $params, false, $data['id']);
                \think\facade\Log::record($result, 'login_phone_remind');
            }
        }
    }

    public function smsRecipient($type, $uid, $sms)
    {
        $client = ThinkDbBridge::name('clients')->where('id', $uid)->find();
        $rangeType = preg_match('/^((\+86)|(86))?[1][3456789][0-9]{9}$/', $client['phonenumber']) ? 0 : 1;
        if (!($operator = $sms->getSmsOperator($rangeType))) {
            return false;
        }
        $enabled = ThinkDbBridge::name('message_template_link')
            ->where('type', $type)->where('range_type', $rangeType)
            ->where('sms_operator', $operator)->where('is_use', 1)->find();

        return !empty($enabled) ? $client : false;
    }

    protected function sendLoginEmail(array $message): void
    {
        asyncCurlMulti([['url' => 'async', 'data' => $message]]);
    }
}
