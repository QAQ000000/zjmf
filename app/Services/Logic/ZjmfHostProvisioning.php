<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Closure;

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
        $clear = $this->request($host, '/cart/clear', $identity);
        if ($activeHostId = $this->activeHostId($clear)) {
            return $this->confirmHost($rememberHost, $activeHostId, true);
        }
        $remoteHostId = $this->positiveId($clear['hostid'] ?? null);
        if ($clear['status'] !== 200) {
            return $this->failure($clear);
        }

        $invoiceId = $this->positiveId($clear['invoiceid'] ?? null);
        if ((!empty($clear['hostid']) && !$remoteHostId) || (!$invoiceId && (!empty($clear['invoiceid']) || $remoteHostId))) {
            return $this->failure($this->invalidResponse('/cart/clear'));
        }
        if ($invoiceId) {
            if ($remoteHostId && !$rememberHost($remoteHostId, false)) {
                return $this->bindingChanged();
            }
            $payment = $this->payWithBalance($host, $identity, $invoiceId, 1);

            return $payment['status'] === 1001
                ? $this->confirmPayment($payment, $rememberHost, '/apply_credit')
                : $this->failure($payment, '余额支付未完成');
        }
        $userInfo = $user['user'] ?? null;
        $currencyId = is_array($userInfo) ? $this->positiveId($userInfo['currency'] ?? null) : 0;
        if (!$currencyId) {
            return $this->failure($this->invalidResponse('/user_info'));
        }

        $cart = $this->cartItem($host, $currencyId) + $identity;
        $added = $this->request($host, '/cart/add_to_shop', $cart);
        if ($added['status'] !== 200) {
            return $this->failure($added);
        }

        $cart['configoptions'] = $cart['configoption'] ?? [];
        unset($cart['configoption']);
        $checkout = $identity + ['cart_data' => $cart];
        if ((int) ThinkDbBridge::name('zjmf_finance_api')->where('id', $host['zjmf_api_id'])->value('is_resource') === 1) {
            $checkout['agent_client'] = 1;
        }
        $settled = $this->request($host, '/cart/settle', $checkout);
        if ($activeHostId = $this->activeHostId($settled)) {
            return $this->confirmHost($rememberHost, $activeHostId, true);
        }
        if ($settled['status'] === 1001) {
            return $this->confirmPayment($settled, $rememberHost, '/cart/settle');
        }
        if ($settled['status'] !== 200) {
            return $this->failure($settled);
        }

        $data = $settled['data'] ?? null;
        $invoiceId = is_array($data) ? $this->positiveId($data['invoiceid'] ?? null) : 0;
        $remoteHostId = $this->responseHostId($settled);
        if (!$invoiceId || (!empty($data['hostid']) && !$remoteHostId)) {
            return $this->failure($this->invalidResponse('/cart/settle'));
        }
        if ($remoteHostId && !$rememberHost($remoteHostId, false)) {
            return $this->bindingChanged();
        }

        return $this->payNewInvoice($host, $identity, $invoiceId, $rememberHost);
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

    private function payNewInvoice(array $host, array $identity, int $invoiceId, Closure $rememberHost): array
    {
        $balance = $this->payWithBalance($host, $identity, $invoiceId, 0);
        if ($balance['status'] === 1001) {
            return $this->confirmPayment($balance, $rememberHost, '/apply_credit');
        }
        if ($balance['status'] === 0) {
            return $this->failure($balance);
        }

        $limit = $this->request($host, '/apply_credit_limit', $identity + [
            'invoiceid' => $invoiceId, 'use_credit_limit' => 1, 'enough' => 0,
        ]);
        if ($limit['status'] === 1001) {
            return $this->confirmPayment($limit, $rememberHost, '/apply_credit_limit');
        }
        if ($limit['status'] !== 0) {
            $release = ['invoiceid' => $invoiceId, 'use_credit' => 0];
            if ($this->request($host, '/apply_credit', $release)['status'] !== 200) {
                $this->request($host, '/apply_credit', $release);
            }
        }

        return $this->failure($limit, '授信支付未完成');
    }

    private function payWithBalance(array $host, array $identity, int $invoiceId, int $enough): array
    {
        return $this->request($host, '/apply_credit', $identity + [
            'invoiceid' => $invoiceId, 'use_credit' => 1, 'enough' => $enough,
        ]);
    }

    private function confirmPayment(array $result, Closure $rememberHost, string $path): array
    {
        $id = $this->responseHostId($result);

        return $id
            ? $this->confirmHost($rememberHost, $id, false, $result['msg'] ?? null)
            : $this->failure($this->invalidResponse($path));
    }

    private function confirmHost(Closure $rememberHost, int $id, bool $active, mixed $message = null): array
    {
        if (!$rememberHost($id, $active)) {
            return $this->bindingChanged();
        }

        return ['status' => 200, 'msg' => is_string($message) ? $message : lang('MODULE_CREATE_SUCCESS')];
    }

    private function responseHostId(array $response): int
    {
        $data = $response['data'] ?? null;
        $ids = is_array($data) ? ($data['hostid'] ?? null) : null;

        return is_array($ids) ? $this->positiveId($ids[0] ?? null) : 0;
    }

    private function activeHostId(array $response): int
    {
        return $response['status'] === 400 && ($response['domainstatus'] ?? null) === 'Active'
            ? $this->positiveId($response['hostid'] ?? null)
            : 0;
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
