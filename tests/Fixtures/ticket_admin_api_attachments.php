<?php

namespace Tests\Fixtures {
    class TicketAttachmentEffects
    {
        public static array $hooks = [];
        public static array $pushedReplyIds = [];
    }
}

namespace App\Http\Controllers\Admin {
    function check_type_is_use(...$arguments) { return false; }
    function asyncCurlMulti(...$arguments) {}
    function pushTicketReply($id) { \Tests\Fixtures\TicketAttachmentEffects::$pushedReplyIds[] = $id; }
    function active_log(...$arguments) {}
    function hook($name, $data) { \Tests\Fixtures\TicketAttachmentEffects::$hooks[$name] = $data; }
}

namespace App\Http\Controllers\Api {
    function check_type_is_use(...$arguments) { return false; }
    function asyncCurlMulti(...$arguments) {}
    function pushTicketReply($id) { \Tests\Fixtures\TicketAttachmentEffects::$pushedReplyIds[] = $id; }
    function active_log(...$arguments) {}
    function hook($name, $data) { \Tests\Fixtures\TicketAttachmentEffects::$hooks[$name] = $data; }
}
