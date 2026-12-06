<?php

// All destructive operations live in this CLI process, never an HTTP helper.
if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('CLI only');
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$root = realpath((string) getenv('ZJMF_E2E_ROOT'));
$database = (string) getenv('DB_DATABASE');
if (!$root || !str_starts_with($root, '/tmp/zjmf-e2e-') || !preg_match('/^zjmf_test_[0-9a-f]{24}$/D', $database)
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '15357') {
    throw new RuntimeException('Isolated MySQL test configuration required.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port=15357;charset=utf8mb4', getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!str_starts_with((string) $pdo->query('SELECT VERSION()')->fetchColumn(), '5.7.')) {
    throw new RuntimeException('Acceptance requires MySQL 5.7.');
}
$marker = $root.'/.e2e-owned.json';
if ($input['action'] === 'create') {
    if (is_file($marker)) throw new RuntimeException('Test database already owned');
    $pdo->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    file_put_contents($marker, json_encode(['database' => $database]), LOCK_EX);
    chmod($marker, 0600);
}
$app = require __DIR__.'/bootstrap.php';
if ($input['action'] === 'drop') {
    $pdo->exec("DROP DATABASE `$database`");
    unlink($marker);
    echo json_encode(['dropped' => true])."\n";
    exit;
}
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
if ($input['action'] === 'create') {
    $status = Artisan::call('zjmf:install', ['--admin' => 'codex-e2e-admin', '--password' => $input['password'],
        '--email' => 'billing-e2e@example.invalid', '--domain' => getenv('APP_URL'), '--site-name' => 'Isolated Billing E2E', '--skip-migrate' => true, '--no-interaction' => true]);
    file_put_contents($root.'/install.log', Artisan::output());
    if ($status !== 0) throw new RuntimeException('Isolated install failed: '.Artisan::output());
    foreach (['down' => [], 'zjmf:normalize-configuration' => ['--apply' => true], 'migrate' => ['--force' => true], 'up' => []] as $command => $options) {
        $status = Artisan::call($command, $options);
        file_put_contents($root.'/install.log', Artisan::output(), FILE_APPEND);
        if ($status !== 0) throw new RuntimeException('Isolated '.$command.' failed: '.Artisan::output());
    }
    foreach (['captcha_trigger_mode' => 'off', 'allow_login_admin_captcha' => '0', 'is_captcha' => '0',
        'second_verify_admin' => '0', 'second_verify_action_admin' => '', 'shd_process_paid_invoice' => '1',
        'cancellation_time' => '1', 'admin_ip_check' => '0', 'system_install_last' => '0',
        'language' => 'CN', 'curlTime' => '1', 'company_name' => 'Isolated Billing E2E'] as $setting => $value) {
        DB::table('configuration')->updateOrInsert(['setting' => $setting], ['value' => $value]);
    }
    DB::table('currencies')->delete();
    DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
    DB::table('plugin')->where('module', 'gateways')->delete();
    $gateway = DB::table('plugin')->insertGetId(['name' => 'e2e_manual', 'title' => '测试手动入账', 'module' => 'gateways', 'status' => 1]);
    DB::table('clients')->insert(['id' => 2, 'username' => 'E2E Billing Customer', 'companyname' => 'E2E isolated customer',
        'email' => 'customer@example.invalid', 'currency' => 1, 'status' => 1, 'defaultgateway' => $gateway, 'sale_id' => 0,
        'credit' => '0.00', 'is_open_credit_limit' => 0]);
    echo json_encode(['database' => $database, 'mysql' => DB::selectOne('SELECT VERSION() AS version')->version,
        'client_id' => 2, 'admin' => 'codex-e2e-admin', 'schema_source' => 'real zjmf:install and migrations'])."\n";
} elseif ($input['action'] === 'scenario') {
    $fixture = match ($input['name'] ?? '') {
        'hosts' => __DIR__.'/../fixtures/hosts.php',
        'orders' => __DIR__.'/../fixtures/orders.php',
        'checkout' => __DIR__.'/../fixtures/checkout.php',
        'sweep' => __DIR__.'/../fixtures/sweep.php',
        'lifecycle' => __DIR__.'/../fixtures/lifecycle.php',
        default => throw new RuntimeException('Unknown E2E scenario'),
    };
    $scenario = require $fixture;
    echo json_encode($scenario($input), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
} elseif ($input['action'] === 'snapshot') {
    $id = (int) ($input['invoice_id'] ?? 0);
    $invoice = DB::table('invoices')->where('id', $id)->first();
    $items = DB::table('invoice_items')->where('invoice_id', $id)->where('delete_time', 0)->orderBy('id')->get();
    $accounts = DB::table('accounts')->where('invoice_id', $id)->where('delete_time', 0)->orderBy('id')->get();
    $dispatches = DB::table('paid_invoice_dispatches')->where('invoice_id', $id)->get();
    $sum = DB::table('accounts')->where('invoice_id', $id)->where('delete_time', 0)->selectRaw('COALESCE(SUM(amount_in-amount_out),0) AS paid')->value('paid');
    echo json_encode(['invoice' => $invoice, 'items' => $items, 'accounts' => $accounts, 'paid' => $sum,
        'unpaid' => $invoice ? bcsub(bcsub((string) $invoice->subtotal, (string) $invoice->credit, 2), (string) $sum, 2) : null,
        'client_credit' => DB::table('clients')->where('id', 2)->value('credit'),
        'credit_entries' => DB::table('credit')->where('uid', 2)->get(),
        'dispatches' => $dispatches, 'queue_jobs' => DB::table(config('queue.connections.database.table'))->count(),
        'queue_entries' => DB::table(config('queue.connections.database.table'))->get()->map(static fn ($job) => [
            'queue' => $job->queue, 'attempts' => $job->attempts, 'class' => json_decode($job->payload, true)['displayName'] ?? null,
        ]),
        'activity_logs' => DB::table('activity_log')->where('uid', 2)->get(['id', 'description']),
        'login_tokens' => DB::table('user_token')->where('user_id', 1)->where('expire_time', '>', time())->count()], JSON_UNESCAPED_UNICODE)."\n";
} else {
    throw new RuntimeException('Unknown E2E CLI action');
}
