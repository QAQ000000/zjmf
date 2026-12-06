<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SeniorConf extends Model
{
    protected $table = 'senior_conf';
    protected $guarded = ['id'];
    public $timestamps = false;

	public function getProductUseConfLinksList($product_id)
	{
		return $this->getProductUseConfLinksMap($this->getVisibleConfigurationIds($product_id));
	}
	public function getProductUseConfLinksMap($config_id)
	{
		$query = DB::table("product_config_options_links")
			->whereIn("config_id", $this->configurationIds($config_id))->where("type", "condition")->where("relation_id", 0);
		$res_data = $this->readLinks($query);
		$results = $res_data ? $this->readLinks(DB::table("product_config_options_links")
			->whereIn("relation_id", array_column($res_data, "id"))->where("type", "result"), includeRelationId: true) : [];
		$byCondition = [];
		foreach ($results as $result) {
			$id = $result["relation_id"];
			unset($result["relation_id"]);
			$byCondition[$id][] = $result;
		}
		foreach ($res_data as &$res) {
			$res["result"] = $byCondition[$res["id"]] ?? [];
		}
		return $res_data;
	}
	public function getProductUseConfLinksListExchange($product_id)
	{
		return $this->getProductUseConfLinksMapExchange($this->getVisibleConfigurationIds($product_id));
	}
	public function getProductUseConfLinksMapExchange($config_id)
	{
		$query = DB::table("product_config_options_links")
			->whereIn("config_id", $this->configurationIds($config_id))->where("type", "result");
		$res_data = $this->readLinks($query, includeRelationId: true);
		$conditions = $res_data ? array_column($this->readLinks(DB::table("product_config_options_links")
			->whereIn("id", array_column($res_data, "relation_id"))->where("type", "condition")), null, "id") : [];
		foreach ($res_data as &$res) {
			$res["result"] = isset($conditions[$res["relation_id"]]) ? [$conditions[$res["relation_id"]]] : [];
		}
		return $res_data;
	}
	public function getProductConfOne($config_id)
	{
		$row = DB::table("product_config_options")->where("id", $config_id)->first();
		return $row === null ? null : (array) $row;
	}
	public function getProductUseConfSubNames($sub_ids)
	{
		return DB::table("product_config_options_sub")->whereIn("id", $this->configurationIds($sub_ids))->pluck("option_name")->all();
	}
	public function descriptionInputs(array $conditions): array
	{
		$configs = DB::table("product_config_options")->whereIn("id", array_column($conditions, "config_id"))->get()
			->keyBy("id")->map(static fn ($row) => (array) $row)->all();
		$names = $owners = $seen = [];
		foreach (array_chunk($conditions, 250, true) as $chunk) {
			$query = null;
			foreach ($chunk as $index => $condition) {
				$ids = is_array($condition["sub_id"]) ? array_keys($condition["sub_id"]) : [];
				$key = serialize($ids);
				$owners[$index] = $seen[$key] ??= $index;
				if ($owners[$index] !== $index) {
					continue;
				}
				// Retain each native IN query's row order when MyISAM switches access paths.
				$selection = DB::table("product_config_options_sub")->whereIn("id", $ids)->select("option_name")
					->selectRaw("? AS batch_index", [$index]);
				$query = $query === null ? $selection : $query->unionAll($selection);
			}
			foreach ($query?->get() ?? [] as $row) {
				$names[$row->batch_index][] = $row->option_name;
			}
		}
		foreach ($owners as $index => $owner) {
			$names[$index] = $names[$owner] ?? [];
		}

		return ["configs" => $configs, "names" => $names];
	}
	private function getVisibleConfigurationIds($productId): array
	{
		return DB::table("product_config_options as pco")->leftJoin("product_config_links as pcl", "pcl.gid", "=", "pco.gid")
			->where("pcl.pid", $productId)->where("pco.hidden", 0)->pluck("pco.id")->all();
	}
	private function configurationIds($ids): array
	{
		return is_array($ids) ? $ids : (($ids === null || $ids === "") ? [] : explode(",", (string) $ids));
	}
	private function readLinks(Builder $query, bool $includeRelationId = false): array
	{
		$columns = ["id", "config_id", "relation", "sub_id"];
		if ($includeRelationId) {
			$columns[] = "relation_id";
		}
		return $query->get($columns)->map(static function ($row) {
			$row = (array) $row;
			$row["sub_id"] = json_decode((string) $row["sub_id"], true);
			return $row;
		})->all();
	}
}
