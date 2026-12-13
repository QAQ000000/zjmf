<?php

namespace App\Services\Admin\Suppliers;

use think\Request;

final class ManualSupplierRegistry
{
	/**
	 * @title 上游列表
	 * @description 接口说明:
	 * @author lgd
	 * @url admin/upper/index
	 * @method get
	 * @param .name:id type:string require:0  other: desc:id
	 * @param .name:name type:string require:0  other: desc:用户名
	 * @param .name:phone type:string require:0  other: desc:联系方式
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:type type:string require:0  other: desc:查询类型(all为查全部)
	 * @return data:基础数据@
	 * @data  id:id
	 * @data  name:姓名
	 * @data  phone:联系方式
	 * @data  bz:备注
	 */
	public function index(Request $request)
	{
		try {
			$params = $request->param();
			$where = [];
			$id = !empty($params["id"]) ? trim($params["id"]) : "";
			$type = !empty($params["type"]) ? trim($params["type"]) : "";
			$name = !empty($params["name"]) ? trim($params["name"]) : "";
			$phone = !empty($params["phone"]) ? trim($params["phone"]) : "";
			$page = input("page") ?? config("page");
			$limit = input("limit") ?? config("limit");
			$order = input("order");
			$sort = input("sort") ?? "desc";
			if (!empty($id)) {
				$where[] = ["id", "=", $id];
			}
			if (!empty($name)) {
				$where[] = ["name", "like", "%" . $name . "%"];
			}
			if (!empty($phone)) {
				$where[] = ["contact_way", "like", "%" . $phone . "%"];
			}
			if ($type == "all") {
				$data = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("id,name,contact_way as phone,des as bz,create_time")->where($where)->where("is_resource", 0)->order($order, $sort)->select()->toArray();
				$total = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("type", "manual")->where($where)->count();
			} else {
				$data = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("id,name,contact_way as phone,des as bz,create_time")->where($where)->where("is_resource", 0)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
				$total = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("type", "manual")->where($where)->count();
			}
			return jsonrule(["status" => 200, "total" => $total, "data" => $data]);
		} catch (\think\Exception $e) {
			var_dump($e->getMessage());
		}
	}
	/**
	 * @title 上游添加
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/addpost
	 * @method post
	 * @param .name:name type:string require:1  other: desc:用户名
	 * @param .name:phone type:string require:1  other: desc:联系方式
	 * @param .name:bz type:string require:0  other: desc:备注
	 */
	public function addPost(Request $request, mixed $lang)
	{
		try {
			$params = $request->param();
			$name = !empty($params["name"]) ? trim($params["name"]) : "";
			if (empty($name)) {
				return jsonrule(["status" => 400, "msg" => "姓名不能为空"]);
			}
			$phone = !empty($params["phone"]) ? $params["phone"] : "";
			$bz = !empty($params["bz"]) ? trim($params["bz"]) : "";
			$data = ["name" => $name, "phone" => $phone, "bz" => $bz, "create_time" => time()];
			$res = \App\Support\ThinkDbBridge::name("upper_reaches")->insertGetId($data);
			active_log(sprintf($lang["Ur_admin_add"], $res));
			if ($res) {
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		} catch (\think\Exception $e) {
			var_dump($e->getMessage());
		}
	}
	/**
	 * @title 上游修改
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/edituppost
	 * @method post
	 * @param .name:id type:int require:0  other: desc:id
	 * @param .name:name type:string require:0  other: desc:用户名
	 * @param .name:phone type:string require:0  other: desc:联系方式
	 * @param .name:bz type:string require:0  other: desc:备注
	 */
	public function editupPost(Request $request, mixed $lang)
	{
		try {
			$params = $request->param();
			$id = !empty($params["id"]) ? trim($params["id"]) : "";
			$name = !empty($params["name"]) ? trim($params["name"]) : "";
			$phone = !empty($params["phone"]) ? $params["phone"] : "";
			$bz = !empty($params["bz"]) ? trim($params["bz"]) : "";
			if (empty($name)) {
				return jsonrule(["status" => 400, "msg" => "姓名不能为空"]);
			}
			$desc = "";
			$ur = \App\Support\ThinkDbBridge::name("upper_reaches")->where("id", $id)->find();
			if (empty($ur)) {
				return jsonrule(["status" => 400, "msg" => "没有这个上游"]);
			}
			if ($ur["name"] != $name) {
				$desc .= "上游姓名由“" . $ur["name"] . "”改为“" . $name . "”，";
			}
			if ($ur["phone"] != $phone) {
				$desc .= "上游联系方式由“" . $ur["phone"] . "”改为“" . $phone . "”，";
			}
			if ($ur["bz"] != $bz) {
				$desc .= "上游备注由“" . $ur["bz"] . "”改为“" . $bz . "”，";
			}
			$data = ["name" => $name, "phone" => $phone, "bz" => $bz];
			$data = \App\Support\ThinkDbBridge::name("upper_reaches")->where("id", $id)->update($data);
			if (empty($desc)) {
				$desc .= "没有任何修改";
			}
			active_log(sprintf($lang["Ur_admin_edit"], $id, $desc));
			if ($data) {
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		} catch (\think\Exception $e) {
			var_dump($e->getMessage());
		}
	}
	/**
	 * @title 上游删除
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/del
	 * @method post
	 * @param .name:id type:int require:0  other: desc:id
	 */
	public function delup(Request $request, mixed $lang)
	{
		$params = $request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("pid", $id)->find();
		if (!empty($re)) {
			return jsonrule(["status" => 400, "msg" => "此上游有关联，不能删除"]);
		}
		$data = \App\Support\ThinkDbBridge::name("upper_reaches")->where("id", $id)->delete();
		active_log(sprintf($lang["Ur_admin_del"], $id));
		if ($data) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
}
