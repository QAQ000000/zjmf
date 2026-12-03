<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Download extends Model
{
	protected $table = 'downloads';
	public $timestamps = false;
	protected $guarded = ['id'];

	public static function getCatesDownloadHome($cate_id)
	{
		return static::query()->where("category", $cate_id)->where("hidden", 0)
			->get(["id", "category", "type", "title", "description", "downloads"])->toArray();
	}
	public static function getAllowDownListHome($cate_id = 0, $uid = 0)
	{
		if (empty($cate_id)) {
			return [];
		}
		$downloads = static::query()->where("hidden", 0)->where("category", $cate_id)
			->orderByDesc("create_time")
			->get(["id", "category", "type", "title", "description", "downloads", "location", "locationname", "clientsonly", "update_time", "create_time"])
			->toArray();
		foreach ($downloads as $key => $val) {
			if (defined("VIEW_TEMPLATE_RETURN_ARRAY") && VIEW_TEMPLATE_RETURN_ARRAY === true) {
				$downloads[$key]["down_link"] = "downloads?action=download&id=" . $val["id"] . "&cate_id=" . $cate_id;
			} else {
				$downloads[$key]["down_link"] = "download/product_file?id=" . $val["id"];
			}
			if ($uid && $val["clientsonly"] == 1) {
				$downloads[$key]["clientsonly"] = 0;
			}
			$downloads[$key]["update_time"] = date("Y-m-d H:i:s", $downloads[$key]["create_time"] ?: $downloads[$key]["update_time"]);
			unset($downloads[$key]["create_time"]);
		}
		return $downloads;
	}
	public static function getHotDownlistHome($uid)
	{
		$downloads = static::query()->where("hidden", 0)
			->when(empty($uid), fn ($query) => $query->where("clientsonly", 0))
			->orderByDesc("downloads")->orderBy("sort")->limit(5)
			->get(["id", "category", "type", "title", "description", "downloads"])->toArray();
		foreach ($downloads as $key => $val) {
			$downloads[$key]["down_link"] = "download/product_file?id=" . $val["id"];
		}
		return $downloads;
	}
	public static function getAllDownlistHome($uid)
	{
		$downloads = static::query()->orderByDesc("downloads")->orderByDesc("id")
			->get(["id", "category", "type", "title", "description", "downloads"])->toArray();
		foreach ($downloads as $key => $val) {
			$downloads[$key]["down_link"] = "download/product_file?id=" . $val["id"];
		}
		return $downloads;
	}
	public static function getAssociatedfiles($pid)
	{
		return static::query()->from("downloads as d")
			->leftJoin("product_downloads as pl", "pl.download_id", "=", "d.id")
			->where("pl.product_id", $pid)->get(["d.id", "d.title"])->toArray();
	}
	public static function seachFileHome($search = "", $uid = 0)
	{
		$search = (string) $search;
		$downloads = static::query()->where(function ($query) use ($search) {
			$query->where("title", "like", "%{$search}%")->orWhere("description", "like", "%{$search}%");
		})->when(empty($uid), fn ($query) => $query->where("clientsonly", 0))
			->get(["id", "type", "title", "description", "downloads"])->toArray();
		foreach ($downloads as $key => $val) {
			$downloads[$key]["down_link"] = "download/product_file?id=" . $val["id"];
		}
		return $downloads;
	}
}
