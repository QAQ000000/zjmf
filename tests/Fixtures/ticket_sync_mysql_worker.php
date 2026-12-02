<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\TicketAttachmentEffects;

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $input['connection'];
    if (!preg_match('/\Azjmf_ticket_sync_test_[a-f0-9]{16}\z/', $connection['database'])
        || @filetype($connection['unix_socket']) !== 'socket') {
        throw new RuntimeException('The worker requires an isolated ticket synchronization database.');
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    require __DIR__.'/ticket_admin_api_attachments.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $request = Request::create('/api/ticket_reply/sync', 'POST', $input['event'], server: ['HTTP_ACCEPT' => 'application/json']);
    $app->instance('request', $request);
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    config(['database.default' => 'ticket_sync_test', 'database.connections.ticket_sync_test' => $connection]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
    echo (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
    flush();

    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(['status' => $body['status'] ?? null, 'pushes' => count(TicketAttachmentEffects::$pushedReplyIds)], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error);
    exit(1);
}
