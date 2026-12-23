<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ZjmfHostProvisioning
{
    /**
     * @param Closure(): array $downstream
     * @param Closure(int, bool): bool $rememberHost
     */
    public function create(array $host, Closure $downstream, Closure $rememberHost): array
    {
        $user = $this->request($host, '/user_info', [], 'GET');
        if ($user['status'] !== 200) {
            return $this->failure($user);
        }

        $identity = $downstream();
        // The remote shopping cart belongs to the account, not to a single local instance.
        $account = DB::table('zjmf_finance_api')->where('id', $host['zjmf_api_id'])->first(['hostname', 'username', 'is_resource']);
        if (!$account) {
            return $this->bindingChanged();
        }
        $key = strtolower(rtrim($account->hostname, '/')).'|'.$account->username;
        $lock = Cache::lock('zjmf:purchase-cart:'.hash('sha256', $key), 300);
        try {
            [$path, $result] = $lock->block(5, fn () => $this->checkout($host, $user, $identity, (bool) $account->is_resource));
        } catch (LockTimeoutException) {
            return ['status' => 400, 'msg' => '上游购物车正在使用，请稍后重试'];
        }

        if ($path !== '/cart/add_to_shop' && $result['status'] === 400 && isset($result['domainstatus'])) {
            return $this->existingHost($result, $rememberHost, $path);
        }
        if ($path === '/cart/settle' && $result['status'] === 1001) {
            return $this->settled($host, $identity, $result, $rememberHost);
        }
        if ($result['status'] !== 200) {
            return $this->failure($result);
        }

        $existing = $path === '/cart/clear';
        $data = $existing ? $result : ($result['data'] ?? []);
        $remoteId = $existing ? $this->positiveId($data['hostid'] ?? null) : $this->responseHostId($result);
        $invoiceId = $this->positiveId($data['invoiceid'] ?? null);
        if (!$invoiceId || !$remoteId || !is_array($data) || array_key_exists('paid', $data) || array_key_exists('paid', $result)
            || isset($data['domainstatus']) || isset($data['host_status']) || ($data['code'] ?? null) === 'Paid') {
            return $this->failure($this->invalidResponse($path));
        }
        if ($existing && ((int) $host['dcimid'] > 0 || array_key_exists('amount', $data))) {
            return $this->recoverInvoice($host, $identity, $invoiceId, $remoteId, $rememberHost);
        }

        return $this->payInvoice($host, $identity, $invoiceId, $remoteId, $rememberHost, $existing);
    }

    private function checkout(array $host, array $user, array $identity, bool $resource): array
    {
        $clear = $this->request($host, '/cart/clear', $identity);
        if ($clear['status'] !== 200 || array_intersect_key($clear, array_flip(['hostid', 'invoiceid', 'paid', 'domainstatus', 'orderid']))
            || ($clear['code'] ?? null) === 'Paid') {
            return ['/cart/clear', $clear];
        }
        if ((int) $host['dcimid'] > 0) {
            return ['/cart/clear', ['status' => 400, 'msg' => '实例已有绑定，请核对上游原订单']];
        }
        $currencyId = $this->positiveId($user['user']['currency'] ?? null);
        if (!$currencyId) {
            return ['/user_info', $this->invalidResponse('/user_info')];
        }

        $cart = $this->cartItem($host, $currencyId) + $identity;
        $added = $this->request($host, '/cart/add_to_shop', $cart);
        if ($added['status'] !== 200) {
            return ['/cart/add_to_shop', $added];
        }
        $cart['configoptions'] = $cart['configoption'] ?? [];
        unset($cart['configoption']);
        $checkout = $identity + ['cart_data' => $cart];
        if ($resource) {
            $checkout['agent_client'] = 1;
        }

        return ['/cart/settle', $this->request($host, '/cart/settle', $checkout)];
    }

    private function existingHost(array $reply, Closure $rememberHost, string $path): array
    {
        $id = $this->positiveId($reply['hostid'] ?? null);
        $active = $reply['domainstatus'] === 'Active';
        $legacy = $active && !array_key_exists('paid', $reply) && !isset($reply['code']);
        $paid = ($reply['code'] ?? null) === 'Paid' && in_array($reply['paid'] ?? null, [1, '1'], true)
            && $this->positiveId($reply['orderid'] ?? null) && $this->positiveId($reply['invoiceid'] ?? null);
        if (!$id || (!$legacy && !$paid) || (!$active && $reply['domainstatus'] !== 'Pending')) {
            return $this->failure($this->invalidResponse($path));
        }

        return $this->confirmHost($rememberHost, $id, $active, $active ? null : '上游已付款，等待开通');
    }

    private function settled(array $host, array $identity, array $reply, Closure $rememberHost): array
    {
        $data = $reply['data'] ?? null;
        $id = $this->responseHostId($reply);
        if (!$id || !is_array($data) || array_key_exists('paid', $reply)) {
            return $this->failure($this->invalidResponse('/cart/settle'));
        }
        if (!array_key_exists('paid', $data) && !array_key_exists('host_status', $data)) {
            return $this->confirmHost($rememberHost, $id, false, $reply['msg'] ?? null);
        }
        $invoiceId = $this->positiveId($data['invoiceid'] ?? null);
        $state = $data['host_status'] ?? null;
        if (!$this->positiveId($data['orderid'] ?? null) || !in_array($state, ['Active', 'Pending'], true)) {
            return $this->failure($this->invalidResponse('/cart/settle'));
        }
        if ($invoiceId && in_array($data['paid'] ?? null, [1, '1'], true)) {
            return $this->confirmHost($rememberHost, $id, $state === 'Active');
        }
        if (in_array($data['paid'] ?? null, [0, '0'], true)) {
            if ($invoiceId && $state === 'Pending') {
                return $this->recoverInvoice($host, $identity, $invoiceId, $id, $rememberHost);
            }
            // Duplicate free orders have no invoice to mark Paid.
            if (in_array($data['invoiceid'] ?? null, [0, '0'], true) && is_scalar($data['amount'] ?? null)
                && preg_match('/^0+(?:\.0+)?$/D', (string) $data['amount'])) {
                return $this->confirmHost($rememberHost, $id, $state === 'Active');
            }
        }

        return $this->failure($this->invalidResponse('/cart/settle'));
    }

    private function cartItem(array $host, int $currencyId): array
    {
        $item = [
            'pid' => $host['upstream_pid'], 'billingcycle' => $host['billingcycle'], 'host' => $host['domain'],
            'password' => cmf_decrypt($host['password']), 'currencyid' => $currencyId, 'qty' => 1,
        ];
        $options = ThinkDbBridge::name('host_config_options')->alias('a')
            ->field('a.qty,b.option_type,b.upstream_id config_upstream,c.upstream_id')
            ->leftJoin('product_config_options b', 'a.configid=b.id')
            ->leftJoin('product_config_options_sub c', 'a.optionid=c.id')->where('a.relid', $host['id'])
            ->where('b.upstream_id', '>', 0)->where('c.upstream_id', '>', 0)->select()->toArray();
        foreach ($options as $option) {
            $item['configoption'][$option['config_upstream']] = judgeQuantity($option['option_type'])
                ? $option['qty'] : $option['upstream_id'];
        }
        $customFields = ThinkDbBridge::name('customfieldsvalues')->alias('a')->field('b.upstream_id,a.value')
            ->leftJoin('customfields b', 'a.fieldid=b.id')->where('a.relid', $host['id'])
            ->where('b.relid', $host['productid'])->select()->toArray();
        $item['customfield'] = array_column($customFields, 'value', 'upstream_id');

        return $item;
    }

    private function recoverInvoice(array $host, array $identity, int $invoiceId, int $remoteId, Closure $rememberHost): array
    {
        if ((int) $host['dcimid'] > 0 && (int) $host['dcimid'] !== $remoteId) {
            return $this->bindingChanged();
        }
        $status = $this->invoiceStatus($host, $invoiceId, $remoteId);
        if (!in_array($status, InvoiceBalance::PAYABLE_STATUSES, true)) {
            return $this->reconciled($status, $invoiceId, $remoteId, $rememberHost);
        }

        return $this->payInvoice($host, $identity, $invoiceId, $remoteId, $rememberHost, true);
    }

    private function invoiceStatus(array $host, int $invoiceId, int $remoteId): ?string
    {
        $result = $this->request($host, '/get_invoices_detail', ['id' => $invoiceId], 'GET');
        $detail = $result['data']['detail'] ?? null;
        $items = $result['data']['invoice_items'] ?? null;
        if ($result['status'] !== 200 || $this->positiveId($detail['id'] ?? null) !== $invoiceId
            || !is_string($detail['status'] ?? null) || !is_array($items)) {
            return null;
        }
        $hosts = [];
        foreach ($items as $item) {
            if (($item['type'] ?? null) === 'host') {
                $hosts[] = $this->positiveId($item['rel_id'] ?? null);
            }
        }

        return $hosts === [$remoteId] ? $detail['status'] : null;
    }

    private function payInvoice(array $host, array $identity, int $invoiceId, int $remoteId, Closure $rememberHost, bool $existing): array
    {
        if (!$rememberHost($remoteId, false) || !$this->stillPending($host, $remoteId)) {
            return $this->bindingChanged();
        }
        $balance = $this->request($host, '/apply_credit', $identity + [
            'invoiceid' => $invoiceId, 'use_credit' => 1, 'enough' => (int) $existing,
        ]);
        $partial = !$existing && $balance['status'] === 200 && !isset($balance['http_code']) && empty($balance['uncertain'])
            && !isset($balance['data']['PayStatus']) && ($balance['msg'] ?? null) === '使用余额成功'
            && $this->positiveId($balance['data']['invoiceid'] ?? null) === $invoiceId;
        if ($partial) {
            $status = $this->invoiceStatus($host, $invoiceId, $remoteId);
            if ($status !== 'Unpaid') {
                return $this->reconciled($status, $invoiceId, $remoteId, $rememberHost);
            }
        } elseif (!$this->insufficient($balance, $invoiceId)) {
            return $this->paymentResult($host, $balance, $invoiceId, $remoteId, $rememberHost);
        } elseif ($existing) {
            return $this->failure($balance);
        }

        if (!$this->stillPending($host, $remoteId)) {
            return $this->bindingChanged();
        }
        $limit = $this->request($host, '/apply_credit_limit', $identity + [
            'invoiceid' => $invoiceId, 'use_credit_limit' => 1, 'enough' => 0,
        ]);

        return $this->paymentResult($host, $limit, $invoiceId, $remoteId, $rememberHost, $partial);
    }

    private function stillPending(array $host, int $remoteId): bool
    {
        return DB::table('host')->where('id', $host['id'])->where('uid', $host['uid'])->where('orderid', $host['orderid'])
            ->where('productid', $host['productid'])->where('domainstatus', 'Pending')->where('dcimid', $remoteId)
            ->where(HostUpstreamBinding::snapshot($host))->exists();
    }

    private function insufficient(array $result, int $invoiceId): bool
    {
        $message = $result['msg'] ?? null;

        return in_array($result['status'], [200, 400], true) && !isset($result['http_code']) && empty($result['uncertain'])
            && !isset($result['data']['PayStatus']) && !isset($result['data']['processing'])
            && (!isset($result['data']['invoiceid']) || $this->positiveId($result['data']['invoiceid']) === $invoiceId)
            && is_string($message) && (in_array($message, ['余额不足', '当前余额小于等于0,不可使用余额'], true)
                || str_starts_with($message, '余额不足：账单需'));
    }

    private function paymentResult(array $host, array $reply, int $invoiceId, int $remoteId, Closure $rememberHost, bool $partial = false): array
    {
        if ($reply['status'] === 1001 && $this->responseHostId($reply) === $remoteId
            && !isset($reply['http_code']) && empty($reply['uncertain'])
            && in_array($reply['data']['paid'] ?? 1, [1, '1'], true) && ($reply['data']['PayStatus'] ?? 'Paid') === 'Paid'
            && (!isset($reply['data']['invoiceid']) || $this->positiveId($reply['data']['invoiceid']) === $invoiceId)) {
            return $this->confirmHost($rememberHost, $remoteId, false, $reply['msg'] ?? null);
        }
        // Even a business error can follow a committed debit. Only inspect the original invoice.
        $status = $this->invoiceStatus($host, $invoiceId, $remoteId);
        if ($partial && $status === 'Unpaid' && $reply['status'] === 400 && !isset($reply['http_code']) && empty($reply['uncertain'])
            && !isset($reply['data']['PayStatus']) && !isset($reply['data']['processing'])
            && in_array($reply['msg'] ?? null, ['支付失败:剩余信用额不足', '支付失败:系统不支持信用额支付'], true)
            && $this->positiveId($reply['data']['invoiceid'] ?? null) === $invoiceId && $this->stillPending($host, $remoteId)) {
            $release = $this->request($host, '/apply_credit', ['invoiceid' => $invoiceId, 'use_credit' => 0]);
            if ($release['status'] === 200) {
                return $this->failure($reply);
            }
        }

        return $this->reconciled($status, $invoiceId, $remoteId, $rememberHost);
    }

    private function reconciled(?string $status, int $invoiceId, int $remoteId, Closure $rememberHost): array
    {
        return $status === 'Paid'
            ? $this->confirmHost($rememberHost, $remoteId, false, '上游已付款，等待开通')
            : $this->review($invoiceId);
    }

    private function review(int $invoiceId): array
    {
        return ['status' => 400, 'msg' => "上游：请核对原账单 #{$invoiceId} 的付款和开通状态"];
    }

    private function confirmHost(Closure $rememberHost, int $id, bool $active, mixed $message = null): array
    {
        if (!$rememberHost($id, $active)) {
            return $this->bindingChanged();
        }

        return ['status' => 200, 'msg' => is_string($message) && $message !== '' ? $message : lang('MODULE_CREATE_SUCCESS')]
            + ($active ? [] : ['pending_finance_id' => $id]);
    }

    private function responseHostId(array $response): int
    {
        $data = $response['data'] ?? null;
        $ids = is_array($data) ? ($data['hostid'] ?? null) : null;

        return is_array($ids) && count($ids) === 1 ? $this->positiveId($ids[0] ?? null) : 0;
    }

    private function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }

    private function request(array $host, string $path, array $data = [], string $method = 'POST'): array
    {
        $result = zjmfCurl($host['zjmf_api_id'], $path, $data, 30, $method);
        $status = is_array($result) ? $this->positiveId($result['status'] ?? null) : 0;

        return $status ? ['status' => $status] + $result : $this->invalidResponse($path);
    }

    private function invalidResponse(string $path): array
    {
        return ['status' => 0, 'msg' => $path.' 返回无效'];
    }

    private function failure(array $result, string $fallback = '操作失败'): array
    {
        $message = $result['msg'] ?? null;

        return ['status' => 400, 'msg' => '上游：'.(is_string($message) && $message !== '' ? $message : $fallback)];
    }

    private function bindingChanged(): array
    {
        return ['status' => 400, 'msg' => '实例绑定或状态已变更'];
    }
}
