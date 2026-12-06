<?php

namespace Tests\Fixtures;

// Frozen category readers before batching; preserve their distinct filter and tree rules.
final class ContentCategoriesBeforeBatch
{
    public function __construct(private readonly mixed $request = null) {}

    public function cateList($parent_id)
    {
        $list = \App\Support\ThinkDbBridge::name("news_type")->where(["hidden" => 0, "parent_id" => $parent_id])->order("id", "DESC")->select()->toArray();
        $data = [];
        foreach ($list as $k => $v) {
            $data[$k] = $v;
            $data[$k]["count"] = \App\Support\ThinkDbBridge::name("news_menu")->where(["parent_id" => $v["id"], "hidden" => 0])->count();
        }
        return $data;
    }

	public function getNotice(\think\Request $request)
	{
		$list = \App\Support\ThinkDbBridge::name("news_type")->where(["parent_id" => 2, "hidden" => 0])->select()->toArray();
		foreach ($list as &$v) {
			$v["list"] = \App\Support\ThinkDbBridge::name("news_menu")->where(["parent_id" => $v["id"], "hidden" => 0])->limit(0, 5)->select()->toArray();
		}
		return json(["status" => 200, "data" => $list]);
	}

	public function getCateList()
	{
		$param = $this->request->param();
		$where = [];
		if (isset($param["status"])) {
			$where[] = ["status", "=", \intval($param["status"])];
		}
		if (isset($param["parent_id"])) {
			$where[] = ["parent_id", "=", \intval($param["parent_id"])];
		}
		$list = \App\Support\ThinkDbBridge::name("news_type")->where($where)->order("parent_id", "ASC")->select();
		$data = [];
		foreach ($list as $v) {
			if ($v["parent_id"] > 0 && isset($data[$v["parent_id"]])) {
				$v["count"] = \App\Support\ThinkDbBridge::name("news_menu")->where("parent_id", $v["id"])->count();
				$data[$v["parent_id"]]["list"] = [];
				$data[$v["parent_id"]]["list"][] = $v;
			} else {
				$v["count"] = \App\Support\ThinkDbBridge::name("news_menu")->where("parent_id", $v["id"])->count();
				$data[$v["id"]] = $v;
			}
		}
		return jsonrule(["status" => 200, "data" => array_values($data)]);
	}
}
