<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminAccess;

/**
 * @title 权限管理(管理员分组)
 * @description 接口说明
 */
class RbacController extends AdminBaseController
{
	protected $data;
	public function initialize()
	{
		parent::initialize();
	}
	/**
	 * @title 管理员组列表
	 * @description 接口说明:管理员组列表
	 * @author wyh
	 * @url /admin/rbac
	 * @method GET
	 * @return roles:  菜单列表@
	 * @roles  name:组名称
	 * @roles  user_login:已指派的管理员
	 * @return rule: 权限列表@
	 * @rule list:子权限列表@ name:子权限名称 title:子权限标题
	 * @list name:权限名称 title:权限标题
	 * @throws
	 **/
	public function index()
	{
		$param = $this->request->param();
		$order = isset($param["order"][0]) ? trim($param["order"]) : "a.id";
		$sort = isset($param["sort"][0]) ? trim($param["sort"]) : "DESC";
		$roles = \App\Support\ThinkDbBridge::name("role")->alias("a")->fieldRaw("a.id,a.name,a.status,a.remark,group_concat(c.user_login) as user_login")->leftJoin("role_user b", "a.id = b.role_id")->leftJoin("user c", "c.id =  b.user_id")->group("a.id")->order($order, $sort)->select()->toArray();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "roles" => $roles]);
	}
	/**
	 * @title 添加角色页面（添加管理员分组页面）
	 * @description 接口说明:添加角色页面（添加管理员分组页面）
	 * @author wyh
	 * @url admin/rbac/role_page
	 * @method GET
	 * @return roles:  菜单列表@
	 * @return rule: 权限列表@
	 * @rule list:子权限列表@ name:子权限名称 title:子权限标题
	 * @list name:权限名称 title:权限标题
	 **/
	public function addRolePage()
	{
		$auths = \App\Support\ThinkDbBridge::name("auth_rule")->field("id,pid,name,title")->where("status", 1)->select()->toArray();
		$auths_tree = \App\Support\PermissionTree::forDisplay($this->listToTree($auths));
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "auths" => $auths_tree]);
	}
	/**
	 * @title 添加角色（添加管理员分组）
	 * @description 接口说明:添加角色（添加管理员分组）
	 * @author wyh
	 * @url admin/rbac
	 * @method POST
	 * @param .name:name type:str require:1  other: desc:名称
	 * @param .name:remark type:str require:0  other: desc:描述
	 * @param .name:status type:int require:1  other: desc:状态（1：开启，0：禁用）
	 * @param .name:auth[] type:int require:0  other: desc:权限ID组
	 **/
	public function addRole()
	{
		if ($this->request->isPost()) {
			$data = $this->request->only("name,remark,status,auth");
			$auth = array_filter((array) ($data["auth"] ?? []), function ($x) {
				return $x > 0 && is_numeric($x);
			});
			$auth = AdminAccess::canonicalRuleIds($auth);
			if (!AdminAccess::mayAssignRules((int) cmf_get_current_admin_id(), $auth)) {
				return jsonrule(["status" => 403, "msg" => "不能分配超出自身权限范围的规则"], 403);
			}
			unset($data["auth"]);
			$data["remark"] = (string) ($data["remark"] ?? "");
			$rule = ["name" => "require|max:15", "remark" => "max:255", "status" => "require|in:0,1"];
			$msg = ["name.require" => "名称不能为空", "status.require" => "状态不能为空"];
			$data["auth_role"] = implode(",", $auth);
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($data);
			if (!$validate_result) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			if (!empty($auth) && is_array($auth)) {
				$auth = \App\Support\ThinkDbBridge::name("auth_rule")->whereIn("id", $auth)->select()->toArray();
				$auth = array_column($auth, "name", "id");
			}
			$res = secondVerifyResultAdmin("create_admin_group");
			if ($res["status"] != 200) {
				return jsonrule($res);
			}
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$result = \App\Support\ThinkDbBridge::name("role")->insertGetId($data);
				$insert = [];
				foreach ($auth as $key => $v) {
					$insert[] = ["role_id" => $result, "rule_name" => $v, "rule_id" => $key, "type" => "admin_url"];
				}
				if (!empty($insert)) {
					\App\Support\ThinkDbBridge::name("auth_access")->insertAll($insert);
				}
				\App\Support\ThinkDbBridge::commit();
				active_log(sprintf($this->lang["Rabc_admin_addRole"], $result));
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 编辑角色页面（编辑管理员分组页面）
	 * @description 接口说明:编辑角色页面（编辑管理员分组页面）
	 * @author wyh
	 * @url admin/rbac/:id
	 * @method GET
	 * @param .name:id type:str require:1  other: desc:管理员组ID
	 * @param .name:is_display type:str require:0  other: desc:0不显示1菜单显示
	 * @param .name:name type:str require:0  other: desc:搜索关键字
	 * @return role:管理员组信息@
	 * @role  name:名称
	 * @role  remark:描述
	 * @return is_display  remark:是否是菜单
	 * @return auths:所有权限ID
	 * @return auth_select:已选择权限ID
	 * @return user:用户
	 * @return rule: 权限列表@
	 * @rule list:子权限列表@ name:子权限名称 title:子权限标题
	 * @list name:权限名称 title:权限标题
	 **/
	public function editRolePage()
	{
		$params = $this->request->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		$is_display = isset($params["display"]) ? intval($params["display"]) : "0,1";
		$name = isset($params["name"]) ? intval($params["name"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => "ID_ERROR", "rule" => $this->rule]);
		}
		if ($id == 1) {
			return jsonrule(["status" => 400, "msg" => "不允许的操作！", "rule" => $this->rule]);
		}
		$data = \App\Support\ThinkDbBridge::name("role")->where("id", $id)->find();
		if (!$data) {
			return jsonrule(["status" => 400, "msg" => "不存在的角色！", "rule" => $this->rule]);
		}
		$role = \App\Support\ThinkDbBridge::name("role")->field("name,remark,status")->where("id", $id)->find();
		$auth_role = \App\Support\ThinkDbBridge::name("auth_access")->alias("a")->field("b.id,b.pid,b.is_display")->leftJoin("auth_rule b", "a.rule_id=b.id")->where("a.role_id", $id)->where("b.is_display", "in", $is_display)->where("b.title", "like", "%" . $name . "%")->select()->toArray();
		$user = \App\Support\ThinkDbBridge::name("role_user")->alias("a")->field("b.id,b.user_login,b.user_nickname")->leftJoin("user b", "a.user_id=b.id")->where("a.role_id", $id)->select()->toArray();
		$auths = \App\Support\ThinkDbBridge::name("auth_rule")->field("id,pid,is_display,name,title")->where("is_display", "in", $is_display)->where("title", "like", "%" . $name . "%")->select()->toArray();
		$auths_tree = \App\Support\PermissionTree::forDisplay($this->listToTree($auths));
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "role" => $role, "auths" => $auths_tree, "auth_select" => array_column($auth_role, "id") ?: [], "user" => $user]);
	}
	/**
	 * @title 编辑角色（编辑管理员分组）
	 * @description 接口说明:编辑角色（编辑管理员分组）
	 * @author wyh
	 * @url admin/rbac/edit
	 * @method POST
	 * @param .name:id type:int require:1  other: desc:管理员组ID
	 * @param .name:name type:str require:1  other: desc:名称
	 * @param .name:remark type:str require:0  other: desc:描述
	 * @param .name:status type:int require:1  other: desc:状态（1：开启，0：禁用）
	 * @param .name:auth[] type:int require:0  other: desc:权限ID组
	 **/
	public function editRole()
	{
		if ($this->request->isPost()) {
			$data = $this->request->only("id,name,remark,status,auth");
			$id = isset($data["id"]) ? intval($data["id"]) : "";
			if (!$id) {
				return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
			}
			if ($id === 1 && !AdminAccess::isSuperAdmin((int) cmf_get_current_admin_id())) {
				return jsonrule(["status" => 403, "msg" => "只有超级管理员可以修改此角色"]);
			}
			$auth = array_filter((array) ($data["auth"] ?? []), function ($x) {
				return $x > 0 && is_numeric($x);
			});
			$auth = AdminAccess::canonicalRuleIds($auth);
			if (!AdminAccess::mayAssignRules((int) cmf_get_current_admin_id(), $auth)) {
				return jsonrule(["status" => 403, "msg" => "不能分配超出自身权限范围的规则"], 403);
			}
			unset($data["auth"]);
			$data["remark"] = (string) ($data["remark"] ?? "");
			$rule = ["name" => "require|max:15", "remark" => "max:255", "status" => "require|in:0,1"];
			$msg = ["name.require" => "名称不能为空", "status.require" => "状态不能为空"];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($data);
			if (!$validate_result) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			$data["auth_role"] = implode(",", $auth);
			if (!empty($auth) && is_array($auth)) {
				$auth = \App\Support\ThinkDbBridge::name("auth_rule")->whereIn("id", $auth)->select()->toArray();
				$auth = array_column($auth, "name", "id");
			}
			$dec = "";
			$roles = db("role")->field("name,remark,status")->where("id", $id)->find();
			if (empty($roles)) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if ($data["name"] != $roles["name"]) {
				$dec .= "权限组名由“" . $roles["name"] . "”改为“" . $data["name"] . "”，";
			}
			if ($data["remark"] != $roles["remark"]) {
				$dec .= "权限组描述由“" . $roles["remark"] . "”改为“" . $data["remark"] . "”，";
			}
			if ($data["status"] != $roles["status"]) {
				if ($roles["status"] == 1) {
					$dec .= "由“启用”改为“禁用”，";
				} else {
					$dec .= "由“禁用”改为“启用”，";
				}
			}
			$res = secondVerifyResultAdmin("modify_admin_group");
			if ($res["status"] != 200) {
				return jsonrule($res);
			}
			$data["update_time"] = time();
			\App\Support\ThinkDbBridge::startTrans();
			try {
				db("role")->where("id", $id)->update($data);
				$insert = [];
				foreach ($auth as $key => $v) {
					$insert[] = ["role_id" => $id, "rule_name" => $v, "rule_id" => $key, "type" => "admin_url"];
				}
				\App\Support\ThinkDbBridge::name("auth_access")->where("role_id", $id)->delete();
				if (!empty($insert)) {
					\App\Support\ThinkDbBridge::name("auth_access")->insertAll($insert);
				}
				\App\Support\ThinkDbBridge::commit();
				active_log(sprintf($this->lang["Rabc_admin_editRole"], $id, $dec));
				unset($dec);
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 删除角色(删除管理员组)
	 * @description 接口说明：删除角色(删除管理员组)
	 * @author 上官🔪
	 * @url admin/rbac/:id/
	 * @method delete
	 * @param .name:id type:int require:1  other: desc:管理员组id
	 **/
	public function delete()
	{
		$id = $this->request->param("id", 0, "intval");
		if ($id == 1) {
			return jsonrule(["status" => 400, "msg" => lang("IMPOSSIBILITY DELETE")]);
		}
		$count = \App\Support\ThinkDbBridge::name("RoleUser")->where("role_id", $id)->count();
		if ($count > 0) {
			return jsonrule(["status" => 400, "msg" => lang("EXIST_AMDIN")]);
		} else {
			$status = \App\Support\ThinkDbBridge::name("role")->delete($id);
			if (!empty($status)) {
				active_log(sprintf($this->lang["Rabc_admin_deleteRole"], $id));
				return jsonrule(["status" => 204, "msg" => lang("DELETE SUCCESS")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
			}
		}
	}
	/**
	 * @title 将数组转换成树形结构
	 * @description 处理数组
	 * @author 刘国栋
	 * @method listToTree
	 * @param $list:数组 $pk:子ID $pid:父类ID  $display: 菜单字段 $child:子集菜单名 $root 一级父id
	 **/
	private function listToTree($list, $pk = "id", $pid = "pid", $display = "is_display", $child = "sublevel", $root = 0)
	{
		$tree = [];
		if (is_array($list)) {
			$refer = [];
			foreach ($list as $key => $data) {
				$refer[$data[$pk]] =& $list[$key];
			}
			foreach ($list as $key => $data) {
				$parentId = $data[$pid];
				if ($root == $parentId) {
					$tree[] =& $list[$key];
				} else {
					if (isset($refer[$parentId])) {
						$parent =& $refer[$parentId];
						$parent[$child][$data[$pk]] =& $list[$key];
						$parent[$child] = array_values($parent[$child]);
					}
				}
			}
		}
		return $tree;
	}
	/**
	 * @title 权限复制
	 * @description 权限复制
	 * @author xue
	 * @url admin/rbac/copyRole
	 * @param .name:role_id type:int require:1  other: desc:复制的分组id
	 * @param .name:role_name type:string require:1  other: desc:分组名称
	 * @param .name:role_remark type:string require:0  other: desc:说明
	 **/
	public function copyRole()
	{
		try {
			$param = $this->request->param();
			if (!$param["role_id"]) {
				throw new \think\Exception("请选择要复制的分组。");
			}
			if (!$param["role_name"]) {
				throw new \think\Exception("请填写新的分组名称！");
			}
			$role = \App\Support\ThinkDbBridge::name("role")->field("id", true)->where("id", $param["role_id"])->find();
			if (!$role) {
				throw new \think\Exception("要复制的分组不存在！");
			}
			$rule_list = \App\Support\ThinkDbBridge::name("auth_access")->field("id", true)->where("role_id", $param["role_id"])->select()->toArray();
			$ruleIds = array_filter(array_merge(explode(",", $role["auth_role"] ?? ""), array_column($rule_list, "rule_id")));
			if (!AdminAccess::mayAssignRules((int) cmf_get_current_admin_id(), $ruleIds)) {
				return jsonrule(["status" => 403, "msg" => "不能复制超出自身权限范围的规则"], 403);
			}
			$role["name"] = $param["role_name"];
			$role["remark"] = $param["role_remark"];
			$role["create_time"] = $role["update_time"] = time();
			if (\App\Support\ThinkDbBridge::name("role")->where("name", $param["role_name"])->find()) {
				throw new \think\Exception("分组名称已存在");
			}
			$role_id = \App\Support\ThinkDbBridge::name("role")->insertGetId($role);
			if (!empty($rule_list)) {
				$insert = [];
				foreach ($rule_list as $val) {
					$insert[] = ["role_id" => $role_id, "rule_name" => $val["rule_name"], "rule_id" => $val["rule_id"], "type" => "admin_url"];
				}
				\App\Support\ThinkDbBridge::name("auth_access")->insertAll($insert);
			}
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	/**
	 * @title 角色授权页
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function ad_authorize()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（角色授权页）"]);
	}


	/**
	 * @title 角色授权保存
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function ad_authorizePost()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（角色授权保存）"]);
	}

}
