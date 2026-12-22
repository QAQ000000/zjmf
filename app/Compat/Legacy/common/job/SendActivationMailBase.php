<?php

namespace app\common\job;

class SendActivationMailBase
{
	/**
	 * fire方法是消息队列默认调用的方法
	 * @param Job $job 当前的任务对象
	 * @param $data .发布任务时自定义的数据
	 */
	public function fire(\think\queue\Job $job, $data)
	{
		$emailObject = new \app\common\logic\Email();
		$relid = $data["relid"];
		$subject = $data["subject"];
		$type = $data["type"];
		$cc = $data["cc"];
		$bcc = $data["bcc"];
		$message = $data["message"];
		$attachments = $data["attachments"];
		// Deliver here. Requeueing with the old positional signature placed the body in the CC field.
		$result = $emailObject->sendEmailBaseFinal($relid, $subject, $type, true, false, $cc, $bcc, $message, $attachments);
		if (($result["status"] ?? null) === "success" || $job->attempts() > 3) {
			$job->delete();
		} else {
			$job->release();
		}
	}
}