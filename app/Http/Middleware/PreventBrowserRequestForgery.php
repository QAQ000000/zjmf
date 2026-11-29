<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\TokenMismatchException;

class PreventBrowserRequestForgery extends PreventRequestForgery
{
    protected $except = [
        'gateway/ali_pay/index/notifyHandle',
        'gateway/epay_alipay/index/notifyHandle',
        'gateway/epay_alipay/index/returnHandle',
        'gateway/epay_bank/index/notifyHandle',
        'gateway/epay_bank/index/returnHandle',
        'gateway/epay_qqpay/index/notifyHandle',
        'gateway/epay_qqpay/index/returnHandle',
        'gateway/epay_wxpay/index/notifyHandle',
        'gateway/epay_wxpay/index/returnHandle',
        'gateway/hpj_alipay_pay/index/notifyHandle',
        'gateway/hpj_wechat_pay/index/notifyHandle',
        'gateway/paypal/index/notify_handle',
        'gateway/wx_pay/index/notifyHandle',
    ];

    public function handle($request, Closure $next)
    {
        if (!$this->isReading($request) && !$this->runningUnitTests() && !$this->inExceptArray($request)) {
            $origin = $request->header('Origin');
            $referer = $request->header('Referer');
            $fetchSite = $request->header('Sec-Fetch-Site');
            $host = $request->getSchemeAndHttpHost();
            if (($fetchSite !== null && !in_array($fetchSite, ['same-origin', 'none'], true))
                || ($origin !== null && strcasecmp($origin, $host) !== 0)
                || ($referer !== null && !str_starts_with(strtolower($referer), strtolower($host).'/'))) {
                throw new TokenMismatchException('Request origin mismatch.');
            }
        }

        return parent::handle($request, $next);
    }

    protected function hasValidOrigin($request): bool
    {
        // Legacy supplier peers authenticate with an explicit header on the Home API.
        // The route still runs Check, which verifies the JWT and its cached login.
        return in_array('zjmf.check', $request->route()?->middleware() ?? [], true)
            && !$request->headers->has('Cookie') && $request->cookies->count() === 0
            && preg_match('/^(?:Bearer|JWT) [^ ]+$/iD', (string) $request->header('Authorization')) === 1;
    }
}
