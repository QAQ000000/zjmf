<?php

namespace gateways\wx_pay\controller;

use app\home\controller\OrderController;
use think\Controller;
use gateways\wx_pay\WxPayPlugin;
use gateways\wx_pay\lib\PaymentService;
use gateways\wx_pay\lib\JsApiTool;

class IndexController extends Controller
{

    /**
     * 微信JSAPI支付
     */
    public function jsapipay()
    {
        $orderid = input('orderid');
        if(!$orderid) return $this->showerrmsg('no orderid');
        $param = cache('wxjspay_'.$orderid);
        if(!$param) return $this->showerrmsg('订单不存在或已超时');

        $class = new WxPayPlugin();
        $config = $class->config();
        if ($config === null || $config['appsecret'] === '') {
            return $this->showerrmsg(WxPayPlugin::CONFIG_ERROR);
        }

        try{
			$tools = new JsApiTool($config['appid'], $config['appsecret']);
			$openid = $tools->GetOpenid();
		}catch(\Exception $e){
            return $this->showerrmsg($e->getMessage());
		}

        $domain = configuration('domain');

        $out_trade_no = date('Ymd').$param['out_trade_no'];

        $params = [
            'body' => $param['product_name'],
            'out_trade_no' => $out_trade_no,
            'total_fee' => strval($param['total_fee']*100),
            'spbill_create_ip' => get_client_ip(),
            'notify_url' => $domain . '/gateway/wx_pay/index/notifyHandle',
            'openid' => $openid,
        ];
        $client = new PaymentService($config);
        try{
            $result = $client->jsapiPay($params);
        }catch(\Exception $e){
            return $this->showerrmsg('微信支付下单失败:'.$e->getMessage());
        }

        return view()->file(public_path('plugins/gateways/wx_pay/template/jsapipay.blade.php'), [
            'company_name' => configuration('company_name'),
            'jsapidata' => $result,
        ])->render();
    }

    private function showerrmsg($msg){
        return view()->file(public_path('plugins/gateways/wx_pay/template/errmsg.blade.php'), [
            'company_name' => configuration('company_name'),
            'msg' => $msg,
        ])->render();
    }

    /**
     * 异步回调
     */
    public function notifyHandle()
    {
        try {
            $class = new WxPayPlugin();
            $config = $class->config();
            if (!is_array($config)) {
                return $this->unconfiguredNotifyResponse();
            }
            $client = app(PaymentService::class, ['config' => $config]);
        } catch (\Throwable $e) {
            report($e);
            return $this->unconfiguredNotifyResponse();
        }
        try {
            $result = $client->notify();
            $invoiceId = substr($result['out_trade_no'], 8);
            $data = [
                'invoice_id' => $invoiceId,
                'trans_id' => $result['transaction_id'],
                'currency' => $result['fee_type'] ?? 'CNY',
                'payment' => $class->info['name'],
                'amount_in' => $result['total_fee'] / 100,
                'paid_time' => $result['time_end'],
            ];
            $booked = (new OrderController())->orderPayHandle($data) === true;
        } catch (\Throwable $e) {
            report($e);
            $booked = false;
        }

        if ($booked) {
            try {
                cache()->forget('wxjspay_'.$invoiceId);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $client->replyNotify($booked, $booked ? '' : 'PAYMENT_NOT_RECORDED');
    }

    private function unconfiguredNotifyResponse()
    {
        return response('<xml><return_code><![CDATA[FAIL]]></return_code><return_msg><![CDATA[PAYMENT_NOT_RECORDED]]></return_msg></xml>', 200, [
            'Content-Type' => 'application/xml',
        ]);
    }

    /**
     * 同步回调
     */
    public function returnHandle()
    {
        return redirect(config('return_url'));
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