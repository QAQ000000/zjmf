<?php

namespace App\Http\Controllers;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\AdminOAuth;
use App\Services\Security\AlternativeLoginFlow;
use App\Services\Security\AlternativeLoginPolicy;
use App\Services\Security\LoginAccounts;
use App\Services\Security\Passkeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Webauthn\Exception\WebauthnException;

final class AlternativeLoginController extends Controller
{
    public function __invoke(Request $request, AlternativeLoginFlow $flow, Passkeys $passkeys, LoginAccounts $accounts)
    {
        $scope = $request->route('login_scope');
        $action = $request->route('login_action');
        try {
            $data = $request->validate([
                'email' => ['sometimes', 'required', 'email', 'max:254'],
                'challenge' => ['sometimes', 'required', 'string', 'size:64'],
                'pending' => ['sometimes', 'required', 'string', 'size:64'],
                'code' => ['sometimes', 'required', 'string', 'size:6'],
                'channel' => ['sometimes', 'required', 'in:email,phone'],
                'credential' => ['sometimes', 'required', 'array'],
                'name' => ['sometimes', 'required', 'string', 'max:80'],
                'password' => ['sometimes', 'required', 'string', 'max:4096'],
            ]);
            $need = function (array $keys) use ($data): void {
                foreach ($keys as $key) {
                    if (! array_key_exists($key, $data)) {
                        throw ValidationException::withMessages([$key => '参数不完整']);
                    }
                }
            };
            if ($action === 'methods') {
                $methods = ['email_code' => app(AlternativeLoginPolicy::class)->enabled($scope, 'email_code'),
                    'passkey' => app(AlternativeLoginPolicy::class)->enabled($scope, 'passkey')];
                if ($scope === 'admin') {
                    $methods['oauth'] = app(AdminOAuth::class)->providers();
                }

                return $this->ok($methods);
            }
            if ($action === 'email-send') {
                $need(['email']);
                $purpose = $scope === 'admin' ? CaptchaManager::ADMIN : 'allow_login_email_captcha';

                return app(CaptchaManager::class)->track($purpose, function () use ($purpose, $flow, $scope, $data) {
                    if (! app(CaptchaManager::class)->verifyIfRequired($purpose)) {
                        return json(['status' => 400, 'msg' => '图形验证码有误', 'require_captcha' => true]);
                    }

                    return $this->ok($flow->sendEmail($scope, $data['email']), '若账号可用，验证码将发送至邮箱');
                }, $data['email'], clearOnSuccess: false);
            }
            if ($action === 'email-verify') {
                $need(['challenge', 'code']);

                return json($flow->email($scope, $data['challenge'], $data['code']));
            }
            if ($action === 'passkey-options') {
                return $this->ok($passkeys->options($scope));
            }
            if ($action === 'passkey-verify') {
                $need(['challenge', 'credential']);

                return json($passkeys->authenticate($scope, $data['challenge'], $data['credential']));
            }
            if ($action === 'second-send') {
                $need(['pending', 'channel']);

                return $this->ok($flow->sendSecond($scope, $data['pending'], $data['channel']));
            }
            if ($action === 'second-verify') {
                $need(['pending', 'challenge', 'code']);

                return json($flow->second($scope, $data['pending'], $data['challenge'], $data['code']));
            }
            // These actions also have authentication middleware; never take identity from the body.
            $id = (int) $request->attributes->get($scope === 'admin' ? 'admin_id' : 'uid', 0);
            if (! $id || ($scope === 'client' && ((int) $request->attributes->get('contactid', 0) !== 0
                || ! $request->attributes->get('auth_credential_can_change_password', false)))) {
                return json(['status' => 403, 'msg' => '请使用主账号登录']);
            }
            $account = $accounts->find($scope, $id);
            $owned = fn () => DB::table('login_passkeys')->where('account_type', $scope)->where('account_id', $id);
            if ($action === 'list') {
                if (! Schema::hasTable('login_passkeys')) {
                    return $this->ok(['enabled' => false, 'credentials' => []]);
                }

                return $this->ok(['enabled' => app(AlternativeLoginPolicy::class)->enabled($scope, 'passkey'),
                    'credentials' => $owned()->orderBy('id')->get(['id', 'name', 'created_at', 'last_used_at'])]);
            }
            $need(['password']);
            $flow->check($scope, 'manage:'.$id);
            try {
                $accounts->password($scope, $account, $data['password']);
            } catch (ValidationException $error) {
                $flow->failed($scope, 'manage:'.$id);
                throw $error;
            }
            if ($action === 'register-options') {
                return $this->ok($passkeys->options($scope, $account));
            }
            if ($action === 'register') {
                $need(['challenge', 'credential', 'name']);
                $passkeys->register($scope, $account, $data['challenge'], $data['credential'], $data['name']);
            } elseif ($action === 'rename') {
                $need(['name']);
                abort_unless($owned()->where('id', $request->route('id'))->update(['name' => $data['name']]), 404);
            } elseif ($action === 'delete') {
                abort_unless($owned()->where('id', $request->route('id'))->delete(), 404);
            } else {
                abort(404);
            }

            return $this->ok();
        } catch (ValidationException $error) {
            return json(['status' => 400, 'msg' => $error->validator->errors()->first()]);
        } catch (WebauthnException|ExceptionInterface|\InvalidArgumentException $error) {
            return json(['status' => 400, 'msg' => 'Passkey 验证失败，请重试']);
        }
    }

    private function ok(array $data = [], string $message = '成功')
    {
        return json(['status' => 200, 'msg' => $message, 'data' => $data]);
    }
}
