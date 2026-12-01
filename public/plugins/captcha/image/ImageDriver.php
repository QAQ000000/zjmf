<?php

namespace CaptchaModule;

use App\Services\Captcha\Contracts\CaptchaDriver;
use Illuminate\Http\Request;
use think\captcha\Captcha;

class ImageDriver implements CaptchaDriver
{
    public function key(): string
    {
        return 'image';
    }

    public function meta(): array
    {
        return ['title' => '系统图形验证码', 'description' => '系统自带的图形验证码', 'version' => '1.0.0', 'mode' => 'image'];
    }

    public function fields(): array
    {
        return [
            ['key' => 'captcha_length', 'label' => '验证码长度', 'type' => 'number', 'required' => true,
                'default' => 5, 'options' => [], 'rules' => ['integer', 'between:3,6'], 'secret' => false],
            ['key' => 'captcha_combination', 'label' => '验证码组合', 'type' => 'select', 'required' => true,
                'default' => 2, 'options' => [1 => '数字', 2 => '字母加数字', 3 => '字母'],
                'rules' => ['integer', 'in:1,2,3'], 'secret' => false],
        ];
    }

    public function challenge(string $purpose, Request $request, array $config): array
    {
        $captcha = $this->captcha($config, $purpose);
        $codeSets = [
            1 => '2345678',
            2 => '2345678abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY',
            3 => 'abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY',
        ];
        $combination = (int) ($config['captcha_combination'] ?? 0);
        if (isset($codeSets[$combination])) {
            $captcha->__set('codeSet', $codeSets[$combination]);
        }
        $length = (int) ($config['captcha_length'] ?? 0);
        if ($length >= 3 && $length <= 6) {
            $captcha->__set('length', $length);
        }

        return ['response' => $captcha->entry($purpose)];
    }

    public function verify(Request $request, string $purpose, array $config): bool
    {
        $config['captcha_configuration']['reset'] = true;
        return $this->verifyCode($request->input('captcha'), $purpose, $config);
    }

    public function verifyCode(mixed $code, string $purpose, array $config): bool
    {
        return is_string($code) && $code !== '' && $this->captcha($config, $purpose)->check($code, $purpose);
    }

    private function captcha(array $config, string $purpose): Captcha
    {
        return new Captcha($purpose === '' ? [] : ($config['captcha_configuration'] ?? []));
    }
}
