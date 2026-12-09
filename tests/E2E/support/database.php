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
    // Record the owning host pid so a run killed before its cleanup can be swept later.
    // PHPUnit also creates zjmf_test_<24hex> databases, but it never writes a marker,
    // so markers are the only evidence the sweeper acts on.
    $owner = ['database' => $database, 'pid' => (int) ($input['owner_pid'] ?? getmypid()),
        'root' => $root, 'created_at' => time()];
    file_put_contents($marker, json_encode($owner, JSON_THROW_ON_ERROR), LOCK_EX);
    chmod($marker, 0600);
}
if ($input['action'] === 'sweep') {
    $alive = static function (int $pid): bool {
        if ($pid <= 0) return false;
        $stat = @file_get_contents('/proc/'.$pid.'/stat');
        if ($stat === false) return false;
        // A zombie cannot clean up after itself, so treat it as gone.
        return !preg_match('/\)\s+Z\s/', $stat);
    };
    // Scratch applications link app/config/vendor back into the project. A recursive
    // delete that followed those links would empty the real checkout, so a symlink is
    // always unlinked as an entry and never descended into.
    $removeTree = static function (string $path) use (&$removeTree): void {
        if (is_link($path)) { @unlink($path); return; }
        if (!is_dir($path)) { @unlink($path); return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $removeTree($path.'/'.$entry);
        }
        @rmdir($path);
    };
    // Belt and braces: refuse to touch a tree that links back into the checkout at all.
    // A scratch application always does, so this only ever fires on a hand-made directory,
    // and it means a future bug in removeTree cannot reach the project again.
    $linksProject = static function (string $dir): bool {
        $project = realpath(dirname(__DIR__, 3));
        if ($project === false) return false;
        $entries = @scandir($dir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $dir.'/'.$entry;
            if (!is_link($path)) continue;
            $target = realpath($path);
            if ($target !== false && ($target === $project || str_starts_with($target, $project.'/'))) {
                return true;
            }
        }
        return false;
    };

    $dropped = [];
    $removed = [];
    $kept = [];
    foreach (scandir('/tmp') ?: [] as $entry) {
        if (!str_starts_with($entry, 'zjmf-e2e-') || str_starts_with($entry, 'zjmf-e2e-sweep-')) continue;
        $dir = '/tmp/'.$entry;
        if (!is_dir($dir)) continue;
        $markerFile = $dir.'/.e2e-owned.json';
        $owner = is_file($markerFile) ? json_decode((string) file_get_contents($markerFile), true) : null;
        $owned = is_array($owner) && preg_match('/^zjmf_test_[0-9a-f]{24}$/D', (string) ($owner['database'] ?? ''));
        if ($owned && $alive((int) ($owner['pid'] ?? 0))) { $kept[] = $dir; continue; }
        if (!$owned) {
            // No usable marker: only remove directories old enough that no start-up
            // sequence can still be creating them. Never touch a database from here.
            if ((time() - (int) @filemtime($dir)) <= 3600) { $kept[] = $dir; continue; }
            if ($linksProject($dir)) { $kept[] = $dir; continue; }
            $removeTree($dir);
            $removed[] = $dir;
            continue;
        }
        $candidate = (string) $owner['database'];
        if ($candidate !== $database) {
            try {
                $pdo->exec("DROP DATABASE `$candidate`");
                $dropped[] = $candidate;
            } catch (Throwable $error) {
                $kept[] = $dir;
                continue;
            }
        }
        $removeTree($dir);
        $removed[] = $dir;
    }
    echo json_encode(['dropped_databases' => $dropped, 'removed_roots' => $removed, 'kept' => $kept])."\n";
    exit;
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
        '--email' => 'billing-e2e@example.invalid', '--domain' => getenv('APP_URL'), '--site-name' => 'Isolated Billing E2E', '--no-interaction' => true]);
    file_put_contents($root.'/install.log', Artisan::output());
    if ($status !== 0) throw new RuntimeException('Isolated install failed: '.Artisan::output());
    foreach (['captcha_trigger_mode' => 'off', 'allow_login_admin_captcha' => '0', 'is_captcha' => '0',
        'second_verify_admin' => '0', 'second_verify_action_admin' => '', 'shd_process_paid_invoice' => '1',
        'cancellation_time' => '1', 'admin_ip_check' => '0', 'system_install_last' => '0',
        'language' => 'CN', 'curlTime' => '1', 'company_name' => 'Isolated Billing E2E'] as $setting => $value) {
        DB::table('configuration')->updateOrInsert(['setting' => $setting], ['value' => $value]);
    }
    if ($input['seed_business'] ?? true) {
        DB::table('currencies')->delete();
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('plugin')->where('module', 'gateways')->delete();
        $gateway = DB::table('plugin')->insertGetId(['name' => 'e2e_manual', 'title' => '测试手动入账', 'module' => 'gateways', 'status' => 1]);
        DB::table('clients')->insert(['id' => 2, 'username' => 'E2E Billing Customer', 'companyname' => 'E2E isolated customer',
            'email' => 'customer@example.invalid', 'currency' => 1, 'status' => 1, 'defaultgateway' => $gateway, 'sale_id' => 0,
            'credit' => '0.00', 'is_open_credit_limit' => 0]);
    }
    echo json_encode(['database' => $database, 'mysql' => DB::selectOne('SELECT VERSION() AS version')->version,
        'client_id' => ($input['seed_business'] ?? true) ? 2 : null,
        'admin' => 'codex-e2e-admin', 'schema_source' => 'real zjmf:install and migrations'])."\n";
} elseif ($input['action'] === 'scenario') {
    $fixture = match ($input['name'] ?? '') {
        'menus' => __DIR__.'/../fixtures/menus.php',
        'bots' => __DIR__.'/../fixtures/bots.php',
        'bot-login' => __DIR__.'/../fixtures/bot-login.php',
        'password-transport' => __DIR__.'/../fixtures/password-transport.php',
        'demo-data' => __DIR__.'/../fixtures/demo-data.php',
        'authentication-policy' => __DIR__.'/../fixtures/authentication-policy.php',
        'alternative-logins' => __DIR__.'/../fixtures/alternative-logins.php',
        'oauth-callback' => __DIR__.'/../fixtures/oauth-callback.php',
        'catalog' => __DIR__.'/../fixtures/catalog.php',
        'hosts' => __DIR__.'/../fixtures/hosts.php',
        'orders' => __DIR__.'/../fixtures/orders.php',
        'checkout' => __DIR__.'/../fixtures/checkout.php',
        'sweep' => __DIR__.'/../fixtures/sweep.php',
        'home' => __DIR__.'/../fixtures/home.php',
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
