<?php

namespace app\common\job;

use App\Services\Notifications\HostPasswordRedaction;

/**
 * 营销信息队列任务处理
 * Class SendActivationMarketing
 * @package app\common\job
 */
class SendActivationMarketing
{
	/**
	 * fire方法是消息队列默认调用的方法
	 * @param Job $job 当前的任务对象
	 * @param $data .发布任务时自定义的数据
	 */
	public function fire(\think\queue\Job $job, $data)
	{
		$data = json_decode($data, true);
		$queue_type = $data["queue_type"];
		$queue_name = "";
		switch ($queue_type) {
			case "email_queue":
				$queue_name = "邮件队列";
				$emailObject = app(\App\Services\Logic\Email::class);
				$relid = $data["relid"];
				$subject = $data["subject"];
				$type = $data["type"];
				$message = $data["message"];
				$attachments = $data["attachments"];
				$result = $emailObject->withHostPasswordRedaction(new HostPasswordRedaction(hideContent: true),
					static fn () => $emailObject->sendEmailDiy($relid, $subject, $message, $attachments, $type, false));
				$isJobDone = ($result["status"] ?? null) === "success";
				break;
			case "system_queue":
				$queue_name = "站内信队列";
				$systemMessageObject = new \app\common\logic\SystemMessage();
				$client_ids = $data["client_ids"];
				$info = $data["info"];
				$isJobDone = $systemMessageObject->sendAction($client_ids, $info, false);
				break;
			case "sms_queue":
				$queue_name = "短信队列";
				$phone = $data["phone"];
				$msgid = $data["msgid"];
				$uid = $data["uid"];
				$isMarket = !empty($data["is_market"]);
				unset($data["phone"], $data["is_market"]);
				$class = app(\App\Services\Logic\Sms::class);
				$result = $class->sendSmsForMarerkingFinal($phone, $msgid, $data, false, $uid, 0, $isMarket);
				$isJobDone = is_array($result) && ($result["status"] ?? null) == 200;
				break;
			default:
				break;
		}
		if ($isJobDone) {
			$job->delete();
			\think\facade\Log::info(date("Y-m-d H:i:s") . $queue_name . "任务执行成功,已经删除!结果：" . $isJobDone);
		} else {
			\think\facade\Log::info(date("Y-m-d H:i:s") . $queue_name . "任务执行失败!");
			if ($job->attempts() > 3) {
				\think\facade\Log::info(date("Y-m-d H:i:s") . $queue_name . "删除任务!");
				$job->delete();
			} else {
				$job->release();
				\think\facade\Log::info(date("Y-m-d H:i:s") . $queue_name . "<info>重新执行!第" . $job->attempts() . "次重新执行!</info>\n");
			}
		}
	}
}