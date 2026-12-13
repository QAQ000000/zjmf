<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class AlternativeLoginFlow
{
    public function __construct(private LoginChallenges $challenges, private LoginAccounts $accounts) {}

    public function check(string $scope, string $identifier): void
    {
        $limiter = $this->limiter($scope);
        if ($limiter->retryAfter($this->identifier($scope, $identifier), (string) request()->ip()) > 0) {
            throw ValidationException::withMessages(['login' => '尝试次数过多，请稍后重试']);
        }
    }

    public function failed(string $scope, string $identifier): void
    {
        $this->limiter($scope)->recordFailure($this->identifier($scope, $identifier), (string) request()->ip());
    }

    public function sendEmail(string $scope, string $email): array
    {
        $this->enabled($scope, 'email_code');
        $this->check($scope, $email);
        $key = $this->challenges->key($scope.':email-send', $email);
        $source = $this->challenges->key($scope.':email-source', (string) request()->ip());
        if (! RateLimiter::attempt($source, app(AuthenticationPolicy::class)->value($scope.'_login_ip_limit'), fn () => true, 60)) {
            throw ValidationException::withMessages(['email' => '请稍后重试']);
        }

        return Cache::lock($key.':lock', 30)->block(5, function () use ($scope, $email, $key) {
            if (! Cache::add($key, true, 60)) {
                throw ValidationException::withMessages(['email' => '请勿频繁发送验证码']);
            }
            $account = $this->accounts->email($scope, $email);
            $code = (string) random_int(100000, 999999);
            $token = $this->challenges->issue($scope.':email', [
                'id' => $account['id'] ?? 0, 'email' => $email, 'code_hash' => hash('sha256', $code),
                'fingerprint' => $account ? $this->accounts->fingerprint($scope, $account) : '', 'expires' => time() + 300,
            ]);
            // One current challenge per account, including challenges in other browsers.
            Cache::put($key.':active', hash('sha256', $token), 300);
            if ($account && ! app(LoginCodeDelivery::class)->send($scope, $account, 'email', $code)) {
                Cache::forget($key.':active');
            }

            return ['challenge' => $token, 'retry_after' => 60];
        });
    }

    public function email(string $scope, string $token, mixed $code): array
    {
        $this->enabled($scope, 'email_code');
        $challenge = $this->challenges->read($scope.':email', $token);
        $this->check($scope, $challenge['email']);
        try {
            return $this->challenges->code($scope.':email', $token, $code, function ($data) use ($scope, $token) {
                $key = $this->challenges->key($scope.':email-send', $data['email']).':active';
                if (! hash_equals((string) Cache::get($key), hash('sha256', $token)) || ! $data['id']) {
                    $this->challenges->invalid();
                }
                $account = $this->accounts->find($scope, (int) $data['id']);
                if (! hash_equals($data['fingerprint'], $this->accounts->fingerprint($scope, $account))) {
                    $this->challenges->invalid();
                }

                return $this->authenticated($scope, $account, 'email_code');
            });
        } catch (ValidationException $e) {
            $this->failed($scope, $challenge['email']);
            throw $e;
        }
    }

    public function authenticated(string $scope, array $account, string $method, ?int $credentialId = null, ?int $oauthBinding = null): array
    {
        if (isSecondVerify('login', $scope === 'admin', $account['id'])) {
            $channels = $this->channels($scope, $account);
            $token = $this->challenges->issue($scope.':pending', ['id' => $account['id'], 'method' => $method,
                'fingerprint' => $this->accounts->fingerprint($scope, $account), 'credential_id' => $credentialId,
                'oauth_binding' => $oauthBinding, 'session_id' => request()->session()->getId()]);

            return ['status' => 200, 'data' => ['second_required' => true, 'pending' => $token, 'channels' => $channels]];
        }

        return $this->complete($scope, $account, $method);
    }

    public function sendSecond(string $scope, string $pending, string $channel): array
    {
        [$data, $account] = $this->pending($scope, $pending);
        if (! in_array($channel, $this->channels($scope, $account), true)) {
            $this->challenges->invalid();
        }
        $key = $this->challenges->key($scope.':second-send', $pending);
        if (! Cache::add($key, true, 60)) {
            throw ValidationException::withMessages(['code' => '请勿频繁发送验证码']);
        }
        $code = (string) random_int(100000, 999999);
        $token = $this->challenges->issue($scope.':second', ['pending' => $pending, 'code_hash' => hash('sha256', $code),
            'expires' => time() + 300]);
        Cache::put($key.':active', hash('sha256', $token), 300);
        if (! app(LoginCodeDelivery::class)->send($scope, $account, $channel, $code, true)) {
            Cache::forget($key.':active');
            throw ValidationException::withMessages(['code' => '验证码发送失败']);
        }

        return ['challenge' => $token, 'retry_after' => 60];
    }

    public function second(string $scope, string $pending, string $token, mixed $code): array
    {
        [$data, $account] = $this->pending($scope, $pending);
        $this->check($scope, (string) $account[$scope === 'admin' ? 'user_login' : 'email']);
        try {
            return $this->challenges->code($scope.':second', $token, $code, function ($challenge) use ($scope, $pending, $token) {
                $active = Cache::get($this->challenges->key($scope.':second-send', $pending).':active');
                if (! hash_equals($challenge['pending'], $pending) || ! hash_equals((string) $active, hash('sha256', $token))) {
                    $this->challenges->invalid();
                }

                return $this->challenges->consume($scope.':pending', $pending, function ($data) use ($scope) {
                    $account = $this->validatePending($scope, $data);

                    return $this->complete($scope, $account, $data['method']);
                });
            });
        } catch (ValidationException $e) {
            $this->failed($scope, (string) $account[$scope === 'admin' ? 'user_login' : 'email']);
            throw $e;
        }
    }

    private function pending(string $scope, string $pending): array
    {
        $data = $this->challenges->read($scope.':pending', $pending);

        return [$data, $this->validatePending($scope, $data)];
    }

    private function validatePending(string $scope, array $data): array
    {
        if ($scope === 'admin' && $data['method'] === 'oauth') {
            app(AdminOAuth::class)->validatePending((int) $data['id'], $data['oauth_binding'], $data['session_id']);
        } else {
            $this->enabled($scope, $data['method']);
        }
        $account = $this->accounts->find($scope, (int) $data['id']);
        if (! hash_equals($data['fingerprint'], $this->accounts->fingerprint($scope, $account))
            || ($data['credential_id'] && ! DB::table('login_passkeys')
                ->where('id', $data['credential_id'])->where('account_type', $scope)->where('account_id', $data['id'])->exists())) {
            $this->challenges->invalid();
        }

        return $account;
    }

    private function complete(string $scope, array $account, string $method): array
    {
        request()->session()->regenerate();
        $identifier = $account[$scope === 'admin' ? 'user_login' : 'email'];
        $this->limiter($scope)->clearPair($this->identifier($scope, $identifier), (string) request()->ip());
        if ($method === 'passkey') {
            $this->limiter($scope)->clearPair($this->identifier($scope, 'passkey'), (string) request()->ip());
        }

        return $scope === 'admin' ? app(AdminLoginCompletion::class)->complete($account)
            : app(ClientLoginCompletion::class)->complete($account);
    }

    private function channels(string $scope, array $account): array
    {
        if ($scope === 'admin') {
            return empty($account['user_email']) ? [] : ['email'];
        }

        return array_values(array_filter(explode(',', (string) configuration('second_verify_action_home_type')),
            fn ($type) => in_array($type, ['email', 'phone'], true)
                && ! empty($account[$type === 'email' ? 'email' : 'phonenumber'])));
    }

    public function enabled(string $scope, string $method): void
    {
        if (! app(AlternativeLoginPolicy::class)->enabled($scope, $method)) {
            throw ValidationException::withMessages(['method' => '登录方式未开启']);
        }
    }

    private function limiter(string $scope): LoginAttemptLimiter
    {
        return app($scope === 'admin' ? AdminLoginLimiter::class : ClientLoginLimiter::class);
    }

    private function identifier(string $scope, string $account): string
    {
        return $scope === 'admin' ? $account : 'email:'.$account;
    }
}
