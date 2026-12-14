<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ClientInvoicePartialRefundViewTest extends TestCase
{
    public static function invoiceStates(): array
    {
        return [
            'partial refund remains paid' => ['Paid', ['partially_refunded' => true, 'refunded_amount' => '12.34'], '部分退款 €12.34 EUR'],
            'legacy paid response' => ['Paid', [], null],
            'fully refunded' => ['Refunded', ['partially_refunded' => false, 'refunded_amount' => '30.00'], null],
            'unpaid' => ['Unpaid', ['partially_refunded' => false, 'refunded_amount' => '0.00'], null],
        ];
    }

    #[DataProvider('invoiceStates')]
    public function test_client_bill_views_keep_invoice_status_and_payment_controls(string $status, array $refund, ?string $label): void
    {
        $themePath = 'themes/clientarea/QRuser';
        View::addNamespace('theme', resource_path('views/'.$themePath));
        $_LANG = [];
        require public_path('language/chinese.php');
        $statusLabel = $_LANG[strtolower($status)];
        $currency = ['prefix' => '€', 'suffix' => ' EUR'];
        $invoice = [
            'id' => 18,
            'subtotal' => '30.00',
            'status' => $status,
            'status_zh' => ['name' => $statusLabel],
        ] + $refund;
        $shared = ['Lang' => $_LANG, 'themeAssetRoot' => '/'.$themePath];
        $list = view('theme::billing', $shared + ['Billing' => [$invoice], 'Currency' => $currency, 'Limit' => 20])->render();
        $detail = view('theme::viewbilling', $shared + [
            'ViewBilling' => ['detail' => $invoice, 'currency' => $currency],
            'Pay' => ['invoiceid' => 18, 'total' => '30.00'],
        ])->render();

        $this->assertStringContainsString('status-'.strtolower($status), $list);
        $this->assertStringContainsString('>'.$statusLabel.'</', $list);
        $this->assertStringContainsString('>'.$statusLabel.'</', $detail);
        $this->assertStringContainsString('€30.00 EUR', $detail);
        $this->assertSame($status === 'Unpaid', str_contains($list, 'href="javascript: payamount(18);"'));
        $this->assertSame($status === 'Unpaid', str_contains($detail, '<p class="mb-0"><button class="btn btn-primary btnWidth" id="payamount"'));
        foreach ([$list, $detail] as $html) {
            if ($label !== null) {
                $this->assertStringContainsString($label, $html);
            } else {
                $this->assertStringNotContainsString($_LANG['invoice_partially_refunded'], $html);
            }
        }
    }
}
