<?php

namespace App\Services\Client;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Core transfer records; the separate, uninstalled ProductDivert fee plugin is not emulated. */
final class HostTransferService
{
    public function listing(int $uid, string $direction, int $page, int $limit): array
    {
        $query = DB::table('transfer as t')->leftJoin('host as h', 'h.id', '=', 't.host_id')
            ->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->leftJoin('clients as sender', 'sender.id', '=', 't.uid')
            ->leftJoin('clients as receiver', 'receiver.id', '=', 't.transfer_uid');
        if ($direction === 'outgoing') {
            $query->where('t.uid', $uid);
        } elseif ($direction === 'incoming') {
            $query->where('t.transfer_uid', $uid);
        } else {
            $query->where(static fn (Builder $scope) => $scope->where('t.uid', $uid)->orWhere('t.transfer_uid', $uid));
        }
        $total = (clone $query)->count();
        $hostUid = db_alias('h.uid');
        $status = db_alias('t.status');
        $transferUid = db_alias('t.uid');
        $domain = db_alias('h.domain');
        $dedicatedip = db_alias('h.dedicatedip');
        $visible = "{$hostUid} = ? OR ({$status} = 0 AND {$hostUid} = {$transferUid})";
        $list = $query->orderByDesc('t.id')->forPage($page, $limit)
            ->selectRaw("CASE WHEN {$visible} THEN {$domain} ELSE '' END AS domain, CASE WHEN {$visible} THEN {$dedicatedip} ELSE '' END AS dedicatedip", [$uid, $uid])
            ->addSelect(['t.id', 't.uid', 't.transfer_uid', 't.host_id', 't.remarks', 't.status', 't.create_time',
                'p.name as product_name', 'sender.username as sender', 'receiver.username as receiver'])->get()
            ->map(static function ($row) use ($uid) {
                $item = (array) $row;
                $item['direction'] = (int) $row->uid === $uid ? 'outgoing' : 'incoming';

                return $item;
            })->all();

        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    public function options(int $uid): array
    {
        return DB::table('host as h')->join('products as p', 'p.id', '=', 'h.productid')
            ->where('h.uid', $uid)->where('h.domainstatus', 'Active')->where('p.pay_method', 'prepayment')
            ->whereNotIn('h.billingcycle', ['ontrial', 'hour', 'day'])
            ->whereNotExists(static fn (Builder $query) => $query->selectRaw('1')->from('transfer as t')->whereColumn('t.host_id', 'h.id'))
            ->orderByDesc('h.id')->get(['h.id', 'h.domain', 'h.dedicatedip', 'p.name as product_name'])
            ->map(static fn ($row) => (array) $row)->all();
    }

    public function recipient(int $uid, string $account): array
    {
        $email = filter_var($account, FILTER_VALIDATE_EMAIL) !== false;
        if (! $email && ! preg_match('/^[0-9]{4,15}$/D', $account)) {
            return $this->error('请输入有效的接收方邮箱或手机号码');
        }
        $target = DB::table('clients')->where($email ? 'email' : 'phonenumber', $account)->where('status', 1)->first(['id', 'username']);
        if ($target === null || (int) $target->id === $uid) {
            return $this->error('接收账号不存在或不能转移给自己');
        }
        if (configuration('certifi_open') == 1 && ! checkCertify((int) $target->id)) {
            return $this->error('接收方需先通过实名认证');
        }

        return ['status' => 200, 'data' => ['id' => (int) $target->id, 'username' => (string) $target->username]];
    }

    public function create(int $uid, int $hostId, int $targetId, string $remarks): array
    {
        if ($uid === $targetId || $hostId <= 0 || $targetId <= 0 || trim($remarks) === '') {
            return $this->error('请填写有效的产品、接收方与备注');
        }
        $target = DB::table('clients')->where('id', $targetId)->where('status', 1)->first(['id']);
        if ($target === null) {
            return $this->error('接收账号不存在');
        }
        if (configuration('certifi_open') == 1 && ! checkCertify($targetId)) {
            return $this->error('接收方需先通过实名认证');
        }

        return DB::transaction(function () use ($uid, $hostId, $targetId, $remarks): array {
            $host = DB::table('host')->where('uid', $uid)->where('id', $hostId)->lockForUpdate()
                ->first(['id', 'productid', 'domainstatus', 'billingcycle']);
            if ($host === null) {
                return $this->error('转移产品不存在');
            }
            $payment = DB::table('products')->where('id', $host->productid)->value('pay_method');
            if ($host->domainstatus !== 'Active' || in_array($host->billingcycle, ['ontrial', 'hour', 'day'], true) || $payment !== 'prepayment') {
                return $this->error('仅可转移已激活且非试用、非按量计费的预付费产品');
            }
            if (DB::table('transfer')->where('host_id', $hostId)->exists()) {
                return $this->error('该产品已有转移记录，请勿重复提交');
            }
            $id = DB::table('transfer')->insertGetId(['uid' => $uid, 'host_id' => $hostId, 'transfer_uid' => $targetId,
                'remarks' => $remarks, 'status' => 0, 'create_time' => time(), 'update_time' => 0]);
            $this->log($uid, '提交转移请求成功 - transfer ID:'.$id.'，Host ID:'.$hostId);

            return ['status' => 200, 'msg' => '转移申请已提交', 'data' => ['id' => $id]];
        });
    }

    public function action(int $uid, int $id, string $action): array
    {
        return DB::transaction(function () use ($uid, $id, $action): array {
            $query = DB::table('transfer')->where('id', $id)->where('status', 0);
            $query->where($action === 'cancel' ? 'uid' : 'transfer_uid', $uid);
            $record = $query->lockForUpdate()->first();
            if ($record === null) {
                return $this->error('转移请求不存在或当前状态不可操作');
            }
            if ($action === 'accept') {
                $host = DB::table('host')->where('id', $record->host_id)->where('uid', $record->uid)->lockForUpdate()->first(['id']);
                if ($host === null) {
                    return $this->error('产品归属已变更，请联系支持团队');
                }
                DB::table('host')->where('id', $record->host_id)->where('uid', $record->uid)->update(['uid' => $uid]);
                DB::table('transfer')->where('id', $id)->update(['status' => 1, 'update_time' => time()]);
            } elseif ($action === 'refuse') {
                DB::table('transfer')->where('id', $id)->update(['status' => 2, 'update_time' => time()]);
            } else {
                DB::table('transfer')->where('id', $id)->where('uid', $uid)->delete();
            }
            $this->log($uid, '产品转移操作 '.$action.' - transfer ID:'.$id.'，Host ID:'.$record->host_id);

            return ['status' => 200, 'msg' => ['accept' => '产品已接收', 'refuse' => '已拒绝转移', 'cancel' => '转移申请已取消'][$action]];
        });
    }

    private function log(int $uid, string $description): void
    {
        DB::afterCommit(static function () use ($uid, $description): void {
            active_logs($description, $uid);
            active_logs($description, $uid, '', 2);
        });
    }

    private function error(string $message): array
    {
        return ['status' => 406, 'msg' => $message];
    }
}
