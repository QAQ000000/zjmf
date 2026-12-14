<?php

// Loaded only inside isolated ticket workflow test processes. Keep mail
// and upstream delivery out of the database/attachment persistence tests.
namespace App\Services\Tickets\Home {
    function ticketDeliver($id) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['deliver', $id]; }
    function ticketReplyDeliver($id) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['reply', $id]; }
    function active_logs(...$args) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['log', $args]; }
    function asyncCurlMulti($data) { \Tests\Feature\TicketAttachmentWorkflowTest::$effects[] = ['async', $data]; }
    function check_type_is_use(...$args) { return false; }
}
namespace App\Http\Controllers\OpenApi {
    function ticketDeliver($id) { \App\Services\Tickets\Home\ticketDeliver($id); }
    function ticketReplyDeliver($id) { \App\Services\Tickets\Home\ticketReplyDeliver($id); }
    function active_logs(...$args) { \App\Services\Tickets\Home\active_logs(...$args); }
    function asyncCurlMulti($data) { \App\Services\Tickets\Home\asyncCurlMulti($data); }
    function check_type_is_use(...$args) { return false; }
}
