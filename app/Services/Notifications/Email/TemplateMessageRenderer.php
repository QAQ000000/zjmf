<?php

namespace App\Services\Notifications\Email;

use App\Support\ThinkDbBridge;

/** Variable expansion shared by mail and robot transports; never sends a message. */
final class TemplateMessageRenderer
{
    public function replace($content, $uid, $type, $relid)
    {
        $relid = InvoiceMailContext::forRecipient($type, $relid, (int) $uid);
        return app(NotificationTemplateRenderer::class)->renderContext($this->base($content, $uid, $type),
            $type, $relid, array_column(app(TemplateVariables::class)->forType($type), 'arg'));
    }

    public function base($content, $uid, $type)
    {
        $variables = app(TemplateVariables::class);
        $client = $type === 'admin' ? [] : (ThinkDbBridge::name('clients')->where('id', $uid)->find() ?? []);
        $tokens = array_merge(array_column($variables->forType('general'), 'arg'), array_column($variables->base(), 'arg'));
        $values = [$client['username'] ?? '', $client['companyname'] ?? '', $client['email'] ?? '',
            !empty($client['lastlogin']) ? date('Y-m-d H:i:s', $client['lastlogin']) : '', $client['lastloginip'] ?? '',
            configuration('company_name') ?? '智简魔方', mt_rand(100000, 999999), date('Y-m-d'), configuration('domain'),
            configuration('system_url'), configuration('domain').configuration('logo_url')];

        return str_replace($tokens, $values, $content);
    }
}
