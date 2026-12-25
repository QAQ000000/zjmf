<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\EmailBindingVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class EmailBinding
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function bind_email(\think\Request $request)
    {
        return app(CaptchaManager::class)->track("allow_email_bind_captcha", fn () => $this->attemptBindEmail($request), clearOnSuccess: false);
    }

    private function attemptBindEmail(\think\Request $request)
    {
        if (configuration("shd_allow_email_send") == 0) {
            return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
        }
        $id = $request->uid;
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_email_bind_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $key = "home_client_" . $id;
        if (\think\facade\Cache::has($key)) {
            return json(["status" => 200, "msg" => "发送中，请稍等"]);
        }
        \think\facade\Cache::set($key, 1, 5);
        $data = $request->only("email", "post");
        $validate = new \think\Validate(["email" => "require|email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        if (DB::table('clients')->where('id', $id)->value('email') !== '') {
            return json(['status' => 400, 'msg' => '已绑定邮箱，请通过换绑流程修改']);
        }
        $email = $data['email'];
        if (DB::table('clients')->where('email', $email)->exists()) {
            return json(['status' => 400, 'msg' => '该邮箱已被他人绑定，请检查']);
        }
        return $this->sendCode($email, 'bind_time', 'bind_email');
    }

    private function sendCode(string $email, string $throttle, string $purpose)
    {
        if (Cache::has($throttle.$email)) {
            return json(['status' => 400, 'msg' => '请勿频繁发送']);
        }
        $code = random_int(100000, 999999);
        $result = (new \app\common\logic\Email())->sendEmailCode($email, $code, 'bind email');
        if ($result !== true && ($result['status'] ?? null) !== 'success') {
            $error = $result['data']['Code'] ?? '';
            return json(['status' => 400, 'msg' => config('public.ali_sms_error_code')[$error] ?? lang('CODE_SEND_FAIL')]);
        }
        Cache::put($throttle.$email, 1, 60);
        Cache::put($purpose.$email, $code, 600);
        return json(['status' => 200, 'msg' => '验证码发送成功']);
    }

    public function bind_email_handle(\think\Request $request)
    {
        $validate = new \think\Validate(["code" => "require", "email" => "require|email"]);
        $validate->message(["code.require" => "验证码不能为空", "email" => "email格式错误"]);
        $data = $request->only(["email", "code", "captcha"]);
        if (!$validate->check($data)) {
            return json(["error" => $validate->getError()]);
        }
        $email = $data["email"];
        $id = $request->uid;
        if (!EmailBindingVerification::consume('bind_email'.$email, $data['code'])) {
            return json(["status" => 400, "msg" => "验证码错误或已过期"]);
        }
        if (!EmailBindingVerification::replace((int) $id, '', $email)) {
            return json(["status" => 400, "msg" => "绑定出错啦"]);
        }
        $data = ['id' => $id, 'email' => $email];
        $msg = '绑定成功';
        $email_logic = new \app\common\logic\Email();
        $email_logic->sendEmailBind($email, "bind email");
        $User = \app\home\model\ClientsModel::get($id);
        $message_template_type = array_column(config("message_template_type"), "id", "name");
        $sms = new \app\common\logic\Sms();
        $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
        if ($client) {
            $params = ["username" => $User["username"], "epw_type" => "邮箱", "epw_account" => $email];
            $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
        }
        active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id);
        active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id, "", 2);
        return json(["data" => $data, "status" => 200, "msg" => $msg]);
    }

    public function change_email(\think\Request $request)
    {
        return app(CaptchaManager::class)->track("allow_email_bind_captcha", fn () => $this->attemptChangeEmail($request), clearOnSuccess: false);
    }

    private function attemptChangeEmail(\think\Request $request)
    {
        if (configuration("shd_allow_email_send") == 0) {
            return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
        }
        $type = $request->type ?? 1;
        if (!in_array($type, [1, '1', 2, '2'], true)) {
            return json(['status' => 400, 'msg' => '参数错误']);
        }
        $id = $request->uid;
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_email_bind_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $key = "home_client_" . $id;
        if (\think\facade\Cache::has($key)) {
            return json(["status" => 200, "msg" => "发送中，请稍等"]);
        }
        \think\facade\Cache::set($key, 1, 5);
        $data = $request->only("email", "post");
        $validate = new \think\Validate(["email" => "require|email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $email = $data['email'];
        if ($type == 1) {
            if ($email !== DB::table('clients')->where('id', $id)->value('email')) {
                return json(['status' => 400, 'msg' => '你没有绑定该邮箱']);
            }
            return $this->sendCode($email, 'bindtime', 'ori_email_');
        }
        $approval = $this->changeApproval((int) $id);
        if (!$approval) {
            return json(['status' => 400, 'msg' => '过期的请求，请重新验证']);
        }
        if (DB::table('clients')->where('email', $email)->exists()) {
            return json(['status' => 400, 'msg' => '该邮箱已被他人绑定，请检查']);
        }
        return $this->sendCode($email, 'bindtime2', 'new_email_'.$approval['nonce'].'_');
    }

    public function change_email_handle(\think\Request $request)
    {
        $email = $request->email;
        $id = $request->uid;
        $code = $request->code;
        $type = $request->type ?? 1;
        if (!in_array($type, [1, '1', 2, '2'], true)) {
            return json(['status' => 400, 'msg' => '参数错误']);
        }
        $validate = new \think\Validate(["email" => "require|email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check(["email" => $email])) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $key = 'email_change_'.$id.'_status';
        if ($type == 1) {
            if ($email !== DB::table('clients')->where('id', $id)->value('email')) {
                return json(['status' => 400, 'msg' => '你没有绑定该邮箱']);
            }
            $codeKey = 'ori_email_'.$email;
        } else {
            $approval = $this->changeApproval((int) $id);
            if (!$approval) {
                return json(['status' => 400, 'msg' => '过期的验证']);
            }
            $codeKey = 'new_email_'.$approval['nonce'].'_'.$email;
        }
        if (!Cache::has($codeKey)) {
            return json(['status' => 400, 'msg' => '过期的验证']);
        }
        if (!EmailBindingVerification::consume($codeKey, $code)) {
            return json(['status' => 400, 'msg' => '验证码错误']);
        }
        if ($type == 1) {
            session(['bind_email_change' => 1]);
            Cache::put($key, ['email' => $email, 'session' => session()->getId(), 'nonce' => bin2hex(random_bytes(16))], 600);
            return json(['status' => 200, 'msg' => 'ok']);
        }
        if (!EmailBindingVerification::replace((int) $id, $approval['email'], $email)) {
            return json(['status' => 400, 'msg' => '绑定失败']);
        }
        Cache::forget($key);
        session()->forget('bind_email_change');
        $User = \app\home\model\ClientsModel::get($id);
        active_logs(sprintf($this->lang["User_home_change_email_handle_success"], $email), $id);
        active_logs(sprintf($this->lang["User_home_change_email_handle_success"], $email), $id, "", 2);
        $email_logic = new \app\common\logic\Email();
        $email_logic->sendEmailBind($email, "bind email");
        $message_template_type = array_column(config("message_template_type"), "id", "name");
        $sms = new \app\common\logic\Sms();
        $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
        if ($client) {
            $params = ["username" => $User["username"], "epw_type" => "邮箱", "epw_account" => $email];
            $ret = sendmsglimit($client["phonenumber"]);
            if ($ret["status"] == 400) {
                return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
            }
            $ret = $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
            if ($ret["status"] == 200) {
                $data = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
                \App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
            }
        }
        return json(["status" => 200, "msg" => "更绑成功！"]);
    }

    private function changeApproval(int $id): ?array
    {
        $approval = Cache::get('email_change_'.$id.'_status');
        if (!is_array($approval) || $approval['session'] !== session()->getId()
            || $approval['email'] !== DB::table('clients')->where('id', $id)->value('email')) {
            return null;
        }
        return $approval;
    }
}
