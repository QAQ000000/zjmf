<?php

use App\Services\Bots\BotChannels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if (!str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('Robot login E2E requires an isolated database.');
    }
    if ($input['step'] === 'seed') {
        $fixture = (require __DIR__.'/bots.php')(['step' => 'seed', 'password' => $input['password']]);
        (require __DIR__.'/../support/bot-telegram.php')();
        $channels = app(BotChannels::class);
        $channels->save('telegram', ['mode' => 'polling', 'token' => $fixture['token']]);
        $channels->toggle('telegram', true);
        $channelId = $channels->get('telegram')->id;
        foreach ([['client', 2, '201', ['invoice' => true, 'ticket' => true, 'product' => false]],
            ['admin', 1, '101', ['order' => true, 'ticket' => false, 'product' => true]]] as [$type, $id, $chat, $preferences]) {
            DB::table('bot_bindings')->insert(['channel_id' => $channelId, 'owner_type' => $type, 'owner_id' => $id,
                'external_id' => $chat, 'chat_id' => $chat, 'display_name' => 'Legacy '.$type,
                'preferences' => json_encode($preferences), 'created_at' => time(), 'updated_at' => time()]);
        }
        $template = DB::table('email_templates')->where('type', 'general')->where('name', '登录提醒')->where('language', '')->first();
        if (!$template) {
            throw new RuntimeException('The shipped client login template must be installed.');
        }
        unset($fixture['token']);
        return $fixture + ['login_template_id' => $template->id, 'admin_chat' => '101', 'client_chat' => '201'];
    }
    if ($input['step'] === 'consume') {
        return (require __DIR__.'/bots.php')(['step' => 'consume']);
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown robot login E2E step.');
    }
    $root = (string) getenv('ZJMF_E2E_ROOT');
    $client = DB::table('clients')->where('id', 2)->first(['id', 'username', 'lastlogin', 'lastloginip']);
    $admin = DB::table('user')->where('id', 1)->first(['id', 'user_login', 'last_login_time', 'last_login_ip']);
    return [
        'client' => (array) $client + ['login_time' => date('Y-m-d H:i:s', $client->lastlogin)],
        'admin' => (array) $admin + ['login_time' => date('Y-m-d H:i:s', $admin->last_login_time)],
        'bindings' => DB::table('bot_bindings')->select('owner_type', 'owner_id', 'chat_id', 'preferences')->orderBy('id')->get(),
        'deliveries' => DB::table('bot_deliveries')->orderBy('id')->get()->map(static fn ($row) => [
            'id' => $row->id, 'owner_type' => $row->owner_type, 'owner_id' => $row->owner_id, 'category' => $row->category,
            'template_name' => $row->template_name, 'event_key' => $row->event_key, 'status' => $row->status,
            'content' => Crypt::decryptString($row->content), 'context' => json_decode(Crypt::decryptString($row->payload), true),
        ]),
        'templates' => DB::table('email_templates')->whereIn('name', ['登录提醒', '【管理员】登录提醒'])
            ->get()->map(static fn ($row) => ['id' => $row->id, 'name' => $row->name, 'disabled' => $row->disabled,
                'bot_disabled' => $row->bot_disabled, 'bot_message' => $row->bot_message, 'mail_sha256' => hash('sha256', $row->message)]),
        'calls' => is_file($root.'/telegram-calls.jsonl')
            ? array_map(static fn ($line) => json_decode($line, true), file($root.'/telegram-calls.jsonl', FILE_IGNORE_NEW_LINES)) : [],
        'jobs' => DB::table('jobs')->count(), 'failed_jobs' => DB::table('failed_jobs')->count(),
    ];
};
