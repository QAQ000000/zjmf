<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Services\Logic\Shop;
use App\Services\Products\StockAvailability;
use App\Support\ThinkDbBridge;

final class CartProductInput
{
	public static function validate($uid, $pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $productqty, $os, $host, $password, $hostid, ?CartQuoteInput $input = null)
	{
		$addCartArr = ["configoptions" => [], "customfield" => []];
		if (empty($pid)) {
			return ["status" => "error", "msg" => "产品ID不存在"];
		}
		if (!is_string($password ?? "")) {
			return ["status" => "error", "msg" => "密码必须为字符串"];
		}
		// Forms omit optional configuration maps when there are no submitted controls.
		$configoption = $configoption ?? [];
		$customfield = $customfield ?? [];
		foreach (["CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY" => $configoption, "CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY" => $customfield] as $message => $values) {
			if (!is_array($values)) {
				return ["status" => "error", "msg" => lang($message)];
			}
			foreach ($values as $value) {
				if ($value !== null && !is_scalar($value)) {
					return ["status" => "error", "msg" => lang($message)];
				}
			}
		}
		$product_data = $input === null ? \App\Support\ThinkDbBridge::name("products")->field("p.*")->alias("p")->leftJoin("product_groups g", "p.gid=g.id")->where("p.id", $pid)->find() : $input->product($pid);
		if (empty($product_data)) {
			return ["status" => "error", "msg" => "该产品不存在"];
		}
		$productqty = CheckoutCartInput::quantity($productqty);
		if (!$productqty) {
			return ["status" => "error", "msg" => "商品数量必须是1至" . CheckoutCartInput::MAX_QUANTITY . "的整数"];
		}
		if (isset($product_data["allow_qty"]) && (int) $product_data["allow_qty"] === 0 && $productqty !== 1) {
			return ["status" => "error", "msg" => "该产品购买数量只能为1"];
		}
		if ($input === null && $productqty > (StockAvailability::quantity($product_data) ?? PHP_INT_MAX)) {
			return ["status" => "error", "msg" => "产品库存数量不足"];
		}
		$payType = json_decode($product_data["pay_type"], true);
		$available = $input === null ? (new Product())->checkProductPrice($pid, $billingcycle, $currencyid)
			: (is_string($billingcycle) && is_array($payType) && Product::isPurchaseCycleAvailable($payType, $input->prices[(int) $pid] ?? [], $billingcycle));
		if (!$available) {
			return ["status" => "error", "msg" => lang("此周期未配置价格或价格错误，请重新选择周期")];
		}
		if (!empty($serverid) && !empty($product_data["server_group"])) {
			$server_group = $product_data["server_group"];
			$server_data = $input === null ? \App\Support\ThinkDbBridge::name("servers")->where("gid", $server_group)->where("id", $serverid)->find() : $input->server($serverid);
			if (!empty($server_data) && $server_data["gid"] == $server_group) {
				$addCartArr["serverid"] = $serverid;
			} else {
				return ["status" => "error", "msg" => "该服务器不存在"];
			}
		}
		$addCartArr["pid"] = $pid;
		$addCartArr["billingcycle"] = $billingcycle;
		$addCartArr["configoptions"] = self::filterConfiguration($pid, $configoption, $input);
		$all_customfield_arr = $input === null ? \App\Support\ThinkDbBridge::name("customfields")->where("relid", $pid)->where("type", "product")->select()->toArray() : ($input->fields[(int) $pid] ?? []);
		$error = self::customFieldError($all_customfield_arr, $customfield);
		if ($error !== null) {
			return ["status" => "error", "msg" => $error];
		}
		try {
			$hostid = CheckoutCartInput::developerHost($uid, $hostid, !empty($product_data["p_uid"]) && empty($product_data["hidden"]), $input === null ? null : array_keys($input->hosts));
		} catch (\InvalidArgumentException $error) {
			return ["status" => "error", "msg" => $error->getMessage()];
		}
		$addCartArr["customfield"] = $customfield;
		$addCartArr["qty"] = $productqty;
		$addCartArr["allow_qty"] = $product_data["allow_qty"] ?? 0;
		$addCartArr["pay_type"] = $product_data["pay_type"];
		if ($input === null ? cartCheckOs($pid, $os) : (!empty($os) && $input->validOs((int) $pid, $os))) {
			$addCartArr["os"] = $os;
		}
		$addCartArr["host"] = $host ?? "";
		$addCartArr["password"] = $password ?? "";
		$addCartArr["hostid"] = $hostid;
		return ["status" => "success", "data" => $addCartArr];
	}

