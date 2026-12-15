<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\ContractDirectory;

use App\Services\Clients\Home\ContractPdf;
use App\Services\Logic\ContractSigning;
use App\Services\Theme\ThemeOutput;

/**
 * @title 前台合同模块
 * @description 接口说明: 合同模块
 */
class ContractController extends CommonController
{
	public function initialize()
	{
		parent::initialize();
		ContractDirectory::requireEnabled();
	}
	private function findOwnedContractHost(int $hid, int $uid): ?array
	{
		return app(ContractPdf::class)->findOwnedContractHost($hid, $uid);
	}

	/**
	 * @title 产品列表,可签订合同产品
	 * @description 接口说明:产品列表,可签订合同产品
	 * @author wyh
	 * @time 2021-07-21
	 * @url /contract/host
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @param .name:keywords type:string require:0 default:1 other: desc:按关键字搜索
	 * @param .name:type type:string require:0 default:1 other: desc:时间筛选类型create_time,nextduedate
	 * @param .name:start_time type:int require:0  other: desc:时间筛选:开始时间(到期时间),传时间戳(注意：精确到秒)
	 * @param .name:end_time type:int require:0  other: desc:时间筛选:结束时间
	 * @return  hosts:产品列表@
	 * @hosts  id:产品ID
	 * @hosts  name:产品名
	 * @hosts  dedicatedip：ip
	 * @hosts  domain:主机
	 * @hosts  domainstatus：状态
	 * @hosts  amount:金额
	 * @hosts  create_time:下单时间
	 * @hosts  nextduedate:到期时间
	 * @hosts  pdf_num:合同编号(关联合同)
	 * @hosts  status_zh:付款状态
	 */
	public function host()
	{
		return (new ContractDirectory($this->request))->host();
	}
	/**
	 * @title 签订合同甲方信息管理
	 * @description 接口说明:签订合同甲方信息管理
	 * @author wyh
	 * @url /contract/base_info
	 * @method POST
	 * @param .name:address1 type:int require:1 default:1 other: desc:地址
	 * @param .name:phonenumber type:string require:0 desc:兼容旧请求，仅接受已验证的账户号码
	 * @param .name:email type:string require:0 desc:兼容旧请求，仅接受当前账户邮箱
	 */
	public function contractBaseInfo()
	{
		$input = $this->request->param();
		$id = (int) request()->uid;
		$client = \App\Support\ThinkDbBridge::name('clients')->field('phonenumber,email')->find($id);
		if (!$client || !is_string($input['address1'] ?? null)) {
			return jsons(['status' => 400, 'msg' => '请填写合同联系地址']);
		}
		foreach (['phonenumber', 'email'] as $field) {
			if (array_key_exists($field, $input) && (!is_string($input[$field]) || trim($input[$field]) !== $client[$field])) {
				return jsons(['status' => 400, 'msg' => '请在账户安全中验证并修改手机号或邮箱']);
			}
		}
		\App\Support\ThinkDbBridge::name('clients')->where('id', $id)->update(['address1' => trim($input['address1'])]);
		return jsons(['status' => 200, 'msg' => lang('SUCCESS MESSAGE')]);
	}
	/**
	 * @title 创建合同
	 * @description 接口说明:创建合同
	 * @author wyh
	 * @url /contract/contract
	 * @method POST
	 * @param .name:hid type:int require:1 default:1 other: desc:购买产品的ID（hostID） 和下面参数二选一传
	 * @param .name:tplid type:int require:1 default:1 other: desc:合同模板ID
	 */
	public function contractCreate()
	{
		$param = $this->request->param();
		$hid = intval($param["hid"] ?? 0); // optional here; unguarded read was a 500
		$tplid = intval($param["tplid"] ?? 0);
		$uid = request()->uid;
		if (empty($hid) && empty($tplid)) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if ($hid) {
			$host_exists = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", $uid)->whereIn("domainstatus", ["Active", "Suspended"])->find();
			if (empty($host_exists)) {
				return jsons(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
		}
		if (!(new \app\home\model\ClientsModel())->getUserCertifi($uid)) {
			return json(["status" => 400, "msg" => "请完善甲方信息"]);
		}
		if ($hid) {
			$contract = \App\Support\ThinkDbBridge::name("contract_pdf")->alias("a")->leftJoin("contract b", "a.contract_id=b.id")->where("a.uid", $uid)->where("a.host_id", $hid)->where("b.base", "<>", 1)->where("b.status", 1)->where("a.status", "<>", 0)->order("a.id", "desc")->find();
		} else {
			if ($tplid) {
				$contract = \App\Support\ThinkDbBridge::name("contract_pdf")->alias("a")->leftJoin("contract b", "a.contract_id=b.id")->where("a.contract_id", $tplid)->where("a.uid", $uid)->where("b.base", 1)->where("b.status", 1)->where("a.status", "<>", 0)->order("a.id", "desc")->find();
			}
		}
		if (!empty($contract)) {
			return json(["status" => 400, "msg" => "合同已存在"]);
		}
		if (!empty($tplid)) {
			\App\Support\ThinkDbBridge::name("contract_pdf")->where("contract_id", $tplid)->where("uid", $uid)->whereIn("status", [0, 2])->delete();
		}
		$contrac_logic = new \app\common\logic\Contract();
		$pdf_num = $contrac_logic->createContractNum();
		if (empty($hid)) {
			$contract_id = $tplid;
		} else {
			$contract_id = $contrac_logic->getTplId($hid);
		}
		if (empty($contract_id)) {
			return jsons(["status" => 400, "msg" => "产品无合同模板"]);
		}
		$res = [];
		$res["pdf_num"] = $pdf_num;
		$res["contract_id"] = $contract_id;
		$res["uid"] = $uid;
		$res["host_id"] = $hid;
		$res["status"] = 2;
		$res["pdf_address"] = "";
		$res["information"] = $_SERVER["HTTP_USER_AGENT"];
		$res["ip"] = get_client_ip();
		$res["create_time"] = time();
		$res["remark"] = "";
		$id = \App\Support\ThinkDbBridge::name("contract_pdf")->insertGetId($res);
		$data = ["id" => $id];
		$id = intval($data["id"]);
		$this->request->id = $id;
		$res = $this->contract();
		return $res;
	}
	/**
	 * @title 签订合同页面
	 * @description 接口说明:签订合同页面
	 * @author wyh
	 * @url /contract/contract_page
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 */
	public function contract()
	{
		$uid = request()->uid;
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => "合同不存在"]);
		}
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->where("id", $id)->where("uid", $uid)->find();
		if (empty($contract_pdf)) {
			return jsons(["status" => 400, "msg" => "合同不存在"]);
		}
		if ($contract_pdf["status"] != 2) {
			return jsons(["status" => 400, "msg" => "合同非待签订状态"]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber,username,email,address1,companyname")->where("id", $uid)->find();
		if (!$client) {
			return jsons(["status" => 400, "msg" => "合同关联客户不存在"]);
		}
		(new \app\home\model\ClientsModel())->replaceClientName($uid, $client);
		$pdf_logo = config("contract_get") . configuration("contract_pdf_logo");
		$company_logo = config("contract_get") . configuration("contract_company_logo");
		$tpl_id = $contract_pdf["contract_id"];
		$contract = \App\Support\ThinkDbBridge::name("contract")->field("id,name,represent,phonenumber,content,email,inscribe_custom")->where("id", $tpl_id)->where("status", 1)->find();
		if (empty($contract)) {
			return jsons(["status" => 400, "msg" => "合同模板不存在"]);
		}
		$hid = $contract_pdf["host_id"];
		$contract_logic = new \app\common\logic\Contract();
		if (!empty($hid)) {
			$host = $this->findOwnedContractHost(intval($hid), intval($uid));
			if (empty($host)) {
				return jsons(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
			$markup = $contract_logic->replaceArg($contract["content"], $hid, forHtml: true);
		} else {
			$host = [];
			$markup = $contract_logic->replaceArg($contract["content"], $hid, 1, $uid, forHtml: true);
		}
		$contract["content_html"] = ThemeOutput::html($markup);
		$contract["content"] = e($contract["content_html"]);
		if ($contract["inscribe_custom"]) {
			$party_b = ["institutions" => $contract["represent"], "addr" => configuration("contract_address"), "username" => configuration("contract_username"), "phone" => $contract["phonenumber"], "email" => $contract["email"]];
		} else {
			$party_b = ["institutions" => configuration("contract_institutions"), "addr" => configuration("contract_address"), "username" => configuration("contract_username"), "phone" => configuration("contract_phonenumber"), "email" => configuration("contract_email")];
		}
		$company = $client["companyname"];
		$addr = $client["address1"];
		$username = $client["username"];
		if (file_exists(CMF_ROOT . "app/res/common.php") && function_exists("resourceCurl")) {
			if ($contract["id"] == 1) {
				$supplier = \App\Support\ThinkDbBridge::name("supplier")->where("uid", $uid)->find();
				$company = $supplier["company"];
				$addr = $supplier["address"];
				$username = $supplier["name"];
			} elseif ($contract["id"] == 2) {
				$agent = \App\Support\ThinkDbBridge::name("agent")->where("uid", $uid)->find();
				$username = $agent["name"];
				$addr = $agent["address"];
				$company = $agent["company"] ?: $company;
			}
		}
		$data = ["party" => ["institutions" => $company, "addr" => $addr, "username" => $username, "phone" => $client["phonenumber"], "email" => $client["email"]], "party_b" => $party_b, "pdf_logo" => $pdf_logo, "company_logo" => $company_logo, "contract" => $contract, "host" => $host ?: [], "id" => $id];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 提交签名
	 * @description 接口说明:提交签名
	 * @author wyh
	 * @url /contract/contract_sign
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @param .name:sign type:int require:1 default:1 other: desc:签名base64字符串
	 * @return  addr:签名保存地址
	 */
	public function contractSign()
	{
		$param = $this->request->param();
		$uid = (int) request()->attributes->get("uid");
		$id = (int) ($param["id"] ?? 0);
		$source = is_string($param["sign"] ?? null) ? trim($param["sign"]) : "";
		return jsons(app(ContractSigning::class)->upload($id, $uid, $source));
	}
	/**
	 * @title 签订合同
	 * @description 接口说明:签订合同(生成PDF文档)
	 * @author wyh
	 * @url /contract/contract/:id
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @param .name:sign type:int require:1 default:1 other: desc:签名base64字符串
	 * @param .name:content type:int require:1 default:1 other: desc:合同内容,传html
	 * @param .name:type type:int require:1 default:1 other: desc:类型：I输出到浏览器 F输出到指定路径
	 */
	public function contractPost()
	{
		$param = $this->request->param();
		$uid = (int) request()->attributes->get("uid");
		$id = (int) ($param["id"] ?? 0);
		$is_preview = ($param["type"] ?? "") === "I";
		$source = $param["sign"] ?? "";
		if (!is_string($source)) {
			return jsons(["status" => 400, "msg" => "签名失败"]);
		}
		$error = app(ContractSigning::class)->generate(
			$id,
			$uid,
			$is_preview,
			trim($source),
			fn (array $contract, string $path, ?string $signature) => $this->writeContractPdf($contract, $uid, $path, $signature),
		);
		if ($error !== null) {
			return jsons(["status" => 400, "msg" => $error]);
		}
		if (!$is_preview) {
			$this->onContractSigned($id, $uid);
		}
		return json(["status" => 200, "msg" => "签订成功"]);
	}

	private function writeContractPdf(array $contract_pdf, int $uid, string $pdf_path, ?string $sign_image): ?string
	{
		return app(ContractPdf::class)->writeContractPdf($contract_pdf, $uid, $pdf_path, $sign_image);
	}

	private function onContractSigned(int $id, int $uid): void
	{
		$send = 0;
		$type = "contract";
		$host_logic = new \app\common\logic\Host();
		$hosts = \App\Support\ThinkDbBridge::name("host")->where("suspendreason", "like", "contract%")->where("domainstatus", "Suspended")->where("uid", $uid)->select()->toArray();
		foreach ($hosts as $host) {
			$result = $host_logic->unsuspend($host["id"], $send, $type);
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $host["id"];
			$data_i["active_type_param"] = [$host["id"], $send, $type, 0];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($result["status"] == 200) {
				$data_i["description"] = " 满足签订合同解除暂停条件 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
				$logic_run_map->saveMap($data_i, 1, $is_zjmf ? 400 : 100, 3);
			} else {
				$data_i["description"] = " 满足签订合同解除暂停条件 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
				$logic_run_map->saveMap($data_i, 0, $is_zjmf ? 400 : 100, 3);
			}
		}
	}
	/**
	 * @title 合同管理
	 * @description 接口说明:合同管理
	 * @author wyh
	 * @url /contract/contract
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @param .name:domainstatus type:string require:0 default:1 other: desc:按产品状态搜索
	 * @param .name:status type:string require:0 default:1 other: desc:按合同状态搜索
	 * @return  lists:合同列表@
	 * lists  id:
	 * lists  pdf_num:合同编号
	 * lists  name:产品名
	 * lists  domain：主机
	 * lists  dedicatedip：ip
	 * lists  amount：金额
	 * lists  create_time：下单时间
	 * lists  nextduedate：到期时间
	 * lists  domainstatus：产品状态
	 * lists  domainstatus_zh
	 * lists  status：合同状态
	 * lists  status_zh:
	 * lists  express_company:（邮寄信息）快递公司
	 * lists  express_order:快递单号
	 * lists  force:是否强制：0否(默认)，1是
	 */
	public function contractList()
	{
		return (new ContractDirectory($this->request))->contractList();
	}
	/**
	 * @title 查看下载
	 * @description 接口说明:查看合同详情
	 * @author wyh
	 * @url /contract/download/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @return .pdf_address:合同地址
	 */
	public function download()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$id = intval($param["id"]);
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->field("pdf_address")->where("id", $id)->where("uid", $uid)->find();
		if (empty($contract_pdf)) {
			return jsons(["status" => 400, "msg" => "合同不存在"]);
		}
		$data = ["pdf_address" => config("contract_get") . $contract_pdf["pdf_address"]];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 申请邮寄页面
	 * @description 接口说明:申请邮寄页面,收件人信息
	 * @author wyh
	 * @url /contract/post/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @return voucher:收件人信息@
	 * @voucher usernmae:姓名
	 * @voucher detail:地址
	 * @voucher phone：电话
	 */
	public function postPage()
	{
		return (new ContractDirectory($this->request))->postPage();
	}
	/**
	 * @title 申请邮寄
	 * @description 接口说明:申请邮寄:若邮费>0,需要生成邮费账单
	 * @author wyh
	 * @url /contract/post/:id
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @param .name:voucher_id type:int require:1 default:1 other: desc:地址信息ID(仅有返回值时才传)
	 * @param .name:username type:int require:1 default:1 other: desc:姓名
	 * @param .name:phone type:int require:1 default:1 other: desc:电话
	 * @param .name:detail type:int require:1 default:1 other: desc:地址
	 * @return invoice_id:账单ID
	 */
	public function postPost()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$id = intval($param["id"]);
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->where("uid", $uid)->where("id", $id)->find();
		if (empty($contract_pdf)) {
			return jsons(["status" => 400, "msg" => "合同不存在"]);
		}
		if (!in_array($contract_pdf["status"], [1, 2])) {
			return jsons(["status" => 400, "msg" => "仅待签订或已签订可申请邮寄"]);
		}
		$invoice_id = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->leftJoin("invoices b", "a.invoice_id=b.id")->where("a.rel_id", $id)->where("a.type", "contract")->where("b.status", "Unpaid")->value("a.invoice_id");
		$amount = floatval(configuration("contract_postcode_fee"));
		if ($amount > 0 && empty($invoice_id)) {
			$inc_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $amount, "total" => $amount, "status" => "Unpaid", "type" => "contract", "url" => "/contract"];
			$item_data = ["uid" => $uid, "rel_id" => $id, "type" => "contract", "description" => "合同邮费", "amount" => $amount, "due_time" => strtotime("+365 day")];
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($inc_data);
				$item_data["invoice_id"] = $invoice_id;
				\App\Support\ThinkDbBridge::name("invoice_items")->insert($item_data);
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsons(["status" => 400, "msg" => $e->getMessage()]);
			}
		}
		if ($amount <= 0) {
			\App\Support\ThinkDbBridge::name("contract_pdf")->where("id", $id)->where("uid", $uid)->whereIn("status", [1, 2])->update(["status" => 3]);
		}
		if (!empty($param["voucher_id"])) {
			\App\Support\ThinkDbBridge::name("voucher_post")->where("id", intval($param["voucher_id"]))->where("uid", $uid)->update(["username" => trim($param["username"]), "phone" => trim($param["phone"]), "detail" => trim($param["detail"])]);
		} else {
			\App\Support\ThinkDbBridge::name("voucher_post")->insertGetId(["uid" => $uid, "username" => trim($param["username"]), "phone" => trim($param["phone"]), "detail" => trim($param["detail"]), "default" => 1]);
		}
		$data = ["invoice_id" => $invoice_id];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 邮寄信息
	 * @description 接口说明:邮寄信息
	 * @author wyh
	 * @url /contract/mail/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 * @return
	 * type 当前类型。4待邮寄、5已邮寄
	 * data 快递信息
	 */
	public function mail()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$id = intval($param["id"]);
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->where("uid", $uid)->where("id", $id)->find();
		$express["express_company"] = "快递公司: " . $contract_pdf["express_company"];
		$express["express_order"] = "快递单号: " . $contract_pdf["express_order"];
		if ($contract_pdf["status"] == 3) {
			return jsons(["status" => 200, "msg" => "您的邮寄申请已提交，后台审核盖章中，请耐心等待。", "data" => ["type" => 3, "data" => ""]]);
		} elseif ($contract_pdf["status"] == 4) {
			return jsons(["status" => 200, "msg" => "", "data" => ["type" => 4, "data" => $express]]);
		}
	}
	/**
	 * @title 作废
	 * @description 接口说明:作废
	 * @author wyh
	 * @url /contract/cancel/:id
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 */
	public function cancel()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$id = intval($param["id"]);
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->where("uid", $uid)->where("id", $id)->find();
		if (empty($contract_pdf)) {
			return jsons(["status" => 400, "msg" => "合同不存在"]);
		}
		$contract = \App\Support\ThinkDbBridge::name("contract")->where("id", $contract_pdf["contract_id"])->find();
		if ($contract["force"]) {
			return jsons(["status" => 400, "msg" => "强制合同不可作废"]);
		}
		if ($contract_pdf["status"] != 2) {
			return jsons(["status" => 400, "msg" => "非待签订合同不可作废"]);
		}
		\App\Support\ThinkDbBridge::name("contract_pdf")->where("id", $id)->where("uid", $uid)->where("status", 2)->update(["status" => 0]);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 删除
	 * @description 接口说明:删除
	 * @author wyh
	 * @url /contract/delete/:id
	 * @method DELETE
	 * @param .name:id type:int require:1 default:1 other: desc:合同ID
	 */
	public function delete()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$id = intval($param["id"]);
		$contract_pdf = \App\Support\ThinkDbBridge::name("contract_pdf")->where("uid", $uid)->where("id", $id)->find();
		if ($contract_pdf["status"] != 0) {
			return jsons(["stauts" => 400, "msg" => lang("DELETE FAIL")]);
		}
		\App\Support\ThinkDbBridge::name("contract_pdf")->where("uid", $uid)->where("id", $id)->delete();
		return jsons(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
}
