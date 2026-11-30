<?php

// Test-only delivery boundaries: no mail, SMS, HTTP callbacks or upstream writes.
namespace App\Http\Controllers\Home {
    function ticketDeliver($id) { \Tests\Feature\ClientSpaTicketTest::$effects[] = ['deliver', $id]; }
    function ticketReplyDeliver($id) { \Tests\Feature\ClientSpaTicketTest::$effects[] = ['reply', $id]; }
    function active_logs(...$args) { \Tests\Feature\ClientSpaTicketTest::$effects[] = ['log', $args]; }
    function asyncCurlMulti($data) { \Tests\Feature\ClientSpaTicketTest::$effects[] = ['async', $data]; }
    function hook($name, $data = null) { \Tests\Feature\ClientSpaTicketTest::$effects[] = [$name, $data]; return []; }
    function check_type_is_use(...$args) { return false; }
}