	public static function customFieldError(array $fields, array $values): ?string
	{
		$fields = array_column($fields, null, "id");
		foreach ($fields as $id => $field) {
			if (!empty($field["required"]) && empty($values[$id])) {
				return $field["fieldname"] . "不能为空";
			}
		}
		foreach ($values as $id => $value) {
			if (!isset($fields[$id])) {
				return "自定义字段项不存在";
			}
			$field = $fields[$id];
			$value = htmlspecialchars_decode((string) $value, ENT_QUOTES);
			if (!empty($field["required"]) && empty($value)) {
				return $field["fieldname"] . "不能为空";
			}
			if (!$value) {
				continue;
			}
			$type = $field["fieldtype"] ?? "";
			if ($type === "dropdown") {
				$options = [...explode(",", $field["fieldoptions"]), "无", "Null"];
				if (!in_array($value, $options)) {
					return $field["fieldname"] . "自定义字段不符合规则";
				}
			}
			if (!empty($field["regexpr"]) && array_key_exists($type, config("customfields", []))
				&& !preg_match("/" . str_replace("/", "\\/", $field["regexpr"]) . "/", $value)) {
				return $field["fieldname"] . "自定义字段不符合规则";
			}
		}

		return null;
	}
	public function checkHostName($host, $pid)
	{
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "host");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$host_basic = $settings["config"];
		if ($host_basic["show"]) {
			$host_rule = $host_basic["rule"];
			if (strlen($host) < $host_rule["len_num"]) {
				return ["status" => 400, "msg" => "主机名长度至少{$host_rule["len_num"]}位"];
			}
		}
		return ["status" => 200];
	}
	public function checkHostPassword1($password, $pid)
	{
		if (!is_string($password ?? "")) {
			return ["status" => 400, "msg" => "密码必须为字符串"];
		}
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "password");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$password_basic = $settings["config"];
		if ($password_basic["show"]) {
			$password_rule = $password_basic["rule"];
			if (strlen($password) < 6 || strlen($password) > 20) {
				return ["status" => 400, "msg" => "密码长度6-20位"];
			}
			$reg = "";
			$msg = "";
			if ($password_rule["upper"] == 1) {
				$reg .= "(?=.*[A-Z].*)";
				$msg .= "大写字母，";
			}
			if ($password_rule["lower"] == 1) {
				$reg .= "(?=.*[a-z].*)";
				$msg .= "小写字母，";
			}
			if ($password_rule["num"] == 1) {
				$reg .= "(?=.*[0-9].*)";
				$msg .= "数字，";
			}
			if ($password_rule["special"] == 1) {
				$reg .= "(?=.*[|!@#\$%&*\\[\\]\\(\\)\\{\\}\\/=?,;.:\\-_+~^\\\\].*)";
				$msg .= "特殊字符";
			}
			if (!empty($password) && !preg_match("/^" . $reg . ".{1,}\$/", $password)) {
				return ["status" => 400, "msg" => "密码由{$msg}组成"];
			}
		}
		return ["status" => 200];
	}
	public function checkHostPassword($password, $pid)
	{
		if (!is_string($password ?? "")) {
			return ["status" => 400, "msg" => "密码必须为字符串"];
		}
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "password");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$password_basic = $settings["config"];
		$msg = "密码由";
		$flagNum = $flagCap = $flagLow = $flagSpec = false;
		if ($password_basic["show"]) {
			$password_rule = $password_basic["rule"];
			if (strlen($password) < Shop::MIN_LEN) {
				return ["status" => 400, "msg" => "密码最短" . Shop::MIN_LEN];
			}
			if (strlen($password) > Shop::MAX_LEN) {
				return ["status" => 400, "msg" => "密码最长" . Shop::MIN_LEN];
			}
			if ($password_rule["num"] == 1) {
				$msg .= "数字";
				if (!preg_match("/.*[0-9]{1,}.*/", $password)) {
					$flagNum = true;
				}
			} else {
				if (!preg_match("/.*[0-9]{1,}.*/", $password)) {
					$flagNum = true;
				}
			}
			if ($password_rule["lower"] == 1) {
				$msg .= "小写字母";
				if (!preg_match("/.*[a-z]{1,}.*/", $password)) {
					$flagLow = true;
				}
			} else {
				if (!preg_match("/.*[a-z]{1,}.*/", $password)) {
					$flagLow = true;
				}
			}
			if ($password_rule["upper"] == 1) {
				$msg .= "大写字母";
				if (!preg_match("/.*[A-Z]{1,}.*/", $password)) {
					$flagCap = true;
				}
			} else {
				if (!preg_match("/.*[A-Z]{1,}.*/", $password)) {
					$flagCap = true;
				}
			}
			if ($password_rule["special"] == 1) {
				$msg .= "特殊字符";
				if (!preg_match("/[`~!@#\$%^&*()_\\-+=<>?:\"{}|,.\\/;'\\[\\]·~！@#￥%……&*（）——\\-+={}|《》？：“”【】、；‘'，。、]/", $password)) {
					$flagSpec = true;
				}
			} else {
				if (!preg_match("/[`~!@#\$%^&*()_\\-+=<>?:\"{}|,.\\/;'\\[\\]·~！@#￥%……&*（）——\\-+={}|《》？：“”【】、；‘'，。、]/", $password)) {
					$flagSpec = true;
				}
			}
			$msg .= "组成";
			if ($flagSpec && $flagCap && $flagLow && $flagNum) {
				return ["status" => 400, "msg" => "密码由{$msg}组成"];
			}
		}
		return ["status" => 200];
	}
	private function productInputConfiguration($pid, string $column): array
	{
		$product = \App\Support\ThinkDbBridge::name("products")->field($column)->where("id", $pid)->find();
		if (!$product) {
			return ["status" => 400, "msg" => "产品不存在"];
		}
		$raw = $product[$column] ?? "";
		$config = $raw === "" ? [] : json_decode($raw, true);
		if (!is_array($config) || (isset($config["rule"]) && !is_array($config["rule"])) || (!empty($config["show"]) && !is_array($config["rule"] ?? null))) {
			return ["status" => 400, "msg" => "产品输入配置无效，请联系管理员"];
		}
		$config["show"] ??= 0;
		$config["rule"] = array_replace(["len_num" => 0, "upper" => 0, "lower" => 0, "num" => 0, "special" => 0], $config["rule"] ?? []);
		return ["status" => 200, "config" => $config];
	}
	public static function filterConfiguration($pid, $configoption, ?CartQuoteInput $input): array
	{
		$configoption = $configoption ?? [];
		$options = $input === null ? ThinkDbBridge::name("product_config_options")->alias("options")->field("options.*")
			->leftJoin("product_config_links links", "links.gid=options.gid")->where("links.pid", $pid)->select()->toArray() : ($input->options[(int) $pid] ?? []);
		$filtered = [];
		foreach ($options as $option) {
			$id = $option["id"];
			$value = $configoption[$id] ?? null;
			if ($option["option_type"] == 20 && !in_array($id, array_keys($configoption))) {
				continue;
			}
			if (judgeQuantity($option["option_type"])) {
				$quantity = !empty($value) && $value >= $option["qty_minimum"] ? $value : $option["qty_minimum"];
				$filtered[$id] = !empty($value) && $option["qty_maximum"] < $quantity ? $option["qty_maximum"] : $quantity;
				continue;
			}
			if ($option["option_type"] == 3 && empty($value)) {
				$filtered[$id] = "";
				continue;
			}
			$match = empty($value) ? null : ($input === null ? ThinkDbBridge::name("product_config_options_sub")
				->where("config_id", $id)->where("hidden", 0)->where("id", $value)->order("id", "asc")->find() : $input->visibleSub($id, $value));
			if ($match) {
				$filtered[$id] = $value;
				continue;
			}
			$default = $input === null ? ThinkDbBridge::name("product_config_options_sub")->where("config_id", $id)
				->where("hidden", 0)->order("sort_order asc")->order("id", "asc")->find() : $input->visibleSub($id);
			if ($default) {
				$filtered[$id] = $default["id"];
			}
		}
		return $filtered;
	}
}
