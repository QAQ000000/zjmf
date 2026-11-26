<?php

namespace think\captcha;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Response;

/**
 * ThinkPHP Captcha compatibility shim (GD-based PNG captcha + cache verification).
 */
class Captcha
{
    protected array $config = [
        'length' => 4,
        'imageW' => 130,
        'imageH' => 40,
        'expire' => 300,
        'codeSet' => '2345678abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY',
    ];

    public function __construct(array $config = [])
    {
        $this->config = array_merge($this->config, $config);
    }

    public function __set(string $name, mixed $value): void
    {
        $this->config[$name] = $value;
    }

    public function __get(string $name): mixed
    {
        return $this->config[$name] ?? null;
    }

    public function entry(string $id = ''): \Illuminate\Http\Response
    {
        $len = (int) ($this->config['length'] ?? 4);
        $set = (string) ($this->config['codeSet'] ?? '23456789ABCDEFGHJKLMNPQRSTUVWXYZ');
        $code = '';
        $max = strlen($set) - 1;
        for ($i = 0; $i < $len; $i++) {
            $code .= $set[random_int(0, $max)];
        }
        $GLOBALS['code'] = $code;

        $key = 'captcha_' . ($id !== '' ? $id : (session()->getId() ?: 'default'));
        Cache::put($key, strtolower($code), (int) ($this->config['expire'] ?? 300));

        $w = (int) ($this->config['imageW'] ?: 130);
        $h = (int) ($this->config['imageH'] ?: 40);
        $img = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($img, 245, 247, 250);
        imagefill($img, 0, 0, $bg);
        $fg = imagecolorallocate($img, 40, 60, 100);
        imagestring($img, 5, (int) ($w / 4), (int) ($h / 3), $code, $fg);

        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return Response::make($bytes ?: '', 200, ['Content-Type' => 'image/png']);
    }

    public function check(string $code, string $id = ''): bool
    {
        $key = 'captcha_' . ($id !== '' ? $id : (session()->getId() ?: 'default'));
        $saved = Cache::pull($key);
        return is_string($saved) && hash_equals($saved, strtolower(trim($code)));
    }
}
