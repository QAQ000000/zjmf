<?php

namespace App\Services\Captcha\Contracts;

use Illuminate\Http\Request;

interface CaptchaDriver
{
    public function key(): string;

    public function meta(): array;

    public function fields(): array;

    /** Return public challenge data, or an image under the internal "response" key. */
    public function challenge(string $purpose, Request $request, array $config): array;

    public function verify(Request $request, string $purpose, array $config): bool;
}
