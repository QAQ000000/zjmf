<?php

namespace app\queue\job;

class SendSms extends \app\queue\common\JobCommon
{
	const QUEUE_NAME = "sendSms";
	public function fire(\think\queue\Job $job, $data)
	{
		// Let the worker retain the payload, queue and attempt count on failure.
		$this->handle($data);
		$job->delete();
	}
	/**
	 * 逻辑处理
	 * @param $data
	 */
	public function handle($data)
	{
		parent::handle($data);
		$sms = app(\App\Services\Logic\Sms::class);
		list($type, $phone, $param, $sync, $uid, $delay_time, $is_market) = [$data["type"], $data["phone"] ?? "", $data["param"] ?? "", $data["sync"] ?? "false", $data["uid"] ?? "", $data["delay_time"] ?? 0, $data["is_market"] ?? false];
		if (isset($data["msgid"])) {
			return $sms->sendSmsForMarerkingFinal($phone, $data["msgid"], $param, $sync, $uid, $delay_time, $is_market);
		}
		$result = $sms->sendSmsFinal($type, $phone, $param, $sync, $uid, $delay_time, $is_market);
		if (!empty($data["retry_on_delivery_failure"]) && is_array($result) && isset($result["data"]) && (int) $result["status"] !== 200) {
			throw new \RuntimeException("The SMS provider rejected the login notification.");
		}
		return $result;
	}
	public function delaty(&$data)
	{
		$data["delaty"] = isset($data["delaty"]) ? $data["delaty"] + 1 : 1;
	}
}
