<?php

// Installed only into an owned scratch application's gateways directory.
namespace gateways\e2e_checkout {
    final class E2eCheckoutPlugin
    {
        public function E2eCheckoutHandle(array $data): array
        {
            $root = (string) getenv('ZJMF_E2E_ROOT');
            if (!str_starts_with($root, '/tmp/zjmf-e2e-') || !is_file($root.'/.e2e-owned.json')) throw new \RuntimeException('Isolated E2E gateway only');
            $query = ['invoice' => (int) $data['out_trade_no'], 'amount' => (string) $data['total_fee'], 'reference' => 'e2e-checkout-'.$data['out_trade_no']];
            $query['signature'] = hash_hmac('sha256', implode('|', $query), (string) file_get_contents($root.'/.e2e-gateway-key'));
            $html = '<form method="get" action="/gateway/e2e_checkout/index/returnHandle" id="e2e-gateway">';
            foreach ($query as $name => $value) $html .= '<input type="hidden" name="'.htmlspecialchars($name).'" value="'.htmlspecialchars((string) $value).'">';
            $html .= '<button type="submit">模拟网关确认付款</button></form>';
            return ['type' => 'html', 'data' => $html];
        }
    }
}
namespace gateways\e2e_checkout\controller {
    final class IndexController extends \think\Controller
    {
        public function returnHandle()
        {
            $data = ['invoice' => (int) request()->input('invoice'), 'amount' => (string) request()->input('amount'), 'reference' => (string) request()->input('reference')];
            $root = (string) getenv('ZJMF_E2E_ROOT');
            if (!str_starts_with($root, '/tmp/zjmf-e2e-') || !is_file($root.'/.e2e-owned.json')) abort(404);
            $signature = hash_hmac('sha256', implode('|', $data), (string) file_get_contents($root.'/.e2e-gateway-key'));
            abort_unless(hash_equals($signature, (string) request()->input('signature')), 403);
            $paid = check_pay(['invoice_id' => $data['invoice'], 'amount_in' => $data['amount'], 'payment' => 'E2eCheckout',
                'currency' => 'CNY', 'trans_id' => $data['reference'], 'paid_time' => date('Y-m-d H:i:s')]);
            abort_unless($paid, 422);
            return redirect('/viewbilling?id='.$data['invoice']);
        }
    }
}
