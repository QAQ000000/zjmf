<?php

use App\Services\Logic\ClientPasswordChange;
use App\Services\Security\PasswordResetChallenges;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (getenv('ZJMF_TEST_MYSQL') !== '1'
        || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $input['connection']['database'])
        || !str_starts_with($input['cache'], sys_get_temp_dir().'/zjmf-reset-test-')) {
        throw new RuntimeException('Isolated password reset fixture required.');
    }
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'reset_fixture', 'database.connections.reset_fixture' => $input['connection'],
        'cache.default' => 'file', 'cache.stores.file.path' => $input['cache'],
        'cache.stores.file.lock_path' => $input['cache']]);
    fwrite(STDOUT, "ready\n");
    fflush(STDOUT);
    $result = app(PasswordResetChallenges::class)->consume($input['key'], $input['provided'], 7, function () use ($input): array {
        fwrite(STDOUT, "entered\n");
        fflush(STDOUT);
        if ($input['hold'] && trim((string) fgets(STDIN)) !== 'continue') {
            throw new RuntimeException('Consumer was not released by its test.');
        }
        $client = (array) DB::table('clients')->where('id', 7)->first();
        if (!ClientPasswordChange::save($client, $input['password'])) {
            return ['status' => 400];
        }
        DB::table('activity_log')->insert(['uid' => 7, 'description' => 'Synthetic concurrent reset']);
        return ['status' => 200];
    });
    fwrite(STDOUT, json_encode(['state' => $result['state']], JSON_THROW_ON_ERROR)."\n");
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage()."\n");
    exit(1);
}
