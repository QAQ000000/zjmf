<?php

namespace gateways\ali_pay\controller;

use app\home\controller\OrderController;
use think\Controller;
use gateways\ali_pay\AliPayPlugin;
use gateways\ali_pay\lib\AlipayTradeService;

class IndexController extends Controller
{

    /**
     * 异步回调
     */
    public function notifyHandle()
    {
        $class = new AliPayPlugin();
        $config = $class->config();

        if (!$this->matchesApplication($config, $_POST)
            || !in_array($_POST['trade_status'] ?? null, ['TRADE_SUCCESS', 'TRADE_FINISHED'], true)
            || !isset($_POST['out_trade_no'], $_POST['total_amount'])) {
            return 'fail';
        }

        $aop = app(AlipayTradeService::class, ['config' => $config]);
        if (!$aop->check($_POST)) {
            return 'fail';
        }

        $data = [
            'invoice_id' => $_POST['out_trade_no'],
            'trans_id' => $_POST['trade_no'],
            'currency' => $_POST['currency'] ?? 'CNY',
            'payment' => $class->info['name'],
            'amount_in' => $_POST['total_amount'],
            'paid_time' => $_POST['gmt_payment'] ?? '',
        ];

        return (new OrderController())->orderPayHandle($data) === true ? 'success' : 'fail';
    }

    /**
     * 同步回调
     */
    public function returnHandle()
    {
        $class = new AliPayPlugin();
        $config = $class->config();

        if (!$this->matchesApplication($config, $_GET)) {
            return '签名验证失败';
        }
        $aop = app(AlipayTradeService::class, ['config' => $config]);
        return $aop->check($_GET) ? redirect(config('return_url')) : '签名验证失败';
    }

    private function matchesApplication(mixed $config, array $notification): bool
    {
        $expected = is_array($config) ? ($config['app_id'] ?? '') : '';
        $appId = $notification['app_id'] ?? null;
        $tradeNo = $notification['trade_no'] ?? null;
        $signature = $notification['sign'] ?? null;
        return (is_string($expected) || is_int($expected)) && (string) $expected !== ''
            && is_string($appId) && hash_equals((string) $expected, $appId)
            && is_string($tradeNo) && $tradeNo !== ''
            && is_string($signature) && $signature !== '';
    }

    /**
     * 获取支付信息
     */
    public function getPayment($payCode)
    {
        $payment = $this->where("enabled=1 AND payCode='$payCode' AND isOnline=1")->find();
        $payConfig = json_decode($payment["payConfig"]);
        foreach ($payConfig as $key => $value) {
            $payment[$key] = $value;
        }
        return $payment;
    }

}