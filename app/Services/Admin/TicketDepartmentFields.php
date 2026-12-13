<?php

namespace App\Services\Admin;

final class TicketDepartmentFields
{
	public function addTicketCustomParam(array $params): array
	{
		try {
			$rule = ["fieldname" => "require", "fieldtype" => "require", "description" => "require", "ticketId" => "require"];
			$msg = ["fieldname.require" => "字段名称不能为空", "fieldtype.require" => "字段类型不能为空", "description.require" => "字段描述不能为空", "ticketId.require" => "工单部门ID不能为空"];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				return ["status" => 406, "msg" => $validate->getError()];
			}
			$model = \App\Support\ThinkDbBridge::name("customfields")->where(["fieldname" => $params["fieldname"], "type" => "ticket"])->find();
			if ($model) {
				throw new \think\Exception("字段名称已存在!");
			}
			if ($params["fieldtype"] == "dropdown" && trim($params["fieldoptions"]) == "") {
				throw new \think\Exception("请输入下拉选项!");
			}
			if (!\App\Support\ThinkDbBridge::name("ticket_department")->find($params["ticketId"])) {
				throw new \think\Exception("该工单部门不存在!");
			}
			$data = ["type" => "ticket", "relid" => $params["ticketId"], "fieldname" => $params["fieldname"], "fieldtype" => $params["fieldtype"], "description" => $params["description"], "fieldoptions" => $params["fieldoptions"] ?: "", "regexpr" => $params["regexpr"] ?: "", "adminonly" => $params["adminonly"] ?: "", "required" => $params["required"] ?: "", "sortorder" => $params["sortorder"] ?: 0, "create_time" => time()];
			\App\Support\ThinkDbBridge::name("customfields")->insert($data);
			return ["status" => 200, "msg" => lang("ADD SUCCESS")];
		} catch (\Throwable $e) {
			return ["status" => 406, "msg" => $e->getMessage()];
		}
	}

	public function getTicketParamVal(array $params): array
	{
		try {
			if (!$params["fieldId"]) {
				throw new \think\Exception("自定义字段id不能为空");
			}
			$model = \App\Support\ThinkDbBridge::name("customfields")->find($params["fieldId"]);
			if (!$model) {
				throw new \think\Exception("数据不存在!");
			}
			return ["status" => 200, "msg" => "success", "data" => $model];
		} catch (\Throwable $e) {
			return ["status" => 406, "msg" => $e->getMessage()];
		}
	}

	public function editTicketCustomParam(array $params): array
	{
		try {
			$rule = ["fieldname" => "require", "fieldtype" => "require", "description" => "require", "ticketId" => "require", "fieldId" => "require"];
			$msg = ["fieldname.require" => "字段名称不能为空", "fieldtype.require" => "字段类型不能为空", "description.require" => "字段描述不能为空", "ticketId.require" => "工单部门ID不能为空", "fieldId.require" => "自定义字段id不能为空"];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				return ["status" => 406, "msg" => $validate->getError()];
			}
			$model = \App\Support\ThinkDbBridge::name("customfields")->where(["fieldname" => $params["fieldname"], "type" => "ticket"])->where("id", "<>", $params["fieldId"])->find();
			if ($model) {
				throw new \think\Exception("字段名称已存在!");
			}
			if ($params["fieldtype"] == "dropdown" && trim($params["fieldoptions"]) == "") {
				throw new \think\Exception("请输入下拉选项!");
			}
			if (!\App\Support\ThinkDbBridge::name("ticket_department")->find($params["ticketId"])) {
				throw new \think\Exception("该工单部门不存在!");
			}
			$data = ["type" => "ticket", "relid" => $params["ticketId"], "fieldname" => $params["fieldname"], "fieldtype" => $params["fieldtype"], "description" => $params["description"], "fieldoptions" => $params["fieldoptions"] ?: "", "regexpr" => $params["regexpr"] ?: "", "adminonly" => $params["adminonly"] ?: "", "required" => $params["required"] ?: "", "sortorder" => $params["sortorder"] ?: 0, "create_time" => time()];
			\App\Support\ThinkDbBridge::name("customfields")->where("id", $params["fieldId"])->update($data);
			return ["status" => 200, "msg" => "success"];
		} catch (\Throwable $e) {
			return ["status" => 406, "msg" => $e->getMessage()];
		}
	}

	public function delTicketCustomParam(array $params): array
	{
		try {
			if (!$params["fieldId"]) {
				throw new \think\Exception("自定义字段id不能为空");
			}
			\App\Support\ThinkDbBridge::startTrans();
			\App\Support\ThinkDbBridge::name("customfieldsvalues")->where("fieldid", $params["fieldId"])->delete();
			\App\Support\ThinkDbBridge::name("customfields")->delete($params["fieldId"]);
			\App\Support\ThinkDbBridge::commit();
			return ["status" => 200, "msg" => "删除成功"];
		} catch (\Throwable $e) {
			\App\Support\ThinkDbBridge::rollback();
			return ["status" => 406, "msg" => $e->getMessage()];
		}
	}
}
