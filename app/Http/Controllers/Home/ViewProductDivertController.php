<?php

namespace App\Http\Controllers\Home;

defined("VIEW_TEMPLATE_DIRECTORY") || define("VIEW_TEMPLATE_DIRECTORY", "clientarea");
defined("VIEW_TEMPLATE_WEBSITE") || define("VIEW_TEMPLATE_WEBSITE", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
class ViewProductDivertController extends ViewBaseController
{
	/** 转移页面 与操作
	 * @param Request $request
	 * @return string
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 */
	public function pushserver(\think\Request $request)
	{
		$param = $request->param();
		$param["uid"] = (int) $request->uid;
		$param["uname"] = (string) $request->uname;
		$res = \App\Support\ThinkDbBridge::name("plugin")->where("name", "ProductDivert")->find();
		$system = json_decode($res["config"] ?? "", true);
		$system = is_array($system) ? $system : [];
		foreach (["validity_period", "push_cost", "pull_cost"] as $field) {
			if (($system[$field] ?? "") === "") {
				$system[$field] = 0;
			}
		}
		$host_id = (int) ($param["id"] ?? 0);
		$product = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "h.productid=p.id")->field("h.domain,h.dedicatedip,p.name,p.id,h.id as hid")->where(["h.id" => $host_id, "h.uid" => $param["uid"]])->find();
		if (!$product || !is_array($system["product_range"] ?? null) || !in_array($product["id"], $system["product_range"])) {
			$this->error("该服务不支持转移");
		}
		$product_divert = \App\Support\ThinkDbBridge::name("product_divert")->field("id")->where(["hostid" => $host_id, "status" => 1])->find();
		if ($product_divert) {
			$this->error("该服务正在转移流程，不能再次转移");
		}
		$key = substr(md5(config("auth_token") . $host_id), 16);
		if ($request->isPost()) {
			$token = $param["token"] ?? "";
			if ($token !== $key) {
				$this->error("系统繁忙请稍后再试...");
			}
			if ($param["uid"] == ($param["userid"] ?? 0)) {
				$this->error(lang("YOU_CANNOT_TRANSFER_THE_PRODUC"));
			}
			$touser = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where(["id" => ($param["userid"] ?? 0)])->find();
			if (!$touser) {
				$this->error("未找到该用户");
			}
			$dataArr = [];
			$dataArr["hostid"] = $host_id;
			$dataArr["product_name"] = $product["name"] ?? "NAME:N/A";
			$dataArr["product_domain"] = $product["domain"] ?? "DOMAIN:N/A";
			$dataArr["product_ip"] = $product["dedicatedip"] ?? "IP:N/A";
			$dataArr["push_userid"] = $param["uid"];
			$dataArr["push_username"] = $param["uname"];
			$dataArr["pull_userid"] = $touser["id"];
			$dataArr["pull_username"] = $touser["username"];
			$dataArr["create_time"] = time();
			$dataArr["due_time"] = time() + 86400 * ($system["validity_period"] ?? 0);
			$dataArr["push_cost"] = ($system["push_cost"] ?? 0);
			$dataArr["pull_cost"] = ($system["pull_cost"] ?? 0);
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$pd_id = \App\Support\ThinkDbBridge::name("product_divert")->insertGetId($dataArr);
				if ($pd_id) {
					$ProductDivert = controller("ProductDivert");
					$param["product_divert_id"] = $pd_id;
					$param["type"] = "PUSH";
					$res = $ProductDivert->divertInvoice($param, $dataArr);
					if ($res["status"] == 200) {
						\App\Support\ThinkDbBridge::commit();
					}
				}
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				$this->error($e->getMessage());
			}
			if ($res) {
				header("location:/product_divert/pushpulllist");
				exit;
			}
		}
		$data["product"] = $product;
		$data["system"] = $system;
		$data["token"] = $key;
		return $this->view("product_divert/pushserver", $data);
	}
	/** 转入 - 转出 列表
	 * @param Request $request
	 * @return string
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 */
	public function pushpulllist(\think\Request $request)
	{
		$status = [1 => "待接收", 2 => "已完成", 3 => "已关闭", 4 => "已拒绝"];
		$param = $request->param();
		$param["uid"] = (int) $request->uid;
		$param["uname"] = (string) $request->uname;
		$page = max(1, (int) ($param["page"] ?? 1));
		$limit = max(1, (int) ($param["limit"] ?? 20));
		$query = \App\Support\ThinkDbBridge::name("product_divert")->field("id,push_invoice_id,pull_invoice_id,product_name,product_domain,product_ip,push_userid,pull_userid,push_username,pull_username,push_cost,pull_cost,status")->whereOr(["push_userid" => $param["uid"], "pull_userid" => $param["uid"]])->withAttr("create_time", function ($value) {
			return date("Y-m-d H:i", $value);
		})->withAttr("end_time", function ($value) {
			return $value ? date("Y-m-d H:i", $value) : "N/A";
		})->withAttr("status", function ($value) use($status) {
			return $status[$value] ?? "";
		});
		$total = $query->count();
		$product_divert = $query->order("id", "desc")->page($page, $limit)->select()->toArray();
		foreach ($product_divert as $k => $v) {
			if ($v["push_invoice_id"]) {
				$product_divert[$k]["push_pay_status"] = \App\Support\ThinkDbBridge::name("invoices")->where(["id" => $v["push_invoice_id"]])->value("status");
			}
			if ($v["pull_invoice_id"]) {
				$product_divert[$k]["pull_pay_status"] = \App\Support\ThinkDbBridge::name("invoices")->where(["id" => $v["pull_invoice_id"]])->value("status");
			}
		}
		$data["product_divert"] = $product_divert;
		$data["user_now"] = $param["uid"];
		$data["Limit"] = $limit;
		$data["Total"] = $total;
		$data["Pages"] = $this->ajaxPages($product_divert, $limit, $page, $total);
		return $this->view("product_divert/pushpulllist", $data);
	}
	public function pullserver(\think\Request $request)
	{
		$param = $request->param();
		$param["uid"] = (int) $request->uid;
		$param["uname"] = (string) $request->uname;
		$product_divert = \App\Support\ThinkDbBridge::name("product_divert")->alias("p")->leftJoin("invoices i", "p.push_invoice_id=i.id")->where(["p.id" => $param["id"] ?? 0, "p.pull_userid" => $param["uid"]])->field("p.*,i.status as pay_status")->find();
		if (!$product_divert) {
			$this->error("未检测到该条记录");
		}
		if ($product_divert["pay_status"] == "Unpaid") {
			$this->error("转让方还未付款，接收方不能进行操作");
		}
		if ($request->isPost()) {
			$ProductDivert = controller("ProductDivert");
			$param["product_divert_id"] = $param["id"];
			$param["type"] = "PULL";
			$res = $ProductDivert->divertInvoice($param, $product_divert);
			if ($res) {
				header("location:/product_divert/pushpulllist");
				exit;
			}
		}
		$data["product"] = $product_divert;
		return $this->view("product_divert/pullserver", $data);
	}
	public function pullrefuse(\think\Request $request)
	{
		$param = $request->param();
		$param["uid"] = (int) $request->uid;
		$param["uname"] = (string) $request->uname;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$invoice = \App\Support\ThinkDbBridge::name("product_divert")->alias("p")->leftJoin("invoices i", "p.push_invoice_id=i.id")->where(["p.id" => $param["id"] ?? 0, "p.pull_userid" => $param["uid"]])->field("i.status as pay_status,i.subtotal,p.push_invoice_id,p.push_userid")->find();
			if (!$invoice) {
				\App\Support\ThinkDbBridge::rollback();
				return json(["status" => 400, "msg" => "未检测到该条记录"]);
			}
			if ($invoice["pay_status"] == "Unpaid") {
				\App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $param["id"] ?? 0, "pull_userid" => $param["uid"]])->update(["status" => 4]);
				\App\Support\ThinkDbBridge::name("invoices")->where(["id" => $invoice["push_invoice_id"]])->update(["status" => "Cancelled"]);
				\App\Support\ThinkDbBridge::commit();
			}
			if ($invoice["pay_status"] == "Paid") {
				\App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $param["id"] ?? 0, "pull_userid" => $param["uid"]])->update(["status" => 4]);
				\App\Support\ThinkDbBridge::name("invoices")->where(["id" => $invoice["push_invoice_id"]])->update(["status" => "Refunded"]);
				\App\Support\ThinkDbBridge::name("clients")->where(["id" => $invoice["push_userid"]])->setInc("credit", $invoice["subtotal"]);
				\App\Support\ThinkDbBridge::commit();
			}
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
		}
		header("location:/product_divert/pushpulllist");
		exit;
	}
	public function pushrefuse(\think\Request $request)
	{
		$param = $request->param();
		$param["uid"] = (int) $request->uid;
		$param["uname"] = (string) $request->uname;
		$divert = \App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $param["id"] ?? 0, "push_userid" => $param["uid"], "status" => 1])->find();
		if (!$divert) {
			$this->error("未找到该记录,稍后请重试");
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $param["id"] ?? 0, "push_userid" => $param["uid"]])->update(["status" => 3]);
			\App\Support\ThinkDbBridge::name("invoices")->where(["id" => $divert["push_invoice_id"]])->update(["status" => "Cancelled"]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
		}
		header("location:/product_divert/pushpulllist");
		exit;
	}
	public function verificationResult(\think\Request $request)
	{
		$ProductDivert = controller("ProductDivert");
		$ProductDivert->checkPayStatus($request);
		header("location:/product_divert/pushpulllist");
		exit;
	}
}
