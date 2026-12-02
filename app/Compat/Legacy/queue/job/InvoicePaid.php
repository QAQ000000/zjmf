<?php

namespace app\queue\job;

use App\Services\Logic\PaidInvoiceDispatches;

class InvoicePaid extends \app\queue\common\JobCommon
{
	const QUEUE_NAME = "invoicePaid";
	public function fire(\think\queue\Job $job, $data)
	{
		$this->handle($data);
		$job->delete();
	}
	/**
	 * 逻辑处理
	 * @param $data
	 */
	public function handle($data)
	{
		app(PaidInvoiceDispatches::class)->fulfillLegacy($data);
	}
}
