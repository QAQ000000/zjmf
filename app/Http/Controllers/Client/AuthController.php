<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\OpenApi\LoginController;
use App\Http\Controllers\OpenApi\PublicController;
use App\Services\Client\OAuthProviders;
use App\Services\Client\VerificationCodeSender;
use App\Services\Logic\Customfields;
use App\Support\ClientJwt;
use App\Support\ClientRequestRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Normalize the browser JSON envelope while preserving the mature login workflows. */
final class AuthController
{
    public function loginPage(): JsonResponse
    {
        $data = [];
        foreach (['email', 'phone', 'id'] as $mode) {
            if (configuration($mode === 'id' ? 'allow_id' : 'allow_login_'.$mode)) {
                $data['login_'.$mode] = ['captcha' => $this->captchaEnabled('allow_login_'.($mode === 'id' ? 'email' : $mode).'_captcha')];
            }
        }
        if (configuration('allow_login_phone')) {
            $data['login_phone_captcha'] = ['captcha' => $this->captchaEnabled('allow_login_code_captcha')];
        }
        $data['sms_country'] = $this->countries();
        $data['Oauth'] = app(OAuthProviders::class)->listing();

        return response()->json(['status' => 200, 'data' => $data]);
    }

    public function registerPage(Customfields $customfields): JsonResponse
    {
        $data = ['custom_fields' => $customfields->getClientCustomField(),
            'system_fields' => json_decode((string) (configuration('login_register_custom_require') ?: '[]'), true) ?: [],
            'sms_country' => $this->countries()];
        foreach (['email', 'phone'] as $mode) {
            if (configuration('allow_register_'.$mode)) {
                $data['register_'.$mode] = [
                    'captcha' => $this->captchaEnabled('allow_register_'.$mode.'_captcha'),
                    'code' => $mode === 'phone' ? 1 : (int) (bool) configuration('allow_email_register_code'),
                ];
            }
        }
        if ((int) configuration('sale_reg_setting') === 2) {
            $data['sale'] = DB::table('user')->where('is_sale', 1)->where('sale_is_use', 1)
                ->get(['id', 'user_nickname', 'user_email'])->map(static fn ($row) => (array) $row)->all();
        }

        return response()->json(['status' => 200, 'data' => $data]);
    }

    public function pwresetPage(): JsonResponse
    {
        $data = ['sms_country' => $this->countries()];
        foreach (['email', 'phone'] as $mode) {
            if (configuration('allow_login_'.$mode)) {
                $data['pwreset_'.$mode] = ['captcha' => $this->captchaEnabled('allow_'.$mode.'_forgetpwd_captcha')];
            }
        }

        return response()->json(['status' => 200, 'data' => $data]);
    }

    public function login(Request $request): mixed
    {
        $mode = $this->normalize($request, ['email', 'phone', 'phone_code', 'id']);
        if ($mode === null) {
            return $this->invalid();
        }
        $controller = app(LoginController::class);
        if ($mode === 'email' && ! DB::table('clients')->where('email', $request->input('email.email'))->exists()) {
            return $this->contactLogin($request, $controller);
        }

        $response = $controller->login();
        $result = $response->getData(true);
        if (($result['status'] ?? null) === 200 && is_string($result['jwt'] ?? null)) {
            $claims = ClientJwt::decode($result['jwt']);
            $client = ClientRequestRecord::read((int) $claims->userinfo->id);
            $this->consumeLoginVerification((string) ($client['email'] ?? ''),
                (string) ($client['phone_code'] ?? ''), (string) ($client['phonenumber'] ?? ''));
        }

        return $response;
    }

    public function register(Request $request): mixed
    {
        $mode = $this->normalize($request, ['email', 'phone']);
        if ($mode === null) {
            return $this->invalid();
        }
        if ($mode === 'email' && (validator($request->input('email'), ['email' => 'required|email'])->fails()
            || DB::table('contacts')->where('email', $request->input('email.email'))->exists())) {
            return $this->invalid('邮箱格式错误或已被子账号使用');
        }

        return app()->call([app(LoginController::class), 'register']);
    }

    public function pwreset(Request $request): mixed
    {
        if ($this->normalize($request, ['email', 'phone']) === null) {
            return $this->invalid();
        }

        $response = app(LoginController::class)->pwreset();
        $result = $response->getData(true);
        if (($result['status'] ?? null) === 200) {
            $email = $request->input('email.email');
            $uid = is_string($email) && $email !== ''
                ? DB::table('clients')->where('email', $email)->value('id')
                : DB::table('clients')->where('phonenumber', $request->input('phone.phone'))->value('id');
            if ($uid) {
                Cache::put('client_user_update_pass_'.$uid, time(), 7200);
            }
        }

        return $response;
    }

    public function code(Request $request, VerificationCodeSender $sender): JsonResponse
    {
        return response()->json($sender->send($request));
    }

    public function secondVerify(Request $request): mixed
    {
        $validation = validator($request->only(['account', 'code']), ['account' => 'required|string|max:190', 'code' => 'required|string|max:32']);
        if ($validation->fails()) {
            return $this->invalid($validation->errors()->first());
        }
        $request->replace($validation->validated());

        return app(PublicController::class)->secondVerify();
    }

