<?php

namespace Tests\Fixtures;

final class AdminOrderSearchControllerBeforeBatch extends \App\Http\Controllers\Admin\IndexController
{
	public function searchfornameList()
	{
		$datas = $this->request->param();
		$table = $datas["table"] ?? null;
		$key = $datas["key"] ?? null;
		$value = $datas["value"] ?? null;
		$flag = $datas["flag"] ?? 0;
		$page = $datas["page"] ?? config("page");
		$limit = $datas["limit"] ?? config("limit");
		if (!is_string($table) || (!is_string($key) && !is_int($key))) {
			return jsons(["status" => 400, "data" => []]);
		}
		$table = trim($table);
		$key = trim((string) $key);
		$searchField = null;
		foreach ($this->data[$table] ?? [] as $field) {
			if ((string) $field["ab_name"] === $key) {
				$searchField = $field;
				break;
			}
		}
		if ($searchField === null || !is_scalar($searchField["name"])) {
			return jsons(["status" => 400, "data" => []]);
		}
		$key = $searchField["name"];
		$type = $searchField["type"];
		if ($type == 2) {
			if (!is_array($value) || $value === [] || count(array_filter($value, 'is_scalar')) !== count($value)
				|| !isset($value[0]) || $value[0] === "") {
				return jsons(["status" => 400, "data" => []]);
			}
		} elseif (!is_scalar($value) || $value === "") {
			return jsons(["status" => 400, "data" => []]);
		}
		if (array_key_exists("customfields", $datas) && $datas["customfields"] !== null && !is_array($datas["customfields"])) {
			return jsons(["status" => 400, "data" => []]);
		}
		$data = [];
		if ($table == "Client") {
			if (isset($datas["customfields"])) {
				$custom = $datas["customfields"];
			} else {
				$custom = [];
			}
			if (!empty($custom)) {
				$data = $this->searchClients_left_custom($page, $limit, $custom);
			} else {
				$data = $this->searchClients_left($value, [$key], $type, $page, $limit);
			}
			return jsonrule(["status" => 200, "total" => $data["total"], "list" => $data["data"]]);
		} elseif ($table == "Products") {
			$data = $this->searchProducts_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200]);
		} elseif ($table == "Invoice") {
			$data = $this->searchInvoice_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200, "price" => $data["price"], "totalprice" => $data["totalprice"], "count" => $data["count"]]);
		} elseif ($table == "Orders") {
			if ($flag == 0) {
				$data = (new AdminOrderSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchOrders_left($value, [$key], $type, $page, $limit);
				return jsonrule(["list" => $data["data"], "status" => 200, "count" => $data["count"], "price_total" => $data["price_total"], "price_total_page" => $data["price_total_page"]]);
			} else {
				$data = (new AdminOrderSearchBeforeBatch(new \App\Services\Admin\Search\SearchContext($this->getUserCtol)))->searchOrderspost_left($value, [$key], $type, $page, $limit);
				return jsonrule(["list" => $data["data"], "status" => 200, "price" => $data["price"], "totalprice" => $data["totalprice"]]);
			}
		} elseif ($table == "Tickets") {
			$data = $this->searchTickets_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200, "ticket_status" => $data["ticket_status"], "sum" => $data["sum"], "max_page" => $data["max_page"], "page" => $data["page"]]);
		}
		return jsons(["status" => 200, "data" => $data]);
	}
}
