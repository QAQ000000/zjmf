<?php

namespace App\Services\Cron;

use Illuminate\Support\Facades\DB;

final class DcimCatalogue
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function updateDcimOs()
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("server_type", "dcim")->select()->toArray();
		$data = [];
		foreach ($server_info as $v) {
			$protocol = $v["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $v["hostname"];
			if (!empty($v["port"])) {
				$url .= ":" . $v["port"];
			}
			$data[$v["id"]] = ["url" => $url . "/index.php?m=api&a=getAllMirrorOs", "data" => ["username" => $v["username"], "password" => $v["password"] === "" ? "" : (CronEffects::aesPasswordDecode($v["password"]) ?? "")]];
		}
		if (!empty($data)) {
			$res = CronEffects::batch_curl_post($data, 15);
			foreach ($res as $k => $v) {
				if ($v["http_code"] == 200 && $v["data"]["status"] == "success") {
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->update(["os" => json_encode($v["data"]["data"]) ?? ""]);
				}
			}
		}
	}
	public function updateDcimArea()
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("server_type", "dcim")->select()->toArray();
		$data = [];
		foreach ($server_info as $v) {
			$protocol = $v["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $v["hostname"];
			if (!empty($v["port"])) {
				$url .= ":" . $v["port"];
			}
			$data[$v["id"]] = ["url" => $url . "/index.php?m=api&a=getArea", "data" => ["username" => $v["username"], "password" => $v["password"] === "" ? "" : (CronEffects::aesPasswordDecode($v["password"]) ?? "")]];
		}
		if (!empty($data)) {
			$res = CronEffects::batch_curl_post($data, 15);
			foreach ($res as $k => $v) {
				if ($v["http_code"] == 200 && $v["status"] == 200 && empty($v["data"]["status"]) && !empty($v["data"])) {
					$area = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->value("area");
					if (!empty($area)) {
						$area = json_decode($area, true);
						$area = is_array($area) ? $area : [];
						$area_name = [];
						foreach ($area as $kk => $vv) {
							if (is_array($vv) && isset($vv["id"])) {
								$area_name[$vv["id"]] = \strval($vv["name"] ?? "");
							}
						}
						foreach ($v["data"] as $kk => $vv) {
							$v["data"][$kk]["name"] = $area_name[$vv["id"]] ?? "";
						}
					} else {
						foreach ($v["data"] as $kk => $vv) {
							$v["data"][$kk]["name"] = "";
						}
					}
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->update(["area" => json_encode($v["data"]) ?? ""]);
				}
			}
		}
	}
	public function updateDcim()
	{
		$svg = [1 => "Windows", 2 => "CentOS", 3 => "Ubuntu", 4 => "Debian", 5 => "ESXi", 6 => "XenServer", 7 => "FreeBSD", 8 => "Fedora", 9 => "其他"];
		$server = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("a.id,a.gid,b.area,b.os")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.server_type", "dcim")->select()->toArray();
		if (empty($server)) {
			return false;
		}
		$group_area = [];
		$group_os = [];
		$product_area_config = [];
		$product_os_config = [];
		$pricing = [];
		$config_ids = [];
		$existing_sub_ids = [];
		foreach ($server as $k => $v) {
			$v["area"] = json_decode($v["area"], true);
			if (!empty($v["area"])) {
				foreach ($v["area"] as $vv) {
					$group_area[$v["gid"]][] = ["id" => $vv["id"], "option_name" => $vv["id"] . "|" . $vv["area"] . "^" . ($vv["name"] ?: $vv["area"])];
				}
			}
			$v["os"] = json_decode($v["os"] ?? "", true);
			$os_group = array_column(is_array($v["os"]["group"] ?? null) ? $v["os"]["group"] : [], "svg", "id");
			foreach (is_array($v["os"]["os"] ?? null) ? $v["os"]["os"] : [] as $vv) {
				$group_os[$v["gid"]][] = ["id" => $vv["id"], "option_name" => $vv["id"] . "|" . $svg[$os_group[$vv["group_id"]]] . "^" . $vv["name"]];
			}
		}
		$products = \App\Support\ThinkDbBridge::name("products")->field("id,server_group")->where("type", "dcim")->whereIn("server_group", array_column($server, "gid"))->whereIn("api_type", ["", "normal"])->select()->toArray();
		if (empty($products)) {
			return false;
		}
		foreach ($products as $k => $v) {
			$gid = \App\Support\ThinkDbBridge::name("product_config_links")->where("pid", $v["id"])->value("gid");
			if (empty($gid)) {
				continue;
			}
			$configid = $config_ids[$gid][12] ??= \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("option_type", 12)->value("id");
			if (empty($configid)) {
				unset($config_ids[$gid][12]);
				$configid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId(["gid" => $gid, "option_name" => "area|区域", "option_type" => 12, "qty_minimum" => 0, "qty_maximum" => 0, "order" => 0, "hidden" => 0, "upgrade" => 0, "upstream_id" => 0]);
			}
			$product_area_config[$v["id"]] = $configid;
			foreach ($group_area[$v["server_group"]] as $vv) {
				$is_add = $existing_sub_ids[$configid][$vv["id"] . "|%"] ??= \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $configid)->whereLike("option_name", $vv["id"] . "|%")->value("id");
				if ($is_add) {
					continue;
				}
				unset($existing_sub_ids[$configid][$vv["id"] . "|%"]);
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId(["config_id" => $configid, "qty_minimum" => 0, "qty_maximum" => 0, "option_name" => $vv["option_name"]]);
				$pricing[] = ["type" => "configoptions", "relid" => $sub_id, "monthly" => 0];
			}
			$configid = $config_ids[$gid][5] ??= \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("option_type", 5)->value("id");
			if (empty($configid)) {
				unset($config_ids[$gid][5]);
				$configid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId(["gid" => $gid, "option_name" => "os|操作系统", "option_type" => 5, "qty_minimum" => 0, "qty_maximum" => 0, "order" => 1, "hidden" => 0, "upgrade" => 0, "upstream_id" => 0]);
			}
			$product_os_config[$v["id"]] = $configid;
			foreach ($group_os[$v["server_group"]] ?? [] as $vv) {
				$is_add = $existing_sub_ids[$configid][$vv["id"] . "|%"] ??= \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $configid)->whereLike("option_name", $vv["id"] . "|%")->value("id");
				if ($is_add) {
					continue;
				}
				unset($existing_sub_ids[$configid][$vv["id"] . "|%"]);
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId(["config_id" => $configid, "qty_minimum" => 0, "qty_maximum" => 0, "option_name" => $vv["option_name"]]);
				$pricing[] = ["type" => "configoptions", "relid" => $sub_id, "monthly" => 0];
			}
		}
		if (!empty($pricing)) {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->column("id");
			foreach ($currency as $v) {
				foreach ($pricing as $kk => $vv) {
					$pricing[$kk]["currency"] = $v;
				}
				\App\Support\ThinkDbBridge::name("pricing")->data($pricing)->limit(50)->insertAll($pricing);
			}
			unset($pricing);
		}
		$product_ids = array_column($products, "id");
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.dcim_area,a.os,b.gid")->leftJoin("servers b", "a.serverid=b.id")->whereIn("a.productid", $product_ids)->select()->toArray();
		foreach ($host as $v) {
			if (!empty($product_area_config[$v["productid"]])) {
				$sub = $this->hostChoice($product_area_config[$v["productid"]], $v["id"], $v["dcim_area"] . "|%");
				$sub_id = $sub["id"] ?? null;
				if (!empty($sub_id)) {
					$r = $sub["host_config_id"];
					if (!empty($r)) {
						\App\Support\ThinkDbBridge::name("host_config_options")->where("id", $r)->update(["optionid" => $sub_id, "qty" => 0]);
					} else {
						\App\Support\ThinkDbBridge::name("host_config_options")->insert(["relid" => $v["id"], "configid" => $product_area_config[$v["productid"]], "optionid" => $sub_id, "qty" => 0]);
					}
				}
			}
			if (!empty($product_os_config[$v["productid"]])) {
				$sub = $this->hostChoice($product_os_config[$v["productid"]], $v["id"], "%" . $v["os"] . "%", true);
				if (!empty($sub)) {
					$r = $sub["host_config_id"];
					if (!empty($r)) {
						\App\Support\ThinkDbBridge::name("host_config_options")->where("id", $r)->update(["optionid" => $sub["id"], "qty" => 0]);
					} else {
						\App\Support\ThinkDbBridge::name("host_config_options")->insert(["relid" => $v["id"], "configid" => $product_os_config[$v["productid"]], "optionid" => $sub["id"], "qty" => 0]);
					}
					$os_url = explode("^", explode("|", $sub["option_name"])[1] ?? "")[0] ?: "";
					\App\Support\ThinkDbBridge::name("host")->strict(false)->where("id", $v["id"])->update(["os_url" => $os_url]);
				}
			}
		}
		return true;
	}

	private function hostChoice($configid, $hostid, string $pattern, bool $withName = false): array
	{
		// LIMIT keeps the original native first sub-option selection before resolving its host choice.
		$selected = DB::table("product_config_options_sub")->select($withName ? ["id", "option_name"] : ["id"])
			->where("config_id", $configid)->where("option_name", "like", $pattern)->limit(1);
		return (array) DB::query()->fromSub($selected, "selected")->select("selected.*")
			->selectSub(DB::table("host_config_options")->select("id")->where("relid", $hostid)
				->where("configid", $configid)->limit(1), "host_config_id")->first();
	}
}
