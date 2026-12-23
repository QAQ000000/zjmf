<?php

namespace App\Services\Logic;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminProductEditor
{
	public function __construct(
		private readonly ProductEditWriter $writer,
		private readonly AdminProductWriter $administration,
		private readonly Product $products,
	) {
	}

	public function batchEdit(array $ids, array $changes): array
	{
		$ids = array_map('intval', $ids);
		sort($ids, SORT_NUMERIC);
		$publicationMode = array_key_exists('catalog_publication', $changes) ? (int) $changes['catalog_publication'] : null;
		unset($changes['catalog_publication']);
		if ($publicationMode !== null) {
			app(PublicationSettings::class)->validate('product', ['publish_mode' => $publicationMode ? 'inherit' : 'off']);
		}
		$changes = array_map('intval', $changes);
		try {
			$result = DB::transaction(function () use ($ids, $changes, $publicationMode): array {
				$products = DB::table("products")->whereIn("id", $ids)->orderBy("id")->lockForUpdate()->get()->keyBy("id");
				$groups = DB::table("product_groups as g")->join("product_first_groups as f", "f.id", "=", "g.gid")
					->where("g.order_frm_tpl", "<>", "uuid");
				if (file_exists(CMF_ROOT . "app/res/common.php") && function_exists("resourceCurl")) {
					$groups->where("f.g_type", "<>", "resource");
				}
				$groupIds = $groups->pluck("g.id")->all();
				$resources = DB::table("zjmf_finance_api")->whereIn("id", $products->pluck("zjmf_api_id"))->pluck("is_resource", "id")->all();
				$invalid = $updates = $descriptions = [];
				foreach ($ids as $id) {
					$product = (array) $products->get($id);
					$reason = "";
					if (!$product) {
						$reason = "商品已不存在，请刷新列表";
					} elseif (!in_array($product["gid"], $groupIds) || array_key_exists($product["type"], config("developer_app_product_type"))) {
						$reason = "商品不属于当前商品管理范围";
					} else {
						$resource = !empty($resources[$product["zjmf_api_id"]]);
						foreach ($changes as $field => $value) {
							$restricted = $product["api_type"] === "zjmf_api" && $product["upstream_auto_setup"] !== "payment";
							if ($resource) {
								$restricted = $restricted || match ($field) {
									"allow_qty" => $product["api_type"] === "zjmf_api",
									"clientscount_rule" => false,
									default => true,
								};
							}
							if ($restricted) {
								$reason = "所选修改项由上游控制，请在商品详情中核对";
								break;
							}
						}
					}
					$payType = null;
					if ($reason === "" && array_key_exists("clientscount_rule", $changes)) {
						$payType = json_decode((string) $product["pay_type"]);
						if (!$payType instanceof \stdClass) {
							$reason = "付款配置无效，不能修改购买数量计算规则";
						}
					}
					if ($reason !== "") {
						$invalid[] = ["id" => $id, "name" => $product["name"] ?? "", "reason" => $reason];
						continue;
					}
					$fields = $description = [];
					foreach ($changes as $field => $value) {
						$old = $field === "clientscount_rule" ? ($payType->clientscount_rule ?? 0) : $product[$field];
						if ((int) $old === $value) {
							continue;
						}
						if ($field === "clientscount_rule") {
							$payType->clientscount_rule = $value;
							$fields["pay_type"] = json_encode($payType, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
						} else {
							$fields[$field] = $value;
						}
						$labels = ["allow_qty" => "允许多数量", "hidden" => "隐藏商品", "is_truename" => "购买需实名", "is_bind_phone" => "购买需绑定手机", "clientscount" => "单客最大购买数量", "clientscount_rule" => "购买数量计算规则", "cancel_control" => "允许客户申请停用"];
						$description[] = $labels[$field] . ":" . (int) $old . "→" . $value;
					}
					if ($fields) {
						$updates[$id] = $fields + ["update_time" => time(), "location_version" => (int) $product["location_version"] + 1];
						$descriptions[$id] = implode("，", $description);
					}
				}
				if ($invalid) {
					return ["status" => 400, "msg" => "批量修改未保存，请检查商品", "data" => ["invalid_products" => $invalid]];
				}
				$businessChangedIds = array_keys($updates);
				$publishedGroups = [];
				if ($publicationMode !== null) {
					$settings = app(PublicationSettings::class);
					if ($publicationMode === 1) {
						$selectedGroups = $products->pluck('gid')->unique()->sort()->values()->all();
						$groupModes = DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', 'group')
							->whereIn('subject_id', $selectedGroups)->orderBy('subject_id')->lockForUpdate()->pluck('publish_mode', 'subject_id');
						foreach ($selectedGroups as $groupId) {
							if (($groupModes[$groupId] ?? 'off') !== 'on') {
								$settings->save('group', (int) $groupId, ['publish_mode' => 'on']);
								$publishedGroups[] = (int) $groupId;
								active_log('批量开启商品分组公开介绍 - Group ID: '.$groupId.' - off→on');
							}
						}
					}
					$productModes = DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', 'product')
						->whereIn('subject_id', $ids)->orderBy('subject_id')->lockForUpdate()->pluck('publish_mode', 'subject_id');
					foreach ($ids as $id) {
						$old = $productModes[$id] ?? 'inherit';
						$mode = $publicationMode ? 'inherit' : 'off';
						$description = [];
						if ($old !== $mode) {
							$settings->save('product', $id, ['publish_mode' => $mode]);
							$description[] = '公开介绍:'.$old.'→'.$mode;
						}
						if (in_array((int) $products[$id]->gid, $publishedGroups, true)) {
							$description[] = '所属分组公开介绍:off→on';
						}
						if ($description) {
							$updates[$id] ??= [];
							$descriptions[$id] = implode('，', array_filter([$descriptions[$id] ?? '', ...$description]));
						}
					}
				}
				ksort($updates, SORT_NUMERIC);
				foreach ($updates as $id => $fields) {
					if ($fields) {
						$this->writer->saveProduct($id, $fields);
					}
					active_log("批量修改商品 - Product ID: " . $id . " - " . $descriptions[$id]);
				}
				$data = ["selected_count" => count($ids), "updated_count" => count($updates)];
				if ($publicationMode !== null) {
					$data['updated_group_count'] = count($publishedGroups);
				}
				return ["status" => 200, "msg" => "批量修改成功", "data" => $data, "changed_ids" => $businessChangedIds];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "批量修改失败，本次修改未保存"];
		}
		if (!empty($result["changed_ids"])) {
			try {
				$this->products->updateCache($result["changed_ids"]);
			} catch (\Throwable $e) {
				report($e);
			}
		}
		unset($result["changed_ids"]);
		return $result;
	}

	public function save(array $param, array $lang, bool $resource = false): array
	{
		app(\App\Services\Catalog\PublicationSettings::class)->validate('product', $param['publication'] ?? []);
		try {
			$id = (int) $param["id"];
			$product = self::row(DB::table("products")->where("id", $id));
			if (!$product) {
				throw new ProductEditException(lang("ID_ERROR"), 406);
			}
			$resource = $resource || (int) ($product["resource_pid"] ?? 0) > 0;
			$supplier = ProductEditSupplier::resolve($param, $resource);
			$type = $supplier["api_type"];
			$edit = ProductEditFields::prepare($param, $product, $supplier["check_local_server"]);
			$fields = $edit["fields"];
			$description = $edit["description"];
			$fields["api_type"] = $type;
			$fields["location_version"] = $product["location_version"] + 1;
			$fields["upper_reaches_id"] = $supplier["upper_reaches_id"];

			if ($type === "zjmf_api") {
				$fields["upstream_pid"] = (int) ($param["upstream_pid"] ?? 0);
				if (!(int) $fields["server_group"] || !$fields["upstream_pid"]) {
					throw new ProductEditException(lang("缺少接口ID或上游产品ID"), 400);
				}
				$fields["upstream_price_type"] = $param["upstream_price_type"] ?? "percent";
				if (!in_array($fields["upstream_price_type"], ["percent", "custom"], true)) {
					throw new ProductEditException(lang("产品价格方案只能为百分比或自定义"), 400);
				}
			} else {
				$fields["upstream_version"] = 0;
				$fields["upstream_pid"] = 0;
				$fields["zjmf_api_id"] = $type === "whmcs" ? (int) $fields["server_group"] : 0;
			}
			if (!$resource || $type === "zjmf_api") {
				$fields["upstream_price_value"] = (float) ($param["upstream_price_value"] ?? 120);
			}

			$writer = $this->writer;
			$autoCreateOptions = $edit["auto_create_config_options"];
			if ($resource) {
				$this->writeResourceProduct($writer, $product, $fields, $param, $description, $autoCreateOptions, $lang);
			} elseif ($type === "zjmf_api") {
				$this->writeOrdinaryUpstreamProduct($writer, $product, $fields, $param);
			} else {
				$description .= $this->writeOrdinaryLocalProduct($writer, $id, $fields, $param, $autoCreateOptions, $lang["Aff_admin_productaffiAdd"]);
			}
		} catch (ProductEditException $e) {
			throw $e->navigation && $resource ? new ProductEditException($e->getMessage(), $e->getCode(), previous: $e) : $e;
		} catch (\Throwable $e) {
			if ($resource && $e instanceof \Exception) {
				throw new ProductEditException($e->getMessage(), 400, previous: $e);
			}
			report($e);
			throw new ProductEditException(lang("UPDATE FAIL"), $resource ? 400 : 406, previous: $e);
		}

		return ["id" => $id, "resource" => $resource, "description" => $description];
	}

	private function writeOrdinaryLocalProduct(ProductEditWriter $writer, int $id, array $fields, array $param, int $autoCreateOptions, string $logFormat): string
	{
		return DB::transaction(function () use ($writer, $id, $fields, $param, $autoCreateOptions, $logFormat) {
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $fields);
			if ($fields["api_type"] === "whmcs") {
				$writer->saveWhmcsHostId($id);
			}
			$writer->savePrices($id, $param["currency"] ?? []);
			$writer->saveUpgradePackages($id, $param["upgradepackages"] ?? null);
			$description = $writer->saveLocalConfiguration($id, $param, $fields["config_option1"], $autoCreateOptions);
			$description .= $writer->saveAffiliateSettings($id, $param, $fields["name"], $logFormat);
			app(\App\Services\Catalog\PublicationSettings::class)->save('product', $id, $param['publication'] ?? []);
			return $description;
		});
	}

	private function writeOrdinaryUpstreamProduct(ProductEditWriter $writer, array $product, array $fields, array $param): void
	{
		$id = (int) $product["id"];
		$options = [
			"pid" => $id, "zjmf_finance_api_id" => (int) $fields["server_group"], "upstream_pid" => $fields["upstream_pid"],
			"upstream_price_type" => $fields["upstream_price_type"], "upstream_price_value" => $fields["upstream_price_value"],
		];
		if (!empty($param["rate"])) {
			$options["rate"] = (float) $param["rate"];
		}
		$productLogic = $this->products;
		$prepared = $productLogic->prepareAdminEditSync($product, $options);
		if ($prepared["status"] != 200) {
			throw new ProductEditException($prepared["msg"], (int) $prepared["status"]);
		}

		DB::transaction(function () use ($writer, $id, $param, $product, $productLogic, $fields, $options, $prepared) {
			$baseFields = $fields;
			unset($baseFields["upstream_pid"], $baseFields["upstream_price_type"]);
			foreach (["stock_control", "qty"] as $key) {
				if (!array_key_exists($key, $param)) {
					unset($baseFields[$key]);
				}
			}
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $baseFields);
			$result = $productLogic->applyAdminEditSync(array_replace($product, $baseFields), $options, $prepared);
			if ($result["status"] != 200) {
				throw new ProductEditException($result["msg"], (int) $result["status"]);
			}

			$payType = json_decode((string) DB::table("products")->where("id", $id)->value("pay_type"), true) ?? [];
			$payType["clientscount_rule"] = (int) ($param["clientscount_rule"] ?? 0);
			$writer->saveProduct($id, [
				"name" => $fields["name"], "gid" => $fields["gid"], "description" => $fields["description"],
				"is_truename" => (int) $fields["is_truename"], "is_bind_phone" => (int) $fields["is_bind_phone"],
				"pay_type" => json_encode($payType),
				"upstream_pid" => $options["upstream_pid"], "zjmf_api_id" => $options["zjmf_finance_api_id"],
				"upstream_price_type" => $options["upstream_price_type"], "upstream_price_value" => $options["upstream_price_value"],
			]);
			if ($options["upstream_price_type"] === "custom") {
				$writer->savePrices($id, UpstreamProductPricing::limitCustomCycles(
					$param["currency"] ?? [], $prepared["detail"]["product_pricings"], $prepared["upstreamCurrency"]
				));
			}
			app(\App\Services\Catalog\PublicationSettings::class)->save('product', $id, $param['publication'] ?? []);
		});
	}

