<?php

namespace App\Services\Upgrades;

use App\Services\Logic\Cart;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductOptionPricing
{
	public function withUpgradeOptionPricing(Builder $query, $currencyId, string $cycle): Builder
	{
		if ($cycle === "free") {
			return $query;
		}
		return $query->leftJoin("pricing as p", function ($join) use ($currencyId) {
			$join->on("p.relid", "=", "pcos.id")->where("p.type", "configoptions")->where("p.currency", $currencyId);
		});
	}
	public function pricedUpgradeSuboptions(int $optionId, $currencyId, string $cycle, string $setupField): array
	{
		$priceColumns = $cycle === "free" ? [] : ["p.*"];
		$query = DB::table("product_config_options_sub as pcos")->select("pcos.*", "pcos.id as config_sub_id", ...$priceColumns)
			->where("pcos.config_id", $optionId)->orderBy("pcos.sort_order")->orderBy("pcos.id");
		$rows = UpgradeQueryResults::rows($this->withUpgradeOptionPricing($query, $currencyId, $cycle));
		if ($cycle === "free") {
			return $rows;
		}
		return array_values(array_filter($rows, static fn (array $row): bool =>
			is_numeric($row[$cycle] ?? null) && $row[$cycle] >= 0 && is_numeric($row[$setupField] ?? null)));
	}
	public function getProductUpgradeConfig($hid, $pid, $billingcycle, $currencyid)
	{
		$cart = new Cart();
		$setupfeecycle = $cart->changeCycleToupfee($billingcycle);
		$newoptions = array_values(crossProductUpgrade($hid, $pid));
		$newconfigoptions = [];
		foreach ($newoptions as $kkk => $newoption) {
			$newoption = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $newoption);
			$newoptionid = $newoption["id"];
			$newoptionname = $newoption["option_name"];
			$newoptiontype = $newoption["option_type"];
			$newoptionhidden = $newoption["hidden"];
			$newoptionqtymin = $newoption["qty_minimum"];
			$newoptionqtymax = $newoption["qty_maximum"] ?? null;
			if (strpos($newoptionname, "|")) {
				$newoptionname = trim(explode("|", $newoptionname)[1]);
			}
			$suboptionsarray = [];
			$selname = $selsuboptionname = $selsetup = $selrecurring = "";
			$selsubid = null;
			$selectedqty = 0;
			$foundpreselectedvalue = false;
			if (judgeQuantity($newoption["option_type"])) {
				$selectedvalue = $newoption["qty_minimum"];
			} else {
				$selectedvalue = $newoption["sub_id"];
			}
			if ($newoptiontype == "3") {
				$newsuboption = UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $newoptionid));
				if (!$newsuboption) {
					continue;
				}
				$newsuboption = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $newsuboption);
				$newsuboptionid = $newsuboption["id"];
				$newsuboptionhidden = $newsuboption["hidden"];
				$newsuboptionname = $newsuboption["option_name"];
				if (strpos($newsuboptionname, "|")) {
					$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
				}
				$newsuboptionpricing = $billingcycle === "free" ? [] : UpgradeQueryResults::firstRow(DB::table("pricing")
					->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $newsuboptionid));
				$newsuboptionsetupfee = $billingcycle === "free" ? 0 : ($newsuboptionpricing[$setupfeecycle] ?? null);
				$newsuboptionprice = $billingcycle === "free" ? 0 : ($newsuboptionpricing[$billingcycle] ?? null);
				if (!is_numeric($newsuboptionprice) || $newsuboptionprice < 0 || !is_numeric($newsuboptionsetupfee)) {
					if (!$selectedvalue) {
						continue;
					}
					$selrecurring = null;
				}
				$opnameonly = $newsuboptionname;
				if ($newsuboptionprice > 0) {
					$newsuboptionname .= " " . $newsuboptionprice;
				}
				$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
				if ($selrecurring !== null) {
					$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
				}
				if (!$selectedvalue) {
					$selectedvalue = 0;
				}
				$selectedqty = $selectedvalue;
				$selsubid = $selrecurring === null ? null : $newsuboptionid;
				$selname = lang("NO");
				if ($selectedqty) {
					$selname = lang("YES");
					$selsuboptionname = $newsuboptionname;
					$selsetup = $newsuboptionsetupfee;
					$selrecurring = $selsubid === null ? null : $newsuboptionprice;
				}
			} else {
				if (judgeQuantity($newoptiontype)) {
					$newsuboptions = $this->pricedUpgradeSuboptions($newoptionid, $currencyid, $billingcycle, $setupfeecycle);
					$exist = false;
					foreach ($newsuboptions as $newsuboption) {
						$newsuboption = array_map(function ($v) {
							return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
						}, $newsuboption);
						$newsuboptionid = $newsuboption["config_sub_id"];
						$newsuboptionhidden = $newsuboption["hidden"];
						$newsuboptionname = $newsuboption["option_name"];
						$newsuboptionqtymin = $newsuboption["qty_minimum"];
						$newsuboptionqtymax = $newsuboption["qty_maximum"];
						$newsuboptionsetupfee = $newsuboption[$setupfeecycle] ?? 0;
						$newsuboptionprice = $newsuboption[$billingcycle] ?? 0;
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						if (!is_numeric($selectedvalue) || $selectedvalue < 0) {
							$selectedvalue = $newoptionqtymin;
							if ($newsuboptionqtymin == $newoptionqtymin) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newoptionqtymin > 0 && $selectedvalue < $newoptionqtymin) {
							$selectedvalue = $newoptionqtymin;
							if ($newsuboptionqtymin == $newoptionqtymin) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newoptionqtymax > 0 && $newoptionqtymax < $selectedvalue) {
							$selectedvalue = $newoptionqtymax;
							if ($newsuboptionqtymax == $newoptionqtymax) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newsuboptionqtymin <= $selectedvalue && $selectedvalue <= $newsuboptionqtymax) {
							$selectedqty = $selectedvalue;
							$selsubid = $newsuboptionid;
							$selsuboptionname = $newsuboptionname;
							$selsetup = $newsuboptionsetupfee * $selectedqty;
							$selrecurring = $newsuboptionprice * $selectedqty;
							$opnameonly = $newsuboptionname;
							if ($newsuboptionprice > 0) {
								$newsuboptionname .= " " . $newsuboptionprice;
							}
							$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
							$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice, "salerecurring" => null];
							$exist = true;
						}
					}
					if (!empty($newsuboptions[0]) && !$exist) {
						$first = $newsuboptions[0];
						$newsuboptionsetupfee = $first[$setupfeecycle] ?? 0;
						$newsuboptionprice = $first[$billingcycle] ?? 0;
						$newsuboptionhidden = $first["hidden"];
						$selectedqty = $newoptionqtymin;
						$selsetup = $newsuboptionsetupfee * $selectedqty;
						$selrecurring = $newsuboptionprice * $selectedqty;
						$selsubid = $newsuboptionid = $first["config_sub_id"];
						$newsuboptionname = htmlspecialchars_decode($first["option_name"], ENT_QUOTES);
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						$selsuboptionname = $newsuboptionname;
						$opnameonly = $newsuboptionname;
						if ($newsuboptionprice > 0) {
							$newsuboptionname .= " " . $newsuboptionprice;
						}
						$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
						$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
					}
					if ($selsubid !== null && judgeQuantityStage($newoptiontype)) {
						$sum = quantityStagePrice($newoptionid, $currencyid, $selectedqty, $billingcycle);
						$selrecurring = $sum[0];
						$selsetup = $sum[1];
					}
				} else {
					$newsuboptions = $this->pricedUpgradeSuboptions($newoptionid, $currencyid, $billingcycle, $setupfeecycle);
					foreach ($newsuboptions as $newsuboption) {
						$newsuboption = array_map(function ($v) {
							return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
						}, $newsuboption);
						$newsuboptionid = $newsuboption["config_sub_id"];
						$newsuboptionhidden = $newsuboption["hidden"];
						$newsuboptionname = $newsuboption["option_name"];
						$newsuboptionsetupfee = $newsuboption[$setupfeecycle] ?? 0;
						$newsuboptionprice = $newsuboption[$billingcycle] ?? 0;
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						$opnameonly = $newsuboptionname;
						if ($newsuboptionprice > 0) {
							$newsuboptionname .= " " . $newsuboptionprice;
						}
						$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
						if (!$newsuboptionhidden || $newsuboptionid == $selectedvalue) {
							$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice, "nameandprice" => $newsuboptionname, "setup" => $newsuboptionsetupfee, "fullprice" => $newsuboptionprice];
						}
						if ($newsuboptionid == $selectedvalue || !$selectedvalue && !$newsuboptionhidden) {
							$selname = $opnameonly;
							$selsuboptionname = $newsuboptionname;
							$selsetup = $newsuboptionsetupfee;
							$selrecurring = $newsuboptionprice;
							$selsubid = $newsuboptionid;
							$foundpreselectedvalue = true;
							break;
						}
					}
					if (!$foundpreselectedvalue && count($suboptionsarray) > 0) {
						$selname = $suboptionsarray[0]["nameonly"];
						$selsuboptionname = $suboptionsarray[0]["nameandprice"];
						$selsetup = $suboptionsarray[0]["setup"];
						$selrecurring = $suboptionsarray[0]["fullprice"];
						$selsubid = $suboptionsarray[0]["id"];
					}
				}
			}
			if ($selsubid === null && $billingcycle !== "free") {
				$selrecurring = null;
			}
			$newconfigoptions[] = ["id" => $newoptionid, "hidden" => $newoptionhidden, "optionname" => $newoptionname, "optiontype" => $newoptiontype, "selsubid" => $selsubid, "suboptionname" => $selsuboptionname, "selsetupfee" => $selsetup, "selrecurring" => $selrecurring, "selectedqty" => $selectedqty, "selname" => $selname, "newoptionqtymin" => $newoptionqtymin, "newoptionqtymax" => $newoptionqtymax, "suboptions" => $suboptionsarray, "is_rebate" => $newoption["is_rebate"], "is_discount" => $newoption["is_discount"]];
		}
		return $newconfigoptions;
	}
}
