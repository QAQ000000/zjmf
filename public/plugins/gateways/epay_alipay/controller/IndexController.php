<?php

namespace gateways\epay_alipay\controller;

use App\Services\Logic\Currencies;
use App\Services\Logic\InvoiceBalance;
use app\admin\lib\Plugin;
use app\home\controller\OrderController;
use Illuminate\Support\Facades\Log;
use think\Controller;
use gateways\epay_alipay\EpayAlipayPlugin;
use gateways\epay_alipay\lib\EpayCore;

class IndexController extends Controller
{
    /**
     * 异步回调：网关只认 success 为入账成功，所以仅足额支付才回 success。
     */
    public function notifyHandle()
    {
        $class = new EpayAlipayPlugin();
        $epayNotify = new EpayCore($class->config());
        if ($epayNotify->verifyNotify() && ($_GET['trade_status'] ?? '') === 'TRADE_SUCCESS') {
            $data = $this->paymentData($class);
            if ($this->underpaid((int) $data['invoice_id'], (string) $data['amount_in'])) {
                Log::warning('易支付回调金额低于应付金额，已拒绝入账', [
                    'gateway' => $class->info['name'], 'invoice_id' => $data['invoice_id'],
                    'amount_in' => $data['amount_in'], 'trans_id' => $data['trans_id'],
                ]);
                return 'fail';
            }

            return (new OrderController())->orderPayHandle($data) === true ? 'success' : 'fail';
        }

        return 'fail';
    }

    /**
     * 同步回调：把客户带回账单页。入账以异步通知为准，这里的处理结果不代表支付失败。
     */
    public function returnHandle()
    {
        $class = new EpayAlipayPlugin();
        $epayNotify = new EpayCore($class->config());
        if (!$epayNotify->verifyReturn()) {
            return response('签名验证失败', 403);
        }
        if (($_GET['trade_status'] ?? '') === 'TRADE_SUCCESS') {
            $data = $this->paymentData($class);
            // 异步通知尚未到达时在这里补记；金额不足或账单已付款时结果不影响跳转。
            if (!$this->underpaid((int) $data['invoice_id'], (string) $data['amount_in'])) {
                (new OrderController())->orderPayHandle($data);
            }
        }

        return redirect($this->landingUrl($class, (int) ($_GET['out_trade_no'] ?? 0)));
    }

    private function paymentData(Plugin $class): array
    {
        return [
            'invoice_id' => $_GET['out_trade_no'] ?? '',
            'trans_id' => $_GET['trade_no'] ?? '',
            'currency' => 'CNY',
            'payment' => $class->info['name'],
            'amount_in' => $_GET['money'] ?? '',
            'paid_time' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 易支付没有分次付款的概念：低于尚需支付现金的金额只会变成账户余额，而网关已被告知成功。
     * 与 OrderController::orderPayHandle() 使用同一套应付规则，在任何入账之前拒绝。
     */
    private function underpaid(int $invoiceId, string $money): bool
    {
        $invoice = $invoiceId > 0 ? db('invoices')->where('id', $invoiceId)->where('delete_time', 0)->find() : null;
        $client = $invoice ? db('clients')->field('credit,currency')->where('id', $invoice['uid'])->find() : null;
        if (!$client) {
            return false;
        }
        $currency = (string) db('currencies')->where('id', $client['currency'])->value('code');
        $conversion = app(Currencies::class)->gatewayConversion($money, 'CNY', $currency);
        if ($conversion === null) {
            return false;
        }
        $remaining = app(InvoiceBalance::class)->unpaidAmount($invoice);
        $selectedCredit = bcsub((string) $invoice['subtotal'], (string) $invoice['total'], 2);
        $pendingCredit = max('0.00', bcsub($selectedCredit, (string) $invoice['credit'], 2));
        $walletCredit = min($pendingCredit, $remaining, max('0.00', (string) $client['credit']));

        return bccomp((string) $conversion['amount'], bcsub($remaining, $walletCredit, 2), 2) < 0;
    }

    /** 支付后的落脚点：插件配置的 return_url，否则账单详情页，再退回账单列表。 */
    private function landingUrl(Plugin $class, int $invoiceId): string
    {
        $config = $class->config();
        $configured = is_array($config) ? trim((string) ($config['return_url'] ?? '')) : '';
        if (preg_match('/\Ahttps?:\/\/[^\s\/?#][^\s]*\z/i', $configured) === 1) {
            return $configured;
        }
        $found = $invoiceId > 0 && db('invoices')->where('id', $invoiceId)->where('delete_time', 0)->find();
        $domain = rtrim((string) configuration('domain'), '/');

        return $domain.'/'.($found ? 'viewbilling?id='.$invoiceId : 'invoicelist');
    }
}
