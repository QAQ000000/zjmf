<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Downloadcat extends Model
{
	protected $table = 'downloadcats';
	public $timestamps = false;
	protected $guarded = ['id'];

	public static function getCatesHome($cate_id)
	{
		return static::query()->where("parentid", $cate_id)->where("hidden", 0)
			->get(["id", "name", "parentid", "description"])->toArray();
	}
	public static function getAllCatesHome()
	{
		return static::query()->where("hidden", 0)->orderBy("sort")
			->get(["id", "name", "parentid", "description"])->toArray();
	}
}
