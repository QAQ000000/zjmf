<?php

namespace App\Services\Clients;

use App\Services\Logic\Sms;
use App\Support\ThinkDbBridge;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PhoneBindingVerification
{
    private const CODE_TTL = 300;
    private const MAX_ATTEMPTS = 5;

    public static function number(mixed $area, mixed $phone): ?array
    {
        if ((!is_string($area) && !is_int($area)) || (!is_string($phone) && !is_int($phone))) {
            return null;
        }

        $area = trim((string) $area);
        $phone = trim((string) $phone);
        if (!preg_match('/\A\+?[1-9][0-9]{0,3}\z/', $area) || !preg_match('/\A[0-9]{4,25}\z/', $phone)) {
            return null;
        }

        return ['area' => ltrim($area, '+'), 'phone' => $phone];
    }

    public static function targetInUse(int $clientId, array $number): bool
    {
        return DB::table('clients')->where('phonenumber', $number['phone'])->where('id', '<>', $clientId)->exists();
    }

    public function send(int $clientId, string $purpose, array $number, ?string $approval = null): array
    {
        $phone = $number['area'] === '86' ? $number['phone'] : $number['area'].'-'.$number['phone'];
        $check = rangeTypeCheck($number['area'].$number['phone']);
        if (is_array($check)) {
            return $check;
        }
        $throttle = 'phone-verification:send:'.hash('sha256', $phone);
        if (!Cache::add($throttle, true, 60)) {
            return ['status' => 400, 'msg' => '验证码已发送，请一分钟后再试'];
        }
        $limit = sendmsglimit($phone);
        if ($limit['status'] !== 200) {
            Cache::forget($throttle);
            return $limit;
        }
        $code = random_int(100000, 999999);
        $result = app(Sms::class)->sendSms(8, $phone, ['code' => $code], false, $clientId, sensitive: true);
        if (!is_array($result) || (int) ($result['status'] ?? 0) !== 200) {
            Cache::forget($throttle);
            return ['status' => 400, 'msg' => '验证码发送失败'];
        }

        ThinkDbBridge::name('sendmsglimit')->insert(['ip' => get_client_ip6(), 'phone' => $phone, 'time' => time()]);
        if (!$this->issue($clientId, $purpose, $number, (string) $code, $approval)) {
            return ['status' => 400, 'msg' => '请稍后重新获取验证码'];
        }

        return ['status' => 200, 'msg' => '验证码发送成功'];
    }

    public function issue(int $clientId, string $purpose, array $number, #[\SensitiveParameter] string $code, ?string $approval = null): bool
    {
        $key = $this->codeKey($clientId, $purpose, $number, $approval);
        try {
            return Cache::lock($key.':lock', 10)->block(3, fn () => Cache::put($key, [
                'digest' => $this->digest($key, $code), 'failures' => 0, 'expires' => time() + self::CODE_TTL,
            ], self::CODE_TTL));
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public function consume(int $clientId, string $purpose, array $number, #[\SensitiveParameter] mixed $code, ?string $approval = null): bool
    {
        $key = $this->codeKey($clientId, $purpose, $number, $approval);
        return Cache::lock($key.':lock', 10)->get(function () use ($key, $code): bool {
            $challenge = Cache::get($key);
            if (!is_array($challenge) || $challenge['expires'] <= time()) {
                return false;
            }
            if ((is_string($code) || is_int($code)) && hash_equals($challenge['digest'], $this->digest($key, (string) $code))) {
                Cache::forget($key);
                return true;
            }
            if (++$challenge['failures'] >= self::MAX_ATTEMPTS) {
                Cache::forget($key);
            } else {
                Cache::put($key, $challenge, max(1, $challenge['expires'] - time()));
            }

            return false;
        }) === true;
    }

    public function approvalKey(int $clientId, array $client, string $sessionId): string
    {
        return 'phone-verification:change:'.hash('sha256', json_encode([
            $clientId, $client['phone_code'], $client['phonenumber'], $sessionId,
        ], JSON_THROW_ON_ERROR));
    }

    public function replace(int $clientId, array $client, array $target): bool
    {
        $lock = 'phone-verification:write:'.hash('sha256', $target['phone']);
        try {
            return Cache::lock($lock, 10)->block(3, static fn () => !self::targetInUse($clientId, $target)
                && DB::table('clients')->where('id', $clientId)->where('phonenumber', $client['phonenumber'])
                    ->where('phone_code', $client['phone_code'])->update(['phonenumber' => $target['phone'], 'phone_code' => $target['area']]) === 1);
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public static function notify(array $client, string $phone): void
    {
        try {
            (new \app\common\logic\Email())->sendEmailBind($client['email'] ?? '', 'bind phone');
            $templates = array_column(config('message_template_type'), 'id', 'name');
            $templateId = $templates['email_bond_notice'] ?? null;
            $sms = app(Sms::class);
            $recipient = $templateId ? check_type_is_use($templateId, (int) $client['id'], $sms) : null;
            if (!$recipient || sendmsglimit($recipient['phonenumber'])['status'] !== 200) {
                return;
            }
            $parameters = ['username' => $client['username'], 'epw_type' => '手机', 'epw_account' => $phone];
            $result = $sms->sendSms($templateId, $recipient['phone_code'].$recipient['phonenumber'], $parameters, false, $client['id']);
            if (is_array($result) && (int) ($result['status'] ?? 0) === 200) {
                ThinkDbBridge::name('sendmsglimit')->insert(['ip' => get_client_ip6(), 'phone' => $recipient['phonenumber'], 'time' => time()]);
            }
        } catch (\Throwable $error) {
            logger()->warning('Phone binding notification failed.', ['client_id' => $client['id'], 'exception_type' => $error::class]);
        }
    }

    private function codeKey(int $clientId, string $purpose, array $number, ?string $approval): string
    {
        return 'phone-verification:code:'.hash('sha256', json_encode([$clientId, $purpose, $number, $approval], JSON_THROW_ON_ERROR));
    }

    private function digest(string $key, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $key.':'.$code, (string) config('app.key'));
    }
}
