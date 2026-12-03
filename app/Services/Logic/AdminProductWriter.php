<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class AdminProductWriter
{
	public function reorder(string $table, mixed $id, mixed $previousId, mixed $groupId = null, mixed $destinationId = null): void
	{
		DB::transaction(function () use ($table, $id, $previousId, $groupId, $destinationId): void {
			$destination = DB::table($table);
			if ($table !== "product_first_groups") {
				$destination->where("gid", $destinationId);
			}
			if ($previousId) {
				$order = DB::table($table)->where("id", $previousId)->value("order");
				$destination->where("order", "<=", $order)->decrement("order");
			} else {
				$order = $destination->min("order") - 1;
			}

			$changes = ["order" => $order];
			if ($table !== "product_first_groups" && $groupId != $destinationId) {
				$changes["gid"] = $destinationId;
			}
			DB::table($table)->where("id", $id)->update($changes);
		});
	}

	public function saveProductGroup(array $param, array $lang): array
	{
		$des = "";
		$group_exist = self::row(DB::table("product_first_groups")->where("id", $param["gid"]));
		if (empty($group_exist)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$gateways = gateway_list();
		$gatewaysArr = array_column($gateways, "name");
		// gateways 参数缺省时为 null，PHP 8 下 array_diff 第二个参数不接受 null
		$allowGateways = is_array($param["gateways"] ?? null) ? $param["gateways"] : [];
		$intersection = array_diff($gatewaysArr, $allowGateways);
		$disabled_gateways = implode(",", $intersection);
		if (!empty($param["id"])) {
			$pg = self::row(DB::table("product_groups")->where("id", $param["id"]));
			$old_customfields = DB::table("product_groups_customfields")->where("relid", $param["id"])->get()->map(static fn ($row): array => (array) $row)->all();
		}
		$data["name"] = $param["name"] ?: "";
		if (!empty($data["name"]) && $data["name"] != ($pg["name"] ?? "")) {
			$des .= "产品组名称由“" . ($pg["name"] ?? "") . "”改为“" . $data["name"] . "”,";
		}
		$data["headline"] = ($param["headline"] ?? "") ?: "";
		if (!empty($data["headline"]) && $data["headline"] != ($pg["headline"] ?? "")) {
			$des .= "产品组标题由“" . ($pg["headline"] ?? "") . "”改为“" . $data["headline"] . "”,";
		}
		$data["tagline"] = ($param["tagline"] ?? "") ?: "";
		if (!empty($data["headline"]) && $data["tagline"] != ($pg["tagline"] ?? "")) {
			$des .= "产品组标语由“" . ($pg["tagline"] ?? "") . "”改为“" . $data["tagline"] . "”,";
		}
		$data["disabled_gateways"] = $disabled_gateways ?: "";
		$data["hidden"] = isset($param["hidden"]) ? intval($param["hidden"]) : 0;
		if ($data["hidden"] != ($pg["hidden"] ?? null)) {
			if ($data["hidden"] == 1) {
				$des .= "是否隐藏由“显示”改为“隐藏”，";
			} else {
				$des .= "是否隐藏由“隐藏”改为“显示”，";
			}
		}
		$data["type"] = $param["type"];
		$data["gid"] = $param["gid"];
		if (!empty($param["alias"])) {
			$alias = str_replace(["/", "\\"], "", $param["alias"]);
			$model = DB::table("product_groups")->where("alias", $alias);
			if (!empty($param["id"])) {
				$model = $model->where("id", "<>", $param["id"]);
			}
			$model = self::row($model);
			if ($model) {
				return ["status" => 400, "msg" => lang("ALIAS_IS_USE_ERROR")];
			}
			$data["alias"] = $alias;
		}
		$data["update_time"] = time();
		$data["tpl_type"] = $param["tpl_type"];
		if ($data["tpl_type"] !== "default") {
			$data["order_frm_tpl"] = $param["order_frm_tpl"] ?: "default";
			if (!empty($data["order_frm_tpl"]) && $data["order_frm_tpl"] != ($pg["order_frm_tpl"] ?? "")) {
				$des .= "订购表格模板由“" . ($pg["tagline"] ?? "") . "”改为“" . $data["order_frm_tpl"] . "”,";
			}
		}
		$data["is_upstream"] = intval($param["is_upstream"] ?? 0);
		if (!empty($param["is_resource"])) {
			$resource = self::row(DB::table("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->orderBy("id", "desc"));
			if (empty($resource)) {
				return ["status" => 400, "msg" => "资源池账户不存在"];
			}
			$data["zjfm_api_id"] = intval($resource["id"]);
		} else {
			$data["zjfm_api_id"] = intval($param["zjfm_api_id"] ?? 0);
		}
		if (!empty($param["customfields"])) {
			if (count(array_filter(array_unique(array_column($param["customfields"], "name")))) != count($param["customfields"])) {
				return ["status" => 400, "msg" => "自定义字段参数错误"];
			}
			$customfields_change = false;
			if (!empty($old_customfields)) {
				$old_customfields = array_column($old_customfields, "value", "name");
				$new_customfields = array_column($param["customfields"], "value", "name");
				if (count($old_customfields) != count($new_customfields)) {
					$des .= "自定义字段修改，";
					$customfields_change = true;
				} else {
					foreach ($old_customfields as $k => $v) {
						if (!isset($new_customfields[$k]) || $v != $new_customfields[$k]) {
							$des .= "自定义字段修改，";
							$customfields_change = true;
						}
					}
				}
			} else {
				$des .= "自定义字段添加，";
				$customfields_change = true;
			}
		} else {
			if (!empty($old_customfields)) {
				$des .= "自定义字段移除，";
				$customfields_change = true;
			}
		}
		if (!empty($param["id"])) {
			$id = $param["id"];
			DB::table("product_groups")->where("id", $id)->update($data);
			if (isset($customfields_change) && $customfields_change === true) {
				DB::table("product_groups_customfields")->where("relid", $id)->delete();
				if (!empty($param["customfields"])) {
					foreach ($param["customfields"] as $k => $v) {
						DB::table("product_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
					}
				}
			}
			if (empty($des)) {
				$des .= "未做任何修改";
			}
			active_log(sprintf($lang["Product_admin_saveProductGroup"], $id, $des));
			return ["status" => 200, "msg" => lang("UPDATE SUCCESS")];
		} else {
			$maxorder = $this->getOrderId("product_groups");
			$data["order"] = $maxorder;
			$data["create_time"] = time();
			$id = DB::table("product_groups")->insertGetId($data);
			if (!empty($param["customfields"])) {
				foreach ($param["customfields"] as $k => $v) {
					DB::table("product_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
				}
			}
			active_log(sprintf($lang["Product_admin_saveProductGroup_add"], $data["name"], $id));
			return ["status" => 200, "msg" => lang("ADD SUCCESS")];
		}
	}

	public function saveProductFirstGroup(array $param): array
	{
		$des = "";
		if (!empty($param["id"])) {
			$pg = self::row(DB::table("product_first_groups")->where("id", $param["id"]));
			$old_customfields = DB::table("product_first_groups_customfields")->where("relid", $param["id"])->get()->map(static fn ($row): array => (array) $row)->all();
		}
		$data["name"] = $param["name"] ?: "";
		if (!empty($data["name"]) && $data["name"] != ($pg["name"] ?? "")) {
			$des .= "一级组名称由“" . ($pg["name"] ?? "") . "”改为“" . $data["name"] . "”,";
		}
		$data["hidden"] = isset($param["hidden"]) ? intval($param["hidden"]) : 0;
		if ($data["hidden"] != ($pg["hidden"] ?? null)) {
			if ($data["hidden"] == 1) {
				$des .= "是否隐藏由“显示”改为“隐藏”，";
			} else {
				$des .= "是否隐藏由“隐藏”改为“显示”，";
			}
		}
		$data["update_time"] = time();
		$data["is_upstream"] = intval($param["is_upstream"] ?? 0);
		if (!empty($param["is_resource"])) {
			$resource = self::row(DB::table("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->orderBy("id", "desc"));
			if (empty($resource)) {
				return ["status" => 400, "msg" => "资源池账户不存在"];
			}
			$data["zjmf_api_id"] = intval($resource["id"]);
		} else {
			$data["zjmf_api_id"] = intval($param["zjmf_api_id"] ?? 0);
		}
		if (!empty($param["customfields"])) {
			if (count(array_filter(array_unique(array_column($param["customfields"], "name")))) != count($param["customfields"])) {
				return ["status" => 400, "msg" => "自定义字段参数错误"];
			}
			$customfields_change = false;
			if (!empty($old_customfields)) {
				$old_customfields = array_column($old_customfields, "value", "name");
				$new_customfields = array_column($param["customfields"], "value", "name");
				if (count($old_customfields) != count($new_customfields)) {
					$des .= "自定义字段修改，";
					$customfields_change = true;
				} else {
					foreach ($old_customfields as $k => $v) {
						if (!isset($new_customfields[$k]) || $v != $new_customfields[$k]) {
							$des .= "自定义字段修改，";
							$customfields_change = true;
						}
					}
				}
			} else {
				$des .= "自定义字段添加，";
				$customfields_change = true;
			}
		} else {
			if (!empty($old_customfields)) {
				$des .= "自定义字段移除，";
				$customfields_change = true;
			}
		}
		if (!empty($param["id"])) {
			$id = $param["id"];
			DB::table("product_first_groups")->where("id", $id)->update($data);
			if (isset($customfields_change) && $customfields_change === true) {
				DB::table("product_first_groups_customfields")->where("relid", $id)->delete();
				if (!empty($param["customfields"])) {
					foreach ($param["customfields"] as $k => $v) {
						DB::table("product_first_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
					}
				}
			}
			if (empty($des)) {
				$des .= "未做任何修改";
			}
			active_log(sprintf("保存一级分组#ProductFirstGroup ID:%d，%s", $id, $des));
			return ["status" => 200, "msg" => lang("UPDATE SUCCESS")];
		} else {
			$maxorder = $this->getOrderId("product_first_groups");
			$data["order"] = $maxorder;
			$data["create_time"] = time();
			$id = DB::table("product_first_groups")->insertGetId($data);
			if (!empty($param["customfields"])) {
				foreach ($param["customfields"] as $k => $v) {
					DB::table("product_first_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
				}
			}
			active_log(sprintf("添加一级分组:%s - ProductFirstGroup ID:%d", $data["name"], $id));
			return ["status" => 200, "msg" => lang("ADD SUCCESS")];
		}
	}

	public function create(array $param, string $domain, string $logFormat): array
	{
		if (!$param["ptype"]) {
			return ["status" => 406, "msg" => "请选择前台导航页面"];
		}
		$data["type"] = $param["type"];
		$group_exist = self::row(DB::table("product_groups")->where("id", $param["gid"]));
		if (empty($group_exist)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$data["gid"] = $param["gid"];
		$data["name"] = $param["productname"];
		$maxsort = $this->getOrderId("products");
		$data["order"] = $maxsort;
		$data["create_time"] = time();
		$data["affiliate_pay_type"] = "default";
		$pay_type = ["pay_type" => "free", "pay_hour_cycle" => 0, "pay_day_cycle" => 0, "pay_ontrial_status" => 0, "pay_ontrial_cycle" => 0, "pay_ontrial_condition" => [], "pay_ontrial_cycle_type" => "day"];
		$data["pay_type"] = json_encode($pay_type);
		DB::beginTransaction();
		try {
			$id = DB::table("products")->insertGetId($data);
			$data1["product_shopping_url"] = $domain . "/cart?action=configureproduct&pid=" . $id;
			$first_gid = DB::table("product_groups")->where("id", $data["gid"])->value("gid");
			$data1["product_group_url"] = $domain . "/cart?gid=" . $data["gid"] . "&fid=" . $first_gid;
			$data1["groupid"] = 0;
			$this->setProToNav($param, $id);
			DB::table("products")->where("id", $id)->update($data1);
			\app\common\logic\Pricing::add($id, "product");
			if (isset($param["upstream_price_value"])) {
				DB::table("products")->where("id", $id)->update(["upstream_price_value" => $param["upstream_price_value"]]);
			}
			DB::commit();
			active_log(sprintf($logFormat, $data["name"], $id));
		} catch (\Exception $e) {
			DB::rollBack();
			return ["status" => 400, "msg" => lang("ADD FAIL")];
		}
		hook("product_create", ["pid" => $id]);
		(new \app\common\logic\Product())->updateCache([$id]);
		return ["status" => 200, "msg" => lang("ADD SUCCESS"), "id" => $id];
	}

	public function deleteGroup(mixed $id, string $logFormat): array
	{
		if (empty($id) || !is_numeric($id)) {
			return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
		}
		$hosts = DB::table("products")->where("gid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
		if (!empty($hosts)) {
			return ["status" => 400, "msg" => lang("THERE_ARE_PRODUCTS_UNDER_THIS")];
		}
		$groups = self::row(DB::table("product_groups")->where("id", $id));
		DB::table("product_groups")->where("id", $id)->delete();
		DB::table("product_groups_customfields")->where("relid", $id)->delete();
		active_log(sprintf($logFormat, $groups["name"] ?? "", $id));
		return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
	}

	public function deleteFirstGroup(mixed $id): array
	{
		if (empty($id) || !is_numeric($id)) {
			return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
		}
		if ($id == 1) {
			return ["status" => 400, "msg" => "不能删除id为1的分组"];
		}
		$product_first_groups = self::row(DB::table("product_first_groups")->where("id", $id));
		if (empty($product_first_groups)) {
			return ["status" => 401, "msg" => "未找到一级分组"];
		}
		$groups = DB::table("product_groups")->where("gid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
		if (!empty($groups)) {
			return ["status" => 400, "msg" => "此一级分组下还有产品分组，无法删除"];
		}
		DB::table("product_first_groups")->where("id", $id)->delete();
		DB::table("product_first_groups_customfields")->where("relid", $id)->delete();
		active_log(sprintf("删除一级分组:%s - ProductFirstGroup ID:%d", $product_first_groups["name"], $id));
		return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
	}

	public function duplicate(mixed $existingproduct, mixed $newproductname, string $logFormat): array
	{
		if (empty($existingproduct)) {
			return ["status" => 406, "msg" => lang("ORIGINAL_PRODUCT_ID_ERROR")];
		}
		if (empty($newproductname)) {
			return ["status" => 406, "msg" => lang("NEW_PRODUCT_NAME_CANNOT_BE_EMP")];
		}
		$existingproduct = intval($existingproduct);
		$newproductname = strval($newproductname);
		$product_data = self::row(DB::table("products")->where("id", $existingproduct));
		if (empty($product_data)) {
			return ["status" => 406, "msg" => lang("PRODUCT_DATA_TO_COPY_NOT_FOUND")];
		}
		DB::beginTransaction();
		try {
			$time = time();
			$product_data = Arr::except($product_data, ["id", "name", "create_time", "update_time", "order"]);
			$product_data["name"] = $newproductname;
			$maxsort = $this->getOrderId("products");
			$product_data["order"] = $maxsort;
			$product_data["create_time"] = $time;
			unset($product_data["resource_pid"]);
			$newpid = DB::table("products")->insertGetId($product_data);
			$gids = DB::table("product_config_links as a")->leftJoin("product_config_groups as b", "a.gid", "=", "b.id")->where("a.pid", $existingproduct)->where("b.global", 1)->pluck("a.gid")->all();
			$links = [];
			if (!empty($gids)) {
				foreach ($gids as $v) {
					$link = [];
					$link["gid"] = $v;
					$link["pid"] = $newpid;
					$links[] = $link;
				}
				DB::table("product_config_links")->insert($links);
			}
			$groups = DB::table("product_config_links as a")->select("b.id", "b.name", "b.description", "b.upstream_id")->leftJoin("product_config_groups as b", "a.gid", "=", "b.id")->where("a.pid", $existingproduct)->where("b.global", 0)->orderBy("a.id", "asc")->get()->map(static fn ($row): array => (array) $row)->all();
			foreach ($groups as $group) {
				$new_gid = DB::table("product_config_groups")->insertGetId(["name" => $newproductname . "配置项组", "description" => $group["description"] ?? "配置项组描述", "upstream_id" => $group["upstream_id"] ?? 0]);
				DB::table("product_config_links")->insertGetId(["gid" => $new_gid, "pid" => $newpid]);
				break;
			}
			$options = DB::table("product_config_options")->whereIn("gid", array_column($groups, "id"))->get()->map(static fn ($row): array => (array) $row)->all();
			$optionIds = array_column($options, "id");
			$subOptionsByOption = DB::table("product_config_options_sub")->whereIn("config_id", $optionIds)->get()->groupBy("config_id");
			$pricingBySubOption = DB::table("pricing")->where("type", "configoptions")
				->whereIn("relid", $subOptionsByOption->flatten(1)->pluck("id"))
				->get()->groupBy("relid");
			$linksByOption = DB::table("product_config_options_links")->whereIn("config_id", $optionIds)
				->orderBy("id")->get()->groupBy("config_id");
			$lingAgeArr = [];
			$map_link = [];
			$relations = [];
			foreach ($options as $ov) {
				$oid = $ov["id"];
				unset($ov["id"]);
				$ov["gid"] = $new_gid;
				$ov["copy_id"] = $oid;
				$new_oid = DB::table("product_config_options")->insertGetId($ov);
				$lingAgeArr[] = $new_oid;
				$map = [];
				foreach ($subOptionsByOption->get($oid, []) as $subOption) {
					$sv = (array) $subOption;
					$sub_id = $sv["id"];
					unset($sv["id"]);
					$sv["config_id"] = $new_oid;
					$sv["copy_id"] = $sub_id;
					$new_sub_id = DB::table("product_config_options_sub")->insertGetId($sv);
					$map[$sub_id] = $new_sub_id;
					$new_pricings = [];
					foreach ($pricingBySubOption->get($sub_id, []) as $pricing) {
						$pv = (array) $pricing;
						unset($pv["id"]);
						$pv["relid"] = $new_sub_id;
						$new_pricings[] = $pv;
					}
					DB::table("pricing")->insert($new_pricings);
				}
				foreach ($linksByOption->get($oid, []) as $link) {
					$advance_link = (array) $link;
					$advance_sub_ids = json_decode($advance_link["sub_id"] ?? "", true);
					$advance_sub_ids = is_array($advance_sub_ids) ? $advance_sub_ids : [];
					$new_advance_sub_ids = [];
					foreach ($advance_sub_ids as $k => $advance_sub_id) {
						$new_advance_sub_ids[$map[$k]] = $advance_sub_id;
					}
					$link_id = DB::table("product_config_options_links")->insertGetId(["config_id" => $new_oid, "sub_id" => json_encode($new_advance_sub_ids), "relation" => $advance_link["relation"], "type" => $advance_link["type"], "relation_id" => 0, "upstream_id" => 0]);
					$map_link[$advance_link["id"]] = $link_id;
					if ($advance_link["type"] === "result") {
						$relations[$advance_link["id"]] = $advance_link["relation_id"];
					}
				}
			}
			foreach ($relations as $oldId => $oldRelationId) {
				DB::table("product_config_options_links")->where("id", $map_link[$oldId])->where("type", "result")
					->update(["relation_id" => $map_link[$oldRelationId] ?? null]);
			}
			(new \app\common\model\ProductModel())->setLinkAge("copy")->handleLingAge($lingAgeArr);
			$pricing = DB::table("pricing")->where("relid", $existingproduct)->where("type", "product")->get()->map(static fn ($row): array => (array) $row)->all();
			if (!empty($pricing)) {
				foreach ($pricing as $key => $value) {
					$pricing[$key] = Arr::except($value, ["id", "relid"]);
					$pricing[$key]["relid"] = $newpid;
				}
				DB::table("pricing")->insert($pricing);
			}
			$customfields = DB::table("customfields")->where("relid", $existingproduct)->where("type", "product")->get()->map(static fn ($row): array => (array) $row)->all();
			if (!empty($customfields)) {
				foreach ($customfields as $key => $value) {
					$customfields[$key] = Arr::except($value, ["id", "relid", "create_time", "update_time"]);
					$customfields[$key]["relid"] = $newpid;
					$customfields[$key]["create_time"] = $time;
				}
				DB::table("customfields")->insert($customfields);
			}
			$upgrade_products = DB::table("product_upgrade_products")->select("product_id", "upgrade_product_id")->where("product_id", $existingproduct)->get()->map(static fn ($row): array => (array) $row)->all();
			if (!empty($upgrade_products)) {
				foreach ($upgrade_products as $key => $value) {
					$upgrade_products[$key]["product_id"] = $newpid;
					$upgrade_products[$key]["create_time"] = $time;
				}
				DB::table("product_upgrade_products")->insert($upgrade_products);
			}
			$download = DB::table("product_downloads")->select("product_id", "download_id")->where("product_id", $existingproduct)->get()->map(static fn ($row): array => (array) $row)->all();
			if (!empty($download)) {
				foreach ($download as $key => $value) {
					$download[$key]["product_id"] = $newpid;
				}
				DB::table("product_downloads")->insert($download);
			}
			active_log(sprintf($logFormat, $existingproduct, $newproductname));
			DB::commit();
		} catch (\Exception $e) {
			DB::rollBack();
			return ["status" => 406, "msg" => lang("DUPLICATE FAIL") . $e->getMessage()];
		}
		(new \app\common\logic\Product())->updateCache([$newpid]);
		return ["status" => 200, "msg" => lang("DUPLICATE SUCCESS"), "pid" => $newpid];
	}

	public function editStock(array $param): array
	{
		$id = intval($param["id"]);
		$product = self::row(DB::table("products")->select("api_type", "upstream_pid")->where("id", $id));
		if (empty($product)) {
			return ["status" => 400, "msg" => "产品不存在"];
		}
		if ($product["api_type"] == "zjmf_api" && $product["upstream_pid"] > 0) {
			return ["status" => 400, "msg" => "不可修改库存"];
		}
		$re = DB::table("products")->where("id", $id)->update(["qty" => $param["qty"] ?? null]);
		(new \app\common\logic\Product())->updateCache([$id]);
		return ["status" => 200, "msg" => "修改库存成功"];
	}

	public function delCustomField(mixed $id): array
	{
		$id = intval($id);
		if (empty($id)) {
			return ["status" => 406, "msg" => lang("ID_ERROR")];
		}
		$pid = DB::table("customfields")->where("type", "product")->where("id", $id)->value("relid");
		DB::table("customfields")->where("type", "product")->where("id", $id)->delete();
		DB::table("products")->where("id", $pid)->increment("location_version");
		(new \app\common\logic\Product())->updateCache([$pid]);
		return ["status" => 200, "msg" => lang("DELETE_CUSTOM_FIELD_SUCCEEDED")];
	}

	public function manageDownloads(array $param): ?array
	{
		$id = $param["id"];
		$remdl = $param["remdl"] ?? null;
		$adddl = $param["adddl"] ?? null;
		$data = [];
		if ($adddl) {
			$data["product_id"] = $id;
			$data["download_id"] = $adddl;
			$data["create_time"] = time();
			$file_exists = self::row(DB::table("product_downloads")->where("product_id", $id)->where("download_id", $adddl));
			if (empty($file_exists)) {
				DB::table("product_downloads")->insert($data);
			}
			return ["status" => 200, "msg" => lang("ADD SUCCESS")];
		}
		if ($remdl) {
			$data["product_id"] = $id;
			$data["download_id"] = $remdl;
			DB::table("product_downloads")->where($data)->delete();
			return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
		}
		return null;
	}

	public function addDownloadCategory(array $param): array
	{
		$data = [];
		$data["parentid"] = $param["catid"] ?? null;
		$data["name"] = $param["title"];
		$data["description"] = $param["description"] ?? "";
		$data["create_time"] = time();
		DB::table("downloadcats")->insert($data);
		return ["status" => 200, "msg" => lang("ADD SUCCESS")];
	}

	public function addDownloadFile(array $param): array
	{
		$catid = $param["catid"];
		if (empty($catid)) {
			return ["status" => 406, "msg" => "不能将文件添加到顶级分类，请先添加分类"];
		}
		$logic_download = new \app\common\logic\Download();
		$res = $logic_download->upload();
		if ($res["status"] != 200) {
			return $res;
		}
		$filename = $res["data"]["filename"];
		DB::beginTransaction();
		try {
			$pid = $param["id"];
			$idata = ["category" => $param["catid"], "type" => "zip", "title" => $param["title"], "description" => ($param["description"] ?? "") ?: "", "location" => $filename ?: "", "clientsonly" => 1, "hidden" => 0, "productdownload" => 1, "create_time" => time()];
			$did = DB::table("downloads")->insertGetId($idata);
			$pdata = [];
			$pdata["product_id"] = $pid;
			$pdata["download_id"] = $did;
			$pdata["create_time"] = time();
			DB::table("product_downloads")->insert($pdata);
			DB::commit();
		} catch (\Exception $e) {
			DB::rollBack();
			$file_arr[] = $filename;
			$logic_download->deleteFile($file_arr);
			return ["status" => 406, "msg" => lang("UPLOAD FAIL")];
		}
		return ["status" => 200, "msg" => lang("UPLOAD SUCCESS")];
	}

	public function addDiscountGroup(array $param, string $logFormat): array
	{
		$pids = $param["pids"];
		$param["pids"] = implode(",", $param["pids"]);
		$cid = DB::table("user_product_groups")->insertGetId($param);
		foreach ($pids as $item) {
			$data = ["pid" => $item, "gid" => $cid];
			DB::table("user_products")->insertGetId($data);
		}
		if (!$cid) {
			return ["status" => 400, "msg" => lang("ADD FAIL")];
		}
		active_log(sprintf($logFormat, $param["group_name"], $cid));
		return ["status" => 200, "msg" => lang("ADD SUCCESS")];
	}

	public function editDiscountGroup(array $param, string $logFormat): array
	{
		if (empty($param["id"])) {
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		$desc = "";
		$spg = self::row(DB::table("user_product_groups")->where("id", $param["id"]));
		$data["group_name"] = $param["group_name"];
		if ($spg["group_name"] != $param["group_name"]) {
			$desc .= "分组名由“" . $spg["group_name"] . "”改为“" . $param["group_name"] . "”";
		}
		$data["pids"] = implode(",", $param["pids"]);
		DB::beginTransaction();
		try {
			DB::table("user_products")->where("gid", $param["id"])->delete();
			DB::table("user_product_groups")->where("id", $param["id"])->update($data);
			$productNames = [];
			if ($spg["pids"] != $data["pids"]) {
				$desc .= "产品选择:";
				$productNames = DB::table("products")->whereIn("id", $param["pids"])->pluck("name", "id")->all();
			}
			foreach ($param["pids"] as $item) {
				$datas = ["pid" => $item, "gid" => $param["id"]];
				DB::table("user_products")->insertGetId($datas);
				if ($spg["pids"] != $data["pids"]) {
					$desc .= "“" . ($productNames[$item] ?? "") . "”，";
				}
			}
			DB::commit();
		} catch (\Exception $e) {
			DB::rollBack();
			throw $e;
		}
		if (empty($desc)) {
			$desc .= "未做任何修改";
		}
		(new \app\common\logic\Product())->updateListCache($param["pids"]);
		active_log(sprintf($logFormat, $param["id"], $desc));
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
	}

	public function deleteDiscountGroup(int $id, string $logFormat): array
	{
		$res = self::row(DB::table("user_product_groups")->where("id", $id));
		if (!empty($res)) {
			DB::table("user_products")->where("gid", $id)->delete();
			DB::table("user_product_groups")->where("id", $id)->delete();
			DB::table("user_product_bates")->where("products", $id)->delete();
			active_log(sprintf($logFormat, $res["group_name"], $id));
			return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
		} else {
			return ["status" => 400, "msg" => lang("DELETE FAIL")];
		}
	}

	public function editDiscount(array $param, array $lang): array
	{
		if (empty($param["id"])) {
			$data["type"] = $param["type"];
			$data["bates"] = $param["bates"];
			if ($data["type"] < 0 || $data["bates"] <= 0) {
				return ["status" => 400, "msg" => "参数不能小于0"];
			}
			if ($data["type"] == 1 && $data["bates"] > 100) {
				return ["status" => 400, "msg" => "折扣参数不能大于100"];
			}
			$data["products"] = $param["products"];
			$data["user"] = $param["user"];
			DB::beginTransaction();
			try {
				if ($data["type"] != 0) {
					$res = DB::table("user_product_bates")->insertGetId($data);
				}
				DB::commit();
			} catch (\Exception $e) {
				DB::rollBack();
				throw $e;
			}
			active_log(sprintf($lang["Product_admin_UserProductgroup"], $res, $data["user"], $data["products"]));
			return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
		} else {
			$desc = "";
			$spg = self::row(DB::table("user_product_bates")->where("id", $param["id"]));
			$data["type"] = $param["type"];
			if ($data["type"] == 0) {
				DB::beginTransaction();
				try {
					$desc = "删除配置";
					DB::table("user_product_bates")->where("id", $param["id"])->delete();
					DB::commit();
					active_log(sprintf($lang["Product_admin_UserProductgroupedit"], $param["id"], $desc, $data["user"], $data["products"]));
					return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
				} catch (\Exception $e) {
					DB::rollBack();
					throw $e;
				}
			}
			if ($spg["type"] != $param["type"]) {
				$str = "";
				if ($spg["type"] == 1) {
					$str .= "百分比";
				} elseif ($spg["type"] == 2) {
					$str .= "固定金额";
				} else {
					$str .= "优惠";
				}
				if ($param["type"] == 1) {
					$desc .= "折扣类型由“" . $str . "”改为“百分比”";
				} elseif ($param["type"] == 2) {
					$desc .= "折扣类型由“" . $str . "”改为“固定金额”";
				} else {
					$desc .= "折扣类型由“" . $str . "”改为“优惠”";
				}
			}
			$data["bates"] = $param["bates"];
			if ($spg["bates"] != $param["bates"]) {
				if ($spg["type"] == 1) {
					$desc .= "折扣百分比";
				} elseif ($spg["type"] == 2) {
					$desc .= "折扣固定金额";
				} else {
					$desc .= "折扣优惠";
				}
				$desc .= "由“" . $spg["bates"] . "”改为“" . $param["bates"] . "”";
			}
			if ($data["type"] < 0 || $data["bates"] <= 0) {
				return ["status" => 400, "msg" => "参数不能小于0"];
			}
			if ($data["type"] == 1 && $data["bates"] > 100) {
				return ["status" => 400, "msg" => "折扣参数不能大于100"];
			}
			$data["products"] = $param["products"];
			$data["user"] = $param["user"];
			DB::beginTransaction();
			try {
				DB::table("user_product_bates")->where("id", $param["id"])->update($data);
				DB::commit();
			} catch (\Exception $e) {
				DB::rollBack();
				throw $e;
			}
			$pids = DB::table("user_products")->where("gid", $param["products"])->pluck("pid")->all();
			(new \app\common\logic\Product())->updateListCache($pids);
			active_log(sprintf($lang["Product_admin_UserProductgroupedit"], $param["id"], $desc, $data["user"], $data["products"]));
			return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
		}
	}

	public function syncProductInfo(array $param): array
	{
		$id = intval($param["pid"] ?? 0);
		$product = self::row(DB::table("products")->where("id", $id));
		if (empty($product)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$api_type = isset($param["api_type"]) ? $param["api_type"] : "";
		if (empty($api_type)) {
			return ["status" => 400, "msg" => lang("接口类型非空")];
		}
		if ($api_type != "zjmf_api") {
			return ["status" => 400, "msg" => lang("接口类型错误")];
		}
		$zjmf_finance_api_id = intval($param["zjmf_finance_api_id"] ?? 0);
		$upstream_pid = intval($param["upstream_pid"] ?? 0);
		if (empty($zjmf_finance_api_id) || empty($upstream_pid)) {
			return ["status" => 400, "msg" => lang("缺少接口ID或上游产品ID")];
		}
		$api = self::row(DB::table("zjmf_finance_api")->where("id", $zjmf_finance_api_id));
		if (empty($api)) {
			return ["status" => 400, "msg" => lang("接口不存在")];
		}
		$res = (new \app\common\logic\Product())->syncProduct($param);
		return $res;
	}

	private function getOrderId(string $table): int
	{
		$ordermax = DB::table(\strval($table))->max("order");
		if ($ordermax) {
			return $ordermax + 1;
		}
		return 1;
	}

	public function setProToNav(array $param, int $id): mixed
	{
		$menu = new \app\common\logic\Menu();
		$menu_list = $menu->getOneNavs("client", null);
		if (empty($param["ptype"]) || ($menu_list[$param["ptype"]]["nav_type"] ?? null) != 2) {
			throw new \Exception("前台导航页面不存在！");
		}
		foreach ($menu_list as $key => $val) {
			if ($val["nav_type"] == 2) {
				$relid = explode(",", $val["relid"]);
				$is_exits = array_search($id, $relid);
				if ($is_exits !== false) {
					unset($relid[$is_exits]);
					$menu_list[$key]["relid"] = implode(",", $relid);
				}
			}
		}
		$p_relid = explode(",", $menu_list[$param["ptype"]]["relid"]);
		$menu_list[$param["ptype"]]["relid"] = implode(",", array_merge($p_relid, [$id]));
		return $menu->editDefaultNav($menu_list);
	}

	public function delete(int $id): array
	{
		try {
			return DB::transaction(function () use ($id) {
				$product = self::row(DB::table("products")->where("id", $id)->lockForUpdate());
				if (!$product) {
					return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
				}
				if (DB::table("host")->where("productid", $id)->value("id")) {
					return ["status" => 400, "msg" => lang("YOU_CANNOT_DELETE_A_PRODUCT_TH")];
				}

				$groupIds = DB::table("product_config_links")->where("pid", $id)->pluck("gid")->all();
				$privateGroups = DB::table("product_config_groups")->whereIn("id", $groupIds)
					->where("global", 0)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row): array => (array) $row)->all();
				DB::table("product_config_links")->where("pid", $id)->delete();
				foreach ($privateGroups as $group) {
					$gid = $group["id"];
					if (DB::table("product_config_links")->where("gid", $gid)->lockForUpdate()->first()) {
						continue;
					}
					$cids = DB::table("product_config_options")->where("gid", $gid)->pluck("id")->all();
					$subids = DB::table("product_config_options_sub")->whereIn("config_id", $cids)->pluck("id")->all();
					DB::table("pricing")->where("type", "configoptions")->whereIn("relid", $subids)->delete();
					DB::table("product_config_options_sub")->whereIn("config_id", $cids)->delete();
					DB::table("product_config_options")->where("gid", $gid)->delete();
					DB::table("product_config_groups")->where("id", $gid)->delete();
				}
				$evaluationIds = DB::table("evaluation")->where("rid", $id)->where("type", "products")->pluck("id")->all();
				DB::table("evaluation_like")->whereIn("eid", $evaluationIds)->delete();
				DB::table("evaluation")->whereIn("id", $evaluationIds)->delete();
				DB::table("pricing")->where("type", "product")->where("relid", $id)->delete();
				DB::table("app_version")->where("pid", $id)->delete();
				DB::table("app_favorite")->where("pid", $id)->delete();
				DB::table("products")->where("id", $id)->delete();

				return ["status" => 200, "name" => $product["name"]];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => lang("DELETE FAIL")];
		}
	}

	private static function row(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}
}
