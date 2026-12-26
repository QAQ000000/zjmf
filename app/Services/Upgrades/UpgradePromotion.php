<?php

namespace App\Services\Upgrades;

use App\Services\Pricing\PromotionUsage;
use Illuminate\Support\Facades\DB;

final class UpgradePromotion
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function checkUpgradePromo($promo_code, $hid, $new_pid = "", $new_billingcycle = "", $type = "option", $orgin = false)
	{
		if (empty($promo_code)) {
			return ["status" => 400, "msg" => lang("未检测到优惠码")];
		}
		$host = UpgradeQueryResults::firstRow(DB::table("host as h")->select("h.uid", "h.billingcycle", "p.id as pid")->leftJoin("products as p", "h.productid", "=", "p.id")->leftJoin("product_groups as pg", "pg.id", "=", "p.gid")->where("h.id", $hid));
		$pid = $host["pid"];
		$billingcycle = $host["billingcycle"];
		$uid = request()->uid;
		if (!$uid) {
			return ["status" => 400, "msg" => lang("PLEASE_LOGIN_AGAIN")];
		}
		$promo = UpgradeQueryResults::firstRow(DB::table("promo_code")->where("code", $promo_code));
		if (empty($promo) || !PromotionUsage::allows($promo, PromotionUsage::UPGRADE)) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_NO_EXIST")];
		}
        try {
            PromotionUsage::check($promo, (int) $uid);
        } catch (\DomainException $e) {
            return ['status' => 400, 'msg' => $e->getMessage()];
        }
		if ($promo["start_time"] && $this->context->time() < $promo["start_time"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_NOT_START")];
		}
		if ($promo["expiration_time"] != "0" && $this->context->time() > $promo["expiration_time"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_EXPIRED")];
		}
		if ($promo["max_times"] > 0 && $promo["used"] >= $promo["max_times"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_EXCEEDING_MAX_TIMES")];
		}
		if ($promo["once_per_client"]) {
			$promocount = DB::table("orders")->where("status", "Active")->where("uid", $uid)->where("promo_code", $promo_code)->count("id");
			if ($promocount > 0) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_ONLY_ONCE_FOR_EVERYONE")];
			}
		}
		$appliesto = explode(",", $promo["appliesto"]);
		if (!empty($new_pid)) {
			if (count($appliesto) && $appliesto[0] && !in_array($new_pid, $appliesto)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_INAPPLICABILITY_PRODUCT")];
			}
			$requires = explode(",", $promo["requires"]);
			if (count($requires) && $requires[0] && !in_array($pid, $requires)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_REQUIRE_PRODUCT")];
			}
		} else {
			if (count($appliesto) && $appliesto[0] && !in_array($pid, $appliesto)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_INAPPLICABILITY_PRODUCT")];
			}
		}
		$cycle = explode(",", $promo["cycles"]);
		if (!empty($new_billingcycle)) {
			if (count($cycle) && $cycle[0] && !in_array($new_billingcycle, $cycle)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_APPLY_BILLINGCYLCE")];
			}
		} else {
			if (count($cycle) && $cycle[0] && !in_array($billingcycle, $cycle)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_APPLY_BILLINGCYLCE")];
			}
		}
		if ($type == "option") {
			if ($promo["lifelong"] == 0 && !$orgin) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_UPGRADS_OPTIONS")];
			}
		}
		if ($type == "product") {
			if (empty($appliesto[0])) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_UPGRADS_PRODUCT")];
			}
		}
		return ["status" => 200, "data" => $promo];
	}
}
