<?php

namespace App\Services\Dcim\Admin;

use App\Http\Controllers\Admin\GetUserController;
use App\Services\Logic\DcimAddOnCancellation;

final class BandwidthPackages
{
	/**
	 * @time 2020-05-13
	 * @title 流量包/重装下单记录
	 * @description 流量包/重装下单记录
	 * @url /admin/dcim/buy_record
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:orderby type:string require:0 desc:排序(id,capacity,price,status,create_time) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param   .name:search type:string require:0 desc:搜索
	 * @return  list:列表数据@
	 * @list  id:记录ID
	 * @list  uid:用户ID
	 * @list  price:价格
	 * @list  status:0未支付1已付款
	 * @list  create_time:创建时间
	 * @list  pay_time:支付时间
	 * @list  username:用户名
	 * @list  removable:是否可以删除
	 */
	public function listBuyRecord()
	{
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$orderby = input("get.orderby", "id");
		$sort = input("get.sort", "asc");
		$search = input("get.search", "");
		$getUserCtol = new GetUserController();
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if ($orderby === "a.create_time") {
			$orderby = "create_time";
		}
		if (!in_array($orderby, ["id", "capacity", "price", "status", "create_time"], true)) {
			$orderby = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$count = \App\Support\ThinkDbBridge::name("dcim_buy_record")->alias("a")->leftJoin("clients b", "a.uid=b.id")->whereLike("a.name|b.username|b.phonenumber|b.email", "%{$search}%");
		if ($getUserCtol->user["id"] != 1 && $getUserCtol->user["is_sale"]) {
			$count->whereIn("b.id", $getUserCtol->str);
		}
		$count = $count->count();
		$data = \App\Support\ThinkDbBridge::name("dcim_buy_record")->alias("a")->field("a.id,a.uid,a.name,a.price,a.status,a.delivery_status,a.create_time,a.pay_time,b.username,c.status as invoice_status,c.payment_status,c.paid_time as invoice_paid_time,c.delete_time as invoice_delete_time,c.credit as invoice_credit,c.payment")->leftJoin("clients b", "a.uid=b.id")->leftJoin("invoices c", "a.invoiceid = c.id")->whereLike("a.name|b.username|b.phonenumber|b.email", "%{$search}%")->withAttr("payment", function ($value) {
			$gateways = gateway_list();
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
		});
		if ($getUserCtol->user["id"] != 1 && $getUserCtol->user["is_sale"]) {
			$data->whereIn("b.id", $getUserCtol->str);
		}
		$data->order("a." . $orderby, $sort);
		if ($orderby !== "id") {
			$data->order("a.id", $sort);
		}
		$data = $data->page($page)->limit($limit)->select()->toArray();
		$max_page = ceil($count / $limit);
		foreach ($data as $k => $v) {
			$data[$k]["invoice_status"] = config("invoice_payment_status")[$v["invoice_status"]] ?? [];
			$data[$k]["removable"] = (int) $v["status"] === 0 && $v["invoice_status"] === "Unpaid"
				&& $v["payment_status"] !== "Paid" && !$v["invoice_paid_time"] && !$v["invoice_delete_time"]
				&& (float) $v["invoice_credit"] === 0.0;
			unset($data[$k]["payment_status"], $data[$k]["invoice_paid_time"], $data[$k]["invoice_delete_time"], $data[$k]["invoice_credit"]);
		}
		$result["status"] = 200;
		$result["data"]["page"] = $page;
		$result["data"]["limit"] = $limit;
		$result["data"]["sum"] = $count;
		$result["data"]["max_page"] = $max_page;
		$result["data"]["orderby"] = $orderby;
		$result["data"]["sort"] = $sort;
		$result["data"]["list"] = $data;
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 删除购买记录
	 * @description 删除购买记录
	 * @url /admin/dcim/buy_record
	 * @method  DELETE
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:记录ID
	 */
	public function delRecord($messages)
	{
		$id = HostOperationRequest::id(input("post.id"));
		$scope = new GetUserController();
		$customerIds = $scope->user["id"] != 1 && $scope->user["is_sale"] ? $scope->str : null;
		try {
			$result = app(DcimAddOnCancellation::class)->delete($id, $customerIds);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 406, "msg" => lang("DELETE FAIL")]);
		}
		if ($result["status"] === 200) {
			active_log(sprintf($messages["Dcim_admin_delRecord"], $id));
		}
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 流量包列表
	 * @description 流量包列表
	 * @url /admin/dcim/flowpacket
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:orderby type:string require:0 desc:排序(id,capacity,price,status,sale_times) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param   .name:search type:string require:0 desc:搜索
	 * @return  list:列表数据@
	 * @list  id:流量包ID
	 * @list  name:流量包名称
	 * @list  capacity:流量包容量
	 * @list  price:流量包价格
	 * @list  status:状态(0禁用1启用)
	 * @list  sale_times:销售次数
	 * @list  stock:库存总量(0表示不限)
	 * @list  create_time:创建时间
	 * @return page:当前页数
	 * @return limit:每页条数
	 * @return sum:总条数
	 * @return max_page:总页数
	 * @return orderby:排序字段
	 * @return sort:排序方向
	 */
	public function listFlowPacket()
	{
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$orderby = input("get.orderby", "id");
		$sort = input("get.sort", "asc");
		$search = input("get.search", "");
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if (!in_array($orderby, ["id", "capacity", "price", "status", "sale_times"])) {
			$orderby = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$count = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->whereLike("name", "%{$search}%")->count();
		$max_page = ceil($count / $page);
		$data = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->field("id,name,capacity,price,status,sale_times,stock,create_time")->whereLike("name", "%{$search}%")->order($orderby, $sort)->page($page)->limit($limit)->select()->toArray();
		$currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->find();
		foreach ($data as $k => $v) {
			$data[$k]["capacity"] = $v["capacity"] . "GB";
			$data[$k]["price"] = $currency["prefix"] . $v["price"] . $currency["suffix"];
		}
		$result["status"] = 200;
		$result["data"]["page"] = $page;
		$result["data"]["limit"] = $limit;
		$result["data"]["sum"] = $count;
		$result["data"]["max_page"] = $max_page;
		$result["data"]["orderby"] = $orderby;
		$result["data"]["sort"] = $sort;
		$result["data"]["list"] = $data;
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 添加流量包页面
	 * @description 添加流量包页面
	 * @url /admin/dcim/flowpacket_page
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @return products:可用产品@
	 * @products  id:产品ID
	 * @products  name:产品名称
	 */
	public function addFlowPacketPage()
	{
		$result["status"] = 200;
		$result["data"]["products"] = getProductList();
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 修改流量包页面
	 * @desc 修改流量包页面
	 * @url /admin/dcim/flowpacket_page/:id
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:name type:int require:1 desc:流量包ID
	 * @return  products:可用产品@
	 * @products  id:产品ID
	 * @products  name:产品名称
	 * @return  flowpacket.id:流量包ID
	 * @return  flowpacket.name:流量包名称
	 * @return  flowpacket.capacity:流量包容量
	 * @return  flowpacket.price:价格
	 * @return  flowpacket.allow_products:允许产品ID
	 * @return  flowpacket.status:状态(0禁用1启用)
	 * @return  flowpacket.create_time:创建时间
	 * @return  flowpacket.sales_time:销售次数
	 * @return  flowpacket.stock:库存
	 */
	public function editFlowPacketPage($id)
	{
		$data = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->field("id,name,capacity,price,allow_products,status,create_time,sale_times,stock")->where("id", $id)->find();
		if (empty($data)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$data["allow_products"] = explode(",", $data["allow_products"]) ?? [];
		if (!empty($data["allow_products"])) {
			foreach ($data["allow_products"] as $k => $v) {
				$data["allow_products"][$k] = \intval($v);
			}
		}
		$result["status"] = 200;
		$result["products"] = getProductList();
		$result["flowpacket"] = $data;
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 添加流量包
	 * @description 添加流量包
	 * @url /admin/dcim/flowpacket
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:name type:string require:1 desc:名称
	 * @param  .name:capacity type:int require:1 desc:流量包大小(G)最少1
	 * @param  .name:price type:float require:1 desc:价格最少0.01
	 * @param  .name:status type:int require:1 desc:状态(0禁用1启用)
	 * @param  .name:stock type:int require:0 desc:库存(0不限) default:0
	 * @param  .name:allow_products type:array require:0 desc:允许的产品ID
	 */
	public function addFlowPacket($messages)
	{
		$params = input("post.");
		$validate = new \app\admin\validate\DcimFlowPacketValidate();
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		if (!empty($params["allow_products"]) && is_array($params["allow_products"])) {
			$products = \App\Support\ThinkDbBridge::name("products")->whereIn("id", $params["allow_products"])->column("id");
			$params["allow_products"] = implode(",", $products);
		} else {
			$params["allow_products"] = "";
		}
		$insert = ["name" => $params["name"], "capacity" => $params["capacity"], "price" => $params["price"], "allow_products" => $params["allow_products"], "status" => $params["status"], "create_time" => time(), "stock" => $params["stock"] ?? 0];
		$id = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->insertGetId($insert);
		active_log(sprintf($messages["Dcim_admin_addFlowPacket"], $id));
		$result["status"] = 200;
		$result["msg"] = lang("ADD SUCCESS");
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 修改流量包
	 * @description 修改流量包
	 * @url /admin/dcim/flowpacket
	 * @method  PUT
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:int require:1 desc:流量包ID
	 * @param  .name:name type:string require:0 desc:名称
	 * @param  .name:capacity type:int require:0 desc:流量包大小(G)最少1
	 * @param  .name:price type:float require:0 desc:价格最少0.01
	 * @param  .name:status type:int require:0 desc:状态(0禁用1启用)
	 * @param  .name:stock type:int require:0 desc:库存(0不限)
	 * @param  .name:allow_products type:array require:0 desc:允许的产品ID
	 */
	public function editFlowPacket($messages)
	{
		$params = input("post.");
		$id = $params["id"];
		$exist = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->where("id", $id)->find();
		if (empty($exist)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$validate = new \app\admin\validate\DcimFlowPacketValidate();
		$validate_result = $validate->scene("edit")->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		$dec = "";
		$update["update_time"] = time();
		if (!empty($params["name"])) {
			$update["name"] = $params["name"];
			if ($params["name"] != $exist["name"]) {
				$dec .= " 流量包名称" . $exist["name"] . "改为" . $params["name"];
			}
		}
		if (!empty($params["capacity"])) {
			$update["capacity"] = $params["capacity"];
			if ($params["capacity"] != $exist["capacity"]) {
				$dec .= " 流量包容量(G)" . $exist["capacity"] . "改为" . $params["capacity"];
			}
		}
		if (!empty($params["price"])) {
			$update["price"] = $params["price"];
			if ($params["price"] != $exist["price"]) {
				$dec .= " 价格" . $exist["price"] . "改为" . $params["price"];
			}
		}
		if (isset($params["status"])) {
			$update["status"] = $params["status"];
			if ($params["status"] == 1) {
				$dec .= " 启用";
			} else {
				$dec .= " 禁用";
			}
		}
		if (isset($params["stock"])) {
			$update["stock"] = $params["stock"] ?? 0;
			if ($params["stock"] != $exist["stock"]) {
				$dec .= " 库存" . $exist["stock"] . "改为" . $params["stock"];
			}
		}
		if (!empty($params["allow_products"]) && is_array($params["allow_products"])) {
			$products = \App\Support\ThinkDbBridge::name("products")->whereIn("id", $params["allow_products"])->column("id");
			$update["allow_products"] = implode(",", $products);
		} else {
			if (isset($params["allow_products"])) {
				$update["allow_products"] = "";
			}
		}
		\App\Support\ThinkDbBridge::name("dcim_flow_packet")->where("id", $id)->update($update);
		active_log(sprintf($messages["Dcim_admin_editFlowPacket"], $id, $dec));
		unset($dec);
		$result["status"] = 200;
		$result["msg"] = lang("UPDATE SUCCESS");
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 删除流量包
	 * @description 删除流量包
	 * @url /admin/dcim/flowpacket
	 * @method  DELETE
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:流量包ID
	 */
	public function delFlowPacket($messages)
	{
		$id = input("post.id", 0, "intval");
		$r = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->where("id", $id)->delete();
		active_log(sprintf($messages["Dcim_admin_delFlowPacket"], $id));
		$result["status"] = 200;
		$result["msg"] = lang("DELETE SUCCESS");
		return jsonrule($result);
	}
}
