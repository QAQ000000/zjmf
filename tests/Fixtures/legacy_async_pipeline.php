<?php

namespace Tests\Fixtures {
    final class AsyncPipeline
    {
        public static string $input = '';
        public static array $requests = [];
        public static array $effects = [];
        public static array $visits = [];
        public static array $result = [];
        public static ?\Closure $receiver = null;
        public static int $transportError = 0;
        public static int $httpCode = 200;
    }
}

namespace App\Http\Controllers\Admin {
    function file_get_contents($filename, ...$arguments)
    {
        return $filename === 'php://input'
            ? \Tests\Fixtures\AsyncPipeline::$input
            : \file_get_contents($filename, ...$arguments);
    }
}

namespace {
    use App\Http\Controllers\Admin\PublicController;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;
    use Tests\Fixtures\AsyncPipeline;

    // The test subprocess disables these native functions before loading this
    // fixture. Every transport call is captured; no socket or notification runs.
    if (function_exists('curl_init') || function_exists('sleep')) {
        throw new \RuntimeException('Run this fixture only with its native transports and sleep disabled.');
    }
    if (!function_exists('curl_init')) {
        function curl_init() { return (object) ['options' => []]; }
        function curl_setopt($handle, $option, $value) { $handle->options[$option] = $value; return true; }
        function curl_exec($handle) {
            AsyncPipeline::$requests[] = $handle->options;
            return AsyncPipeline::$receiver ? (AsyncPipeline::$receiver)($handle->options) : '{"status":200}';
        }
        function curl_errno($handle) { return ($GLOBALS['argv'][1] ?? '') === 'transport_failure' ? CURLE_OPERATION_TIMEDOUT : AsyncPipeline::$transportError; }
        function curl_error($handle) { return AsyncPipeline::$transportError ? 'Synthetic transport timeout' : ''; }
        function curl_getinfo($handle) { return ['http_code' => AsyncPipeline::$httpCode, 'total_time' => 0]; }
        function curl_close($handle) {}
        function curl_multi_init() { return new \stdClass(); }
        function curl_multi_add_handle($multi, $handle) { AsyncPipeline::$requests[] = $handle->options; return CURLM_OK; }
        function curl_multi_exec($multi, &$running) { $running = 0; return CURLM_OK; }
        function curl_multi_select($multi, $timeout = 1) { return 0; }
        function curl_multi_getcontent($handle) { return '{"status":200}'; }
        function curl_multi_remove_handle($multi, $handle) { return CURLM_OK; }
        function curl_multi_close($multi) {}
        function sleep($seconds) { return 0; }
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    foreach (['Email' => ['sendEmailBase', 'sendEmailDiy'], 'Sms' => ['sendSms', 'sendSmsBefore']] as $class => $methods) {
        $mock = \Mockery::mock('overload:app\\common\\logic\\'.$class);
        foreach ($methods as $method) {
            $mock->shouldReceive($method)->andReturnUsing(function (...$arguments) use ($method) {
                AsyncPipeline::$effects[] = [$method, $arguments];
                return ['status' => 200];
            });
        }
        if ($class === 'Email') {
            $mock->shouldReceive('replaceEmailContentParams')->andReturnUsing(fn ($message) => $message);
        }
    }
    \Mockery::mock('overload:app\\common\\logic\\Host')->shouldReceive('create')->andReturnUsing(function (...$arguments) {
        AsyncPipeline::$effects[] = ['create', $arguments];
        return ['status' => 200];
    });
    \Mockery::mock('overload:app\\common\\logic\\RunMap')->shouldReceive('saveMap')->andReturn(true);
    \Mockery::mock('overload:app\\common\\model\\HostModel')->shouldReceive('isZjmfApi')->andReturn(false);
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $app->bind(\App\Services\Logic\Email::class, static fn () => new \app\common\logic\Email());
    $app->bind(\App\Services\Logic\Sms::class, static fn () => new \app\common\logic\Sms());
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
        || config('cache.default') !== 'array' || config('mail.default') !== 'array') {
        throw new \RuntimeException('Async pipeline tests require isolated stores.');
    }
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });
    error_reporting(E_ALL);
    if ($argv[1] === 'unconfigured_timeout') {
        unset($_SERVER['HTTP_USER_AGENT']);
    } else {
        $_SERVER['HTTP_USER_AGENT'] = 'Synthetic async pipeline test';
    }
    Schema::create('configuration', function (Blueprint $table) { $table->string('setting'); $table->text('value'); });
    DB::table('configuration')->insert(['setting' => 'domain', 'value' => 'https://synthetic.example.invalid']);
    if ($argv[1] !== 'unconfigured_timeout') {
        DB::table('configuration')->insert(['setting' => 'curlTime', 'value' => '5']);
    }
    Schema::create('clients', function (Blueprint $table) {
        $table->integer('id'); $table->integer('send_close')->default(0);
        foreach (['email', 'phone_code', 'phonenumber'] as $field) $table->string($field);
    });
    DB::table('clients')->insert(['id' => 7, 'send_close' => $argv[1] === 'sms_optout' ? 1 : 0,
        'email' => 'synthetic@example.invalid', 'phone_code' => '86', 'phonenumber' => '10000']);
    DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$items) => implode('', $items));
    Schema::create('system_message', function (Blueprint $table) {
        $table->increments('id');
        foreach (['uid', 'type', 'is_market', 'create_time'] as $field) $table->integer($field);
        foreach (['title', 'attachment', 'content', 'obj'] as $field) $table->text($field);
    });
    $controller = (new \ReflectionClass(PublicController::class))->newInstanceWithoutConstructor();
    // Omit unrelated legacy view/session initialization, while dispatching every
    // callback through the actual HTTP kernel, routes and AdminCheck middleware.
    $app->instance(PublicController::class, $controller);
    $kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
    $mode = $argv[1];
    ob_start();
    register_shutdown_function(function () {
        $output = ob_get_clean();
        echo json_encode(AsyncPipeline::$result + [
            'output' => $output, 'effects' => AsyncPipeline::$effects,
            'requests' => AsyncPipeline::$requests, 'visits' => AsyncPipeline::$visits,
            'system_messages' => DB::table('system_message')->get()->toArray(),
        ], JSON_THROW_ON_ERROR);
    });
    if ($mode === 'tls_probe') {
        config(['zjmf.outbound_tls_verify' => false]);
        curlTime('HTTPS://synthetic.example.invalid/probe');
        exit;
    }
    if ($mode === 'signatures') {
        $flat = ['z' => null, 'c' => true, 'b' => false, 'a' => 7, 'd' => '工单', 'e' => 1.25];
        ksort($flat);
        $nested = ['z' => ['attachment' => ['一.png', 'two.txt']], 'a' => 7];
        AsyncPipeline::$result = [
            'legacy' => sha1(implode($flat)), 'flat' => legacyAsyncPayloadSign($flat),
            'empty' => legacyAsyncPayloadSign([]), 'nested' => legacyAsyncPayloadSign($nested),
            'reordered' => legacyAsyncPayloadSign(array_reverse($nested, true)),
            'changed' => legacyAsyncPayloadSign(['a' => 7, 'z' => ['attachment' => ['other.png']]]),
        ];
        exit;
    }
    if ($mode === 'admin_auth') {
        $request = \Illuminate\Http\Request::create('/admin/getClient?admin_id=1&uid=1', 'GET');
        $response = $kernel->handle($request);
        AsyncPipeline::$result = ['auth_response' => json_decode($response->getContent(), true)];
        exit;
    }
    if (str_starts_with($mode, 'invalid_token:')) {
        $endpoint = substr($mode, strlen('invalid_token:'));
        AsyncPipeline::$input = json_encode(['token' => 'invalid', 'sign' => str_repeat('0', 40)], JSON_THROW_ON_ERROR);
        $request = \Illuminate\Http\Request::create('/admin/'.$endpoint, 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json'], AsyncPipeline::$input);
        $response = $kernel->handle($request);
        AsyncPipeline::$result = ['auth_response' => json_decode($response->getContent(), true)];
        exit;
    }
    if (str_starts_with($mode, 'billing_')) {
        require __DIR__.'/paid_invoice_async_effects.php';
        exit;
    }
    $mail = ['relid' => 41, 'name' => '工单已回复提醒', 'type' => 'support', 'sync' => true, 'admin' => false, 'ip' => '127.0.0.1'];
    $sms = ['name' => 5, 'phone' => '8610000', 'params' => '{"subject":"Synthetic ticket"}',
        'sync' => false, 'uid' => 7, 'delay_time' => 0, 'is_market' => false];
    $batch = ['clients' => '7', 'batch_num' => 1, 'delay_time' => 0, 'send_type' => 'clients'];
    $tasks = match ($mode) {
        'sms', 'sms_optout' => [['url' => 'async_sms', 'data' => $sms]],
        'sms_legacy' => [['url' => 'async_sms', 'data' => $sms, 'uid' => 7, 'name' => 5]],
        'create' => [['url' => 'async_create', 'data' => ['hid' => 71, 'is_admin' => true, 'ip' => '127.0.0.1']]],
        'batch_mail' => [['url' => 'async_email_message', 'data' => $batch + [
            'email_subject' => 'Synthetic subject', 'email_message' => 'Synthetic content', 'email_attachments' => ['one.txt', 'two.txt'],
        ]]],
        'batch_sms' => [['url' => 'async_sms_message', 'data' => $batch + [
            'msgid' => 5, 'template' => ['sms_operator' => 'synthetic', 'content' => 'Synthetic content'],
        ]]],
        'system' => [['url' => 'async_system_message', 'data' => $batch + [
            'system_subject' => 'Synthetic subject', 'system_message' => 'Synthetic content', 'system_attachments' => 'one.txt',
        ]]],
        'mail_multiple' => [['url' => 'async', 'data' => $mail], ['url' => 'async', 'data' => array_replace($mail, ['relid' => 42])]],
        default => [['url' => 'async', 'data' => $mail]],
    };
    AsyncPipeline::$result['transfer'] = asyncCurlMulti($tasks, 7);
    if ($mode === 'transport_failure') {
        exit;
    }
    for ($cursor = 0; isset(AsyncPipeline::$requests[$cursor]); $cursor++) {
        if ($cursor > 12) throw new \RuntimeException('Unexpected async recursion');
        $options = AsyncPipeline::$requests[$cursor];
        $payload = json_decode($options[CURLOPT_POSTFIELDS], true, flags: JSON_THROW_ON_ERROR);
        $endpoint = basename(parse_url($options[CURLOPT_URL], PHP_URL_PATH));
        if ($cursor === 0 && $mode === 'tampered') $payload[0]['data'][0]['data']['relid'] = 999;
        if ($cursor === 0 && $mode === 'missing_token') $payload['token'] = '';
        if ($cursor === 0 && $mode === 'invalid_sign') $payload['sign'] = str_repeat('0', 40);
        if ($cursor === 2 && $mode === 'replay') $payload = json_decode(AsyncPipeline::$requests[1][CURLOPT_POSTFIELDS], true, flags: JSON_THROW_ON_ERROR);
        $unsigned = $payload;
        unset($unsigned['token'], $unsigned['sign']);
        ksort($unsigned);
        $cacheKey = md5(json_encode($unsigned));
        $visit = ['endpoint' => $endpoint, 'cached_before' => Cache::get($cacheKey) === $payload['token']];
        AsyncPipeline::$input = json_encode($payload, JSON_THROW_ON_ERROR);
        $request = \Illuminate\Http\Request::create(parse_url($options[CURLOPT_URL], PHP_URL_PATH), 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json'], AsyncPipeline::$input);
        $response = $kernel->handle($request);
        $visit['middleware'] = $request->route()->gatherMiddleware();
        $visit['http_status'] = $response->getStatusCode();
        $visit['cached_after'] = Cache::has($cacheKey);
        $visit['response'] = $response instanceof \Illuminate\Http\JsonResponse ? $response->getData(true) : null;
        AsyncPipeline::$visits[] = $visit;
        if ($mode === 'replay' && $cursor === 1) AsyncPipeline::$requests[] = $options;
    }
}
