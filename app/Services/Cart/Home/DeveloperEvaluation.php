<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class DeveloperEvaluation
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 应用评论
	 * @description 接口说明:应用评论
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @author xj
	 * @url cart/app/:id/evaluation
	 * @method get
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:orderby type:string require:0 desc:排序(create_time,score) default:create_time
	 * @param   .name:score type:string require:0 desc:查询分数(1,2,3,4,5)
	 */
	public function appEvaluation($id)
	{
		$params = $this->context->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.create_time";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$score = isset($params["score"]) ? trim($params["score"]) : "";
		if ($this->context->request->uid) {
			$evaluation_like = \App\Support\ThinkDbBridge::name("evaluation_like")->where("uid", $this->context->request->uid)->select()->toArray();
			$evaluation_like = array_column($evaluation_like, "eid");
		} else {
			$evaluation_like = [];
		}
		$evaluation = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,b.username,a.content,a.score,a.like_num,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", 0)->where("a.rid", $id)->where("a.type", "products")->where("a.status", 1)->where(function (\think\db\Query $query) use($score) {
			if (!empty($score)) {
				$query->where("a.score", "like", "{$score}%");
			}
		})->order($order, "desc")->page($page)->limit($limit)->select()->toArray();
		foreach ($evaluation as $key => &$value) {
			$value["is_like"] = in_array($value["id"], $evaluation_like);
			$value["reply"] = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,a.aid,b.username,a.content,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", $value["id"])->where("a.status", 1)->order("a.create_time", "asc")->select()->toArray();
		}
		$data = ["evaluation" => $evaluation];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
