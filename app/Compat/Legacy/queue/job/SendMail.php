<?php

namespace app\queue\job;

class SendMail extends \app\queue\common\JobCommon
{
	const QUEUE_NAME = "sendMail";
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
		$email = app(\App\Services\Logic\Email::class);
		list($relid, $name, $type, $admin, $cc, $bcc, $msg, $attachments, $adminid, $ip) = [$data["relid"] ?? "", $data["name"] ?? "", $data["type"] ?? "", $data["admin"] ?? "", $data["cc"] ?? "", $data["bcc"] ?? "", $data["message"] ?? "", $data["attachments"] ?? "", $data["adminid"] ?? "", $data["ip"] ?? ""];
		return $email->sendEmailBaseFinal($relid, $name, $type, true, $admin, $cc, $bcc, $msg, $attachments, $adminid, $ip);
	}
	public function delaty(&$data)
	{
		$data["delaty"] = isset($data["delaty"]) ? $data["delaty"] + 1 : 1;
	}
}
