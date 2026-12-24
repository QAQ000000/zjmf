<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use App\Services\Products\Catalogue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class Product
{
	private $list_name = "shd_all_products_list";
	private $detail_name = "shd_all_products_detail_";
	private $info_name = "shd_all_products_info";
	public $concurrent = 500;
	public $cron_max = 10;
	/** @see Catalogue\ProductCatalogue::getProducts() */
	public function getProducts($pids = [])
	{
		return (new Catalogue\ProductCatalogue())->getProducts($pids);
	}
	/** @see Catalogue\ProductCache::updateDetailCache() */
	public function updateDetailCache($pids = [])
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->updateDetailCache($pids);
	}
	/** @see Catalogue\ProductCache::deleteDetailCache() */
	public function deleteDetailCache($pids = [])
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->deleteDetailCache($pids);
	}
	/** @see Catalogue\ProductCache::getDetailCache() */
	public function getDetailCache($pid)
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->getDetailCache($pid);
	}
	/** @see Catalogue\ProductCache::updateInfoCache() */
	public function updateInfoCache()
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->updateInfoCache();
	}
	/** @see Catalogue\ProductCache::getInfoCache() */
	public function getInfoCache()
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->getInfoCache();
	}
	/** @see Catalogue\ProductCache::deleteInfoCache() */
	public function deleteInfoCache()
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->deleteInfoCache();
	}
	/** @see Catalogue\ProductCache::updateCache() */
	public function updateCache($pids = [])
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->updateCache($pids);
	}
	/** @see Catalogue\SupplierInspection::getCurrencyRateCache() */
	public function getCurrencyRateCache()
	{
		return (new Catalogue\SupplierInspection($this->catalogueContext()))->getCurrencyRateCache();
	}
	/** @see Catalogue\SupplierInspection::prepareAdminEditSync() */
	public function prepareAdminEditSync(array $product, array $param): array
	{
		return (new Catalogue\SupplierInspection($this->catalogueContext()))->prepareAdminEditSync($product, $param);
	}

	public function applyAdminEditSync(array $product, array $param, array $upstream): array
	{
		if ($upstream["rebuild"]) {
			if (empty($product["upstream_pid"])) {
				$product["first_cron"] = 1;
			}
			$product["upstream_pid"] = (int) $param["upstream_pid"];
			$product["zjmf_api_id"] = (int) $param["zjmf_finance_api_id"];

			return $this->baseUpdateProduct($upstream["detail"], $product, $upstream["rate"], false, $upstream["upstreamCurrency"]);
		}

		$info = $upstream["info"];
		\App\Support\ThinkDbBridge::name("products")->where("id", $product["id"])->update([
			"upstream_qty" => $info["qty"] ?? $product["upstream_qty"],
			"upstream_stock_control" => $info["stock_control"] ?? $product["upstream_stock_control"],
		]);

		return ["status" => 200, "msg" => "同步数据成功"];
	}

	/** @see Catalogue\SupplierInspection::rateForUpstreamCurrency() */
	public function rateForUpstreamCurrency(mixed $configuredRate, string $upstreamCurrency): ?float
	{
		return (new Catalogue\SupplierInspection($this->catalogueContext()))->rateForUpstreamCurrency($configuredRate, $upstreamCurrency);
	}

	/** @see Catalogue\SupplierInspection::validUpstreamData() */
	public static function validUpstreamData(mixed $product, array $data): bool
	{
		return Catalogue\SupplierInspection::validUpstreamData($product, $data);
	}

	public function syncProduct($param)
	{
		$id = $param["pid"];
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $id)->find();
		if (!$product) {
			return ["status" => 400, "msg" => "商品不存在"];
		}
		$param["upstream_price_type"] ??= $product["upstream_price_type"] ?: "percent";
		$prepared = $this->prepareAdminEditSync($product, $param);
		if ($prepared["status"] !== 200) {
			return $prepared;
		}
		$result = $this->applyAdminEditSync($product, $param, $prepared);
		if ($result["status"] !== 200) {
			return $result;
		}
		$info = $prepared["info"];
		if ($prepared["rebuild"] || $info["qty"] != $product["upstream_qty"] || $info["stock_control"] != $product["upstream_stock_control"]) {
			ThinkDbBridge::name("products")->where("id", $id)->update([
				"upstream_price_type" => $param["upstream_price_type"],
				"upstream_price_value" => $param["upstream_price_value"] ?? $product["upstream_price_value"],
			]);
			$this->updateCache([$id]);
			if (($param["page_type"] ?? "") !== "set_config_page") {
				active_log_final("同步供应商商品成功,本地#PRODUCT ID:{$id}", 0, 0);
			}
		}
		return $result;
	}
	public function cronSyncProduct()
	{
		$apis = ThinkDbBridge::name("zjmf_finance_api")->field("id,name")->where("type", "zjmf_api")->select()->toArray();
		foreach ($apis as $api) {
			try {
				$this->syncSupplierProducts((int) $api["id"], $api["name"]);
			} catch (Throwable $error) {
				Log::warning("定时任务同步供应商商品失败", [
					"supplier_id" => $api["id"], "supplier" => $api["name"], "error" => $error->getMessage(),
				]);
			}
		}
		return true;
	}

	private function supplierInfoById(int $supplierId, array $infos): array
	{
		$infoById = [];
		foreach ($infos as $row) {
			$pid = (int) ($row["id"] ?? 0);
			$infoById[$pid] = Catalogue\FinanceProductDetail::normalizeInfo($row, $pid);
			if ($infoById[$pid] === null) {
				Log::warning("定时任务同步供应商商品失败", ["supplier_id" => $supplierId, "upstream_pid" => $pid, "error" => "商品版本或库存数据无效"]);
			}
		}

		return $infoById;
	}

	private function syncSupplierProducts(int $supplierId, string $supplier): void
	{
		$response = getZjmfUpstreamProductsInfo($supplierId);
		$currency = $response["data"]["currency"] ?? null;
		$infos = $response["data"]["info"] ?? null;
		if ((int) ($response["status"] ?? 0) !== 200 || !is_string($currency) || $currency === "" || !is_array($infos)) {
			throw new RuntimeException("供应商商品版本接口返回异常");
		}
		$rate = $this->rateForUpstreamCurrency(0, $currency);
		if ($rate === null || !is_finite($rate) || $rate <= 0) {
			throw new RuntimeException("上游币种汇率不可用：" . $currency);
		}

		$infoById = $this->supplierInfoById($supplierId, $infos);
		$products = ThinkDbBridge::name("products")->field("id,name,description,upstream_pid,upstream_version,upstream_price_type,location_version,zjmf_api_id,gid,pay_type,
			upstream_stock_control,upstream_qty")->where("zjmf_api_id", $supplierId)->select()->toArray();
		$skipped = false;
		$versionChanges = [];
		$refresh = [];
		try {
			foreach ($products as $product) {
				$pid = (int) $product["upstream_pid"];
				$info = $infoById[$pid] ?? null;
				$id = (int) $product["id"];
				if ($info === null) {
					$skipped = true;
					$reason = array_key_exists($pid, $infoById) ? "上游商品#{$pid}版本或库存数据无效" : "未返回上游商品#{$pid}";
					active_log_final("定时任务同步供应商'{$supplier}'商品失败,本地#PRODUCT ID:{$id},{$reason},请核对商品映射", 0, 5);
					continue;
				}
				if ((int) $info["location_version"] !== (int) $product["upstream_version"] || Catalogue\FinanceProductDetail::loosensLimit($product, $info)) {
					$versionChanges[$pid][] = $product;
					continue;
				}
				$quantity = (int) $info["qty"];
				$stockControl = (int) $info["stock_control"];
				if ($quantity !== (int) $product["upstream_qty"] || $stockControl !== (int) $product["upstream_stock_control"]) {
					ThinkDbBridge::name("products")->where("id", $id)->update([
						"upstream_qty" => $quantity, "upstream_stock_control" => $stockControl,
					]);
					$refresh[$id] = $id;
				}
			}

			$batches = array_chunk(array_keys($versionChanges), $this->concurrent);
			foreach (array_slice($batches, 0, $this->cron_max) as $batch) {
				$response = getZjmfUpstreamProductsDetail($supplierId, $batch);
				$details = $response["data"]["detail"] ?? null;
				if ((int) ($response["status"] ?? 0) !== 200 || !is_array($details)) {
					throw new RuntimeException("供应商商品详细接口返回异常");
				}
				foreach ($batch as $pid) {
					$detail = Catalogue\FinanceProductDetail::prepare($details[$pid] ?? null, $infoById[$pid], $currency);
					if (!$detail) {
						Log::warning("供应商商品明细无效", ["supplier_id" => $supplierId, "upstream_pid" => $pid]);
						continue;
					}
					$stock = ["upstream_qty" => $detail["qty"], "upstream_stock_control" => $detail["stock_control"]];
					foreach ($versionChanges[$pid] as $product) {
						$id = (int) $product["id"];
						if ((int) $product["upstream_version"] === (int) $detail["location_version"]) {
							ThinkDbBridge::name("products")->where("id", $id)->update($stock);
							$refresh[$id] = $id;
							continue;
						}
						if ($product["upstream_price_type"] === "percent") {
							$result = $this->baseUpdateProduct($detail, $product, $rate, true, $currency);
						} else {
							$result = $this->customUpdateProduct($detail, $product, $rate);
							if ($result["status"] === 200) {
								ThinkDbBridge::name("products")->where("id", $id)->update($stock + [
									"upstream_version" => $detail["location_version"],
									"location_version" => $product["location_version"] + 1,
									"rate" => $rate,
								]);
							}
						}
						if ($result["status"] === 200) {
							$refresh[$id] = $id;
							active_log_final("定时任务同步供应商'{$supplier}'商品成功,本地#PRODUCT ID:{$id}", 0, 5);
						} else {
							active_log_final("定时任务同步供应商'{$supplier}'商品失败,本地#PRODUCT ID:{$id},报错信息:{$result["msg"]}", 0, 5);
						}
					}
				}
			}
			if (!$skipped && $versionChanges === [] && $refresh === []) {
				active_log_final("供应商'{$supplier}'暂无商品需要同步", 0, 5);
			}
		} finally {
			if ($refresh !== []) {
				$this->updateCache(array_values($refresh));
			}
		}
	}

	public function baseUpdateProduct($upstream_product, $product, $rate = 1, $is_cron = false, string $upstreamCurrency = "")
	{
		$zjmf_finance_api_id = $product["zjmf_api_id"];
		$upstream_pid = $product["upstream_pid"];
		$id = $product["id"];
		$pay_type = json_decode($upstream_product["pay_type"], true);
		if ($pay_type["pay_type"] == "day" || $pay_type["pay_type"] == "hour") {
			$pay_type["pay_type"] = "recurring";
		}
		$pay_type_local = json_decode($product["pay_type"] ?? "", true) ?? [];
		if ($is_cron) {
			$pay_type["clientscount_rule"] = $pay_type_local["clientscount_rule"] ?? 0;
		}
		$basedata = ["type" => $upstream_product["type"], "password" => $upstream_product["password"], "auto_setup" => "payment", "auto_terminate_days" => $upstream_product["auto_terminate_days"], "config_options_upgrade" => $upstream_product["config_options_upgrade"], "down_configoption_refund" => $upstream_product["down_configoption_refund"], "retired" => $upstream_product["retired"], "is_featured" => $upstream_product["is_featured"], "groupid" => $upstream_product["groupid"], "api_type" => "zjmf_api", "location_version" => $product["location_version"] + 1, "upstream_version" => $upstream_product["location_version"], "zjmf_api_id" => $zjmf_finance_api_id, "server_group" => $zjmf_finance_api_id, "upstream_pid" => $upstream_pid, "hidden" => intval($upstream_product["hidden"]), "pay_method" => $upstream_product["pay_method"], "rate" => $rate, "upstream_stock_control" => $upstream_product["stock_control"], "upstream_qty" => $upstream_product["qty"], "upstream_auto_setup" => $upstream_product["auto_setup"], "upstream_ontrial_status" => intval($pay_type["pay_ontrial_status"] ?? 0), "upstream_product_shopping_url" => $upstream_product["product_shopping_url"]];
		$upstream_host = json_decode($upstream_product["host"], true);
		if (($upstream_host["show"] ?? 1) == 0) {
			$basedata["host"] = $upstream_product["host"];
		}
		if (!empty($pay_type["pay_ontrial_status"])) {
			$pay_type["pay_ontrial_status"] = $pay_type_local["pay_ontrial_status"] ?? 0;
		}
		$basedata["pay_type"] = json_encode($pay_type);
		if (!empty($product["first_cron"])) {
			$basedata["description"] = $upstream_product["description"];
			$basedata["allow_qty"] = $upstream_product["allow_qty"];
			$basedata["is_truename"] = $upstream_product["is_truename"];
			$basedata["is_bind_phone"] = $upstream_product["is_bind_phone"];
			$basedata["cancel_control"] = $upstream_product["cancel_control"];
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("products")->where("id", $id)->update($basedata);
			$currencies = UpstreamProductPricing::localCurrencies();
			if (!$currencies) {
				throw new RuntimeException("本地币种未配置");
			}
			\App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $id)->delete();
			UpstreamProductPricing::import($id, "product", $currencies, $upstream_product["product_pricings"] ?? [], $upstream_product, (float) $rate, $upstreamCurrency);
			$local_customfields = \App\Support\ThinkDbBridge::name("customfields")->field("id,upstream_id")->where("type", "product")->where("relid", $id)->select()->toArray();
			\App\Support\ThinkDbBridge::name("customfields")->where("type", "product")->where("relid", $id)->delete();
			$customfields = $upstream_product["customfields"] ?? [];
			if (!empty($customfields[0])) {
				foreach ($customfields as $customfield) {
					$customfield["type"] = "product";
					$customfield["relid"] = $id;
					$customfield["adminonly"] = 0;
					$customfield["create_time"] = time();
					$customfield["update_time"] = 0;
					$customfield["upstream_id"] = $customfield["id"];
					unset($customfield["id"]);
					$new_customid = \App\Support\ThinkDbBridge::name("customfields")->insertGetId($customfield);
					foreach ($local_customfields as $local_customfield) {
						if ($customfield["upstream_id"] == $local_customfield["upstream_id"]) {
							\App\Support\ThinkDbBridge::name("customfieldsvalues")->where("fieldid", $local_customfield["id"])->update(["fieldid" => $new_customid]);
						}
					}
				}
			}
			$hostids = \App\Support\ThinkDbBridge::name("host")->where("productid", $id)->column("id");
			$host_links = \App\Support\ThinkDbBridge::name("host_config_options")->alias("a")->field("a.id,a.relid,a.configid,a.optionid,a.qty,b.upstream_id as upstream_oid,c.upstream_id as upstream_subid")->leftJoin("product_config_options b", "a.configid = b.id")->leftJoin("product_config_options_sub c", "a.optionid = c.id")->whereIn("a.relid", $hostids)->select()->toArray();
			UpstreamProductConfiguration::removeOldGroups($id);
			$lingAgeArr = $importedSubs = [];
			$config_groups = $upstream_product["config_groups"];
			if (!empty($config_groups[0])) {
				foreach ($config_groups as $config_group) {
					$options = $config_group["options"];
					$config_group["upstream_id"] = $config_group["id"];
					unset($config_group["id"]);
					unset($config_group["options"]);
					$gid = \App\Support\ThinkDbBridge::name("product_config_groups")->insertGetId($config_group);
					$config_link = ["gid" => $gid, "pid" => $id];
					\App\Support\ThinkDbBridge::name("product_config_links")->insert($config_link);
					foreach ($options as $option) {
						unset($option["advanced"]);
						$subs = $option["sub"];
						$option["upstream_id"] = $option["id"];
						unset($option["id"]);
						unset($option["gid"]);
						unset($option["sub"]);
						$option["gid"] = $gid;
						$option["auto"] = 1;
						$option["is_rebate"] = $option["is_rebate"] ?? 1;
						$option["qty_stage"] = $option["qty_stage"] ?? 0;
						$config_id = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId($option);
						$lingAgeArr[] = $config_id;
						foreach ($subs as $sub) {
							$pricings = $sub["pricings"];
							$sub["upstream_id"] = $sub["id"];
							unset($sub["id"]);
							unset($sub["config_id"]);
							unset($sub["pricings"]);
							$sub["config_id"] = $config_id;
							$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($sub);
							$importedSubs[$sub["upstream_id"]] = ["id" => $sub_id, "config_id" => $config_id];
							foreach ($host_links as $hk => $host_link) {
								if ($host_link["upstream_oid"] == $option["upstream_id"] && $host_link["upstream_subid"] == $sub["upstream_id"]) {
									\App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $host_link["relid"])->where("configid", $host_link["configid"])->update(["configid" => $config_id, "optionid" => $sub_id]);
									unset($host_links[$hk]);
								}
							}
							UpstreamProductPricing::import($sub_id, "configoptions", $currencies, $pricings, $upstream_product, (float) $rate, $upstreamCurrency);
						}
					}
				}
			}
			$advanced = $upstream_product["advanced"] ?? [];
			foreach ($advanced as $m) {
				if ($m["type"] == "condition") {
					$advanced_sub_id = $m["sub_id"];
					$new_advanced_data = [];
					foreach ($advanced_sub_id as $nn => $mm) {
						$advanced_sub = $importedSubs[$nn];
						$new_advanced_sub_id = $advanced_sub["id"];
						$config_id_condition = $advanced_sub["config_id"];
						$new_advanced_data[$new_advanced_sub_id] = $mm;
					}
					$new_advanced = ["config_id" => intval($config_id_condition), "sub_id" => json_encode($new_advanced_data), "relation" => $m["relation"], "type" => $m["type"], "relation_id" => 0, "upstream_id" => $m["id"]];
					$condition_id = \App\Support\ThinkDbBridge::name("product_config_options_links")->insertGetId($new_advanced);
					foreach ($advanced as $m3) {
						if ($m3["type"] == "result") {
							if ($m3["relation_id"] == $m["id"]) {
								$advanced_sub_id_result = $m3["sub_id"];
								$new_advanced_data_result = [];
								foreach ($advanced_sub_id_result as $n4 => $m4) {
									$new_advanced_sub_result = $importedSubs[$n4];
									$new_advanced_sub_id_result = $new_advanced_sub_result["id"];
									$config_id_result = $new_advanced_sub_result["config_id"];
									$new_advanced_data_result[$new_advanced_sub_id_result] = $m4;
								}
								$result_advanced = ["config_id" => intval($config_id_result), "sub_id" => json_encode($new_advanced_data_result), "relation" => $m3["relation"], "type" => $m3["type"], "relation_id" => $condition_id, "upstream_id" => $m3["id"]];
								\App\Support\ThinkDbBridge::name("product_config_options_links")->insertGetId($result_advanced);
							}
						}
					}
				}
			}
			if ($host_links) {
				$link_ids = array_column($host_links, "id");
				\App\Support\ThinkDbBridge::name("host_config_options")->whereIn("id", $link_ids)->delete();
			}
			(new \app\common\model\ProductModel())->handleLingAge($lingAgeArr);
			\App\Support\ThinkDbBridge::name("info_notice")->where("relid", $id)->where("type", "product")->where("admin", 1)->update(["info" => "", "update_time" => time()]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			\App\Support\ThinkDbBridge::rollback();
			return ["status" => 400, "msg" => "同步数据失败:" . $e->getMessage()];
		}
		return ["status" => 200, "msg" => "同步数据成功"];
	}
	public function customUpdateProduct($upstream_product, $product, $rate = 1)
	{
		$pid = $product["id"];
		$group = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $product["gid"])->find();
		$product_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.pay_type")->leftJoin("products b", "a.relid = b.id")->where("a.type", "product")->where("b.id", $pid)->select()->toArray();
		$configoptions_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,f.type")->leftJoin("product_config_options_sub b", "a.relid = b.id")->leftJoin("product_config_options c", "b.config_id = c.id")->leftJoin("product_config_links d", "c.gid = d.gid")->leftJoin("product_config_groups e", "d.gid = e.id")->leftJoin("products f", "d.pid = f.id")->where("a.type", "configoptions")->where("f.id", $pid)->select()->toArray();
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->where("default", 1)->select()->toArray();
		$price_type = config("price_type");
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
		$upstream_product_pricings = $upstream_product["product_pricings"];
		$upstream_config_groups = $upstream_product["config_groups"];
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
		$bilingcycle = config("billing_cycle");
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
		if (!empty($pay_type["pay_ontrial_status"])) {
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
				\App\Support\ThinkDbBridge::name("info_notice")->where("relid", $pid)->where("type", "product")->where("admin", 1)->update(["info" => $info, "update_time" => time()]);
			} else {
				\App\Support\ThinkDbBridge::name("info_notice")->insert(["relid" => $pid, "type" => "product", "info" => $info, "admin" => 1, "create_time" => time(), "update_time" => 0]);
			}
		}
		return ["status" => 200];
	}
	/** @see Catalogue\ProductCatalogue::getList() */
	public function getList($pids = [])
	{
		return (new Catalogue\ProductCatalogue())->getList($pids);
	}
	/** @see Catalogue\ProductCache::updateListCache() */
	public function updateListCache($pids = [], $force = false)
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->updateListCache($pids, $force);
	}
	/** @see Catalogue\ProductCache::getListCache() */
	public function getListCache()
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->getListCache();
	}
	/** @see Catalogue\ProductCache::deleteListCache() */
	public function deleteListCache()
	{
		return (new Catalogue\ProductCache($this->catalogueContext()))->deleteListCache();
	}

    private function catalogueContext(): Catalogue\ProductContext
    {
        return new Catalogue\ProductContext(
            product: $this,
            listKey: fn () => $this->list_name,
            detailKey: fn () => $this->detail_name,
            infoKey: fn () => $this->info_name,
            tp_cache: static fn (...$arguments) => tp_cache(...$arguments),
            getRate: static fn (...$arguments) => getRate(...$arguments),
            getZjmfUpstreamProductsInfo: static fn (...$arguments) => getZjmfUpstreamProductsInfo(...$arguments),
            getZjmfUpstreamProductsDetail: static fn (...$arguments) => getZjmfUpstreamProductsDetail(...$arguments),
            lang: static fn (...$arguments) => lang(...$arguments),
            config: static fn (...$arguments) => config(...$arguments),
        );
    }
}
