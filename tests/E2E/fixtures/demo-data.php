<?php

use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if ($input['step'] === 'seed') {
        $status = Artisan::call('zjmf:seed-demo', [
            '--password' => $input['password'], '--json' => true, '--no-interaction' => true,
        ]);
        if ($status !== 0) {
            throw new RuntimeException('Demo command failed: '.Artisan::output());
        }
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        // Browser-only environment setup; the shipped data package keeps these settings intact.
        foreach (['clientarea_default_themes' => 'QRuser', 'allow_login_email' => '1', 'allow_login_phone' => '0',
            'allow_id' => '1', 'second_verify_home' => '0', 'allow_second_verify' => '0', 'allow_new_login_template' => '',
            'second_verify_action_home' => '', 'main_tenance_mode' => '0', 'sale_setting' => '0',
            'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0', 'shd_allow_email_send_queue' => '1',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => ''] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        $root = (string) getenv('ZJMF_E2E_ROOT');
        mkdir($root.'/public/plugins/gateways', 0755, true);
        symlink(dirname(__DIR__, 3).'/public/plugins/gateways/user_custom16', $root.'/public/plugins/gateways/user_custom16');
        copy($root.'/public/themes/clientarea/QRuser/favicon.ico', $root.'/public/favicon.ico');
        $ticket = DB::table('ticket')->where('id', $result['data']['tickets']['open'])->first();
        $result['labels'] = ['ticket_title' => $ticket->title, 'ticket_number' => $ticket->tid,
            'reply' => strip_tags(DB::table('ticket_reply')->where('tid', $ticket->id)->orderBy('id')->value('content')),
            'news' => DB::table('news_menu')->where('id', $result['data']['content']['news']['article_id'])->value('title'),
            'help' => DB::table('news_menu')->where('id', $result['data']['content']['help']['article_id'])->value('title')];
        return $result;
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown demo E2E step.');
    }
    return ['manifest' => json_decode(DB::table('configuration')->where('setting', DemoSeeder::MANIFEST)->value('value'), true),
        'clients' => DB::table('clients')->count(), 'invoices' => DB::table('invoices')->count(),
        'jobs' => DB::table(config('queue.connections.database.table'))->count(),
        'dispatches' => DB::table('paid_invoice_dispatches')->count()];
};
