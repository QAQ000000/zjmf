<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\PhoneBindingVerification;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;

final class PhoneBinding
{
    private readonly PhoneBindingVerification $verification;

    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {
        $this->verification = app(PhoneBindingVerification::class);
    }

    public function checkOriginPhone()
    {
        $data = [];
        $uid = request()->uid;
        $phone = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email")->where("id", $uid)->where("status", 1)->find();
        $data["tel"] = $phone;
        $data["country_code"] = getCountryCode();
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function bind_phone_send()
    {
        return app(CaptchaManager::class)->track('allow_phone_bind_captcha', $this->attemptBindPhoneSend(...), clearOnSuccess: false);
    }

    private function attemptBindPhoneSend()
    {
        if (!$this->canSendCode()) {
            return json(['status' => 400, 'msg' => '短信发送失败']);
        }
        if (!app(CaptchaManager::class)->verifyIfRequired('allow_phone_bind_captcha')) {
            return $this->captchaError();
        }
        $id = (int) $this->request->uid;
        $client = ThinkDbBridge::name('clients')->find($id);
        if (!$client || $client['phonenumber'] !== '') {
            return json(['status' => 400, 'msg' => '已绑定手机号，请走换绑流程']);
        }
        $data = $this->request->param();
        $number = PhoneBindingVerification::number($data['phone_code'] ?? null, $data['phone'] ?? null);
        if (!$number || PhoneBindingVerification::targetInUse($id, $number)) {
            return $this->invalidTarget($number);
        }

        return json($this->verification->send($id, 'home-bind', $number));
    }

    public function bind_phone_handle()
    {
        $data = $this->request->param();
        $number = PhoneBindingVerification::number($data['phone_code'] ?? null, $data['phone'] ?? null);
        $id = (int) $this->request->uid;
        if (!$number || PhoneBindingVerification::targetInUse($id, $number)) {
            return $this->invalidTarget($number);
        }
        $client = ThinkDbBridge::name('clients')->find($id);
        if (!$client || $client['phonenumber'] !== '') {
            return json(['status' => 400, 'msg' => '已绑定手机号，请走换绑流程']);
        }
        if (!$this->verification->consume($id, 'home-bind', $number, $data['code'] ?? null)) {
            return $this->invalidCode();
        }
        if (!$this->verification->replace($id, $client, $number)) {
            return json(['status' => 400, 'msg' => '绑定失败，请重新操作']);
        }

        $this->notify($client, $number['phone'], false);
        return jsons(['status' => 200, 'msg' => '绑定成功！']);
    }

    public function bind_phone_code(\think\Request $request)
    {
        return app(CaptchaManager::class)->track('allow_phone_bind_captcha', fn () => $this->attemptBindPhoneCode($request), clearOnSuccess: false);
    }

    private function attemptBindPhoneCode(\think\Request $request)
    {
        if (!$this->canSendCode()) {
            return json(['status' => 400, 'msg' => '短信发送失败']);
        }
        if (!app(CaptchaManager::class)->verifyIfRequired('allow_phone_bind_captcha')) {
            return $this->captchaError();
        }
        $data = $this->request->param();
        $id = (int) $request->uid;
        $client = ThinkDbBridge::name('clients')->find($id);
        $original = $this->originalNumber($client);
        if (!$original) {
            return json(['status' => 400, 'msg' => '没有绑定手机号']);
        }
        if (!in_array($data['type'] ?? 1, [2, '2'], true)) {
            return json($this->verification->send($id, 'change-old', $original));
        }
        $approval = Cache::get($this->approvalKey($id, $client));
        if (!is_string($approval)) {
            return json(['status' => 400, 'msg' => '请先验证原手机号']);
        }
        $number = PhoneBindingVerification::number($data['phone_code'] ?? null, $data['tel'] ?? null);
        if (!$number || $number['phone'] === $original['phone'] || PhoneBindingVerification::targetInUse($id, $number)) {
            return $this->invalidTarget($number, $original);
        }

        return json($this->verification->send($id, 'change-new', $number, $approval));
    }

    public function bind_phone_change(\think\Request $request)
    {
        $id = (int) $request->uid;
        $client = ThinkDbBridge::name('clients')->find($id);
        $original = $this->originalNumber($client);
        if (!$original) {
            return json(['status' => 400, 'msg' => '没有绑定手机号']);
        }
        $data = $this->request->param();
        $approvalKey = $this->approvalKey($id, $client);
        if (!in_array($data['type'] ?? 1, [2, '2'], true)) {
            if (!$this->verification->consume($id, 'change-old', $original, $data['code'] ?? null)) {
                return $this->invalidCode();
            }
            Cache::put($approvalKey, bin2hex(random_bytes(16)), 600);
            return json(['status' => 200, 'msg' => 'ok']);
        }
        $approval = Cache::get($approvalKey);
        if (!is_string($approval)) {
            return json(['status' => 400, 'msg' => '请先验证原手机号']);
        }
        $number = PhoneBindingVerification::number($data['phone_code'] ?? null, $data['tel'] ?? null);
        if (!$number || $number['phone'] === $original['phone'] || PhoneBindingVerification::targetInUse($id, $number)) {
            return $this->invalidTarget($number, $original);
        }
        if (!$this->verification->consume($id, 'change-new', $number, $data['code'] ?? null, $approval)) {
            return $this->invalidCode();
        }
        if (!$this->verification->replace($id, $client, $number)) {
            return json(['status' => 400, 'msg' => '换绑失败，请重新操作']);
        }
        Cache::forget($approvalKey);
        $this->notify($client, $number['phone'], true);

        return json(['status' => 200, 'msg' => '更绑成功！']);
    }

    private function canSendCode(): bool
    {
        return str_contains((string) $this->request->header('user-agent'), 'Mozilla');
    }

    private function originalNumber(?array $client): ?array
    {
        return PhoneBindingVerification::number(($client['phone_code'] ?? '') ?: '86', $client['phonenumber'] ?? null);
    }

    private function approvalKey(int $id, array $client): string
    {
        return $this->verification->approvalKey($id, $client, session()->getId());
    }

    private function captchaError()
    {
        return json(['status' => 400, 'msg' => '图形验证码有误', 'require_captcha' => true]);
    }

    private function invalidCode()
    {
        return json(['status' => 400, 'msg' => '验证码错误或已过期']);
    }

    private function invalidTarget(?array $number, ?array $original = null)
    {
        $message = '请填写正确的手机号和区号';
        if ($number) {
            $message = $number['phone'] === ($original['phone'] ?? null) ? '手机号没有变化' : '该手机号已被他人绑定，请检查';
        }

        return json(['status' => 400, 'msg' => $message]);
    }

    private function notify(array $client, string $phone, bool $change): void
    {
        $id = (int) $client['id'];
        $label = $change ? 'User_home_bind_phone_change_success' : 'User_home_bind_phone_handle_success';
        $description = sprintf($this->lang[$label], substr_replace($phone, '****', 3, 4));
        active_logs($description, $id);
        active_logs($description, $id, '', 2);
        PhoneBindingVerification::notify($client, $phone);
    }
}
