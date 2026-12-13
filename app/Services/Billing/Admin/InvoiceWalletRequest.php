<?php

namespace App\Services\Billing\Admin;

use Illuminate\Support\Facades\DB;

final class InvoiceWalletRequest
{
    public static function parse(mixed $id): ?string
    {
        return is_string($id) && ($id === '' || preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $id))
            ? strtolower($id) : null;
    }

    public static function replay(int $invoiceId, int $uid, string $requestId, string $amount): bool
    {
        if ($requestId === '') {
            return false;
        }
        $previous = DB::table('credit')->where('relid', $invoiceId)->where('wallet_request_id', $requestId)
            ->lockForUpdate()->first(['uid', 'amount']);
        if ($previous === null) {
            return false;
        }
        if ((int) $previous->uid !== $uid || bccomp((string) $previous->amount, $amount, 2) !== 0) {
            throw new \DomainException('请求编号已用于其他余额操作');
        }
        return true;
    }
}
