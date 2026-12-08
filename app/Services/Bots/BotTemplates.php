<?php

namespace App\Services\Bots;

use App\Services\Notifications\Email\TemplateMessageRenderer;
use App\Services\Notifications\Email\TemplateVariables;
use Illuminate\Support\Facades\DB;

final class BotTemplates
{
    public function find(string $name, string $type, string $ownerType, int $ownerId, array $context): ?object
    {
        $query = DB::table('email_templates')->where('bot_disabled', 0);
        if (!empty($context['template_id'])) {
            return $query->where('id', (int) $context['template_id'])->first();
        }
        $table = $ownerType === 'admin' ? 'user' : 'clients';
        $language = DB::table($table)->where('id', $ownerId)->value('language') ?: configuration('language');
        $language = $language === 'zh-cn' ? '' : (string) $language;
        $type = $context['template_type'] ?? ($type === 'credit_limit' ? 'invoice' : $type);
        // Support mail has separate administrator templates in the same catalogue.
        $types = $ownerType === 'admin' && $type === 'support' ? ['admin', 'support'] : [$type];
        foreach (array_unique([$language, '']) as $selectedLanguage) {
            foreach ($types as $selectedType) {
                $template = (clone $query)->where('type', $selectedType)->where('language', $selectedLanguage)
                    ->where(static fn ($q) => $q->where('name', $name)->orWhere('name_en', $name))->orderBy('id')->first();
                if ($template !== null) {
                    return $template;
                }
            }
        }

        return null;
    }

    public function render(object $template, string $type, int $relid, string $ownerType, int $ownerId, array $context): string
    {
        $override = trim((string) ($template->bot_message ?? ''));
        $message = $override === '' ? BotText::plain((string) $template->message) : $override;
        $subject = BotText::plain((string) ($context['subject'] ?? $template->subject));
        // Convert the layout before expanding variables so passwords containing <> stay literal.
        $content = $subject."\n\n".$message;
        $values = $context['variables'] ?? [];
        foreach (['{TICKET_REPLY}', '{TICKET_CONTNET}'] as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = BotText::plain((string) $values[$key]);
            }
        }
        if ($ownerType === 'admin') {
            $values['{ADMIN_ACCOUNT_NAME}'] = DB::table('user')->where('id', $ownerId)->value('user_login') ?? '';
        }
        if ($type === 'support') {
            $ticket = DB::table('ticket')->where('id', $relid)->first();
            $values['{TICKETNUMBER_TICKETTITLE}'] ??= ($ticket->tid ?? '').($ticket->title ?? '');
            $values['{TICKET_CONTNET}'] ??= BotText::plain((string) ($ticket->content ?? ''));
            $reply = !empty($context['reply_id'])
                ? DB::table('ticket_reply')->where('id', $context['reply_id'])->where('tid', $relid)->value('content')
                : DB::table('ticket_reply')->where('tid', $relid)->orderByDesc('id')->value('content');
            $values['{TICKET_REPLY}'] ??= BotText::plain((string) $reply);
        }
        $tokens = [];
        $replacements = [];
        foreach ($values as $token => $value) {
            $key = str_starts_with((string) $token, '{') ? $token : '{'.$token.'}';
            $marker = "\x1F".count($tokens)."\x1F";
            $tokens[$key] = $marker;
            $replacements[$marker] = (string) ($value ?? '');
        }
        $content = strtr($content, $tokens);
        $uid = (int) ($context['client_id'] ?? ($ownerType === 'client' ? $ownerId : 0));
        $renderType = $type;
        if ($type === 'invoice' && !empty($context['invoice_id'])) {
            // Legacy invoice templates otherwise interpret relid as a host ID.
            $renderType = empty($context['host_id']) ? 'credit_limit' : 'invoice';
            $relid = (int) ($context['host_id'] ?? $context['invoice_id']);
        }
        $content = app(TemplateMessageRenderer::class)->replace($content, $uid, $renderType, $relid);

        return trim(strtr($content, $replacements));
    }

    public function variables(string $type): array
    {
        $variables = app(TemplateVariables::class);

        $result = [];
        foreach (array_merge($variables->base(), $variables->forType('general'), $variables->forType($type)) as $row) {
            $result[$row['arg']] ??= ['name' => $row['name'], 'variable' => $row['arg']];
        }
        $extra = match ($type) {
            'invoice', 'credit_limit' => ['{REFUND_AMOUNT}' => '退款金额'],
            'general' => ['{EPW_TYPE}' => '绑定类型', '{EPW_ACCOUNT}' => '绑定账号'],
            'admin', 'product' => ['{DESCRIPTION}' => '说明'],
            default => [],
        };
        foreach ($extra as $token => $name) {
            $result[$token] = ['name' => $name, 'variable' => $token];
        }

        return array_values($result);
    }

    public function preview(object $template, ?string $override = null): string
    {
        $body = trim((string) ($override ?? $template->bot_message ?? ''));
        $body = $body === '' ? BotText::plain((string) $template->message) : $body;
        $values = [];
        foreach ($this->variables($template->type) as $variable) {
            $values[$variable['variable']] = '['.$variable['name'].']';
        }

        return strtr(BotText::plain($template->subject)."\n\n".$body, $values);
    }
}
