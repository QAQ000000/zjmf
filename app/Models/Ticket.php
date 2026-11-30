<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Ticket extends Model
{
    protected $table = 'ticket';
    protected $guarded = ['id'];
    public $timestamps = false;

	/**
	 * 获取工单号
	 * @Author huanghao
	 * @date   2019-12-01
	 * @return [type]     [description]
	 */
	public function getTid()
	{
		$len = 6;
		$max_len = 8;
		$times = 10;
		$tid = cmf_random_str($len, "number");
		while ($len < $max_len) {
			$times = ($len - 5) * 10;
			for ($i = 0; $i < $times; $i++) {
				if (!$this->newQuery()->where("tid", $tid)->where("merged_ticket_id", 0)->exists()) {
					break 2;
				}
				$tid = cmf_random_str($len, "number");
			}
			$len++;
		}
		return $tid;
	}
	/**
	 * 获取工单中的用户信息
	 * @Author huanghao
	 * @date   2019-12-01
	 * @return [type]     [description]
	 */
	public function getUser($id = 0)
	{
		$ticket = (array) DB::table("ticket as a")->leftJoin("clients as b", "a.uid", "=", "b.id")->where("a.id", $id)
			->first(["a.uid", "a.name", "a.email", "b.username", "b.email as user_email"]);
		if (($ticket["uid"] ?? 0) > 0) {
			$data["uid"] = $ticket["uid"];
			$data["name"] = $ticket["username"];
			$data["email"] = $ticket["user_email"];
		} else {
			$data["uid"] = 0;
			$data["name"] = $ticket["name"] ?? null;
			$data["email"] = $ticket["email"] ?? null;
		}
		return $data;
	}
	/**
	 * 解析预定义变量到内容
	 * [NAME] 用户名称
	 * [EMAIL] 用户邮箱
	 * @Author huanghao
	 * @date   2019-12-01
	 * @return string
	 */
	public function parse($content = "", $array = [])
	{
		foreach ($array as $k => $v) {
			$content = str_replace("[" . $k . "]", $v, $content);
		}
		return $content;
	}
	/**
	 * 前台获取工单信息
	 * @Author huanghao
	 * @date   2019-12-01
	 * @param  array     $params [description]
	 * @return [type]             [description]
	 */
	public function getTicket($params)
	{
		$query = DB::table("ticket as t")->leftJoin("ticket_department as td", "t.dptid", "=", "td.id")
			->where("t.tid", $params["tid"])->where("t.merged_ticket_id", 0)->where("td.hidden", 0);
		if (empty($params["uid"])) {
			$query->where("t.c", $params["c"])->where("t.uid", 0)->where("td.only_reg_client", 0);
		} else {
			$query->where("t.uid", $params["uid"]);
		}
		$row = $query->first(["t.*", "td.no_auto_reply", "td.name as dptname"]);
		$ticket = $row === null ? null : (array) $row;
		unset($ticket["token"]);
		return $ticket;
	}
}
