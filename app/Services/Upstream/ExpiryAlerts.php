<?php

namespace App\Services\Upstream;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class ExpiryAlerts
{
    public function __construct(private readonly ExpiryWebhook $webhook) {}

    public static function admins()
    {
        return DB::table('user')->where('user_type', 1)->where('user_status', 1);
    }

    public static function smsTemplates()
    {
        return DB::table('message_template')->where('status', 2)->whereIn('range_type', [0, 1]);
    }

    public function send(array $hosts, array $rules, int $now): array
    {
        $result = ['batch_id' => '', 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        if ($hosts === [] || $rules['admin_ids'] === [] || $rules['channels'] === []) {
            return $result;
        }

        $result['batch_id'] = (string) Str::uuid();
        $subject = '上游到期差异监控';
        $lines = [sprintf('%s：%d 台主机', $subject, count($hosts))];
        foreach ($hosts as $host) {
            $lines[] = sprintf(
                '#%d %s | %s | %s | 本地 %s | 上游 %s | %s %.4f 天',
                $host['host_id'], $host['product_name'], $host['dedicatedip'] ?: $host['domain'], $host['supplier_name'],
                date('Y-m-d H:i:s T', $host['local_nextduedate']), date('Y-m-d H:i:s T', $host['upstream_nextduedate']),
                $host['direction'] === 'upstream_earlier' ? '上游较早' : '本地较早', $host['diff_days'],
            );
        }
        $summary = implode("\n", $lines);
        $ids = json_encode(array_column($hosts, 'host_id'), JSON_THROW_ON_ERROR);
        $variables = [
            'count' => (string) count($hosts),
            'product_name' => $hosts[0]['product_name'],
            'max_diff_days' => (string) max(array_column($hosts, 'diff_days')),
        ];
        $smsTemplate = in_array('sms', $rules['channels'], true) && $rules['sms_template_id'] > 0
            ? self::smsTemplates()->find($rules['sms_template_id'])
            : null;

        foreach (self::admins()->whereIn('id', $rules['admin_ids'])->orderBy('id')->cursor() as $admin) {
            $ready = AdminAlertContact::ready((array) $admin);
            foreach ($rules['channels'] as $channel) {
                $status = 'skipped';
                $error = '接收渠道未配置或联系方式无效';
                $sms = AdminAlertContact::mobile($admin->mobile);
                $target = match ($channel) {
                    'email' => '管理员邮箱',
                    'sms' => $sms === '' ? '' : '****'.substr($sms, -4),
                    'webhook' => $ready['webhook'] ? $admin->other_contact_type : '',
                };
                if ($ready[$channel]) {
                    try {
                        $success = match ($channel) {
                            'email' => (app(Email::class)->sendEmailDirct($admin->user_email, $subject, nl2br(e($summary)))['status'] ?? null) === 'success',
                            'sms' => $smsTemplate !== null
                                && app(Sms::class)->rangeType($sms) === (int) $smsTemplate->range_type
                                && (app(Sms::class)->sendSmsForMarerkingFinal($sms, $smsTemplate->id, $variables)['status'] ?? null) === 200,
                            'webhook' => $this->webhook->send($admin->other_contact_type, $admin->other_contact, $summary, $hosts),
                        };
                        $status = $success ? 'sent' : 'failed';
                        $error = $success ? '' : '投递失败，请检查渠道及模板配置';
                    } catch (Throwable) {
                        // Provider exceptions can include the complete webhook URL and its secret.
                        $status = 'failed';
                        $error = '投递异常，请检查渠道配置、地址及连接';
                    }
                }
                DB::table('upstream_expiry_alert_logs')->insert([
                    'batch_id' => $result['batch_id'], 'admin_id' => $admin->id, 'channel' => $channel,
                    'target' => $target, 'host_count' => count($hosts), 'host_ids' => $ids, 'status' => $status,
                    'error_message' => $error, 'summary' => $summary, 'created_at' => $now,
                ]);
                $result[$status]++;
            }
        }

        return $result;
    }
}
