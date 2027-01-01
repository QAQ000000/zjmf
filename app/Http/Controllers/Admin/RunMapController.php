<?php

namespace App\Http\Controllers\Admin;

use App\Services\Billing\Core\CreditSuspension;
use App\Services\Cron\CreditEnforcement;
use App\Services\Renewals\UpstreamRenewalRetry;
use App\Services\Renewals\RenewalSuspension;

/**
 * @title 任务队列API支持
 * @description 接口说明:提供任务队列API
 */
class RunMapController extends AdminBaseController
{
	protected $CRON_TYPE_DATE = [["type" => 1, "name" => "自动暂停", "is_show" => 1, "show_fail" => 1, "keywords" => "产品到期暂停"], ["type" => 2, "name" => "未实名暂停", "is_show" => 1, "show_fail" => 1, "keywords" => "未实名客户产品暂停"], ["type" => 3, "name" => "信用额产品暂停", "is_show" => 1, "show_fail" => 1, "keywords" => "信用额账单未支付"], ["type" => 4, "name" => "自动删除", "is_show" => 1, "show_fail" => 1, "keywords" => "产品到期删除"], ["type" => 5, "name" => "停用产品删除", "is_show" => 0, "show_fail" => 1, "keywords" => "停用产品删除"], ["type" => 6, "name" => "删除订单", "is_show" => 1, "show_fail" => 0, "keywords" => ""], ["type" => 7, "name" => "DCIM流量重置", "is_show" => 1, "show_fail" => 1, "keywords" => "DCIM流量"], ["type" => 8, "name" => "魔方云流量重置", "is_show" => 1, "show_fail" => 1, "keywords" => "魔方云流量"], ["type" => 9, "name" => "关闭工单", "is_show" => 1, "show_fail" => 0, "keywords" => ""], ["type" => 10, "name" => "信用额账单提醒", "is_show" => 1, "show_fail" => 0, "keywords" => ""], ["type" => 11, "name" => "信用额还款提醒", "is_show" => 1, "show_fail" => 0, "keywords" => ""], ["type" => 12, "name" => "账单提醒", "is_show" => 1, "show_fail" => 0, "keywords" => ""], ["type" => 13, "name" => "生成账单", "is_show" => 1, "show_fail" => 0, "keywords" => ""]];
	/**
	 * @title 任务队列列表
	 * @description 接口说明: 任务队列列表
	 * @url /admin/run_map/list
	 * @method GET
	 * @param .name:keywords type:string require:0 default: other: desc:搜索关键字
	 * @param .name:query[user] type:string require:0 default: other: desc:用户名关键字
	 * @param .name:query[from_type] type:int require:0 default: other: desc:来源类型 （100定时任务、200手动任务、300异步触发【订单】、400对接上游、500下游发起）
	 * @param .name:query[status] type:int require:0 default: other: desc:状态 （1成功、0失败）
	 * @param .name:query[active_type] type:int require:0 default: other: desc:来源类型 （1开通、2暂停、3解除暂停、4删除、5续费、6升降级）
	 * @param .name:status type:int require:0 default: other: desc:执行状态
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param .name:orderby type:string  require:0  default:create_time other: desc:排序字段
	 * @param .name:sorting type:string  require:0  default:desc other: desc:desc/asc，倒叙/顺序
	 * @param .name:supplier_id type:int require:0 default:1 other: desc:供应商ID
	 */
	public function runMapList(\think\Request $request)
	{
		$param = $request->param();
		$keywords = isset($param["keywords"]) ? trim($param["keywords"]) : "";
		$where_data = isset($param["query"]) ? (array) $param["query"] : [];
		$page = isset($param["page"]) ? intval($param["page"]) : config("page");
		$limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
		$supplier_id = isset($param["supplier_id"]) ? \intval($param["supplier_id"]) : 0;
		$orderby = strval($param["orderby"] ?? "") ? strval($param["orderby"]) : "r.create_time";
		$sorting = $param["sorting"] ?? "DESC";
		$where_data["keywords"] = $keywords;
		$model_run_map = new \app\admin\model\RunMapModel();
		if (empty($supplier_id)) {
			$res_data = $model_run_map->getAllPage($where_data, $page, $limit, $orderby, $sorting);
		} else {
			$res_data = $model_run_map->getAllPage($where_data, $page, $limit, $orderby, $sorting, $supplier_id);
		}
		$res_data["list"] = app(UpstreamRenewalRetry::class)->withStates($res_data["list"]);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $res_data]);
	}
	/**
	 * @title 失败队列任务进行重发
	 * @description 接口说明: 任务队列列表
	 * @url /admin/run_map/repeat_task
	 * @method POST
	 * @param .name:id type:in require:0 default: other: desc:重发的请求任务id
	 * @other active_type 1开通、2暂停、3解除暂停、4删除、5续费、6升降级、7DCIM流量重置、8魔方云流量重置
	 */
	public function repeatTask(\think\Request $request)
	{
		$param = $request->param();
		$ID = $param["rm_id"] ?? null;
		if (empty($ID)) {
			return jsonrule(["status" => 400, "msg" => "未找到有效记录", "data" => []]);
		}
		$model_run_map = new \app\admin\model\RunMapModel();
		$res_data = $model_run_map->getOne("id", $ID);
		if (empty($res_data) || $res_data["status"] == 1) {
			return jsonrule(["status" => 400, "msg" => "未找到有效记录", "data" => []]);
		}
		$active_type_param = json_decode((string) $res_data["active_type_param"], true);
		if (!is_array($active_type_param) || !$active_type_param) {
			return jsonrule(["status" => 400, "msg" => "任务参数无效", "data" => []]);
		}
		$checkoutOrderId = \App\Services\Logic\CheckoutHostCreation::orderId($active_type_param);
		if ($checkoutOrderId > 0 && (int) $res_data["active_type"] === 1) {
			if (!is_string($active_type_param[1] ?? null)) {
				return jsonrule(["status" => 400, "msg" => "任务参数无效", "data" => []]);
			}
			$host = new \app\common\logic\Host();
			$host->is_admin = true;
			$result = $host->createForCheckout((int) $res_data["host_id"], $active_type_param[1], $checkoutOrderId);
			return jsonrule(["status" => $result["status"] === 200 ? 200 : 400, "msg" => $result["msg"], "data" => []]);
		}
		if (UpstreamRenewalRetry::supports($res_data)) {
			return jsonrule(app(UpstreamRenewalRetry::class)->enqueue($res_data));
		}
		if (in_array((int) $res_data["active_type"], [5, 6], true)) {
			$result = app(\App\Services\Logic\RunMapRetry::class)->retry($res_data, $active_type_param);
			if ($result["status"] == 200) {
				$model_run_map->editStatus($ID, 1);
			}
			return jsonrule(["status" => $result["status"] == 200 ? 200 : 400, "msg" => $result["msg"], "data" => []]);
		}
		$result = $this->repeatLegacyTask($res_data, $active_type_param);
		if ((int) $res_data['active_type'] === 1 && !empty($result['pending'])) {
			\Illuminate\Support\Facades\DB::table('run_maping')->where('id', $ID)->where('status', 0)
				->where('description', $res_data['description'])->update([
					'status' => 1, 'last_execute_time' => time(),
					'description' => "开通 Host ID:{$res_data['host_id']}，{$result['msg']}",
				]);
			return jsonrule(['status' => 200, 'msg' => $result['msg'], 'data' => ['pending' => true]]);
		}
		if ($result['status'] === 202 && !empty($result['pending']) && (int) $res_data['active_type'] === 4) {
			$arguments = \App\Services\Logic\UpstreamTermination::arguments((int) $res_data['host_id'], $active_type_param[1], $result + $active_type_param);
			\Illuminate\Support\Facades\DB::table('run_maping')->where('id', $ID)->where('status', 0)
				->where('active_type_param', $res_data['active_type_param'])->update([
					'active_type_param' => json_encode($arguments, JSON_THROW_ON_ERROR), 'last_execute_time' => time(),
				]);
			return jsonrule(['status' => 202, 'msg' => $result['msg'], 'data' => ['cancel_request_id' => $result['cancel_request_id']]]);
		}
		$cron_type = null;
		$type_data = $this->CRON_TYPE_DATE;
		foreach ($type_data as $k => $v) {
			if (empty($v["keywords"])) {
				continue;
			}
			$res_check = strpos($res_data["description"], $v["keywords"]);
			if ($res_check !== false) {
				$cron_type = $v["type"];
				break;
			}
		}
		if ($result["status"] == 200) {
			$model_run_map->editStatus($ID, 1);
			$logic_run = new \app\common\logic\RunMap();
			$logic_run->cronSuccess($res_data["last_execute_time"], $cron_type, $res_data["host_id"]);
			return jsonrule(["status" => 200, "msg" => $result["msg"], "data" => []]);
		} else {
			$model_run_map->editStatus($ID, 0);
			return jsonrule(["status" => 400, "msg" => $result["msg"], "data" => []]);
		}
	}

	private function repeatLegacyTask(array $res_data, array $active_type_param): array
	{
		$type = (int) $res_data["active_type"];
		if (in_array($type, [2, 4], true)) {
			$hostId = (int) $res_data["host_id"];
			if ($hostId <= 0 || (int) ($active_type_param[0] ?? 0) !== $hostId) {
				return ["status" => 400, "msg" => "任务与产品不匹配"];
			}
			$description = trim($res_data["description"]);
			$terminate = $type === 4;
			$reason = $active_type_param[1] ?? null;
			$binding = $active_type_param['termination_binding'] ?? null;
			if ($terminate && $binding !== null && !is_array($binding)) {
				return ['status' => 400, 'msg' => '释放任务绑定无效，请人工核查'];
			}
			if (str_starts_with($description, "产品到期")) {
				if (!str_starts_with($description, $terminate ? "产品到期删除" : "产品到期暂停")
					|| $reason !== ($terminate ? "cron" : "due")) {
					return ["status" => 400, "msg" => "到期任务参数不匹配，请人工核查"];
				}
				return (new \app\admin\command\Cron())->retryHostExpiry($hostId, (int) $res_data["user_id"], $terminate, $terminate ? $binding : null);
			}
			if (!$terminate && str_starts_with($description, "信用额账单未支付")) {
				$invoiceId = (int) ($active_type_param['credit_invoice_id'] ?? 0);
				$days = (int) configuration('cron_credit_limit_suspend_time');
				if ($days <= 0 || $invoiceId <= 0 || $reason !== 'due' || ($active_type_param[2] ?? null) !== CreditSuspension::reason($invoiceId)) {
					return ['status' => 400, 'msg' => '信用额暂停任务已停用或缺少账单依据，请人工核查'];
				}
				return CreditEnforcement::suspendOverdue($hostId, (int) $res_data['user_id'], $invoiceId, time() - $days * 86400)
					?? ['status' => 400, 'msg' => '当前产品不符合信用额逾期暂停条件'];
			}
			if ($terminate && $binding !== null) {
				$current = \App\Services\Logic\HostUpstreamBinding::forHost($hostId);
				if (!$current || \App\Services\Logic\UpstreamTermination::binding($current) !== $binding) {
					return ['status' => 400, 'msg' => '原实例绑定或期限已变更，请人工核查'];
				}
			}
			// Manual commands and other policies also stored cron/due in positional arguments.
			$knownPolicy = $terminate ? str_starts_with($description, "用户提交 - 删除")
				: str_starts_with($description, "强制合同未签订暂停") || str_starts_with($description, "模块命令 - 暂停");
			if (!is_string($reason) || (!$knownPolicy && in_array($reason, ["due", "cron"], true))
				|| (!$terminate && !isset($active_type_param[2], $active_type_param[3]))) {
				return ["status" => 400, "msg" => "任务来源或参数不明确，请人工核查"];
			}
		}
		$host_logic = app(\App\Services\Logic\Host::class);
		$host_logic->is_admin = true;
		switch ($res_data["active_type"]) {
			case 1:
				$id = (int) $res_data['host_id'];
				if ($id <= 0 || (int) ($active_type_param[0] ?? 0) !== $id || !is_string($active_type_param[1] ?? null)) {
					return ['status' => 400, 'msg' => '开通任务参数无效'];
				}
				$result = $host_logic->retryCreation($id, $active_type_param[1], (int) $res_data['user_id']);
				break;
			case 2:
				$result = $host_logic->suspend($active_type_param[0], $active_type_param[1], $active_type_param[2], $active_type_param[3]);
				break;
			case 3:
				return $this->retryUnsuspension($host_logic, $res_data, $active_type_param);
			case 4:
				$result = $host_logic->terminate($active_type_param[0], $active_type_param[1]);
				break;
			case 7:
				$dcim = new \app\common\logic\Dcim();
				$dcim->init($active_type_param[0]);
				$result = $dcim->resetFlow($active_type_param[1], $active_type_param[2], $active_type_param[3]);
				break;
			case 8:
				$domainstatus = $active_type_param[4] ?? $active_type_param[0]["domainstatus"]
					?? \App\Support\ThinkDbBridge::name("host")->where("id", $active_type_param[1])->value("domainstatus");
				if ($domainstatus === null) {
					return ["status" => 400, "msg" => "未找到有效记录"];
				}
				$dcimcloud = new \app\common\logic\DcimCloud();
				$dcimcloud->is_admin = true;
				$dcimcloud->setUrlByServer($active_type_param[0]);
				$result = $dcimcloud->resetFlow($active_type_param[1], $active_type_param[2], $active_type_param[3], $domainstatus);
				break;
			default:
				$result = ["status" => 400, "msg" => "无效记录", "data" => []];
		}
		return $result;
	}

	private function retryUnsuspension(\App\Services\Logic\Host $host_logic, array $res_data, array $active_type_param): array
	{
		$description = trim($res_data["description"]);
		$repayment = str_starts_with($description, '信用额还款 - 解除暂停');
		$payment = str_starts_with($description, '账单支付 - 解除暂停');
		// Older balance renewals and credit repayments shared this label and an empty reason.
		if ($repayment || ($active_type_param[2] ?? null) === "due" || str_starts_with($description, "产品续费 - 解除暂停")
			|| $payment) {
			$hostId = (int) $res_data["host_id"];
			$creditId = $active_type_param['credit_invoice_id'] ?? null;
			if ($payment && ($active_type_param[2] ?? '') === ''
				&& \Illuminate\Support\Facades\DB::table('host as h')->join('orders as o', 'o.id', '=', 'h.orderid')
					->join('invoices as source', 'source.id', '=', 'o.invoiceid')
					->leftJoin('invoices as debt', 'debt.id', '=', 'source.invoice_id')
					->where('h.id', $hostId)->where(fn ($query) => $query->where('source.use_credit_limit', 1)
						->orWhere('debt.type', 'credit_limit'))->exists()) {
				return ['status' => 400, 'msg' => '旧账单任务关联信用额，无法确认暂停原因，请人工核查'];
			}
			if ($hostId !== (int) ($active_type_param[0] ?? 0) || (!$repayment && !configuration("cron_host_unsuspend"))
				|| (($repayment || $creditId !== null) && (!is_int($creditId) || $creditId <= 0))
				|| !RenewalSuspension::eligible($hostId, (int) $res_data["user_id"], $creditId)->exists()) {
				return ["status" => 400, "msg" => "当前产品不符合解除暂停条件"];
			}
			return $host_logic->unsuspend($hostId, (int) ($active_type_param[1] ?? 0), "due", false, $creditId);
		}
		return $host_logic->unsuspend($active_type_param[0], $active_type_param[1], $active_type_param[2], $active_type_param[3]);
	}

	/**
	 * @title 定时任务执行,曲线趋势图
	 * @description 接口说明: 定时任务执行,曲线趋势图
	 * @url /admin/run_cron/trend
	 * @method GET
	 * @param .name:time_type type:int require:0 default:1 other: desc:时间跨度类型
	 */
	public function runCronTrend(\think\Request $request)
	{
		$param = $request->param();
		$time_type = ($param["time_type"] ?? 0) ?: 1;
		switch ($time_type) {
			case 1:
				$start_time = date("Ymd", strtotime("-7 day"));
				$end_time = date("Ymd");
				break;
			case 2:
				$start_time = date("Ymd", strtotime("-15 day"));
				$end_time = date("Ymd");
				break;
			case 3:
				$start_time = date("Ymd", strtotime("-30 day"));
				$end_time = date("Ymd");
				break;
			case 4:
				$start_time = date("Ymd", strtotime("-90 day"));
				$end_time = date("Ymd");
				break;
		}
		$model_run_map = new \app\admin\model\RunMapModel();
		$res = $model_run_map->cronGetCountTrend($start_time, $end_time, 0);
		return jsonrule(["status" => 200, "msg" => "", "data" => $res]);
	}
	/**
	 * @title 定时任务执行统计
	 * @description 接口说明: 定时任务执行,曲线趋势图
	 * @url /admin/run_cron/list
	 * @method GET
	 * @param .name:time_type type:int require:0 default:1 other: desc:时间跨度类型
	 */
	public function runCronList(\think\Request $request)
	{
		$param = $request->param();
		$datetime = ($param["datetime"] ?? "") ?: date("Ymd");
		$type_data = $this->CRON_TYPE_DATE;
		$model_run_map = new \app\admin\model\RunMapModel();
		$res_fail = $model_run_map->cronGetCountList($datetime, 0);
		$res_all = $model_run_map->cronGetCountList($datetime);
		$res_data = [];
		foreach ($type_data as $k => $v) {
			if (!$v["is_show"]) {
				continue;
			}
			$res_data[$k]["type"] = $v["type"];
			$res_data[$k]["name"] = $v["name"];
			$res_data[$k]["show_fail"] = $v["show_fail"];
			$res_data[$k]["keywords"] = $v["keywords"];
			$res_data[$k]["counts"]["all"] = \intval($res_all[$v["type"]] ?? 0);
			$res_data[$k]["counts"]["fail"] = \intval($res_fail[$v["type"]] ?? 0);
		}
		return jsonrule(["status" => 200, "msg" => "", "data" => $res_data]);
	}
}
