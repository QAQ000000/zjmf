<?php

use App\Jobs\InvoicePaidJob;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';

// Read only the runner's environment, even if another checkout has a .env file.
$app->loadEnvironmentFrom('.env.hpj-notify-fixture');
$kernel = $app->make(Kernel::class);

$fixture = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$_POST = $fixture['form'];
$request = Request::create('/gateway/'.$fixture['driver'].'/index/notifyHandle', 'POST', $_POST);

$app->instance('request', $request);
$kernel->bootstrap();
$queue = Queue::fake();
// The shipped controllers echo their acknowledgement and call exit inside the kernel.
register_shutdown_function(static function () use ($queue): void {
    fwrite(STDERR, 'InvoicePaidJob='.$queue->pushed(InvoicePaidJob::class)->count().PHP_EOL);
});

$response = $kernel->handle($request);
if (! $response->isSuccessful()) {
    throw new RuntimeException('Gateway callback returned HTTP '.$response->getStatusCode());
}
echo $response->getContent();
