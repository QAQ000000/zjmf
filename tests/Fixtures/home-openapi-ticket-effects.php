<?php

// Loaded only inside isolated ticket workflow test processes. Keep mail, hooks
// and upstream delivery out of the database/attachment persistence tests.
namespace App\Http\Controllers\Home {
    function ticketDeliver($id) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['deliver', $id]; }
    function ticketReplyDeliver($id) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['reply', $id]; }
    function active_logs(...$args) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['log', $args]; }
    function asyncCurlMulti($data) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['async', $data]; }
    function hook($name, $data = null) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = [$name, $data]; return []; }
    function check_type_is_use(...$args) { return false; }
}
namespace App\Http\Controllers\OpenApi {
    function ticketDeliver($id) { \App\Http\Controllers\Home\ticketDeliver($id); }
    function ticketReplyDeliver($id) { \App\Http\Controllers\Home\ticketReplyDeliver($id); }
    function active_logs(...$args) { \App\Http\Controllers\Home\active_logs(...$args); }
    function asyncCurlMulti($data) { \App\Http\Controllers\Home\asyncCurlMulti($data); }
    function hook($name, $data = null) { return \App\Http\Controllers\Home\hook($name, $data); }
    function check_type_is_use(...$args) { return false; }
}
