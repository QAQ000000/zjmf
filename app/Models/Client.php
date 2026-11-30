<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $table = 'clients';
    protected $guarded = ['id'];
    public $timestamps = false;

	public function userList($field = "*")
	{
		$param = \request()->only(["limit", "page"]);
		$page = max(1, (int) (isset($param["page"]) ?: config("page")));
		$limit = (int) (isset($param["limit"]) ?: config("limit"));
		$columns = is_string($field) ? preg_split('/\s*,\s*/', trim($field) ?: "*") : (is_array($field) ? $field : ["*"]);
		return $this->newQuery()->toBase()->forPage($page, $limit)->get($columns)
			->map(static fn ($row) => (array) $row)->all();
	}
	public function clientList($field = "*", $str = "")
	{
		$query = $this->newQuery()->toBase()->where("status", 1);
		if (!empty($str)) {
			$query->whereIn("id", is_array($str) ? $str : explode(",", (string) $str));
		}
		$columns = is_string($field) ? preg_split('/\s*,\s*/', trim($field) ?: "*") : (is_array($field) ? $field : ["*"]);
		return $query->get($columns)->map(static fn ($row) => (array) $row)->all();
	}
	public function checkclient($uname, $where = [])
	{
		$pattern = "%" . $uname . "%";
		$query = $this->newQuery()->toBase()->where(function ($query) use ($pattern) {
			$query->where("username", "like", $pattern)
				->orWhere("companyname", "like", $pattern)
				->orWhere("email", "like", $pattern)
				->orWhere("phonenumber", "like", $pattern);
		});
		foreach ($where as $column => $condition) {
			if (is_int($column)) {
				[$column, $operator, $value] = $condition;
			} else {
				[$operator, $value] = is_array($condition) ? $condition : ["=", $condition];
			}
			if ($operator === "in") {
				$query->whereIn($column, is_array($value) ? $value : explode(",", (string) $value));
			} else {
				$query->where($column, $operator, $value);
			}
		}
		return $query->limit(30)->get(["id", "email", "username", "companyname", "phonenumber"])
			->map(static fn ($row) => (array) $row)->all();
	}
}
