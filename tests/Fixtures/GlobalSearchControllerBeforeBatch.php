<?php

namespace Tests\Fixtures;

/** Frozen global search route and projection from before relation batching. */
final class GlobalSearchControllerBeforeBatch extends \App\Http\Controllers\Admin\IndexController
{
	public function search()
	{
		$datas = $this->request->param();
		$value = trim($datas["value"] ?? "");
		if (empty($value) || $value == "") {
			return jsons(["status" => 400, "data" => []]);
		}
		$data = [];
		$data[] = ["Client" => ["name" => "用户", "list" => $this->getClients($value, "client")], "Products" => ["name" => "产品", "list" => $this->getProducts($value)], "Tickets" => ["name" => "工单", "list" => $this->getTickets($value)], "Invoice" => ["name" => "账单", "list" => $this->getInvoice($value)], "Customfields" => ["name" => "自定义字段", "list" => $this->getClients($value, "custom")]];
		return jsons(["status" => 200, "data" => $data]);
	}
	private function getClients($value, $type = "client")
	{
		$datac = [];
		$datac = array_merge_recursive($datac, (new GlobalSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchClients($value, "", 0, $type));
		return second_array_unique_bykey($datac, "id");
	}
	private function getProducts($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, (new GlobalSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchProducts($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function getInvoice($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, (new GlobalSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchInvoice($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function getTickets($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, (new GlobalSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchTickets($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
}
