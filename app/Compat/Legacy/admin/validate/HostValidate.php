<?php

namespace app\admin\validate;

class HostValidate extends \think\Validate
{
	protected $rule = ["hostid" => "require|number", "oldproductid" => "require|number", "productid" => "require|number", "regdate" => "require|number", "firstpaymentamount" => "require|money", "serverid" => "number", "amount" => "require|money", "oldnextduedate" => "require|number", "nextduedate" => "require|number", "termination_date" => "number", "billingcycle" => "require|in:free,onetime,hour,day,ontrial,monthly,quarterly,semiannually,annually,biennially,triennially,fourly,fively,sixly,sevenly,eightly,ninely,tenly", "payment" => "require", "domainstatus" => "require|in:Pending,Active,Completed,Suspended,Terminated,Cancelled,Fraud", "promoid" => "number", "dedicatedip" => "ip", "dcimid" => "number", "custom" => "array", "initiative_renew" => "in:0,1", "overidesuspenduntil" => "number", "overideautosuspend" => "in:0,1", "auto_terminate_end_cycle" => "in:1,0", "configoption" => "array", "customfield" => "array"];
	protected $message = ["hostid.require" => "主机id不能为空", "hostid.number" => "主机id必须为数字", "regdate.require" => "开通时间不能为空", "firstpaymentamount.money" => "首付金额错误", "amount.money" => "续费金额错误", "oldnextduedate.require" => "到期时间不能为空", "oldnextduedate.number" => "到期时间需要为时间戳", "nextduedate.require" => "到期时间不能为空", "nextduedate.number" => "到期时间需要为时间戳", "termination_date.number" => "终止日期错误", "billingcycle.require" => "付款周期必填", "billingcycle.in" => "付款周期错误", "payment.require" => "支付方式不能为空", "domainstatus.require" => "主机状态不能为空", "domainstatus.in" => "主机状态错误", "promoid.number" => "优惠码错误", "dedicatedip.ip" => "独立ip格式错误"];
	public function ip(mixed $value): bool
	{
		return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false;
	}

	public function money(mixed $value): bool
	{
		return !is_bool($value) && is_scalar($value) && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $value) === 1;
	}

	public function normalize(array $input, array $host): array
	{
		foreach (['oldproductid', 'oldnextduedate', 'serverid', 'dcimid'] as $field) {
			if (($input[$field] ?? '') === '') {
				unset($input[$field]);
			}
		}
		if (empty($host['dcimid']) && in_array($input['dcimid'] ?? '', ['无', '否', 'No'], true)) {
			$input['dcimid'] = 0;
		}
		foreach (['termination_date', 'overidesuspenduntil', 'promoid', 'port'] as $field) {
			if (($input[$field] ?? '') === '') {
				$input[$field] = 0;
			}
		}
		// The admin date picker posts milliseconds, while API callers use seconds.
		foreach (['regdate', 'nextduedate', 'termination_date', 'overidesuspenduntil'] as $field) {
			if (is_scalar($input[$field] ?? null) && preg_match('/^\d{13}$/D', (string) $input[$field])) {
				$input[$field] = intdiv((int) $input[$field], 1000);
			}
		}
		$input += [
			'oldproductid' => $host['productid'], 'productid' => $host['productid'],
			'oldnextduedate' => $host['nextduedate'] ?? 0, 'configoption' => [], 'custom' => [],
			'domain' => $host['domain'] ?? '', 'serverid' => $host['serverid'] ?? 0, 'dcimid' => $host['dcimid'] ?? 0,
			'auto_terminate_end_cycle' => $host['auto_terminate_end_cycle'] ?? 0,
		];
		foreach (['auto_terminate_end_cycle', 'initiative_renew', 'overideautosuspend'] as $field) {
			$input[$field] = match ($input[$field] ?? 0) {
				'true', true => 1,
				'false', false => 0,
				default => $input[$field],
			};
		}
		return $input;
	}
}