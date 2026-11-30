<?php

namespace App\Services\Client;

use App\Support\ClientRequestRecord;
use Illuminate\Support\Facades\DB;

/** Private financial projection; independent of online gateway availability. */
final class InvoiceCreditSummary
{
    public function forClient(int $uid): array
    {
        $client = ClientRequestRecord::read($uid) ?? [];
        $enabled = configuration('credit_limit') == 1 && configuration('shd_credit_limit')
            && (int) ($client['is_open_credit_limit'] ?? 0) === 1;
        if (! $enabled) {
            return ['is_open_credit_limit' => 0, 'credit_limit_balance' => '0.00'];
        }
        // Match the mature payment summary: pending credit bills and unsettled paid invoices consume the limit.
        $settled = DB::table('invoices')->where('uid', $uid)->where('is_delete', 0)->where('status', 'Paid')
            ->where('use_credit_limit', 1)->where('invoice_id', 0)->sum('total');
        $unpaid = DB::table('invoices')->where('uid', $uid)->where('is_delete', 0)->where('type', 'credit_limit')
            ->where('status', 'Unpaid')->sum('total');

        return ['is_open_credit_limit' => 1, 'credit_limit_balance' => number_format(
            max(0, (float) ($client['credit_limit'] ?? 0) - (float) $settled - (float) $unpaid), 2, '.', '')];
    }
}
