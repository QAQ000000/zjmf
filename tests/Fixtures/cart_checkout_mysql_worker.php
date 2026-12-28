<?php

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Services\Cart\Home\CartConfigurationDetails;
use App\Services\Cart\Home\CartContents;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Pages\CartPageContext;
use App\Services\Cart\Pages\CheckoutPage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use think\Request as ThinkRequest;

function emitCheckoutEvent(string $event, array $data): void
{
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

function checkoutPage(ThinkRequest $request, array $form): array
{
    // Replace display lookups so the rejection can be observed without rendering a theme.
    app()->bind(CartContents::class, fn () => new class
    {
        public function getShopDataPage(): array
        {
            return ['data' => []];
        }
    });
    app()->bind(CartConfigurationDetails::class, fn () => new class
    {
        public function setConfToShopData(): array
        {
            return [];
        }
    });
    $noop = static fn () => '';
    $context = new CartPageContext(static fn () => (object) ['domain' => 'http://localhost'], $noop, $noop, $noop, $noop, $noop);
    try {
        $data = app(CheckoutPage::class)->data($request, HomeCartContext::forRequest($request), $form, $context);
    } catch (HttpResponseException $exception) {
        $response = $exception->getResponse();

        return ['status' => $response->getStatusCode(), 'location' => $response->headers->get('Location')];
    }

    return ['status' => 200, 'msg' => (string) ($data['ErrorMsg'] ?? '')];
}

try {
    $fixture = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $fixture['connection'];
    if (getenv('ZJMF_TEST_MYSQL') !== '1' || $connection['driver'] !== 'mysql'
        || $connection['host'] !== '127.0.0.1' || (string) $connection['port'] !== (getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357')
        || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $connection['database'])) {
        throw new RuntimeException('Checkout worker requires an isolated MySQL fixture database.');
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $connection, 'message_template_type' => []]);
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();

    $channel = $fixture['channel'];
    $form = $fixture['partial'] ? [($channel === 'openapi' ? 'position' : 'pos') => [0]] : [];
    if ($fixture['direct']) {
        $form['cart_data'] = ['pid' => 13, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []];
    }
    if ($channel === 'page') {
        $form += ['action' => 'viewcart', 'statuscart' => 'checkout', 'terms' => '1', 'paymt' => 'credit', 'notes' => ''];
    }
    $_COOKIE = $fixture['guest'] === '' ? [] : ['shop_cookie' => $fixture['guest']];
    $request = Request::create('/cart', 'POST', $form, $_COOKIE);
    $request->attributes->set('uid', $fixture['uid']);
    $request->attributes->set('is_api', 0);
    $session = app('session')->driver();
    $session->setId(str_repeat($fixture['session'], 40));
    $request->setLaravelSession($session);
    $app->instance('request', $request);
    if ($channel === 'page' && !$fixture['direct']) {
        $display = (new \App\Services\Logic\Shop($fixture['uid'], false))->getCheckoutPageData(0, $form['pos'] ?? []);
        $form['checkout_version'] = $display['checkout_version'];
        $request->request->add(['checkout_version' => $form['checkout_version']]);
    }
    $legacyRequest = new ThinkRequest($request);

    DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 8');
    $thread = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $waiting = true;
    $readTable = $fixture['direct'] ? 'products' : 'cart_session';
    DB::listen(static function (QueryExecuted $query) use (&$waiting, $session, $thread, $readTable): void {
        if ($waiting && str_starts_with($query->sql, 'select * from `'.$readTable.'`')) {
            $waiting = false;
            emitCheckoutEvent('read', ['connection' => $thread, 'session' => $session->getId(), 'transaction' => DB::transactionLevel()]);
            if (trim((string) fgets(STDIN)) !== 'continue') {
                throw new RuntimeException('Parent did not release the cart reader.');
            }
        }
    });

    $result = match ($channel) {
        'home' => (new CartController())->settle($legacyRequest)->getData(true),
        'openapi' => (new OpenApiCartController())->cartCheckout()->getData(true),
        'page' => checkoutPage($legacyRequest, $form),
    };
    unset($result['is_aff']);
    emitCheckoutEvent('done', ['result' => $result, 'transaction' => DB::transactionLevel(), 'guest' => $_COOKIE['shop_cookie'] ?? null]);
} catch (Throwable $exception) {
    fwrite(STDERR, (string) $exception."\n");
    exit(1);
}
