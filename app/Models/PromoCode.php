<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PromoCode extends Model
{
    protected $table = 'promo_code';
    protected $guarded = ['id'];
    public $timestamps = false;

	/**
	 * 获取优惠码
	 */
	public function getPromoCodeList()
	{
		$type = request()->query("type");
		$query = $this->newQuery()->toBase();
		$now = time();
		if ($type == "expired") {
			$query->where(fn ($query) => $query->where("expiration_time", ">", 0)->where("expiration_time", "<", $now))
				->orWhere(fn ($query) => $query->where("max_times", ">", 0)->whereColumn("used", ">=", "max_times"));
		} elseif ($type != "all") {
			$query->where(fn ($query) => $query->where("expiration_time", 0)->orWhere("expiration_time", ">", $now))
				->where(fn ($query) => $query->where("max_times", 0)->orWhereColumn("used", "<", "max_times"));
		}
		$data = $query->get(["id", "code", "type", "recurring", "max_times", "used", "start_time", "expiration_time"])
			->map(static fn ($row) => (array) $row)->all();
		foreach ($data as $k => $v) {
			$data[$k]["start_time"] = $v["start_time"] == 0 ? "-" : date("Y-m-d H:i:s", $v["start_time"]);
			$data[$k]["expiration_time"] = $v["expiration_time"] == 0 ? "-" : date("Y-m-d H:i:s", $v["expiration_time"]);
		}
		return $data;
	}
	public function getPromoPrice($promocode, $pid, $billingcycle, $uid, $upgarde = false)
	{
		$price = [];
		if ($promocode) {
			$promo = (array) $this->newQuery()->toBase()->where("code", $promocode)->first();
			if (!$promo) {
				return $price;
			}
			if (empty($promo["appliesto"]) || !in_array($pid, explode(",", $promo["appliesto"]))) {
				return $price;
			}
			if (empty($promo["cycles"]) || !in_array($billingcycle, explode(",", $promo["cycles"]))) {
				return $price;
			}
			if ($promo["one_time"] > 0 && $promo["used"] == 1) {
				return $price;
			}
			$user_use_count = DB::table("orders")->where("uid", $uid)->where("promo_code", $promo["code"])->count();
			if ($promo["once_per_client"] > 0 && $user_use_count > 1) {
				return $price;
			}
			if ($promo["max_times"] > 0 && $promo["used"] >= $promo["max_times"]) {
				return $price;
			}
			$use_order_count = DB::table("orders")->where("uid", $uid)->count();
			if ($promo["only_new_client"] > 0 && $use_order_count > 0) {
				return $price;
			}
			if ($promo["only_old_client"] > 0 && $use_order_count == 0) {
				return $price;
			}
			if ($promo["start_time"] > 0 && $promo["start_time"] > time() || $promo["expiration_time"] > 0 && $promo["expiration_time"] < time()) {
				return $price;
			}
			$price["type"] = $promo["type"];
			$price["recurring"] = $promo["recurring"];
			$price["value"] = $promo["value"];
			$price["requires"] = $promo["requires"];
			$price["requires_exist"] = $promo["requires_exist"];
			$price["lifelong"] = $promo["lifelong"];
			$price["recurfor"] = $promo["recurfor"];
			return $price;
		} else {
			return $price;
		}
	}
}