    private function normalize(Request $request, array $modes): ?string
    {
        $selected = array_values(array_filter($modes, fn ($mode) => $request->has($mode) && $request->input($mode) !== null));
        if (count($selected) !== 1 || ! is_array($data = $request->input($selected[0]))) {
            return null;
        }
        foreach ($data as $key => $value) {
            if (! in_array($key, ['system_fields', 'custom_fields'], true) && $value !== null && ! is_scalar($value)) {
                return null;
            }
        }
        foreach (['system_fields', 'custom_fields'] as $key) {
            if (array_key_exists($key, $data) && (! is_array($data[$key])
                || array_filter($data[$key], static fn ($value) => $value !== null && ! is_scalar($value)))) {
                return null;
            }
        }
        $data += ['email' => '', 'phone' => '', 'phone_code' => '86', 'id' => '', 'password' => '', 'code' => '',
            'captcha' => '', 'idtoken' => '', 'sale_id' => 0, 'system_fields' => [], 'custom_fields' => [], 'qq' => '', 'username' => '', 'companyname' => '', 'address1' => ''];
        $data['system_fields'] += ['username' => '', 'companyname' => '', 'qq' => '', 'address1' => ''];
        // Keep absent alternate modes explicit for the legacy action's ordered branches.
        $request->merge(array_fill_keys($modes, null));
        $request->merge([$selected[0] => $data]);

        return $selected[0];
    }

    private function contactLogin(Request $request, LoginController $controller): JsonResponse
    {
        if (! configuration('allow_login_email')) {
            return $this->invalid('Email login is not enabled');
        }
        $data = $request->input('email');
        $validator = validator($data, ['email' => 'required|email', 'password' => 'required|string|min:6|max:32']);
        if ($validator->fails()) {
            return $this->invalid($validator->errors()->first());
        }
        $restriction = $controller->login_get(get_client_ip6());
        if (($restriction['status'] ?? 400) !== 200) {
            return $this->invalid($restriction['msg'] ?? 'Login temporarily unavailable');
        }
        if ($this->captchaEnabled('allow_login_email_captcha')
            && (! is_scalar($code = Cache::get('code_'.$data['idtoken'])) || $data['captcha'] === ''
                || ! hash_equals((string) $code, strtoupper((string) $data['captcha'])))) {
            return $this->invalid('Graphic verification code is wrong');
        }
        $contact = DB::table('contacts as con')->join('clients as c', 'c.id', '=', 'con.uid')
            ->where('con.email', $data['email'])->where('con.status', 1)->where('c.status', 1)
            ->first(['con.id', 'con.uid', 'con.username', 'con.password', 'c.second_verify', 'c.email', 'c.phone_code', 'c.phonenumber']);
        if ($contact === null || ! cmf_compare_password($data['password'], $contact->password)) {
            $controller->login_inc(get_client_ip6());

            return $this->invalid('Incorrect username or password');
        }
        if ($contact->second_verify && configuration('second_verify_home')
            && in_array('login', explode(',', (string) configuration('second_verify_action_home')), true)
            && ! Cache::has('verification_success'.$contact->email)
            && ! Cache::has('verification_success'.$contact->phone_code.$contact->phonenumber)) {
            $challenge = [];
            foreach (explode(',', (string) configuration('second_verify_action_home_type')) as $type) {
                $account = $type === 'email' ? $contact->email : $contact->phonenumber;
                if (in_array($type, ['email', 'phone'], true) && $account !== '') {
                    $challenge[] = ['name' => $type, 'account' => substr_replace($account, '****', 3, 4)];
                }
            }

            return response()->json(['status' => 400, 'msg' => ['second_verify' => $challenge]]);
        }
        DB::table('contacts')->where('id', $contact->id)->where('uid', $contact->uid)
            ->update(['lastlogin' => time(), 'lastloginip' => get_client_ip6()]);
        Cache::forget('code_'.$data['idtoken']);
        $this->consumeLoginVerification($contact->email, $contact->phone_code, $contact->phonenumber);
        $jwt = createJwt(['id' => (int) $contact->uid, 'contactid' => (int) $contact->id, 'username' => $contact->username]);
        hook('client_login', ['uid' => (int) $contact->uid, 'name' => $contact->username, 'ip' => get_client_ip6(), 'jwt' => $jwt]);

        return response()->json(['status' => 200, 'jwt' => $jwt, 'msg' => 'login successful']);
    }

    private function countries(): array
    {
        if (! sendGlobal()) {
            return [['phone_code' => '+86', 'link' => '+86(中国)']];
        }

        return DB::table('sms_country')->orderBy('phone_code')->get(['phone_code', 'name_zh', 'name'])
            ->map(static fn ($row) => ['phone_code' => '+'.$row->phone_code,
                'link' => '+'.$row->phone_code.'('.($row->name_zh ?: $row->name).')'])->all();
    }

    private function captchaEnabled(string $flag): int
    {
        return (int) (configuration('is_captcha') && configuration($flag));
    }

    private function consumeLoginVerification(string $email, string $phoneCode, string $phone): void
    {
        if ($email !== '') {
            Cache::forget('verification_success'.$email);
        }
        if ($phone !== '') {
            Cache::forget('verification_success'.$phoneCode.$phone);
            Cache::forget('verification_code_login_phone_code'.$phoneCode.$phone);
        }
    }

    private function invalid(string $message = 'Invalid request parameters'): JsonResponse
    {
        return response()->json(['status' => 400, 'msg' => $message]);
    }
}
