<?php

namespace app\common\job;

use App\Services\Notifications\HostPasswordRedaction;

class SendActivationMailDiy
{
	/**
	 * fire方法是消息队列默认调用的方法
	 * @param Job $job 当前的任务对象
	 * @param $data .发布任务时自定义的数据
	 */
	public function fire(\think\queue\Job $job, $data)
	{
		$emailObject = new \app\common\logic\Email();
		$data = json_decode($data, true);
		$relid = $data["relid"];
		$subject = $data["subject"];
		$type = $data["type"];
		$message = $data["message"];
		$attachments = $data["attachments"];
		$result = $emailObject->withHostPasswordRedaction(new HostPasswordRedaction(hideContent: true),
			static fn () => $emailObject->sendEmailDiy($relid, $subject, $message, $attachments, $type, false));
		$isJobDone = ($result["status"] ?? null) === "success";
		if ($isJobDone) {
			$job->delete();
			\think\facade\Log::info(date("Y-m-d H:i:s") . "任务执行成功,,已经删除!结果：" . $isJobDone);
		} else {
			\think\facade\Log::info(date("Y-m-d H:i:s") . "任务执行失败!");
			if ($job->attempts() > 3) {
				\think\facade\Log::info(date("Y-m-d H:i:s") . "删除任务!");
				$job->delete();
			} else {
				$job->release();
				\think\facade\Log::info(date("Y-m-d H:i:s") . "<info>重新执行!第" . $job->attempts() . "次重新执行!</info>\n");
			}
		}
	}
}