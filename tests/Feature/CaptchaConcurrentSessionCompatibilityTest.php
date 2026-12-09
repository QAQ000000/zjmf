<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\captcha\Captcha;

class CaptchaConcurrentSessionCompatibilityTest extends TestCase
{
    private string $sessionDirectory;
    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->sessionDirectory = sys_get_temp_dir().'/zjmf-captcha-snapshots-'.bin2hex(random_bytes(8));
        mkdir($this->sessionDirectory, 0700);
        $this->sessionId = str_repeat('a', 40);
        $this->snapshot()->save();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['code']);
        if (isset($this->sessionDirectory)) {
            (new Filesystem())->deleteDirectory($this->sessionDirectory);
        }
        parent::tearDown();
    }

    public static function saveOrders(): array
    {
        return [
            'last email image' => [[2, 1, 0]],
            'last phone image' => [[0, 2, 1]],
            'last SMS login image' => [[1, 0, 2]],
        ];
    }

    #[DataProvider('saveOrders')]
    public function test_parallel_login_image_snapshots_preserve_all_purposes(array $saveOrder): void
    {
        // Each HTTP request reads the same file before any request saves it.
        $requests = [$this->snapshot(), $this->snapshot(), $this->snapshot()];
        $purposes = ['allow_login_email_captcha', 'allow_login_phone_captcha', 'allow_login_code_captcha'];
        foreach ($requests as $index => $request) {
            $this->bindSession($request);
            $response = $this->captcha(chr(65 + $index))->entry($purposes[$index]);
            $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $response->getContent());
        }
        foreach ($saveOrder as $index) {
            $requests[$index]->save();
        }

        $this->bindSession($this->snapshot());
        $results = [];
        foreach ($purposes as $index => $purpose) {
            $results[$purpose] = $this->captcha()->check(str_repeat(chr(65 + $index), 3), $purpose);
        }
        $this->assertSame(array_fill_keys($purposes, true), $results);
    }

    public function test_a_normal_request_saving_an_older_snapshot_cannot_erase_a_new_challenge(): void
    {
        $normalRequest = $this->snapshot();
        $imageRequest = $this->snapshot();
        $this->bindSession($imageRequest);
        $this->captcha()->entry('login');
        $imageRequest->save();

        $normalRequest->put('unrelated_request', 'Completed after the image');
        $normalRequest->save();

        $this->bindSession($this->snapshot());
        $this->assertSame('Completed after the image', session()->get('unrelated_request'));
        $this->assertTrue($this->captcha()->check('AAA', 'login'));
    }

    public function test_an_old_snapshot_cannot_restore_a_successfully_consumed_challenge(): void
    {
        $imageRequest = $this->snapshot();
        $this->bindSession($imageRequest);
        $this->captcha()->entry('login');
        $imageRequest->save();
        $staleRequest = $this->snapshot();

        $checkRequest = $this->snapshot();
        $this->bindSession($checkRequest);
        $this->assertTrue($this->captcha()->check('AAA', 'login'));
        $checkRequest->save();
        $staleRequest->save();

        $this->bindSession($this->snapshot());
        $this->assertFalse($this->captcha()->check('AAA', 'login'));
    }

    public function test_parallel_visitors_and_purposes_are_isolated(): void
    {
        $firstVisitor = $this->snapshot();
        $secondVisitor = $this->snapshot(str_repeat('b', 40));
        $this->bindSession($firstVisitor);
        $this->captcha('A')->entry('login');
        $this->captcha('C')->entry('register');
        $this->bindSession($secondVisitor);
        $this->captcha('B')->entry('login');
        $secondVisitor->save();
        $firstVisitor->save();

        $this->bindSession($this->snapshot());
        $this->assertFalse($this->captcha()->check('BBB', 'login'));
        $this->assertFalse($this->captcha()->check('CCC', 'login'));
        $this->assertTrue($this->captcha()->check('AAA', 'login'));
        $this->assertTrue($this->captcha()->check('CCC', 'register'));
        $this->bindSession($this->snapshot(str_repeat('b', 40)));
        $this->assertTrue($this->captcha()->check('BBB', 'login'));
    }

    public function test_refresh_is_not_undone_when_an_earlier_image_request_finishes_last(): void
    {
        $firstImage = $this->snapshot();
        $secondImage = $this->snapshot();
        $this->bindSession($firstImage);
        $this->captcha('A')->entry('login');
        $this->bindSession($secondImage);
        $this->captcha('B')->entry('login');
        $secondImage->save();
        $firstImage->save();

        $this->bindSession($this->snapshot());
        $this->assertFalse($this->captcha()->check('AAA', 'login'));
        $this->assertTrue($this->captcha()->check('BBB', 'login'));
    }

    public function test_secrets_remain_isolated_within_the_same_visitor_and_purpose(): void
    {
        $this->bindSession($this->snapshot());
        $this->captcha('A', ['seKey' => 'synthetic-first-key'])->entry('login');
        $this->captcha('B', ['seKey' => 'synthetic-second-key'])->entry('login');

        $this->assertFalse($this->captcha('A', ['seKey' => 'synthetic-first-key'])->check('BBB', 'login'));
        $this->assertFalse($this->captcha('A', ['seKey' => 'synthetic-second-key'])->check('AAA', 'login'));
        $this->assertTrue($this->captcha('A', ['seKey' => 'synthetic-first-key'])->check('AAA', 'login'));
        $this->assertTrue($this->captcha('A', ['seKey' => 'synthetic-second-key'])->check('BBB', 'login'));
    }

    public function test_parallel_correct_checks_consume_a_shared_file_cache_challenge_only_once(): void
    {
        foreach (['cache', 'locks'] as $directory) {
            mkdir($this->sessionDirectory.'/'.$directory, 0700);
        }
        config([
            'cache.default' => 'captcha_shared',
            'cache.stores.captcha_shared' => [
                'driver' => 'file', 'path' => $this->sessionDirectory.'/cache',
                'lock_path' => $this->sessionDirectory.'/locks',
            ],
        ]);
        $this->bindSession($this->snapshot());
        $this->captcha()->entry('login');
        $this->assertFalse($this->captcha()->check('wrong', 'login'));
        $connection = DB::connection()->getConfig();
        $processes = [];
        foreach (['first', 'second'] as $name) {
            $processes[$name] = new Process([
                PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0',
                dirname(__DIR__).'/Fixtures/captcha_parallel_check.php',
                $this->sessionDirectory, $this->sessionId, $name,
            ], base_path(), [
                'APP_ENV' => 'testing', 'ZJMF_TEST_MYSQL' => '1', 'DB_CONNECTION' => 'mysql',
                'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
                'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'],
                'DB_PASSWORD' => $connection['password'], 'DB_PREFIX' => $connection['prefix'],
                'DB_URL' => '', 'DB_SOCKET' => '',
                'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
                'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            ]);
            $processes[$name]->setTimeout(15)->start();
        }
        try {
            $deadline = microtime(true) + 5;
            while ((!is_file($this->sessionDirectory.'/ready-first')
                || !is_file($this->sessionDirectory.'/ready-second')) && microtime(true) < $deadline) {
                usleep(10000);
            }
            foreach (array_keys($processes) as $name) {
                $this->assertFileExists($this->sessionDirectory.'/ready-'.$name);
            }
            file_put_contents($this->sessionDirectory.'/release', 'Check concurrently');
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $this->assertSame('', $process->getErrorOutput());
                $results[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
            sort($results);
            $this->assertSame([false, true], $results);
            $this->assertFalse($this->captcha()->check('AAA', 'login'));
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    }

    private function snapshot(?string $id = null): Store
    {
        $store = new Store('synthetic-captcha-session',
            new FileSessionHandler(new Filesystem(), $this->sessionDirectory, 120),
            $id ?? $this->sessionId, 'php');
        $store->start();
        return $store;
    }

    private function bindSession(Store $session): void
    {
        $this->app->instance('session', $session);
        $this->app->instance('session.store', $session);
    }

    private function captcha(string $character = 'A', array $overrides = []): Captcha
    {
        return new Captcha(array_replace([
            'length' => 3, 'codeSet' => $character, 'fontttf' => '1.ttf',
            'imageW' => 240, 'imageH' => 70, 'fontSize' => 20,
            'useCurve' => false, 'useNoise' => false,
        ], $overrides));
    }
}
