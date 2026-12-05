<?php

namespace App\Services\DcimCloud;


final class Catalogue
{
    public function __construct(private readonly CloudContext $context) {}

	public function getOs()
	{
		$result = [];
		if ($this->context->cloud->account_type == "agent") {
		} else {
			$res = $this->context->cloud->curl("/image?per_page=9999&sort=asc", [], 15, "GET");
			if ($res["status"] == "success") {
				$rescue = ["Linux_Rescue.qcow2", "Linux_Rescue.raw", "Windows_Rescue.qcow2", "Windows_Rescue.raw"];
				foreach ($res["data"]["data"] as $v) {
					if ($v["group"]["svg"] == 10 || in_array($v["filename"], $rescue)) {
						continue;
					}
					if ($v["status"] == 1) {
						$result[] = ["name" => $v["id"] . "|" . ($v["group_name"] ?? $v["group"]["name"]) . "^" . $v["name"]];
					}
				}
			}
		}
		return $result;
	}
	public function getArea()
	{
		$result = [];
		if ($this->context->cloud->account_type == "agent") {
		} else {
			$res = $this->context->cloud->curl("/areas?sort=asc&list_type=all", [], 10, "GET");
			if ($res["status"] == "success") {
				foreach ($res["data"]["data"] as $v) {
					$result[] = ["name" => $v["id"] . "|" . $v["country_code"] . "^" . $v["name"]];
				}
			}
		}
		return $result;
	}
}
