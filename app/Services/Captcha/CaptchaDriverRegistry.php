<?php

namespace App\Services\Captcha;

use App\Services\Captcha\Contracts\CaptchaDriver;

class CaptchaDriverRegistry
{
    private ?array $drivers = null;

    public function __construct(private ?string $directory = null)
    {
    }

    /**
     * Each installed module supplies driver.php returning its driver class name.
     * Discovery only loads deployment-installed PHP, never a request-derived path.
     *
     * @return array<string, CaptchaDriver>
     */
    public function all(): array
    {
        if ($this->drivers !== null) {
            return $this->drivers;
        }

        $this->drivers = [];
        $directory = $this->directory ?? config('zjmf.paths.plugins', public_path('plugins')) . '/captcha';
        foreach (glob($directory . '/*/driver.php') ?: [] as $manifest) {
            $key = basename(dirname($manifest));
            if (!preg_match('/\A[a-z][a-z0-9_-]{0,47}\z/', $key)) {
                continue;
            }

            // The manifest may load the class from the same module with require_once.
            $class = require $manifest;
            if (is_string($class) && is_subclass_of($class, CaptchaDriver::class)) {
                $driver = app($class);
                if ($driver->key() === $key) {
                    $this->drivers[$key] = $driver;
                }
            }
        }

        return $this->drivers;
    }

    public function get(string $key): ?CaptchaDriver
    {
        return $this->all()[$key] ?? null;
    }
}
