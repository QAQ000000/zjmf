<?php

namespace Tests\Fixtures;

final class AdminContractTemplatesBeforeBatch
{
    private array $notes = ["不提示", "消息中心推送", "产品内页提示"];

    public function __construct(private readonly mixed $request) {}

	public function tpl()
	{
		$data = $this->request->param();
		$page = isset($data["page"]) && !empty($data["page"]) ? intval($data["page"]) : 1;
		$limit = isset($data["limit"]) && !empty($data["limit"]) ? intval($data["limit"]) : 10;
		$order = isset($data["order"]) && !empty($data["order"]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"]) && !empty($data["sort"]) ? trim($data["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($data) {
			if (isset($data["status"])) {
				$status = intval($data["status"]);
				$query->where("status", $status);
			}
			if (isset($data["keyword"])) {
				$query->where("name|notes|remark", "like", "%{$data["keyword"]}%");
			}
		};
		$total = \App\Support\ThinkDbBridge::name("contract")->where($where)->count("id");
		$contracts = \App\Support\ThinkDbBridge::name("contract")->field("id,name,status,force,notes,product_id,remark,create_time")->where($where)->limit($limit)->page($page)->order($order, $sort)->select()->toArray();
		foreach ($contracts as $key => $contract) {
			$contract = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $contract);
			$contract["signed"] = \App\Support\ThinkDbBridge::name("contract_pdf")->where("contract_id", $contract["id"])->whereIn("status", [1, 3, 4, 5])->count();
			$contract["sign"] = \App\Support\ThinkDbBridge::name("contract_pdf")->where("contract_id", $contract["id"])->where("status", 2)->count();
			$pids = $contract["product_id"] === "" ? [] : explode(",", $contract["product_id"]);
			$productNames = [];
			foreach ($pids as $pid) {
				$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $pid)->find();
				if (empty($product)) {
					continue;
				}
				$product = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $product);
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/edit-product?id=" . $pid . "\"><span class=\"el-link--inner\" style=\"display: block;\">" . $product["name"] . "</span></a>";
				$productNames[] = $url;
			}
			$contract["product_name"] = implode(",", $productNames);
			$contract["notes"] = $this->notes[$contract["notes"]];
			unset($contract["product_id"]);
			$contracts[$key] = $contract;
		}
		$data = ["total" => $total, "contracts" => $contracts];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
