<?php

if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only');
$app = require __DIR__.'/bootstrap.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
if (config('queue.default') !== 'database' || DB::connection()->getDriverName() !== 'mysql'
    || !str_starts_with((string) DB::selectOne('SELECT VERSION() AS version')->version, '5.7.')) {
    throw new RuntimeException('Owned MySQL 5.7 database queue required');
}
$app->bind(App\Services\Http\LegacyHttpClient::class, static fn () => new class extends App\Services\Http\LegacyHttpClient {
    public function request($url, $data = [], $timeout = 30, $request = 'POST', $header = []) {
        throw new RuntimeException('Unexpected external HTTP transport in lifecycle worker');
    }
});
$table = config('queue.connections.database.table');
$before = DB::table($table)->where('queue', 'billing')->count();
if ($before > 1) throw new RuntimeException('At most one billing job is allowed for controlled consumption');
$processed = [];
Illuminate\Support\Facades\Event::listen(Illuminate\Queue\Events\JobProcessed::class, static function ($event) use (&$processed): void {
    $processed[] = ['id' => $event->job->getJobId(), 'class' => $event->job->resolveName()];
});
$status = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'billing', '--once' => true,
    '--stop-when-empty' => true, '--tries' => 1, '--sleep' => 0, '--timeout' => 90, '--no-interaction' => true]);
$result = ['command_status' => $status, 'output' => Artisan::output(), 'billing_before' => $before,
    'billing_after' => DB::table($table)->where('queue', 'billing')->count(),
    'failed_jobs' => DB::table('failed_jobs')->count(), 'processed' => $processed];
if ($status !== 0 || $result['billing_after'] !== 0 || $result['failed_jobs'] !== 0 || count($processed) !== $before) {
    throw new RuntimeException('Controlled worker failed: '.json_encode($result));
}
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
