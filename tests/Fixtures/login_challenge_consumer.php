<?php

use App\Services\Security\LoginChallenges;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (getenv('ZJMF_TEST_MYSQL') !== '1'
        || ! preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $input['connection']['database'])
        || ! str_starts_with($input['cache'], sys_get_temp_dir().'/zjmf-login-test-')) {
        throw new RuntimeException('Isolated login fixture required');
    }
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $input['connection'],
        'cache.default' => 'file', 'cache.stores.file.path' => $input['cache'], 'cache.stores.file.lock_path' => $input['cache'],
        'session.driver' => 'array']);
    request()->setLaravelSession(app('session.store'));
    session(['alternative_login_browser' => $input['browser']]);
    fwrite(STDOUT, "ready\n");
    fflush(STDOUT);
    try {
        app(LoginChallenges::class)->code('client:email', $input['token'], $input['code'], function () use ($input): void {
            fwrite(STDOUT, "entered\n");
            fflush(STDOUT);
            if ($input['hold'] && trim((string) fgets(STDIN)) !== 'continue') {
                throw new RuntimeException('Not released');
            }
            DB::table('login_challenge_writes')->insert(['value' => 1]);
        });
        echo "matched\n";
    } catch (ValidationException) {
        echo "invalid\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage()."\n");
    exit(1);
}
