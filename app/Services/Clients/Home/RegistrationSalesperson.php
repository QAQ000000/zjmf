<?php

namespace App\Services\Clients\Home;

final class RegistrationSalesperson
{
	public function select($sale_id = 0)
	{
		$sale_id = is_scalar($sale_id) ? max(0, (int) $sale_id) : 0;
		if (!$sale_id) {
			$sale_reg_setting = configuration("sale_reg_setting");
			if ($sale_reg_setting == 0) {
				return 0;
			} elseif ($sale_reg_setting == 1) {
				$sale_auto_setting = configuration("sale_auto_setting");
				if ($sale_auto_setting == 1) {
					$data = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->select()->toArray();
					$sale_id = $data ? (int) $data[array_rand($data)]["id"] : 0;
				} else {
					$setsalerinc = configuration("setsalerinc") ?? 0;
					$data = db("user")->field("id")->where("is_sale", 1)->where("id", ">", $setsalerinc)->order("id", "asc")->find();
					if (empty($data)) {
						$data = db("user")->field("id")->where("is_sale", 1)->order("id", "asc")->find();
					}
					$sale_id = (int) ($data["id"] ?? 0);
					if ($sale_id > 0) {
						updateConfiguration("setsalerinc", $sale_id);
					}
				}
			}
		}
		return $sale_id;
	}
}
