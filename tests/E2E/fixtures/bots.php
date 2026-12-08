<?php

use App\Services\Bots\BotPoller;
use App\Services\Bots\BotSchema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if (!str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('Robot E2E requires an isolated database.');
    }
    $root = (string) getenv('ZJMF_E2E_ROOT');
    if ($input['step'] === 'seed') {
        $fixture = (require __DIR__.'/home.php')(['step' => 'seed', 'password' => $input['password']]);
        if (!BotSchema::available()) {
            throw new RuntimeException('The real installation must include the robot module upgrade.');
        }
        DB::table('jobs')->delete();
        foreach (['addfunds_enabled' => '1', 'addfunds_require_order' => '0', 'addfunds_minimum' => '1',
            'addfunds_maximum' => '1000', 'addfunds_maximum_balance' => '10000'] as $setting => $value) {
            DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
        }
        file_put_contents($root.'/telegram-stub.json', json_encode(['updates' => []]));
        $template = DB::table('email_templates')->where('name', '账单已生成')->where('language', '')->first();
        if (!$template) {
            throw new RuntimeException('The robot invoice template must be installed.');
        }
        return $fixture + ['template_id' => $template->id, 'token' => '123456789:abcdefghijklmnopqrstuvwxyz0123456789',
            'telegram_user_id' => 987654321, 'telegram_name' => 'E2E Telegram'];
    }
    (require __DIR__.'/../support/bot-telegram.php')();
    if ($input['step'] === 'receive') {
        parse_str((string) parse_url($input['start_url'], PHP_URL_QUERY), $query);
        $stub = json_decode((string) file_get_contents($root.'/telegram-stub.json'), true, flags: JSON_THROW_ON_ERROR);
        $update = ['update_id' => 100 + count($stub['updates']), 'message' => [
            'from' => ['id' => 987654321, 'is_bot' => false, 'first_name' => 'E2E Telegram', 'username' => 'e2e_telegram'],
            'chat' => ['id' => 987654321, 'type' => 'private'], 'text' => '/start '.($query['start'] ?? ''),
        ]];
        $stub['updates'][] = $update;
        file_put_contents($root.'/telegram-stub.json', json_encode($stub, JSON_THROW_ON_ERROR));
        return ['processed' => app(BotPoller::class)->once('telegram'), 'update_id' => $update['update_id']];
    }
    if ($input['step'] === 'consume') {
        $status = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'bots,default',
            '--stop-when-empty' => true, '--max-jobs' => 30, '--tries' => 1, '--sleep' => 0, '--timeout' => 30]);
        if ($status !== 0 || DB::table('failed_jobs')->count() !== 0) {
            throw new RuntimeException('Robot worker failed: '.Artisan::output());
        }
        return ['status' => $status, 'remaining' => DB::table('jobs')->count(), 'output' => Artisan::output()];
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown robot E2E step.');
    }
    $calls = is_file($root.'/telegram-calls.jsonl') ? array_map(static fn ($line) => json_decode($line, true), file($root.'/telegram-calls.jsonl', FILE_IGNORE_NEW_LINES)) : [];
    $channel = DB::table('bot_channels')->where('platform', 'telegram')->first();

    return [
        'channel' => $channel ? ['enabled' => (bool) $channel->enabled, 'mode' => $channel->mode,
            'username' => $channel->username, 'token_encrypted' => $channel->token !== Crypt::decryptString($channel->token)] : null,
        'bindings' => DB::table('bot_bindings')->select('id', 'owner_type', 'owner_id', 'external_id', 'enabled', 'preferences')->orderBy('id')->get(),
        'challenges' => DB::table('bot_challenges')->select('id', 'owner_type', 'owner_id', 'status')->orderBy('created_at')->get(),
        'deliveries' => DB::table('bot_deliveries')->select('id', 'owner_type', 'owner_id', 'status', 'attempts', 'last_error')->orderBy('id')->get(),
        'invoices' => DB::table('invoices')->where('uid', 2)->where('type', 'recharge')->select('id', 'total', 'status')->orderBy('id')->get(),
        'templates' => DB::table('email_templates')->where('name', '账单已生成')->select('id', 'subject', 'message', 'bot_message', 'bot_disabled')->get(),
        'calls' => $calls,
    ];
};
