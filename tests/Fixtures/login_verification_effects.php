<?php

namespace Tests\Fixtures {
    final class LoginVerificationEffects
    {
        public static array $calls = [];
    }
}

namespace app\home\model {
    use Tests\Fixtures\LoginVerificationEffects;

    // Keep notifications and logs outside the synthetic login.

    function login_sms_remind(...$arguments): void
    {
        LoginVerificationEffects::$calls[] = ['login_sms_remind', $arguments];
    }

    function active_log_final(...$arguments): void
    {
        LoginVerificationEffects::$calls[] = ['active_log_final', $arguments];
    }

    function updateUgp(...$arguments): void
    {
        LoginVerificationEffects::$calls[] = ['updateUgp', $arguments];
    }

}