	private function writeResourceProduct(ProductEditWriter $writer, array $product, array $fields, array $param, string $description, int $autoCreateOptions, array $lang): void
	{
		$id = (int) $product["id"];
		$local = $fields["api_type"] !== "zjmf_api";
		$supplierId = (int) $fields["server_group"];
		$prepared = $productModel = null;
		$changeSupplier = $rebuildPercent = false;
		$firstSync = (int) $product["upstream_version"] === 0;
		if (!$local) {
			$productModel = new \app\common\model\ProductModel();
			$changeSupplier = (int) $product["zjmf_api_id"] !== $supplierId || (int) $product["upstream_pid"] !== $fields["upstream_pid"];
			$rate = !empty($param["rate"]) ? (float) $param["rate"] : ($changeSupplier ? 0 : (float) $product["rate"]);
			$prepared = $productModel->prepareResourceEditSync($supplierId, $fields["upstream_pid"], $rate);
			if ($prepared["status"] != 200) {
				throw new ProductEditException(lang("同步信息失败,请检查接口是否可用"), 400);
			}
			$fields["rate"] = $prepared["rate"];
			$rebuildPercent = $fields["upstream_price_type"] === "percent"
				&& ($product["upstream_price_type"] !== "percent"
					|| (float) $product["upstream_price_value"] !== $fields["upstream_price_value"]
					|| round((float) $product["rate"], 2) !== round($fields["rate"], 2));
			if (!$firstSync) {
				$fields = $this->applyResourceProductRules($fields, $prepared["data"]["products"], $param["pay_ontrial_condition"] ?? []);
			}
		}

		DB::transaction(function () use (
			$writer, $id, $param, $fields, $description, $autoCreateOptions, $local,
			$supplierId, $prepared, $productModel, $changeSupplier, $rebuildPercent, $firstSync, $lang
		) {
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $fields);
			$description .= $writer->saveAffiliateSettings($id, $param, $fields["name"], $lang["Aff_admin_productaffiAdd"]);
			if ($prepared !== null && ($changeSupplier || $rebuildPercent || $firstSync)) {
				$result = $productModel->syncProductInfoToResource(
					$id, $fields["api_type"], $supplierId, $fields["upstream_pid"], $rebuildPercent,
					$changeSupplier, false, $fields["rate"], $firstSync, $prepared
				);
				if ($result["status"] != 200) {
					throw new ProductEditException($result["msg"], 400);
				}
			}
			if ($local || $fields["upstream_price_type"] === "custom") {
				$prices = $param["currency"] ?? [];
				if ($prepared !== null) {
					$prices = UpstreamProductPricing::limitCustomCycles(
						$prices, $prepared["data"]["product_pricings"], $prepared["upstreamCurrency"]
					);
				}
				$writer->savePrices($id, $prices);
			}
			$writer->saveUpgradePackages($id, $param["upgradepackages"] ?? null);
			if ($local) {
				$description .= $writer->saveLocalConfiguration($id, $param, $fields["config_option1"], $autoCreateOptions);
			}
			active_log(sprintf($lang["Product_admin_edit"], $id, $description ?: "什么都没修改"));
			app(\App\Services\Catalog\PublicationSettings::class)->save('product', $id, $param['publication'] ?? []);
		});
	}

	private function saveEditNavigation(array $param, int $id): void
	{
		try {
			$result = $this->administration->setProToNav($param, $id);
		} catch (\Throwable $e) {
			throw new ProductEditException($e->getMessage(), 400, navigation: true, previous: $e);
		}

		if (is_array($result)) {
			throw new ProductEditException($result[0] ?? "前台导航保存失败！", 400, navigation: true);
		}
	}

	private function applyResourceProductRules(array $fields, array $upstream, array $trialConditions): array
	{
		if (($upstream["allow_qty"] ?? null) == 0) {
			$fields["allow_qty"] = 0;
		}
		foreach (["stock_control", "qty", "password", "auto_terminate_days", "config_options_upgrade",
			"down_configoption_refund", "retired", "is_featured"] as $key) {
			if (isset($upstream[$key])) {
				$fields[$key] = $upstream[$key];
			}
		}

		$payType = json_decode((string) ($upstream["pay_type"] ?? ""), true);
		$upstreamConditions = $payType["pay_ontrial_condition"] ?? [];
		if (!is_array($upstreamConditions)) {
			throw new ProductEditException("上游商品的试用条件无效", 400);
		}
		if (array_diff($upstreamConditions, $trialConditions)) {
			if (in_array($payType["pay_type"] ?? null, ["day", "hour"], true)) {
				$payType["pay_type"] = "recurring";
			}
			$fields["pay_type"] = json_encode($payType);
		}
		return $fields;
	}

	private static function row(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}
}
