<?php

namespace App\Services\Logic;

use App\Support\ResourcePoolEndpoint;
use App\Support\ThinkDbBridge as Db;

final class UpstreamTicketDelivery
{
    public function deliver(int $id): bool
    {
        $ticket = Db::name('ticket')->where('id', $id)->find();
        $host = $ticket ? HostUpstreamBinding::forHost((int) $ticket['host_id']) : null;
        if (!$host || (int) $host['uid'] <= 0 || (int) $host['uid'] !== (int) $ticket['uid'] || (int) $host['dcimid'] <= 0) {
            return false;
        }
        if ($this->canUseResourceAdapter($host, 'resourceTicketDeliver')) {
            resourceTicketDeliver($id);

            return (bool) Db::name('ticket')->where('id', $id)->value('is_deliver');
        }

        $rule = Db::name('ticket_deliver')->alias('a')
            ->join('ticket_deliver_products b', 'b.tdid=a.id')
            ->join('ticket_deliver_department c', 'c.tdid=a.id')
            ->where('b.pid', $host['productid'])->where('c.dptid', $ticket['dptid'])->field('a.mask_keywords')->find();
        if (!$rule) {
            return false;
        }
        foreach (explode("\n", (string) $rule['mask_keywords']) as $word) {
            if ($word !== '' && (str_contains($ticket['title'], $word) || str_contains($ticket['content'], $word))) {
                return false;
            }
        }

        $session = $this->openSession($host);
        if (!$session) {
            return false;
        }
        $department = Db::name('ticket_department_upstream')->where('dptid', $ticket['dptid'])
            ->where('api_id', $host['zjmf_api_id'])->value('upstream_dptid');
        $response = commonCurl($session['url'].'/ticket/create', [
            'dptid' => (int) $department, 'hostid' => (int) $host['dcimid'], 'title' => $ticket['title'],
            'content' => $ticket['content'], 'attachment' => $this->attachments($session['url'], (string) ($ticket['attachment'] ?? '')),
            'priority' => $ticket['priority'], 'is_api' => 1,
        ], 30, 'POST', $session['headers']);
        $upstreamId = (int) ($response['data']['tid'] ?? 0);
        if ((int) ($response['status'] ?? 0) !== 200 || $upstreamId <= 0) {
            return false;
        }

        Db::name('ticket')->where('id', $id)->update(['upstream_tid' => $upstreamId, 'is_deliver' => 1]);

        return true;
    }

    public function reply(int $id): bool
    {
        $reply = Db::name('ticket_reply')->alias('a')->join('ticket b', 'b.id=a.tid')
            ->field('a.content,a.attachment,b.upstream_tid,b.host_id,b.uid')->where('a.id', $id)->find();
        $host = $reply ? HostUpstreamBinding::forHost((int) $reply['host_id']) : null;
        if (!$host || (int) $host['uid'] <= 0 || (int) $host['uid'] !== (int) $reply['uid'] || (int) $reply['upstream_tid'] <= 0) {
            return false;
        }
        if ($this->canUseResourceAdapter($host, 'resourceTicketReplyDeliver')) {
            resourceTicketReplyDeliver($id);

            return (bool) Db::name('ticket_reply')->where('id', $id)->value('is_deliver');
        }

        $session = $this->openSession($host);
        if (!$session) {
            return false;
        }
        $response = commonCurl($session['url'].'/ticket/reply', [
            'tid' => $reply['upstream_tid'], 'content' => $reply['content'],
            'attachment' => $this->attachments($session['url'], (string) ($reply['attachment'] ?? '')), 'is_api' => 1,
        ], 30, 'POST', $session['headers']);
        if ((int) ($response['status'] ?? 0) !== 200) {
            return false;
        }

        Db::name('ticket_reply')->where('id', $id)->update(['is_deliver' => 1]);

        return true;
    }

    private function canUseResourceAdapter(array $host, string $operation): bool
    {
        return $host['api_type'] === 'resource' && function_exists($operation) && HostUpstreamBinding::resourceMatchesProduct($host);
    }

    private function openSession(array $host): ?array
    {
        if (!in_array($host['api_type'], ['zjmf_api', 'resource'], true) || (int) $host['zjmf_api_id'] <= 0) {
            return null;
        }

        $supplier = Db::name('zjmf_finance_api')->where('id', $host['zjmf_api_id'])
            ->field('hostname,username,password,is_resource,ticket_open')->find();
        if (!$supplier || $supplier['hostname'] === '') {
            return null;
        }
        $url = rtrim($supplier['hostname'], '/');
        $login = ['username' => $supplier['username'], 'password' => aesPasswordDecode($supplier['password'])];
        $path = '/zjmf_api_login';
        if (!empty($supplier['is_resource'])) {
            if (empty($supplier['ticket_open']) || $url !== ResourcePoolEndpoint::configured()) {
                return null;
            }
            $path = '/resource_login';
            $login['type'] = 'agent';
        }

        try {
            $jwt = zjmfApiLogin($host['zjmf_api_id'], $url.$path, $login);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }

        return (int) ($jwt['status'] ?? 0) === 200 && is_string($jwt['jwt'] ?? null) && $jwt['jwt'] !== ''
            ? ['url' => $url, 'headers' => ['Authorization: Bearer '.$jwt['jwt']]]
            : null;
    }

    private function attachments(string $url, string $list): array
    {
        $attachments = [];
        foreach (explode(',', $list) as $file) {
            if ($file === '') {
                continue;
            }
            $separator = strrpos($file, '^');
            $output = curlUpload($url.'/upload_image', config('ticket_attachments').$file,
                $separator === false ? $file : substr($file, $separator + 1));
            $response = is_string($output) ? json_decode($output, true) : null;
            if ((int) ($response['status'] ?? 0) === 200 && !empty($response['savename'])) {
                $attachments[] = $response['savename'];
            }
        }

        return $attachments;
    }
}
