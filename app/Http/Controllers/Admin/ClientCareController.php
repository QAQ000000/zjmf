<?php

namespace App\Http\Controllers\Admin;

use App\Support\LogListSort;
use App\Support\ThinkDbBridge;

/**
 * @title 客户关怀模块
 * @description 接口说明: 客户关怀模块
 */
class ClientCareController extends AdminBaseController
{
	private $method = ["email", "message", "wechat"];
	private $validate;
	public function initialize()
	{
		parent::initialize();
		$this->validate = new \app\admin\validate\ClientCareValidate();
	}
	/**
	 * @title 搜索条件
	 * @description 接口说明:搜索条件
	 * @author wyh
	 * @url /admin/client_care/search_condition
	 * @method GET
	 * @return  .trigger:搜索条件
	 */
	public function searchCondition()
	{
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "trigger" => config("app.client_care_trigger")]);
	}
	/**
	 * @title 客戶关怀首页(搜索)
	 * @description 接口说明:客戶关怀首页
	 * @author wyh
	 * @url /admin/client_care/care_list
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:1 other: desc:每页多少条
	 * @param .name:order type:int require:1 default:1 other: desc:排序字段
	 * @param .name:order_method type:int require:1 default:10 other: desc:ASC,DESC
	 * @param .name:name type:string require:0 default:1 other: desc:按关怀名称搜索
	 * @param .name:trigger type:string require:0 default:1 other: desc:按触发条件搜索
	 * @return  care_list:客户关怀列表@
	 * @care_list  care_id:客户关怀列表id
	 * @care_list  name:关怀名称
	 * @care_list  trigger:触发条件
	 * @care_list  method:关怀方式
	 * @care_list  time:天数
	 * @care_list  email_template:邮件模板
	 * @care_list  message_template:短信模板
	 * @care_list  range_type:1大陆，0非大陆
	 * @care_list  status:状态:1可用，0不可用
	 * @care_list  create_time:创建时间
	 * @care_list  update_time:更新时间
	 */
	public function careList()
	{
		$data = $this->request->param();
		$page = max(1, (int) ($data["page"] ?? 1));
		$limit = max(1, (int) (($data["limit"] ?? 0) ?: (config("app.page_size") ?? 10)));
		$sort = LogListSort::resolveAdminList($data, [
			"care_id" => "cc.id", "name" => "cc.name", "trigger" => "cc.trigger", "time" => "cc.time", "method" => "cc.method",
			"email_template" => "et.name", "message_template" => "mt.title", "range_type" => "cc.range_type",
			"status" => "cc.status", "create_time" => "cc.create_time", "update_time" => "cc.update_time",
		], "care_id", "desc");
		if ($sort === null) {
			return jsonrule(["status" => 400, "msg" => lang("OERDER_FIELD_ERROR")]);
		}
		[$order, $ordermethod] = $sort;
		$rules = ThinkDbBridge::name("client_care")->alias("cc")->where(function (\think\db\Query $query) use($data) {
			if (!empty($data["name"])) {
				$name = trim($data["name"]);
				$query->where("cc.name", "like", "%{$name}%");
			}
			if (!empty($data["trigger"])) {
				$trigger = trim($data["trigger"]);
				$query->where("cc.trigger", "like", "%{$trigger}%");
			}
		});
		$total = $rules->count("cc.id");
		$results = $rules->leftJoin("email_templates et", "et.id = cc.email_template_id")
			->leftJoin("message_template mt", "mt.id = cc.message_template_id")
			->field("cc.id as care_id,cc.name,cc.trigger,cc.time,cc.method,et.name as email_template,mt.title as message_template,cc.range_type,cc.status,cc.create_time,cc.update_time")
			->page($page)->limit($limit)->order($order, $ordermethod)->order("cc.id", $ordermethod)->select();
		$resultsfilter = [];
		foreach ($results as $k => $result) {
			$result = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $result);
			$result["trigger"] = $this->argToLang($result["trigger"]);
			$resultsfilter[$k] = $result;
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "care_list" => $resultsfilter, "total" => $total]);
	}
	/**
	 * @title 添加关怀条件页面
	 * @description 接口说明:添加关怀条件页面
	 * @author wyh
	 * @url /admin/client_care/create_care
	 * @method GET
	 * @return .products:产品组--产品信息
	 * @return .trigger:触发条件
	 * @return .method:关怀方式
	 * @return .email_template:邮件模板
	 * @return .message_tmeplate:短信模板
	 */
	public function createCare()
	{
		$groupsfilter = $this->careProducts();
		$triggers = config("app.client_care_trigger");
		$method = $this->method;
		$emailtemplate = \App\Support\ThinkDbBridge::name("email_templates")->field("id,name")->where("name", "like", "%Care%")->select();
		$messagetmep = \App\Support\ThinkDbBridge::name("message_template")->field("id,title")->select();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "products" => $groupsfilter, "trigger" => $triggers, "method" => $method, "email_template" => $emailtemplate, "message_tmeplate" => $messagetmep]);
	}
	/**
	 * @title 添加关怀条件页面提交
	 * @description 接口说明:添加关怀条件页面提交
	 * @author wyh
	 * @url /admin/client_care/create_care_post
	 * @method POST
	 * @param .name:name type:string require:1 default:1 other: desc:
	 * @param .name:trigger type:string require:1 default:1 other: desc:触发条件
	 * @param .name:ids[] type:string require:1 default:1 other: desc:产品ID（数组）
	 * @param .name:time type:string require:1 default:1 other: desc:天数
	 * @param .name:method[] type:string require:1 default:1 other: desc:(多选框)关怀方式(邮件email、短信message、微信wechat(暂不考虑))
	 * @param .name:range_type type:string require:1 default:1 other: desc:1大陆，0非大陆(选择)
	 * @param .name:mailtemp_id type:string require:1 default:1 other: desc:邮件模板ID:根据关怀方式弹出对应的模板选择.
	 * @param .name:message_id type:string require:1 default:1 other: desc:短信模板ID
	 * @param .name:status type:string require:1 default:1 other: desc:状态：1可用(默认),0未用
	 */
	public function createCarePost()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			// A missing trigger used to raise an undefined-key error and answer 500; the
			// contract is a 400 business message.
			$trigger = strtolower(trim((string) ($param["trigger"] ?? "")));
			// app.client_care_trigger is not defined in this codebase (the upstream config was
			// not carried over), so array_column() received null and threw a TypeError. Treat a
			// missing trigger catalogue as empty: every trigger is then unknown, which is the
			// same answer the original intended.
			if (!in_array($trigger, array_column((array) config("app.client_care_trigger"), "name"), true)) {
				return jsonrule(["status" => 400, "msg" => lang("CLIENT_CARE_TIRGGER_NO_EXIST")]);
			}
			$type = explode("_", $trigger)[0];
			if ($type == "product") {
				if (!$this->validate->scene("create_care_product")->check($param)) {
					return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
				}
			} else {
				if (!$this->validate->scene("create_care_register")->check($param)) {
					return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
				}
			}
			$care["name"] = $param["name"];
			$care["trigger"] = $trigger;
			$care["time"] = isset($param["time"]) ? intval($param["time"]) : 0;
			$method = $param["method"];
			if (!is_array($method)) {
				$method = [$method];
			}
			foreach ($method as $k => $v) {
				if (!in_array($v, $this->method)) {
					return jsonrule(["status" => 400, "msg" => lang("CLIENT_CARE_METHOD_NO_EXIST")]);
				}
			}
			$care["method"] = implode(",", $method);
			$care["range_type"] = isset($param["range_type"]) ? intval($param["range_type"]) : 1;
			$care["email_template_id"] = isset($param["mailtemp_id"]) ? intval($param["mailtemp_id"]) : "";
			$care["message_template_id"] = isset($param["message_id"]) ? intval($param["message_id"]) : "";
			$care["status"] = intval($param["status"]);
			$care["create_time"] = time();
			$trim = array_map("trim", $care);
			$carefilter = array_map("htmlspecialchars", $trim);
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$careid = \App\Support\ThinkDbBridge::name("client_care")->insertGetId($carefilter);
				$ids = $param["ids"];
				if (!is_array($ids)) {
					$ids = [$ids];
				}
				if (!empty($ids)) {
					foreach ($ids as $id) {
						$links["care_id"] = $careid;
						$links["product_id"] = $id;
						\App\Support\ThinkDbBridge::name("client_care_product_links")->insert($links);
					}
				}
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	protected function argToLang($trigger)
	{
		$triggers = config("app.client_care_trigger") ?? [];
		foreach ($triggers as $key => $value) {
			if ($value["name"] == $trigger) {
				$trigger = $value["name_zh"];
			}
		}
		return $trigger;
	}
	/**
	 * @title 编辑关怀条件页面
	 * @description 接口说明:编辑关怀条件页面
	 * @author wyh
	 * @url /admin/client_care/edit_care/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:关怀条件ID
	 * @return .care:关怀条件信息
	 * @return .products:产品信息
	 * @return .link_products:选中的产品
	 * @return .triggers:触发条件
	 * @return .method:关怀方式
	 * @return .email_template:所有类型为care的邮件模板
	 * @return .message_template:所有短信模板
	 */
	public function editCare()
	{
		$params = $this->request->param();
		$id = isset($params["id"]) && !empty($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$care = \App\Support\ThinkDbBridge::name("client_care")->where("id", $id)->find();
		// find() 查不到时返回 null（PHP 8 下 array_map(null) 会致命错误），先兜底为数组
		$care = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $care ?: []);
		$method = isset($care["method"]) ? explode(",", $care["method"]) : "";
		if ($care) {
			$care["method"] = $method;
		}
		$linkproducts = \App\Support\ThinkDbBridge::name("client_care_product_links")->field("product_id")->where("care_id", $id)->select();
		$link = [];
		foreach ($linkproducts as $linkproduct) {
			array_push($link, $linkproduct["product_id"]);
		}
		$groupsfilter = $this->careProducts();
		$triggers = config("app.client_care_trigger");
		$method = $this->method;
		$emailtemplate = \App\Support\ThinkDbBridge::name("email_templates")->field("id,name")->where("name", "like", "%Care%")->select();
		$messagetmep = \App\Support\ThinkDbBridge::name("message_template")->field("id,title")->select();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "care" => $care, "products" => $groupsfilter, "link_products" => $link, "triggers" => $triggers, "method" => $method, "email_template" => $emailtemplate, "message_template" => $messagetmep]);
	}
	private function careProducts(): array
	{
		$groups = ThinkDbBridge::name("product_groups")->field("id,name")->where("hidden", 0)->select()->toArray();
		if (!$groups) {
			return [];
		}
		$productsByGroup = [];
		$products = ThinkDbBridge::name("products")->field("id,name,gid")->whereIn("gid", array_column($groups, "id"))->select();
		foreach ($products as $product) {
			$gid = $product["gid"];
			unset($product["gid"]);
			$productsByGroup[$gid][] = array_map(static function ($value) {
				return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
			}, $product);
		}
		foreach ($groups as &$group) {
			$group = array_map(static function ($value) {
				return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
			}, $group);
			$group["child"] = $productsByGroup[$group["id"]] ?? [];
		}
		return $groups;
	}

	/**
	 * @title 编辑关怀条件页面提交
	 * @description 接口说明:编辑关怀条件页面提交
	 * @author wyh
	 * @url /admin/client_care/edit_care_post
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:关怀条件ID
	 * @param .name:name type:string require:1 default:1 other: desc:关怀名称
	 * @param .name:trigger type:string require:1 default:1 other: desc:触发条件
	 * @param .name:ids[] type:string require:1 default:1 other: desc:产品ID（数组）
	 * @param .name:time type:string require:1 default:1 other: desc:天数
	 * @param .name:method[] type:string require:1 default:1 other: desc:(多选框)关怀方式(邮件email、短信message、微信wechat(暂不考虑))
	 * @param .name:range_type type:string require:1 default:1 other: desc:1大陆，0非大陆(选择)
	 * @param .name:mailtemp_id type:string require:1 default:1 other: desc:邮件模板ID:根据关怀方式弹出对应的模板选择.
	 * @param .name:message_id type:string require:1 default:1 other: desc:短信模板ID
	 * @param .name:status type:string require:1 default:1 other: desc:状态：1可用(默认),0未用
	 */
	public function editCarePost()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			$id = isset($param["id"]) && !empty($param["id"]) ? $param["id"] : "";
			if (!$id) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			// A missing trigger used to raise an undefined-key error and answer 500; the
			// contract is a 400 business message.
			$trigger = strtolower(trim((string) ($param["trigger"] ?? "")));
			// app.client_care_trigger is not defined in this codebase (the upstream config was
			// not carried over), so array_column() received null and threw a TypeError. Treat a
			// missing trigger catalogue as empty: every trigger is then unknown, which is the
			// same answer the original intended.
			if (!in_array($trigger, array_column((array) config("app.client_care_trigger"), "name"), true)) {
				return jsonrule(["status" => 400, "msg" => lang("CLIENT_CARE_TIRGGER_NO_EXIST")]);
			}
			$type = explode("_", $trigger)[0];
			if ($type == "product") {
				if (!$this->validate->scene("create_care_product")->check($param)) {
					return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
				}
			} else {
				if (!$this->validate->scene("create_care_register")->check($param)) {
					return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
				}
			}
			$care["name"] = $param["name"];
			$care["trigger"] = $trigger;
			$care["time"] = isset($param["time"]) ? intval($param["time"]) : 0;
			$method = $param["method"];
			if (!is_array($method)) {
				$method = [$method];
			}
			foreach ($method as $k => $v) {
				if (!in_array($v, $this->method)) {
					return jsonrule(["status" => 400, "msg" => lang("CLIENT_CARE_METHOD_NO_EXIST")]);
				}
			}
			$care["method"] = implode(",", $method);
			$care["range_type"] = isset($param["range_type"]) ? intval($param["range_type"]) : 1;
			$care["email_template_id"] = isset($param["mailtemp_id"]) ? intval($param["mailtemp_id"]) : "";
			$care["message_template_id"] = isset($param["message_id"]) ? intval($param["message_id"]) : "";
			$care["status"] = intval($param["status"]);
			$care["create_time"] = time();
			$trim = array_map("trim", $care);
			$carefilter = array_map("htmlspecialchars", $trim);
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$careid = \App\Support\ThinkDbBridge::name("client_care")->where("id", $id)->update($carefilter);
				$ids = $param["ids"];
				if (!is_array($ids)) {
					$ids = [$ids];
				}
				if (!empty($ids)) {
					\App\Support\ThinkDbBridge::name("client_care_product_links")->where("care_id", $id)->delete();
					foreach ($ids as $id) {
						$links["care_id"] = $careid;
						$links["product_id"] = $id;
						\App\Support\ThinkDbBridge::name("client_care_product_links")->insert($links);
					}
				}
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 删除关怀条件
	 * @description 接口说明:删除关怀条件
	 * @author wyh
	 * @url /admin/client_care/delete_care/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:关怀条件ID
	 */
	public function deleteCare()
	{
		$params = $this->request->param();
		$id = isset($params["id"]) && !empty($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("client_care")->where("id", $id)->delete();
			\App\Support\ThinkDbBridge::name("client_care_product_links")->where("care_id", $id)->delete();
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
}
