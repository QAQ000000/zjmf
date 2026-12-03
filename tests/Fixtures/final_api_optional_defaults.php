<?php

namespace Tests\Fixtures {
    final class FinalApiOptionalEffects
    {
        public static bool $smsEnabled = false;
        public static array $logs = [];
        public static array $notifications = [];
        public static array $hooks = [];
        public static array $replies = [];
    }
}

namespace App\Http\Controllers\Api {
    function check_type_is_use(...$arguments)
    {
        return \Tests\Fixtures\FinalApiOptionalEffects::$smsEnabled
            ? ['phone_code' => '86', 'phonenumber' => '13800138000'] : false;
    }

    function asyncCurlMulti($batch)
    {
        \Tests\Fixtures\FinalApiOptionalEffects::$notifications[] = $batch;
    }

    function pushTicketReply($id)
    {
        \Tests\Fixtures\FinalApiOptionalEffects::$replies[] = $id;
    }

    function active_log($description, $uid)
    {
        \Tests\Fixtures\FinalApiOptionalEffects::$logs[] = [$description, $uid];
    }

    function hook($name, $data)
    {
        \Tests\Fixtures\FinalApiOptionalEffects::$hooks[$name] = $data;
    }
}
