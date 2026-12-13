<?php

namespace App\Services\ProductOptions\Admin;

final class ProductVersion
{
	public function update($id, $type = "groups")
	{
		if ($type == "options") {
			$groups = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("a")->field("b.pid")->leftJoin("product_config_links b", "a.id = b.gid")->leftJoin("product_config_options c", "a.id = c.gid")->where("c.id", $id)->select()->toArray();
		} elseif ($type == "options_sub") {
			$groups = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("a")->field("b.pid")->leftJoin("product_config_links b", "a.id = b.gid")->leftJoin("product_config_options c", "a.id = c.gid")->leftJoin("product_config_options_sub d", "c.id = d.config_id")->where("d.id", $id)->select()->toArray();
		} else {
			$groups = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("a")->field("b.pid")->leftJoin("product_config_links b", "a.id = b.gid")->where("a.id", $id)->select()->toArray();
		}
		$pids = array_column($groups, "pid");
		\App\Support\ThinkDbBridge::name("products")->whereIn("id", $pids)->setInc("location_version");
		(new \app\common\logic\Product())->updateCache($pids);
		return $pids ?: [];
	}
}
