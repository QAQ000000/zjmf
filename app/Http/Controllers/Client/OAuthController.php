<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\OAuthFlow;
use App\Services\Client\OAuthProviders;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class OAuthController
{
    public function providers(OAuthProviders $providers): mixed
    {
        return response()->json(['status' => 200, 'data' => $providers->listing()]);
    }

    public function bindings(Request $request, OAuthProviders $providers): mixed
    {
        return response()->json(['status' => 200, 'data' => $providers->listing((int) $request->attributes->get('uid'))]);
    }

    public function authorize(Request $request, string $provider, OAuthFlow $flow): mixed
    {
        return $this->begin($request, $provider, false, $flow);
    }

    public function bind(Request $request, string $dirName, OAuthFlow $flow): mixed
    {
        return $this->begin($request, $dirName, true, $flow);
    }

    public function callback(Request $request, string $provider): mixed
    {
        return redirect(app(OAuthFlow::class)->callback($request, $provider));
    }

    public function exchange(Request $request, OAuthFlow $flow): mixed
    {
        $data = $request->validate(['grant' => 'required|string|size:64']);

        return response()->json($flow->exchange($request, $data['grant']));
    }

    public function link(Request $request, OAuthFlow $flow): mixed
    {
        $data = $request->validate(['ticket' => 'required|string|size:64']);

        return response()->json($flow->link($request, $data['ticket']));
    }

    public function unbind(Request $request, string $dirName, OAuthFlow $flow): mixed
    {
        return response()->json($flow->unbind($request, $dirName));
    }

    private function begin(Request $request, string $provider, bool $binding, OAuthFlow $flow): mixed
    {
        $result = $flow->begin($request, $provider, $binding);
        $cookie = Cookie::create(OAuthFlow::COOKIE)->withValue($result['verifier'])->withExpires(time() + 600)
            ->withPath('/')->withSecure($request->isSecure())->withHttpOnly(true)->withSameSite('lax');

        return response()->json(['status' => 200, 'data' => ['url' => $result['url']]])->withCookie($cookie);
    }
}
