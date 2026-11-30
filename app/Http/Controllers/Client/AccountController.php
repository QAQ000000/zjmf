<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\AccountReadModel;
use App\Services\Client\VerificationCodeSender;
use App\Services\Logic\Currencies;
use App\Support\ClientRequestRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountController
{
    public function dashboard(Request $request, AccountReadModel $read): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $read->dashboard($request)]);
    }

    public function invoices(Request $request, AccountReadModel $read): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $read->invoices($request)]);
    }

    public function messages(Request $request, AccountReadModel $read): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $read->messages($request)]);
    }

    public function creditLimit(Request $request, Currencies $currencies): JsonResponse
    {
        $uid = (int) $request->attributes->get('uid');
        $client = ClientRequestRecord::read($uid);
        $enabled = configuration('shd_credit_limit') && configuration('credit_limit') && ($client['is_open_credit_limit'] ?? false);
        $total = (string) ($client['credit_limit'] ?? '0.00');
        $pending = DB::table('invoices')->where('uid', $uid)->where('status', 'Paid')->where('use_credit_limit', 1)
            ->where('invoice_id', 0)->where('is_delete', 0)->sum('total');
        $unpaid = DB::table('invoices')->where('uid', $uid)->where('status', 'Unpaid')->where('type', 'credit_limit')
            ->where('is_delete', 0)->sum('total');
        $used = bcadd((string) $pending, (string) $unpaid, 2);
        $balance = bcsub($total, $used, 2);
        $user = ['is_open_credit_limit' => (int) (bool) $enabled, 'credit_limit' => $total,
            'credit_limit_used' => $used, 'credit_limit_balance' => bccomp($balance, '0', 2) > 0 ? $balance : '0.00',
            'amount_to_be_settled' => bcadd((string) $pending, '0', 2),
            'credit_limit_used_percent' => bccomp($total, '0', 2) > 0 ? min(100, (int) round((float) $used / (float) $total * 100)) : 0,
            'repayment_date' => $client['repayment_date'] ?? '', 'bill_generation_date' => $client['bill_generation_date'] ?? '',
            'bill_repayment_period' => $client['bill_repayment_period'] ?? '', 'this_month_bill' => null];

        return response()->json(['status' => 200, 'data' => ['user' => $user, 'currency' => $currencies->getUserCurrency($uid)]]);
    }

    public function security(Request $request): JsonResponse
    {
        $client = ClientRequestRecord::read((int) $request->attributes->get('uid'));
        $channels = [];
        foreach (explode(',', (string) configuration('second_verify_action_home_type')) as $type) {
            $account = $type === 'email' ? ($client['email'] ?? '') : ($client['phonenumber'] ?? '');
            if (in_array($type, ['email', 'phone'], true) && $account !== '') {
                $channels[] = ['name' => $type, 'account' => substr_replace($account, '****', 3, 4)];
            }
        }

        return response()->json(['status' => 200, 'data' => [
            'email' => (string) ($client['email'] ?? ''), 'phone' => (string) ($client['phonenumber'] ?? ''),
            'phone_code' => (string) ($client['phone_code'] ?? '86'), 'has_password' => (string) ($client['password'] ?? '') !== '',
            'can_change_password' => (int) $request->attributes->get('contactid', 0) === 0
                && (int) $request->attributes->get('is_api', 0) === 0 && $request->attributes->get('auth_credential_can_change_password') === true,
            'second_verify' => (int) ($client['second_verify'] ?? 0),
            'allow_second_verify' => (bool) configuration('second_verify_home'),
            'second_verify_actions' => array_values(array_filter(explode(',', (string) configuration('second_verify_action_home')))),
            'captcha' => [
                'bind_email' => (bool) (configuration('is_captcha') && configuration('allow_email_bind_captcha')),
                'bind_phone' => (bool) (configuration('is_captcha') && configuration('allow_phone_bind_captcha')),
                'login_notice_email' => (bool) (configuration('is_captcha') && configuration('allow_cancel_email_captcha')),
                'login_notice_phone' => (bool) (configuration('is_captcha') && configuration('allow_cancel_sms_captcha')),
            ],
            'channels' => $channels, 'password_captcha' => (bool) (configuration('is_captcha') && configuration('allow_resetpwd_captcha')),
            'email_remind' => (int) ($client['email_remind'] ?? 0), 'sms_remind' => (int) ($client['is_login_sms_reminder'] ?? 0),
        ]]);
    }

    public function secondVerification(Request $request): JsonResponse
    {
        $data = $this->security($request)->getData(true)['data'];

        return response()->json(['status' => 200, 'data' => ['allow_type' => $data['channels'], 'second_verify' => $data['second_verify']]]);
    }

    public function sendSecondVerification(Request $request, VerificationCodeSender $sender): JsonResponse
    {
        return response()->json($sender->sendForAction($request));
    }

    public function readMessage(Request $request, int $message): JsonResponse
    {
        return $this->updateMessage($request, $message, 'read_time');
    }

    public function deleteMessage(Request $request, int $message): JsonResponse
    {
        return $this->updateMessage($request, $message, 'delete_time');
    }

    private function updateMessage(Request $request, int $message, string $column): JsonResponse
    {
        $query = DB::table('system_message')->where('uid', (int) $request->attributes->get('uid'))
            ->where('id', $message)->where('delete_time', 0);
        if (! (clone $query)->exists()) {
            return response()->json(['status' => 404, 'msg' => 'Message not found'], 404);
        }
        $query->update([$column => time()]);

        return response()->json(['status' => 200, 'msg' => '操作成功']);
    }
}
