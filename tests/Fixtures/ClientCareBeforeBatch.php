<?php

namespace Tests\Fixtures;

use App\Http\Controllers\Admin\ClientCareController;

// Frozen form readers before batching; keep the old response and query ordering.
final class ClientCareBeforeBatch extends ClientCareController
{
	private $method = ["email", "message", "wechat"];

	public function createCare()
	{
		$groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->where("hidden", 0)->select();
		$groupsfilter = [];
		foreach ($groups as $key => $group) {
			$group = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $group);
			$products = \App\Support\ThinkDbBridge::name("products")->field("id,name")->where("gid", $group["id"])->select();
			$productsfilter = [];
			foreach ($products as $k => $product) {
				$productsfilter[$k] = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $product);
			}
			$group["child"] = [];
			$group["child"] = $productsfilter;
			$groupsfilter[$key] = $group;
		}
		$triggers = config("app.client_care_trigger");
		$method = $this->method;
		$emailtemplate = \App\Support\ThinkDbBridge::name("email_templates")->field("id,name")->where("name", "like", "%Care%")->select();
		$messagetmep = \App\Support\ThinkDbBridge::name("message_template")->field("id,title")->select();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "products" => $groupsfilter, "trigger" => $triggers, "method" => $method, "email_template" => $emailtemplate, "message_tmeplate" => $messagetmep]);
	}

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
		$groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->where("hidden", 0)->select();
		$groupsfilter = [];
		foreach ($groups as $key => $group) {
			$group = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $group);
			$products = \App\Support\ThinkDbBridge::name("products")->field("id,name")->where("gid", $group["id"])->select();
			$productsfilter = [];
			foreach ($products as $k => $product) {
				$productsfilter[$k] = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $product);
			}
			$group["child"] = [];
			$group["child"] = $productsfilter;
			$groupsfilter[$key] = $group;
		}
		$triggers = config("app.client_care_trigger");
		$method = $this->method;
		$emailtemplate = \App\Support\ThinkDbBridge::name("email_templates")->field("id,name")->where("name", "like", "%Care%")->select();
		$messagetmep = \App\Support\ThinkDbBridge::name("message_template")->field("id,title")->select();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "care" => $care, "products" => $groupsfilter, "link_products" => $link, "triggers" => $triggers, "method" => $method, "email_template" => $emailtemplate, "message_template" => $messagetmep]);
	}
}
