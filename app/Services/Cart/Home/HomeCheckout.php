<?php

namespace App\Services\Cart\Home;

use App\Services\Cart\CartCredentials;
use App\Services\Cart\CheckoutCallbacks;
use App\Services\Cart\CheckoutChannel;
use App\Services\Cart\CheckoutOrchestrator;
use App\Services\Cart\CheckoutPageQuote;

final class HomeCheckout
{
    public function settle(\think\Request $request, \think\Request $inputRequest, ?array $lang = null, ?CheckoutPageQuote $pageQuote = null): array
    {
        return app(CheckoutOrchestrator::class)->checkout(
            $request, $inputRequest, CheckoutChannel::Home,
            static function () use ($lang): array {
                $lang ??= home_system_lang();
                return [
                    'order' => $lang['Cart_home_settle_success1'],
                    'invoice' => $lang['Cart_home_settle_success'],
                ];
            },
            new CheckoutCallbacks(
                upstream: static fn (...$arguments) => zjmfCurl(...$arguments),
                certified: static fn (...$arguments) => checkCertify(...$arguments),
                trialAllowed: static fn (...$arguments) => judgeOntrialNum(...$arguments),
                forgetGuestCart: CartCredentials::forgetGuest(...),
            ),
            $pageQuote,
        );
    }
}
