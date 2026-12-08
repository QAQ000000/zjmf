<?php

namespace App\Services\Notifications\Email;

use App\Jobs\SendProductExpiryDigest;
use App\Services\Logic\Email;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductExpiryDigest
{
    public const NAME = '产品到期汇总提醒';
    public const SOURCES = [1 => '产品到期续费提示(第一次)', 2 => '产品到期续费提示(第二次)'];

    public function dispatch(array $first, array $second, callable $result): void
    {
        $groups = [];
        foreach ($first as $host) {
            $groups[$host['uid']][$host['host_id']] = [
                'due' => $host['expected_due'], 'invoice_id' => $host['invoice_id'], 'second' => false,
            ];
        }
        foreach ($second as $host) {
            $member = $groups[$host['uid']][$host['id']] ?? ['due' => (int) $host['nextduedate'], 'invoice_id' => 0];
            if ((int) $member['due'] !== (int) $host['nextduedate']) {
                $member = ['due' => (int) $host['nextduedate'], 'invoice_id' => 0];
            }
            $groups[$host['uid']][$host['id']] = $member;
            $groups[$host['uid']][$host['id']]['second'] = true;
        }
        foreach ($groups as $uid => $members) {
            if (configuration('shd_allow_email_send_queue')) {
                SendProductExpiryDigest::dispatch((int) $uid, $members);
                $accepted = true;
            } else {
                $accepted = $this->deliver((int) $uid, $members);
            }
            $result((int) $uid, count($members), $accepted);
        }
    }

    /** Re-read ownership, expiry, cancellation and unpaid renewal state at delivery time. */
    public function deliver(int $uid, array $members): bool
    {
        $templates = app(TemplateRepository::class);
        $template = $templates->byName(self::NAME, 'notification', $uid);
        $client = DB::table('clients')->where('id', $uid)->first(['email']);
        if (!$template || !$client || !filter_var($client->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $firstEnabled = $templates->byName(self::SOURCES[1], 'invoice', $uid) !== [];
        $secondEnabled = $templates->byName(self::SOURCES[2], 'invoice', $uid) !== [];
        ksort($members, SORT_NUMERIC);
        $baseUrl = rtrim((string) configuration('system_url'), '/');
        $rows = '';
        $count = 0;
        foreach (array_chunk(array_keys($members), 256) as $ids) {
            $hosts = DB::table('host as h')->join('products as p', 'p.id', '=', 'h.productid')
                ->where('h.uid', $uid)->whereIn('h.id', $ids)->whereIn('h.domainstatus', ['Active', 'Suspended'])
                ->whereNotIn('h.billingcycle', ['free', 'onetime', 'ontrial'])
                ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('cancel_requests as cr')
                    ->whereColumn('cr.relid', 'h.id')->where('cr.delete_time', 0))
                ->orderBy('h.id')
                ->get(['h.id', 'h.nextduedate', 'h.domain', 'h.dedicatedip', 'p.name']);
            $invoices = $firstEnabled ? DB::table('invoices')->where('uid', $uid)
                ->whereIn('id', array_map(static fn ($id) => $members[$id]['invoice_id'], $ids))
                ->where('status', 'Unpaid')->where('payment_status', '<>', 'Paid')->where('delete_time', 0)
                ->get(['id', 'due_time'])->keyBy('id') : collect();
            foreach ($hosts as $host) {
                $member = $members[$host->id];
                $invoice = $invoices[$member['invoice_id']] ?? null;
                $eligible = ($secondEnabled && $member['second'])
                    || ($firstEnabled && $invoice && (int) $invoice->due_time === (int) $member['due']);
                if ((int) $host->nextduedate !== (int) $member['due'] || !$eligible) {
                    continue;
                }
                $href = $baseUrl.'/servicedetail?id='.$host->id;
                $rows .= '<tr><td><a href="'.e($href).'">#'.(int) $host->id.'</a></td><td>'.e($host->name)
                    .'</td><td>'.e($host->domain).'</td><td>'.e($host->dedicatedip).'</td><td>'
                    .e(date('Y-m-d H:i:s', $host->nextduedate)).'</td></tr>';
                $count++;
            }
        }
        if ($count === 0) {
            return false;
        }
        $table = '<table border="1" cellpadding="6" cellspacing="0"><thead><tr><th>机器 ID</th><th>商品</th>'
            .'<th>主机名</th><th>IP</th><th>到期时间</th></tr></thead><tbody>'.$rows.'</tbody></table>';
        $replace = static fn (string $value): string => str_replace(['{PRODUCT_COUNT}', '{PRODUCT_LIST}'], [(string) $count, $table],
            htmlspecialchars_decode($value, ENT_QUOTES));
        $subject = strip_tags($replace($template['subject']));
        $message = $replace($template['message']);
        if (!str_contains($template['message'], '{PRODUCT_LIST}')) {
            $message .= $table;
        }
        $reply = app(Email::class)->sendEmailDiy($uid, $subject, $message, $template['attachments'] ?? '', 'notification', false,
            $template['copyto'] ?? '', $template['blind_copy_to'] ?? '');

        return is_array($reply) && ($reply['status'] ?? null) === 'success';
    }
}
