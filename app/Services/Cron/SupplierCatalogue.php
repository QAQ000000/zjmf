<?php

namespace App\Services\Cron;



final class SupplierCatalogue
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function syncUpstreamProductInfo()
	{
		(new \app\common\logic\Product())->cronSyncProduct();
	}
	public function syncUpstreamProductInfo1()
	{
		$products = \App\Support\ThinkDbBridge::name("products")->where("api_type", "zjmf_api")->where("upstream_version", ">", 0)->select()->toArray();
		$percent = [];
		if (!empty($products[0])) {
			$i = 0;
			foreach ($products as $product) {
				$pid = $product["id"];
				$rate = $product["rate"];
				$group = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $product["gid"])->find();
				$res = CronEffects::getZjmfUpstreamProductConfig($product["zjmf_api_id"], $product["upstream_pid"]);
				if ($res["data"]["products"] && $res["data"]["products"]["location_version"] > $product["upstream_version"]) {
					if ($product["upstream_price_type"] == "percent") {
						$percent[] = $pid;
						$product_model = new \app\common\model\ProductModel();
						$res = $product_model->syncProductInfo($pid, $product["api_type"], $product["zjmf_api_id"], $product["upstream_pid"], false, false, true, $rate);
					} else {
						$product_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.pay_type")->leftJoin("products b", "a.relid = b.id")->where("a.type", "product")->where("b.id", $pid)->select()->toArray();
						$configoptions_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,f.type")->leftJoin("product_config_options_sub b", "a.relid = b.id")->leftJoin("product_config_options c", "b.config_id = c.id")->leftJoin("product_config_links d", "c.gid = d.gid")->leftJoin("product_config_groups e", "d.gid = e.id")->leftJoin("products f", "d.pid = f.id")->where("a.type", "configoptions")->where("f.id", $pid)->select()->toArray();
						$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->where("default", 1)->select()->toArray();
						$price_type = CronEffects::config("price_type");
						$origin_price_cost = [];
						foreach ($price_type as $kkk => $vvv) {
							$currency_cost = [];
							foreach ($currencies as $currency) {
								$cost = 0;
								foreach ($product_pricings as $k => $v) {
									if ($currency["id"] == $v["currency"]) {
										$x1 = $v[$vvv[0]] < 0 ? 0 : $v[$vvv[0]];
										$y1 = $v[$vvv[1]] < 0 ? 0 : $v[$vvv[1]];
										$cost += floatval($x1) + floatval($y1);
										foreach ($configoptions_pricings as $kk => $vv) {
											if ($v["currency"] == $vv["currency"]) {
												$cost += $vv[$vvv[0]] + $vv[$vvv[1]];
											}
										}
									}
								}
								$currency_cost[$currency["code"]] = $cost;
							}
							$origin_price_cost[$kkk] = $currency_cost;
						}
						$upstream_product_pricings = $res["data"]["product_pricings"];
						$upstream_config_groups = $res["data"]["config_groups"];
						$upstream_price_cost = [];
						foreach ($price_type as $jjj => $hhh) {
							$upstream_currency_cost = [];
							foreach ($currencies as $currency) {
								$upstream_cost = 0;
								foreach ($upstream_product_pricings as $j => $h) {
									if ($currency["code"] == $h["code"]) {
										$x = $h[$hhh[0]] < 0 ? 0 : $h[$hhh[0]];
										$y = $h[$hhh[1]] < 0 ? 0 : $h[$hhh[1]];
										$upstream_cost += floatval($x) + floatval($y);
										foreach ($upstream_config_groups as $jj => $hh) {
											$options = $hh["options"];
											foreach ($options as $j4 => $h4) {
												$subs = $h4["sub"];
												foreach ($subs as $j5 => $h5) {
													$pricings = $h5["pricings"];
													foreach ($pricings as $j6 => $h6) {
														if ($h["code"] == $h6["code"]) {
															$upstream_cost += $h6[$hhh[0]] + $h6[$hhh[1]];
														}
													}
												}
											}
										}
									} else {
										$x = $h[$hhh[0]] < 0 ? 0 : $h[$hhh[0]] * $rate;
										$y = $h[$hhh[1]] < 0 ? 0 : $h[$hhh[1]] * $rate;
										$upstream_cost += floatval($x) + floatval($y);
										foreach ($upstream_config_groups as $jj => $hh) {
											$options = $hh["options"];
											foreach ($options as $j4 => $h4) {
												$subs = $h4["sub"];
												foreach ($subs as $j5 => $h5) {
													$pricings = $h5["pricings"];
													foreach ($pricings as $j6 => $h6) {
														if ($h["code"] == $h6["code"]) {
															$upstream_cost += $h6[$hhh[0]] + $h6[$hhh[1]];
														} else {
															$upstream_cost += ($h6[$hhh[0]] + $h6[$hhh[1]]) * $rate;
														}
													}
												}
											}
										}
									}
								}
								$upstream_currency_cost[$currency["code"]] = $upstream_cost;
							}
							$upstream_price_cost[$jjj] = $upstream_currency_cost;
						}
						$bilingcycle = CronEffects::config("billing_cycle");
						$dec = [];
						$pay_type = json_decode($product["pay_type"], true);
						$origin_price_cost_filter = [];
						if ($pay_type["pay_type"] == "onetime") {
							$origin_price_cost_filter["onetime"] = $origin_price_cost["onetime"];
						} elseif ($pay_type["pay_type"] == "recurring") {
							unset($origin_price_cost["onetime"]);
							unset($origin_price_cost["ontrial"]);
							$origin_price_cost_filter = $origin_price_cost;
						}
						if ($pay_type["pay_ontrial_status"]) {
							$origin_price_cost_filter["ontrial"] = $origin_price_cost["ontrial"];
						}
						foreach ($origin_price_cost_filter as $u => $w) {
							foreach ($currencies as $currency) {
								if ($w[$currency["code"]] < $upstream_price_cost[$u][$currency["code"]]) {
									$info = "系统检测到产品组'{$group["name"]}'中产品'{$product["name"]}'在货币为{$currency["code"]},周期为{$bilingcycle[$u]}时, 销售价低于成本价,已开启此产品库存控制,请尽快同步更新!";
									$dec[] = $info;
								}
							}
						}
						if (!empty($dec)) {
							\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["stock_control" => 1, "qty" => 0]);
							$info = implode("\n", $dec) ?? "";
							$exist = \App\Support\ThinkDbBridge::name("info_notice")->where("relid", $pid)->where("type", "product")->where("admin", 1)->find();
							if ($exist) {
								\App\Support\ThinkDbBridge::name("info_notice")->where("relid", $pid)->where("type", "product")->where("admin", 1)->update(["info" => $info, "update_time" => CronEffects::time()]);
							} else {
								\App\Support\ThinkDbBridge::name("info_notice")->insert(["relid" => $pid, "type" => "product", "info" => $info, "admin" => 1, "create_time" => CronEffects::time(), "update_time" => 0]);
							}
						}
					}
					CronEffects::active_log_final("自动任务同步上游产品信息#PRODUCT ID:" . $pid, 0, 5);
					$i++;
					if ($i > 5) {
						break;
					}
				}
			}
		}
		if (empty($percent)) {
			CronEffects::active_log_final("同步上游产品信息至本地-无产品需要同步", 0, 5);
		}
	}
	public function updateUpstreamBw()
	{
		return null;
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.dcimid,b.zjmf_api_id")->leftJoin("products b", "a.productid=b.id")->whereIn("b.api_type", "zjmf_api")->where("a.dcimid", ">", 0)->where("a.domainstatus", "Active")->whereRaw("a.nextduedate=0 OR a.nextduedate>?", [CronEffects::time()])->select()->toArray();
		if (empty($host)) {
			return null;
		}
		$zjmf_api_id = array_column($host, "zjmf_api_id");
		$token = [];
		foreach ($zjmf_api_id as $v) {
			$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("hostname,username,password")->where("id", $v)->find();
			$url = rtrim($api["hostname"], "/");
			$login_url = $url . "/zjmf_api_login";
			$login_data = ["username" => $api["username"], "password" => CronEffects::aesPasswordDecode($api["password"])];
			$jwt = CronEffects::zjmfApiLogin($v, $login_url, $login_data);
			if ($jwt["status"] == 200) {
				$token[$v] = ["url" => $url, "jwt" => $jwt["jwt"]];
			}
		}
		$data = [];
		foreach ($host as $v) {
			if (empty($token[$v["zjmf_api_id"]])) {
				continue;
			}
			$data[$v["id"]] = ["url" => $token[$v["zjmf_api_id"]]["url"] . "/host/header?host_id=" . $v["dcimid"], "header" => ["Authorization: Bearer " . $token[$v["zjmf_api_id"]]["jwt"]]];
		}
		$res = CronEffects::batch_curl($data, "GET", 30);
		foreach ($res as $k => $v) {
			if ($v["status"] == 200 && $v["http_code"] == 200 && $v["data"]["status"] == 200) {
				$update["dedicatedip"] = $v["data"]["data"]["host_data"]["dedicatedip"] ?? "";
				$update["assignedips"] = implode(",", $v["data"]["data"]["host_data"]["assignedips"]) ?? "";
				$update["domain"] = $v["data"]["data"]["host_data"]["domain"] ?? "";
				$update["bwlimit"] = \intval($v["data"]["data"]["host_data"]["bwlimit"]);
				$update["bwusage"] = \floatval($v["data"]["data"]["host_data"]["bwusage"]);
				$update["username"] = $v["data"]["data"]["host_data"]["username"] ?? "";
				$update["password"] = CronEffects::cmf_encrypt($v["data"]["data"]["host_data"]["password"]);
				$update["port"] = \intval($v["data"]["data"]["host_data"]["port"]);
				\App\Support\ThinkDbBridge::name("host")->where("id", $k)->update($update);
			}
		}
	}
}
