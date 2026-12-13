<?php

namespace App\Services\Logic;

final class InvoiceFulfillmentBusy extends \RuntimeException
{
    public const REFUND_RESPONSE = ['status' => 409, 'msg' => '账单处理中，请稍后重试'];
}
