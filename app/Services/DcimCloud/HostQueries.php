<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Support\Facades\DB;

final class HostQueries
{
    public function __construct(private readonly CloudContext $context) {}

	public function findCloudHost($id, bool $allowUpstream = false, array $columns = ["a.serverid", "a.dcimid", "a.uid"]): ?array
	{
		$query = DB::table("host as a")
			->leftJoin("products as b", "a.productid", "=", "b.id")
			->where("a.id", $id)->select($columns);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		if ($allowUpstream) {
			HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		}
		HostUpstreamBinding::where($query, "a", "b", "api_type", $allowUpstream ? ["normal", "zjmf_api"] : ["normal"]);
		$host = $query->first();
		return $host === null ? null : (array) $host;
	}
	public function cloudOptionSelections($hostid, array $names): array
	{
		if ($names === []) {
			return [];
		}
		$options = DB::table("host_config_options as a")
			->select("a.qty", "b.option_name", "b.option_type", "c.option_name as sub_option")
			->leftJoin("product_config_options as b", "a.configid", "=", "b.id")
			->leftJoin("product_config_options_sub as c", static function ($join): void {
				$join->on("a.configid", "=", "c.config_id")->on("a.optionid", "=", "c.id");
			})
			->where("a.relid", $hostid)
			->where(static function ($query) use ($names): void {
				foreach ($names as $name) {
					$query->orWhere("b.option_name", "like", $name . "|%");
				}
			})->get();

		$selections = [];
		foreach ($options as $option) {
			$name = explode("|", $option->option_name, 2)[0];
			$selections[$name] ??= (array) $option;
		}

		return $selections;
	}
	public function validCloudDetail(mixed $detail): bool
	{
		return is_array($detail)
			&& is_string($detail["hostname"] ?? null)
			&& is_string($detail["osuser"] ?? null) && is_string($detail["rootpassword"] ?? null)
			&& is_string($detail["mainip"] ?? "")
			&& is_array($detail["ip"] ?? []) && is_array($detail["ipv6"] ?? []);
	}
}
