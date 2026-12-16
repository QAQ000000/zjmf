<?php

namespace Tests\Feature;

use App\Providers\ZjmfServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class GatewayCallbackRoutingTest extends TestCase
{
    private string $pluginRoot;
    private array $originalGet;
    private array $originalPost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->originalGet = $_GET;
        $this->originalPost = $_POST;
        $_GET = $_POST = [];

        // A separate synthetic plugin exercises the normal plugin autoloader.
        // No real payment configuration, signatures or business tables are used.
        $this->pluginRoot = sys_get_temp_dir().'/zjmf-gateway-callback-'.bin2hex(random_bytes(6));
        $directory = $this->pluginRoot.'/gateways/codex_callback/controller';
        mkdir($directory, 0700, true);
        file_put_contents($directory.'/IndexController.php', <<<'PHP'
        <?php
        namespace gateways\codex_callback\controller;

        class ParentController extends \think\Controller
        {
            public function inheritedHandle(): string { return 'must not be dispatched'; }
        }

        class IndexController extends ParentController
        {
            public const GATEWAY_ACTIONS = ['stringHandle', 'responseHandle', 'echoedResponseHandle', 'inspect', 'defaultHandle', 'requiredHandle', 'failingHandle'];

            public function notifyHandle(): void { echo 'success'; }
            public function notify_handle(): void { echo 'snake-success'; }
            public function returnHandle() { return redirect('/synthetic-payment-complete'); }
            public function return_handle(): string { return 'snake-return'; }
            public function stringHandle(): string { echo 'prefix:'; return 'body'; }
            public function responseHandle()
            {
                return response('created', 201, ['X-Synthetic-Gateway' => 'preserved']);
            }
            public function echoedResponseHandle()
            {
                echo 'prefix:';
                return response('created', 202, ['X-Synthetic-Gateway' => 'preserved']);
            }
            public function inspect(\Illuminate\Http\Request $request)
            {
                return response()->json([
                    'query' => $request->query->all(),
                    'form' => $request->request->all(),
                    'raw' => $request->getContent(),
                    'get' => $_GET,
                    'post' => $_POST,
                    'route' => $request->route()->parameters(),
                ]);
            }
            public function defaultHandle(string $invoice = 'default-invoice'): string { return $invoice; }
            public function requiredHandle(string $invoice): string { return $invoice; }
            public function internalHelper(): string { return 'synthetic internal helper'; }
            public static function staticHandle(): string { return 'must not be dispatched'; }
            protected function protectedHandle(): string { return 'must not be dispatched'; }
            private function privateHandle(): string { return 'must not be dispatched'; }
            public function failingHandle(): never
            {
                echo 'must not leak';
                ob_start();
                echo 'nested output must not leak';
                throw new \RuntimeException('Synthetic callback failure');
            }
        }
        PHP);
        file_put_contents($directory.'/CallbackEntryController.php', <<<'PHP'
        <?php
        namespace gateways\codex_callback\controller;
        class CallbackEntryController extends \think\Controller
        {
            public function notifyHandle(): string { return 'converted-controller'; }
        }
        PHP);
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
        // The provider captures the plugin root when registering its autoloader.
        // Register the fixture root after configuring it, exactly as at bootstrap.
        (new \ReflectionMethod(ZjmfServiceProvider::class, 'registerPluginAutoloader'))
            ->invoke($this->app->getProvider(ZjmfServiceProvider::class));
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalGet)) {
            $_GET = $this->originalGet;
            $_POST = $this->originalPost;
        }
        if (isset($this->pluginRoot)) {
            (new Filesystem())->deleteDirectory($this->pluginRoot);
        }
        parent::tearDown();
    }

    public static function notifications(): array
    {
        return [
            'GET camel action' => ['GET', 'notifyHandle', 'success'],
            'POST camel action' => ['POST', 'notifyHandle', 'success'],
            'GET snake action' => ['GET', 'notify_handle', 'snake-success'],
            'POST snake action' => ['POST', 'notify_handle', 'snake-success'],
        ];
    }

    #[DataProvider('notifications')]
    public function test_anonymous_callbacks_preserve_echoed_notification_bodies(string $method, string $action, string $body): void
    {
        $this->call($method, $this->callbackPath($action))->assertOk()->assertContent($body);
    }

    public function test_callback_route_keeps_legacy_urls_outside_client_authentication(): void
    {
        $route = $this->app['router']->getRoutes()->getByName('gateway.callback');
        $this->assertNotNull($route);
        $this->assertSame('gateway/{_plugin}/{_controller}/{_action}', $route->uri());
        $this->assertContains('GET', $route->methods());
        $this->assertContains('POST', $route->methods());
        $this->assertNotContains('user.check', $route->gatherMiddleware());
        $this->assertNotContains('zjmf.check', $route->gatherMiddleware());
        $this->assertSame('/gateway/codex_callback/index/returnHandle', route('gateway.callback', [
            '_plugin' => 'codex_callback', '_controller' => 'index', '_action' => 'returnHandle',
        ], false));
    }

    public function test_return_callbacks_preserve_redirects_strings_and_response_metadata(): void
    {
        $this->get($this->callbackPath('returnHandle'))->assertRedirect('/synthetic-payment-complete');
        $this->get($this->callbackPath('return_handle'))->assertOk()->assertContent('snake-return');
        $this->get($this->callbackPath('stringHandle'))->assertOk()->assertContent('prefix:body');
        $this->get($this->callbackPath('responseHandle'))->assertStatus(201)->assertContent('created')
            ->assertHeader('X-Synthetic-Gateway', 'preserved');
        $this->get($this->callbackPath('echoedResponseHandle'))->assertStatus(202)->assertContent('prefix:created')
            ->assertHeader('X-Synthetic-Gateway', 'preserved');
    }

    public function test_compiled_routes_keep_anonymous_callbacks_reachable(): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();
        try {
            // Compile in memory; leave the deployment's route cache untouched.
            $router->setCompiledRoutes($routes->compile());
            foreach (['GET', 'POST'] as $method) {
                $route = $router->getRoutes()->match(Request::create($this->callbackPath('notifyHandle'), $method));
                $this->assertSame('gateway.callback', $route->getName());
                $this->assertSame('codex_callback', $route->parameter('_plugin'));
                $this->call($method, $this->callbackPath('notifyHandle'))->assertOk()->assertContent('success');
            }
        } finally {
            $router->setRoutes($routes);
        }
    }

    public function test_legacy_snake_case_controller_names_are_converted_to_class_names(): void
    {
        $this->get('/gateway/codex_callback/callback_entry/notifyHandle')
            ->assertOk()->assertContent('converted-controller');
    }

    public function test_query_and_form_inputs_cannot_change_the_selected_dispatch_target(): void
    {
        $query = [
            '_plugin' => 'missing_plugin', '_controller' => 'missing_controller', '_action' => 'missingAction',
            'trade_no' => 'Synthetic+encoded&value', 'money' => '1.00', 'blank' => '',
        ];
        $form = ['_plugin' => 'another_plugin', '_action' => 'failingHandle', 'payload' => 'Synthetic form'];
        $_GET = $query;
        $_POST = $form;

        $response = $this->post($this->callbackPath('inspect').'?'.http_build_query($query), $form);

        $response->assertOk()->assertJsonPath('query', $query)->assertJsonPath('form', $form)
            ->assertJsonPath('get', $query)->assertJsonPath('post', $form)
            ->assertJsonPath('route', ['_plugin' => 'codex_callback', '_controller' => 'index', '_action' => 'inspect']);
        $this->assertSame($query, $_GET);
        $this->assertSame($form, $_POST);
    }

    public function test_raw_callback_bodies_are_not_decoded_or_rewritten_by_dispatch(): void
    {
        $body = '<notification><value>synthetic+raw&amp;data</value></notification>';
        $query = ['token' => 'Synthetic+token'];
        $_GET = $query;

        $response = $this->call('POST', $this->callbackPath('inspect').'?'.http_build_query($query), [], [], [], [
            'CONTENT_TYPE' => 'application/xml',
        ], $body);

        $response->assertOk()->assertJsonPath('raw', $body)->assertJsonPath('query', $query)
            ->assertJsonPath('form', [])->assertJsonPath('get', $query)->assertJsonPath('post', []);
    }

    public static function unavailableCallbacks(): array
    {
        return [
            'retired PayPal callback' => ['/gateway/paypal/index/notify_handle'],
            'unknown plugin' => ['/gateway/missing_synthetic_plugin/index/notifyHandle'],
            'unknown controller' => ['/gateway/codex_callback/missing_controller/notifyHandle'],
            'unknown action' => ['/gateway/codex_callback/index/missingHandle'],
            'undeclared helper' => ['/gateway/codex_callback/index/internalHelper'],
            'inherited public action' => ['/gateway/codex_callback/index/inheritedHandle'],
            'static action' => ['/gateway/codex_callback/index/staticHandle'],
            'protected action' => ['/gateway/codex_callback/index/protectedHandle'],
            'private action' => ['/gateway/codex_callback/index/privateHandle'],
            'constructor' => ['/gateway/codex_callback/index/__construct'],
            'invalid plugin name' => ['/gateway/invalid-plugin/index/notifyHandle'],
            'invalid controller name' => ['/gateway/codex_callback/invalid-controller/notifyHandle'],
            'invalid action name' => ['/gateway/codex_callback/index/invalid-action'],
            'numeric plugin name' => ['/gateway/123/index/notifyHandle'],
        ];
    }

    #[DataProvider('unavailableCallbacks')]
    public function test_unavailable_or_non_action_targets_return_404(string $path): void
    {
        $this->get($path)->assertNotFound();
    }

    public function test_default_action_parameters_are_not_filled_from_untrusted_input(): void
    {
        $this->post($this->callbackPath('defaultHandle').'?invoice=query-invoice', ['invoice' => 'body-invoice'])
            ->assertOk()->assertContent('default-invoice');
    }

    public function test_required_action_parameters_are_not_implicitly_bound_from_request_input(): void
    {
        $this->post($this->callbackPath('requiredHandle').'?invoice=query-invoice', ['invoice' => 'body-invoice'])
            ->assertNotFound();
    }

    public function test_failed_callbacks_discard_output_and_restore_the_callers_buffer_level(): void
    {
        $this->withoutExceptionHandling();
        $level = ob_get_level();
        ob_start();
        try {
            try {
                $this->get($this->callbackPath('failingHandle'));
                $this->fail('The synthetic callback must throw.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Synthetic callback failure', $exception->getMessage());
            }
            $this->assertSame($level + 1, ob_get_level());
            $this->assertSame('', ob_get_contents());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    private function callbackPath(string $action): string
    {
        return '/gateway/codex_callback/index/'.$action;
    }
}
