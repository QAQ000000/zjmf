<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/** Only the Xunhupay gateways ship; the ePay family and the local Alipay/WeChat drivers were removed. */
final class GatewayConfigurationValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('config');
        });
    }

    public static function gateways(): iterable
    {
        yield 'Xunhupay Alipay' => ['hpj_alipay_pay', 'HpjAlipayPay'];
        yield 'Xunhupay WeChat Pay' => ['hpj_wechat_pay', 'HpjWechatPay'];
    }

    #[DataProvider('gateways')]
    public function test_a_plugin_without_stored_configuration_answers_the_configuration_error(string $directory, string $name): void
    {
        $plugin = $this->plugin($directory, $name);

        $this->assertSame(['msg' => '请先将配置好商户信息', 'status' => 400], json_decode($plugin->config()->getContent(), true));
    }

    #[DataProvider('gateways')]
    public function test_stored_configuration_is_returned_verbatim(string $directory, string $name): void
    {
        $configuration = $this->configuration();
        DB::table('plugin')->insert(['name' => $name, 'config' => json_encode($configuration)]);

        $this->assertSame($configuration, $this->plugin($directory, $name)->config());
    }

    #[DataProvider('gateways')]
    public function test_callbacks_require_the_signed_envelope_before_any_business_work(string $directory, string $name): void
    {
        DB::table('plugin')->insert(['name' => $name, 'config' => json_encode($this->configuration())]);
        $previousPost = $_POST;
        $output = '';
        try {
            // The callback echoes its legacy marker and exits; capture it in a child process
            // so the exit does not terminate PHPUnit itself.
            $_POST = ['hash' => md5('not-a-real-signature'), 'trade_order_id' => '101'];
            $output = $this->callbackOutput($directory, $name);
        } finally {
            $_POST = $previousPost;
        }

        $this->assertSame('sign_fail', $output);
    }

    #[DataProvider('gateways')]
    public function test_a_callback_without_the_required_fields_is_refused(string $directory, string $name): void
    {
        DB::table('plugin')->insert(['name' => $name, 'config' => json_encode($this->configuration())]);
        $previousPost = $_POST;
        $output = '';
        try {
            $_POST = [];
            $output = $this->callbackOutput($directory, $name);
        } finally {
            $_POST = $previousPost;
        }

        $this->assertSame('data_fail', $output);
    }

    #[DataProvider('gateways')]
    public function test_signature_verification_rejects_a_tampered_payload(string $directory, string $name): void
    {
        $configuration = $this->configuration();
        $clientClass = 'gateways\\'.$directory.'\\lib\\XunhupayClient';
        $client = new $clientClass($configuration);
        $event = ['status' => 'OD', 'total_fee' => '1.25', 'trade_order_id' => '101', 'transaction_id' => 'fixture-trade'];
        ksort($event);
        $event['hash'] = md5(http_build_query($event).$configuration['secret_key']);

        $this->assertTrue($client->verify($event));
        $event['total_fee'] = '2.00';
        $this->assertFalse($client->verify($event));
        unset($event['hash']);
        $this->assertFalse($client->verify($event));
    }

    private function plugin(string $directory, string $name): object
    {
        $pluginClass = 'gateways\\'.$directory.'\\'.$name.'Plugin';

        return (new ReflectionClass($pluginClass))->newInstanceWithoutConstructor();
    }

    /**
     * Run the callback in a separate process: it ends with exit(), which would kill PHPUnit.
     * The child needs a real database file, because the test's in-memory SQLite is per process.
     */
    private function callbackOutput(string $directory, string $pluginName): string
    {
        $database = tempnam(sys_get_temp_dir(), 'gw-callback-db');
        $pdo = new \PDO('sqlite:'.$database);
        $pdo->exec('CREATE TABLE plugin (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, config TEXT)');
        $pdo->exec('CREATE TABLE configuration (setting TEXT PRIMARY KEY, value TEXT)');
        $statement = $pdo->prepare('INSERT INTO plugin (name, config) VALUES (?, ?)');
        $statement->execute([$pluginName, json_encode($this->configuration())]);
        $pdo = null;

        $script = "<?php\n"
            . "require '".base_path('vendor/autoload.php')."';\n"
            . "putenv('DB_CONNECTION=sqlite');\n"
            . "putenv('DB_DATABASE=\$argv[3]');\n"
            . "\$_ENV['DB_CONNECTION'] = \$_SERVER['DB_CONNECTION'] = 'sqlite';\n"
            . "\$_ENV['DB_DATABASE'] = \$_SERVER['DB_DATABASE'] = \$argv[3];\n"
            . "\$app = require '".base_path('bootstrap/app.php')."';\n"
            . "\$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n"
            . "\$directory = \$argv[1];\n"
            . "\$_POST = json_decode(\$argv[2], true) ?: [];\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
            . "\$class = 'gateways\\\\'.\$directory.'\\\\controller\\\\IndexController';\n"
            . "(new \$class())->notifyHandle();\n";

        $path = tempnam(sys_get_temp_dir(), 'gw-callback').'.php';
        file_put_contents($path, $script);
        try {
            $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($path).' '
                .escapeshellarg($directory).' '.escapeshellarg(json_encode($_POST)).' '
                .escapeshellarg($database).' 2>/dev/null';

            return trim((string) shell_exec($command));
        } finally {
            @unlink($path);
            @unlink($database);
        }
    }

    private function configuration(): array
    {
        return ['api_key' => 'merchant-fixture', 'secret_key' => 'fixture-secret'];
    }
}
