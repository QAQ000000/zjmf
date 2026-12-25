<?php

namespace App\Services\Logic;

use App\Services\Products\ProductDescription;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class AdminProductCatalog
{
	public function listProducts(mixed $keywords): array
	{
		$firstGroupsQuery = DB::table("product_first_groups")->orderBy("order");
		$excludeResourceGroups = file_exists(CMF_ROOT . "app/res/common.php") && function_exists("resourceCurl");
		if ($excludeResourceGroups) {
			$firstGroupsQuery->where("g_type", "<>", "resource");
		}
		$firstGroups = self::rows($firstGroupsQuery);
		$total = $excludeResourceGroups ? DB::table("product_first_groups")->count() : count($firstGroups);
		$groups = self::rows(DB::table("product_groups")
			->whereIn("gid", array_column($firstGroups, "id"))
			->where("order_frm_tpl", "<>", "uuid")
			->orderBy("order"));

		$productsByGroup = [];
		if ($groups) {
			$productQuery = DB::table("products as a")
				->whereIn("a.gid", array_column($groups, "id"))
				->whereNotIn("a.type", array_keys(config("developer_app_product_type")));
			if (!empty($keywords)) {
				$productQuery->where("a.name", "like", "%{$keywords}%");
			}
			$grammar = DB::connection()->getQueryGrammar();
			$hostId = $grammar->wrap("h.id");
			$hostStatus = $grammar->wrap("h.domainstatus");
			$counts = DB::table("host as h")
				->select("h.productid")
				->selectRaw("count({$hostId}) as count")
				->selectRaw("count(case when {$hostStatus} = ? then 1 end) as count_active", ["Active"])
				->whereIn("h.productid", (clone $productQuery)->select("a.id"))
				->groupBy("h.productid");
			$count = $grammar->wrap("host_counts.count");
			$activeCount = $grammar->wrap("host_counts.count_active");
			$productQuery
				->leftJoin("zjmf_finance_api as b", "a.zjmf_api_id", "=", "b.id")
				->leftJoinSub($counts, "host_counts", "host_counts.productid", "=", "a.id")
				->selectRaw("coalesce({$count}, 0) as count")
				->addSelect("a.id", "a.name", "a.gid", "a.type", "a.pay_method as type_zh", "a.pay_type", "a.qty",
					"a.auto_setup", "a.hidden", "b.name as api_name", "a.zjmf_api_id", "a.stock_control")
				->selectRaw("coalesce({$activeCount}, 0) as count_active")
				->orderBy("a.order");
			foreach (self::rows($productQuery) as $product) {
				$type = config("product_type")[$product["type"]] ?? null;
				$product["type_zh"] = $product["zjmf_api_id"] > 0 ? "[" . $product["api_name"] . "]" . $type : $type;
				$period = json_decode((string) $product["pay_type"], true)["pay_type"] ?? "";
				$product["pay_type"] = config("product_paytype")[$period] ?? "";
				$productsByGroup[$product["gid"]][] = $product;
			}
		}

		$groupsByParent = [];
		foreach ($groups as $group) {
			$group["products"] = $productsByGroup[$group["id"]] ?? [];
			if (empty($keywords) || $group["products"]) {
				$groupsByParent[$group["gid"]][] = $group;
			}
		}
		$data = [];
		foreach ($firstGroups as $group) {
			$group["groups"] = $groupsByParent[$group["id"]] ?? [];
			if (empty($keywords) || $group["groups"]) {
				$data[] = $group;
			}
		}

		return ["data" => $data, "total" => $total, "status" => 200, "msg" => lang("SUCCESS MESSAGE")];
	}

	public function aliasInUse(string $alias, mixed $id): bool
	{
		$query = DB::table("product_groups")->where("alias", $alias);
		if ($id) {
			$query->where("id", "<>", $id);
		}

		return $query->exists();
	}

	public function groupExists(mixed $id): bool
	{
		return DB::table("product_groups")->where("id", $id)->exists();
	}

	public function listDiscountGroups(array $input): array
	{
		$page = !empty($input["page"]) ? intval($input["page"]) : config("page");
		$limit = !empty($input["limit"]) ? intval($input["limit"]) : config("limit");
		$order = !empty($input["order"]) ? trim($input["order"]) : "id";
		$sort = !empty($input["sort"]) && strtolower(trim($input["sort"])) === "desc" ? "desc" : "asc";
		$groupName = !empty($input["group_name"]) ? trim($input["group_name"]) : "";
		$query = DB::table("user_product_groups");
		if (!empty($groupName)) {
			$query->where("group_name", "like", "%{$groupName}%");
		}
		$total = $query->count();
		if (in_array($order, ["id", "group_name", "pids"], true)) {
			$query->orderBy($order, $sort);
		}
		$list = self::rows($query->forPage($page, $limit));

		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $list];
	}

	public function discountGrid(): array
	{
		$productGroups = self::rows(DB::table("user_product_groups")->select("id as products", "group_name"));
		$clientGroups = self::rows(DB::table("client_groups")->select("id as user", "group_name"));
		if (!$productGroups || !$clientGroups) {
			foreach ($productGroups as &$group) {
				$group["child"] = [];
			}
			return $productGroups;
		}
		$rows = self::rows(DB::table("user_product_bates")
			->select("id", "user", "products", "type", "bates")
			->whereIn("products", array_column($productGroups, "products"))
			->whereIn("user", array_column($clientGroups, "user")));
		$discounts = [];
		foreach ($rows as $row) {
			$discounts[$row["products"]][$row["user"]] ??= $row;
		}
		foreach ($productGroups as &$group) {
			$group["child"] = [];
			foreach ($clientGroups as $client) {
				$discount = $discounts[$group["products"]][$client["user"]] ?? [];
				$group["child"][] = $client + [
					"id" => $discount["id"] ?? null,
					"type" => $discount["type"] ?? null,
					"bates" => $discount["bates"] ?? null,
				];
			}
		}

		return $productGroups;
	}

	public function editGroupPage(array $param): array
	{
		$where = [];
		if (isset($param["type"]) && $param["type"] > 0 && $param["type"] < 4) {
			$where[] = ["type", "=", \intval($param["type"])];
		}
		$id = $param["id"] ?? null;
		$gatewayPlugin = gateway_list("gateways");
		$gatewayArr = [];
		foreach ($gatewayPlugin as $key => $value) {
			$gatewayArr[$value["name"]] = $value["title"];
		}
		if (is_numeric($id) && !empty($id)) {
			$product_groups = self::row(DB::table("product_groups")->select("id", "name", "headline", "tagline", "order_frm_tpl", "hidden", "order", "disabled_gateways", "type", "gid", "tpl_type", "alias", "is_upstream", "zjfm_api_id")->where("id", $id)->where($where));
			$product_groups["customfields"] = DB::table("product_groups_customfields")->select("name", "value")->where("relid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
			$product_groups["publication"] = app(\App\Services\Catalog\PublicationSettings::class)->read('group', (int) $id);
			$re["data"]["productgroup"] = $product_groups;
			$disabled_gateways = explode(",", $product_groups["disabled_gateways"] ?? "");
			foreach ($gatewayArr as $k => $v) {
				if (!in_array($k, $disabled_gateways)) {
					$re["data"]["allgateways"][] = $k;
				}
			}
		}
		$re["data"]["activeGatewayArr"] = $gatewayArr;
		$re["data"]["firstGroups"] = DB::table("product_first_groups")->get()->map(static fn ($row): array => (array) $row)->all();
		$re["data"]["default_page"] = configuration("order_page_style") ?: "default";
		$re["data"]["cart_themes"] = get_files(WEB_ROOT . "themes/cart");
		$resource = self::row(DB::table("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->orderBy("id", "desc"));
		if ($resource) {
			$re["data"]["resourceFirstGroups"] = DB::table("product_first_groups")->where(["zjmf_api_id" => $resource["id"], "is_upstream" => 1])->get()->map(static fn ($row): array => (array) $row)->all();
			$re["data"]["resource"] = $resource["id"];
		}
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return $re;
	}

	public function editFirstGroupPage(mixed $id): array
	{
		if (is_numeric($id) && !empty($id)) {
			$product_first_groups = self::row(DB::table("product_first_groups")->select("id", "name", "hidden", "order", "is_upstream", "zjmf_api_id")->where("id", $id));
			$product_first_groups["customfields"] = DB::table("product_first_groups_customfields")->select("name", "value")->where("relid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
			$re["data"]["productfirstgroup"] = $product_first_groups;
		}
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return $re;
	}

	public function getUpstreamProducts(array $params): array
	{
		if (array_key_exists("id", $params)) {
			$id = is_int($params["id"]) || is_string($params["id"]) ? filter_var($params["id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) : false;
			if ($id === false || !DB::table("zjmf_finance_api")->where("id", $id)->exists()) {
				return ["status" => 400, "msg" => "上游接口不存在"];
			}
		} else {
			$id = DB::table("zjmf_finance_api")->where("is_resource", 1)->orderBy("id", "desc")->value("id") ?: 0;
		}
		$list = $id ? getZjmfUpstreamProducts($id) : [];
		$currency = DB::table("currencies")->where("default", 1)->value("code");
		$upstream_currency = $list["currency"] ?? null;
		$rate = 1;
		if ($id && $currency != $upstream_currency) {
			$arr = getRate("json");
			// 汇率接口不可用（离线/超时）时 $arr 为空，原实现会 bcdiv 除以 0；
			// 这里退回 1 并保持接口可用，避免整页 500。
			$base = is_array($arr) ? ($arr[$currency] ?? null) : null;
			$quote = is_array($arr) ? ($arr[$upstream_currency] ?? null) : null;
			$rate = (!empty($base) && !empty($quote)) ? bcdiv((string) $base, (string) $quote, 2) : 1;
		}
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $list["products"] ?? [], "upstream_currency" => $upstream_currency ?? "", "currency" => $currency ?? "", "rate" => $rate, "product_type" => config("product_type")];
	}

	public function getUpstreamPrice(int $pid): array
	{
		$data = [];
		$product = self::row(DB::table("products")->where("id", $pid));
		$zjmf_api_id = $product["zjmf_api_id"] ?? 0;
		$upstream_pid = $product["upstream_pid"] ?? 0;
		$res = getZjmfUpstreamProductConfig($zjmf_api_id, $upstream_pid);
		if ($res["status"] == 200) {
			$upstream_product = $res["data"]["products"];
			$flag = $res["data"]["flag"];
			$upstream_product_pricings = $res["data"]["product_pricings"];
			if ($upstream_product["api_type"] == "zjmf_api" && $upstream_product["upstream_pid"] > 0 && $upstream_product["upstream_price_type"] == "percent") {
				$price_type = config("price_type");
				foreach ($upstream_product_pricings as $k => $v) {
					foreach ($price_type as $kk => $vv) {
						$upstream_product_pricings[$k][$vv[0]] = $v[$vv[0]] * $upstream_product["upstream_price_value"] / 100;
						$upstream_product_pricings[$k][$vv[1]] = $v[$vv[1]] * $upstream_product["upstream_price_value"] / 100;
						$new = upstreamBates($flag, $upstream_product_pricings[$k][$vv[0]], $upstream_product_pricings[$k][$vv[1]]);
						$upstream_product_pricings[$k][$vv[0]] = $new[0];
						$upstream_product_pricings[$k][$vv[1]] = $new[1];
					}
				}
			} else {
				$price_type = config("price_type");
				foreach ($upstream_product_pricings as $k => $v) {
					foreach ($price_type as $kk => $vv) {
						$new = upstreamBates($flag, $upstream_product_pricings[$k][$vv[0]], $upstream_product_pricings[$k][$vv[1]]);
						$upstream_product_pricings[$k][$vv[0]] = $new[0];
						$upstream_product_pricings[$k][$vv[1]] = $new[1];
					}
				}
			}
		}
		$data["flag"] = $flag ?? [];
		$data["product_pricing"] = $upstream_product_pricings ?? [];
		$data["config_groups"] = $res["data"]["config_groups"] ?? [];
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
	}

	private static function editorFields(array $product): array
	{
		foreach ($product as $key => $value) {
			if ($key === 'description') {
				$product[$key] = ProductDescription::markdown($value);
			} elseif (is_string($value)) {
				$product[$key] = htmlspecialchars_decode($value, ENT_QUOTES);
			}
		}
		return $product;
	}

	public function editPage(int $id, int $type_view, string $domain): array
	{
		if (!$id) {
			return ["status" => 400, "msg" => "ID_ERROR"];
		}
		$re = [];
		if ($type_view == 1) {
			$re["data"]["type"] = config("product_type");
		}
		$product = self::row(DB::table("products")->select("id", "type", "gid", "groupid", "name", "description", "hidden", "welcome_email", "stock_control", "qty", "tax", "host", "password", "is_domain", "is_bind_phone", "pay_type", "pay_method", "allow_qty", "auto_setup", "api_type", "upstream_price_type", "upstream_price_value", "zjmf_api_id", "upstream_pid", "server_group", "auto_terminate_email", "config_options_upgrade", "upgrade_email", "affiliateonetime", "affiliate_pay_type", "affiliate_pay_amount", "order", "retired", "is_featured", "config_option1", "config_option2", "config_option3", "config_option4", "config_option5", "config_option6", "config_option7", "config_option8", "config_option9", "config_option10", "config_option11", "config_option12", "config_option13", "config_option14", "config_option15", "config_option16", "config_option17", "config_option18", "config_option19", "config_option20", "config_option21", "config_option22", "config_option23", "config_option24", "is_truename", "clientscount", "product_shopping_url", "product_group_url", "upper_reaches_id", "cancel_control", "upstream_auto_setup", "upstream_ontrial_status")->where("id", $id));
		if (empty($product)) {
			$re["status"] = 406;
			$re["msg"] = lang("PRODUCT_CAN_NOT_FIND");
			return $re;
		}
		if ($product["type"] == "dcimcloud" && empty($product["config_option1"])) {
			$product["config_option1"] = "month";
		}
		$product["is_resource"] = 0;
		if (!empty($product["zjmf_api_id"])) {
			$product["is_resource"] = DB::table("zjmf_finance_api")->where("id", $product["zjmf_api_id"])->value("is_resource");
		}
		$where = [];
		if (empty($product["product_shopping_url"])) {
			$product["product_shopping_url"] = $domain . "/cart?action=configureproduct&pid=" . $id;
		}
		$first_gid = DB::table("product_groups")->where("id", $product["gid"])->value("gid");
		$product["first_gid"] = $first_gid;
		if (empty($product["product_group_url"])) {
			$product["product_group_url"] = $domain . "/cart?gid=" . $product["gid"] . "&fid=" . $first_gid;
		}
		$product["host"] = json_decode($product["host"], true);
		$password = json_decode($product["password"], true);
		$password["rule"]["upper"] = $password["rule"]["upper"] ?? 1;
		$password["rule"]["lower"] = $password["rule"]["lower"] ?? 1;
		$password["rule"]["num"] = $password["rule"]["num"] ?? 1;
		$password["rule"]["special"] = $password["rule"]["special"] ?? 0;
		$product["password"] = $password;
		$product["server_group"] = !empty($product["server_group"]) ? $product["server_group"] : 0;
		$product["welcome_email"] = empty($product["welcome_email"]) ? "" : $product["welcome_email"];
		$product["auto_terminate_email"] = empty($product["auto_terminate_email"]) ? "" : $product["auto_terminate_email"];
		$product["upgrade_email"] = empty($product["upgrade_email"]) ? "" : $product["upgrade_email"];
		$re["data"]["product_paytype"] = config("product_paytype");
		$product = self::editorFields($product);
		$re["data"]["product"] = $product;
		$re["data"]["product"]["publication"] = app(\App\Services\Catalog\PublicationSettings::class)->read('product', $id);
		$re["data"]["product_group"] = DB::table("product_groups")->select("id", "name")->where($where)->get()->map(static fn ($row): array => (array) $row)->all();
		$pay_type = json_decode((string) $product["pay_type"], true);
		$pay_type = is_array($pay_type) ? $pay_type : [];
		$re["data"]["product"]["pay_type"] = ["pay_type" => !empty($pay_type["pay_type"]) ? $pay_type["pay_type"] : "free", "pay_hour_cycle" => !empty($pay_type["pay_hour_cycle"]) ? $pay_type["pay_hour_cycle"] : 720, "pay_day_cycle" => !empty($pay_type["pay_day_cycle"]) ? $pay_type["pay_day_cycle"] : 30, "pay_ontrial_status" => !empty($pay_type["pay_ontrial_status"]) ? 1 : 0, "pay_ontrial_cycle" => !empty($pay_type["pay_ontrial_cycle"]) ? $pay_type["pay_ontrial_cycle"] : 0, "pay_ontrial_num" => !empty($pay_type["pay_ontrial_num"]) ? $pay_type["pay_ontrial_num"] : 1, "pay_ontrial_condition" => $pay_type["pay_ontrial_condition"] ?? [], "pay_ontrial_cycle_type" => $pay_type["pay_ontrial_cycle_type"] ?? "day", "pay_ontrial_num_rule" => ($pay_type["pay_ontrial_num_rule"] ?? 0) ?: 0, "clientscount_rule" => ($pay_type["clientscount_rule"] ?? 0) ?: 0];
		$provision = new \app\common\logic\Provision();
		$modules = $provision->getModules();
		$re["data"]["modules"] = $modules;
		$list = [];
		$list["zjmf_api"] = getAddressByApiType("zjmf_api", $id);
		$list["normal"] = getAddressByApiType("normal", $id);
		$re["data"]["server_group"] = $list;
		$re["data"]["currencies"] = (new \app\common\logic\Currencies())->getCurrencies("id,code");
		$pricing_data = DB::table("pricing")->where("relid", $id)->where("type", "product")->get()->map(static fn ($row): array => (array) $row)->all();
		$diffs = array_diff(array_column($re["data"]["currencies"], "id"), array_column($pricing_data, "currency"));
		foreach ($diffs as $diff) {
			$data["type"] = "product";
			$data["currency"] = $diff;
			$data["relid"] = $id;
			$data["osetupfee"] = 0.0;
			$data["hsetupfee"] = 0.0;
			$data["dsetupfee"] = 0.0;
			$data["ontrialfee"] = 0.0;
			$data["msetupfee"] = 0.0;
			$data["qsetupfee"] = 0.0;
			$data["ssetupfee"] = 0.0;
			$data["asetupfee"] = 0.0;
			$data["bsetupfee"] = 0.0;
			$data["tsetupfee"] = 0.0;
			$data["foursetupfee"] = 0.0;
			$data["fivesetupfee"] = 0.0;
			$data["sixsetupfee"] = 0.0;
			$data["sevensetupfee"] = 0.0;
			$data["eightsetupfee"] = 0.0;
			$data["ninesetupfee"] = 0.0;
			$data["tensetupfee"] = 0.0;
			$data["onetime"] = -1.0;
			$data["hour"] = -1.0;
			$data["day"] = -1.0;
			$data["ontrial"] = -1.0;
			$data["monthly"] = -1.0;
			$data["quarterly"] = -1.0;
			$data["semiannually"] = -1.0;
			$data["annually"] = -1.0;
			$data["biennially"] = -1.0;
			$data["triennially"] = -1.0;
			$data["fourly"] = -1.0;
			$data["fively"] = -1.0;
			$data["sixly"] = -1.0;
			$data["sevenly"] = -1.0;
			$data["eightly"] = -1.0;
			$data["ninely"] = -1.0;
			$data["tenly"] = -1.0;
			array_push($pricing_data, $data);
		}
		$re["data"]["pricing"] = $pricing_data;
		$download = new \app\common\logic\Download();
		$re["data"]["download_files"] = \app\common\model\DownloadsModel::getAssociatedfiles($id);
		$re["data"]["hierarchy_cats"] = $download->getHierarchyCats();
		$re["data"]["custom_brokerage"] = config("custom_brokerage");
		$re["data"]["customfields_type"] = config("customfields");
		$customfields = self::rows(DB::table("customfields")->where("type", "product")->where("relid", $id));
		foreach ($customfields as $k => $customfield) {
			$customfields[$k] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, Arr::except($customfield, ["type", "relid", "create_time", "update_time"]));
		}
		$re["data"]["customfields"] = $customfields;
		$re["data"]["config_groups"] = self::rows(DB::table("product_config_groups")->select("id")
			->selectRaw("concat(name, ' - ', description) as name_desc"));
		$config_links_data = DB::table("product_config_links")->where("pid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
		$re["data"]["config_links"] = array_column($config_links_data, "gid");
		$groups = self::rows(DB::table("product_groups")->select("id", "name", "headline", "tagline", "order")->orderBy("order"));
		$candidates = DB::table("products")->select("id", "name", "type", "gid")
			->whereIn("gid", array_column($groups, "id"))->where("id", "<>", $id)->where("retired", 0)
			->orderBy("order")->get()->groupBy("gid");
		$productTypes = config("product_type");
		foreach ($groups as $k => $v) {
			$groups[$k] = array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value, $v);
			$groups[$k]["product"] = $candidates->get($v["id"])?->map(
				static fn ($row): array => ["id" => $row->id, "name" => $row->name, "type" => $productTypes[$row->type] ?? null],
			)->all() ?? [];
		}
		$re["data"]["all_product_data"] = $groups ?: null;
		$upgrade_product_data = DB::table("product_upgrade_products")->select("upgrade_product_id")->where("product_id", $id)->get()->map(static fn ($row): array => (array) $row)->all();
		$rows = self::row(DB::table("affiliates_products_setting")->where("pid", $id));
		$re["data"]["upgrade_product_ids"] = array_column($upgrade_product_data, "upgrade_product_id");
		$re["data"]["pay_ontrial_condition"] = config("pay_ontrial_condition");
		$re["rows"] = $rows;
		$pgrouplist = $this->getProductType($id);
		$ptype_arr = array_filter($pgrouplist, function ($v) {
			return $v["is_active"] == 1 ? true : false;
		});
		$re["pgrouplist"] = $pgrouplist;
		$re["ptype"] = empty($ptype_arr) ? "" : array_values($ptype_arr)[0]["id"];
		$re["data"]["upstream_product_pricings"] = [];
		$re["data"]["upstream_pay_ontrial_condition"] = [];
		if ($product["api_type"] == "zjmf_api" && $product["upstream_pid"] > 0) {
			$res = getZjmfUpstreamProductConfig($product["zjmf_api_id"], $product["upstream_pid"]);
			if (($res["status"] ?? 0) == 200 && is_array($res["data"]["products"] ?? null)
				&& is_array($res["data"]["product_pricings"] ?? null)) {
				$upstream_product = $res["data"]["products"];
				$upstream_product_pricings = array_filter($res["data"]["product_pricings"], 'is_array');
				$price_type = config("price_type");
				if (($upstream_product["api_type"] ?? null) === "zjmf_api" && ($upstream_product["upstream_pid"] ?? 0) > 0
					&& ($upstream_product["upstream_price_type"] ?? null) === "percent") {
					foreach ($upstream_product_pricings as $k => $v) {
						foreach ($price_type as [$amount, $setup]) {
							$multiplier = (float) ($upstream_product["upstream_price_value"] ?? 100) / 100;
							$price = (float) ($v[$amount] ?? -1);
							$upstream_product_pricings[$k][$amount] = $price < 0 ? -1 : $price * $multiplier;
							$upstream_product_pricings[$k][$setup] = (float) ($v[$setup] ?? 0) * $multiplier;
						}
					}
				}
				$re["data"]["upstream_product_pricings"] = $upstream_product_pricings;
				$upstreamPayType = json_decode((string) ($upstream_product["pay_type"] ?? ""), true);
				$trialConditions = $upstreamPayType["pay_ontrial_condition"] ?? [];
				$re["data"]["upstream_pay_ontrial_condition"] = is_array($trialConditions) ? $trialConditions : [];
			}
		}
		$re["data"]["api_type"] = config("allow_api_type");
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return $re;
	}

	public function selectType(mixed $type): array
	{
		if ($type == "dcim" || $type == "server") {
			$basedata["groupid"] = 1;
		} else {
			if ($type == "clound" || $type == "dcimcloud") {
				$basedata["groupid"] = 2;
			} else {
				$basedata["groupid"] = 3;
			}
		}
		$d1 = self::row(DB::table("nav_group")->where("id", $basedata["groupid"]));
		return ["status" => 200, "msg" => "成功", "data" => $d1];
	}

	public function downloadcates(int $productid): array
	{
		$download_data = DB::table("downloads as d")->select("d.id", "d.location", "d.title", "d.clientsonly", "d.hidden", "d.productdownload")->leftJoin("product_downloads as p", "p.download_id", "=", "d.id")->where("p.product_id", $productid)->where("d.productdownload", 1)->get()->map(static fn ($row): array => (array) $row)->all();
		foreach ($download_data as $key => $val) {
			$download_data[$key]["down_link"] = "download/product_file?id=" . $val["id"];
		}
		return ["status" => 200, "data" => $download_data];
	}

	public function editProductgroupPage(int $id): array
	{
		try {
			$groups = $this->discountGroupProducts($id);
		} catch (\Exception) {
			$groups = "";
		}
		$spg = self::row(DB::table("user_product_groups")->where("id", $id));
		$spg["pids"] = explode(",", $spg["pids"] ?? "");
		foreach ($spg["pids"] as $key => $val) {
			$spg["pids"][$key] = \intval($val);
		}
		$data = ["group" => $groups, "spg" => $spg];
		return ["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")];
	}

	public function addProductgroupPage(): array
	{
		try {
			$groups = $this->discountGroupProducts();
		} catch (\Exception) {
			$groups = "";
		}
		$data = ["group" => $groups];
		return ["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")];
	}

	private function discountGroupProducts(?int $discountGroupId = null): ?array
	{
		$groups = self::rows(DB::table("product_groups")->select("id", "name"));
		if (!$groups) {
			return null;
		}
		$assigned = DB::table("user_products")->select("pid")->whereNotNull("pid");
		if ($discountGroupId !== null) {
			$assigned->where("gid", "<>", $discountGroupId);
		}
		$productRows = DB::table("products")->select("id", "gid as pid", "name")
			->whereIn("gid", array_column($groups, "id"))
			->whereNotIn("id", $assigned)
			->get()->groupBy("pid");
		foreach ($groups as &$group) {
			$group["name"] = htmlspecialchars_decode($group["name"], ENT_QUOTES);
			$group["pid"] = 0;
			$group["children"] = $productRows->get($group["id"])?->map(static fn ($row): array => (array) $row)->all() ?? [];
		}

		return $groups;
	}

	public function addPage(): array
	{
		$groupdata = DB::table("product_groups")->select("id", "name")->orderBy("order", "asc")->get()->map(static fn ($row): array => (array) $row)->all();
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		$re["data"]["groupdata"] = $groupdata;
		$re["data"]["type"] = config("product_type");
		$re["data"]["ptype"] = $this->getProductType();
		return $re;
	}

	private function getProductType(int $pid = 0): array
	{
		$list = (new \app\common\logic\Menu())->getOneNavs("client", null);
		$p_list = array_filter($list, function ($v) {
			return $v["nav_type"] == 2;
		});
		if ($pid) {
			foreach ($p_list as $key => $val) {
				$p_list[$key]["is_active"] = 0;
				if (in_array($pid, explode(",", $val["relid"]))) {
					$p_list[$key]["is_active"] = 1;
				}
			}
		}
		return array_values($p_list);
	}

	private static function row(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}

	private static function rows(Builder $query): array
	{
		return $query->get()->map(static fn ($row): array => (array) $row)->all();
	}
}
