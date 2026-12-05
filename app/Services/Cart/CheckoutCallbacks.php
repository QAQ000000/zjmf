<?php

namespace App\Services\Cart;

use Closure;

/** Keep legacy helper resolution at the original HTTP entry point. */
final readonly class CheckoutCallbacks
{
    public function __construct(
        public Closure $upstream,
        public Closure $certified,
        public Closure $trialAllowed,
        public Closure $forgetGuestCart,
    ) {}
}
