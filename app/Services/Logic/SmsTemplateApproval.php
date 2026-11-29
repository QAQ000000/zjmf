<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class SmsTemplateApproval
{
    public static function submit(array $ids, string $operator): array
    {
        $templates = ThinkDbBridge::name('message_template')->whereIn('id', $ids)
            ->where('sms_operator', $operator)->select()->toArray();
        $config = pluginConfig(ucfirst($operator), 'sms');
        $messages = [];
        foreach ($templates as $template) {
            $method = match ((int) $template['range_type']) {
                0 => 'createCnTemplate',
                1 => 'createGlobalTemplate',
                2 => 'createCnProTemplate',
                default => null,
            };
            if ($method === null) {
                continue;
            }
            $result = zjmfhook(ucfirst($operator), 'sms', [
                'config' => $config, 'title' => $template['title'],
                'content' => $template['content'], 'remark' => $template['remark'],
            ], $method);
            if (($result['status'] ?? null) === 'success') {
                $templateId = $result['template']['template_id'];
                ThinkDbBridge::name('message_template')->where('id', $template['id'])
                    ->where('sms_operator', $operator)->update([
                        'template_id' => $templateId,
                        'status' => $result['template']['template_status'] ?: ($templateId ? 1 : 0),
                        'update_time' => time(),
                    ]);
                $messages[] = lang('MESSAGE_TEMPLATE_CHECK_SUCCESS', ['id' => $template['id']]);
            } else {
                $messages[] = lang('MESSAGE_TEMPLATE_CHECK_FAIL', ['id' => $template['id']]).($result['msg'] ?? '');
            }
        }

        return $messages;
    }
}
