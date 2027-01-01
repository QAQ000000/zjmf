<?php

namespace App\Services\Clients\Home;

use App\Support\ContactPermissions;

final class ContractDirectory
{
	public function __construct(private readonly \think\Request $request) {}

	public static function requireEnabled(): void
	{
		// Contracts include the customer's legal identity and the covered products.
		ContactPermissions::require(request(), 'profile');
		ContactPermissions::require(request(), 'products');
		if (!request()->isMethodSafe()) {
			ContactPermissions::require(request(), 'orders');
		}
		if (!configuration("contract_open")) {
			echo json_encode(["status" => 400, "msg" => "合同功能未开启"]);
			exit;
		}
	}
	public function host()
	{
		$param = $this->request->param();
		$page = !empty($param["page"]) ? intval($param["page"]) : 1;
		$limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
		$order = !empty($param["order"]) ? trim($param["order"]) : "b.create_time";
		$sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
		$where = function (\think\db\Query $query) use($param) {
			$start_time = ($param["start_time"] ?? null) ?: 0;
			$end_time = intval($param["end_time"] ?? 0);
			if (!empty($param["type"])) {
				if ($param["type"] == "create_time") {
					$query->where("b.create_time", ">=", $start_time)->where("b.create_time", "<=", $end_time);
				} elseif ($param["type"] == "nextduedate") {
					$query->where("a.nextduedate", ">=", $start_time);
					if ($end_time) {
						$query->where("a.nextduedate", "<=", $end_time);
					}
				}
			}
			if (!empty($param["keywords"])) {
				$query->where("a.id|c.name|a.dedicatedip", "like", "%{$param["keywords"]}%");
			}
			$query->where("a.uid", $this->request->uid);
			$query->whereIn("a.domainstatus", ["Active", "Suspended"]);
			$query->whereIn("a.productid", (new \app\common\logic\Contract())->getContractProducts());
			$query->where(function (\think\db\Query $query) {
				$query->whereNull("d.id")->whereOr(function (\think\db\Query $query) {
					$query->where("d.id", ">", 0)->where("d.status", 0);
				});
			});
		};
		$total = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("orders b", "a.orderid=b.id")->leftJoin("products c", "a.productid=c.id")->leftJoin("clients e", "a.uid=e.id")->leftJoin("contract_pdf d", "a.id=d.host_id")->leftJoin("invoices f", "f.id=b.invoiceid")->where($where)->group("a.id", "desc")->count();
		$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,c.name,a.dedicatedip,a.domain,a.domainstatus,a.domainstatus as domainstatus_zh,
            a.amount,b.create_time,a.nextduedate,d.pdf_num,e.companyname,e.phone_code,e.phonenumber,
            e.email,e.address1,f.status,f.status as status_zh,d.status as pdf_status,d.id as pdf_id")->leftJoin("orders b", "a.orderid=b.id")->leftJoin("products c", "a.productid=c.id")->leftJoin("clients e", "a.uid=e.id")->leftJoin("contract_pdf d", "a.id=d.host_id")->leftJoin("invoices f", "f.id=b.invoiceid")->where($where)->withAttr("status_zh", function ($value) {
			if (is_null($value)) {
				return [];
			}
			return config("invoice_payment_status")[$value] ?? "";
		})->limit($limit)->page($page)->group("a.id", "desc")->order($order, $sort)->select()->toArray();
		$signed = $hosts ? array_flip(\App\Support\ThinkDbBridge::name("contract_pdf")->whereIn("host_id", array_column($hosts, "id"))->where("status", "<>", 0)->distinct()->column("host_id")) : [];
		$hosts_filter = array_values(array_filter($hosts, static fn ($host) => !isset($signed[$host["id"]])));
		$i = count($hosts) - count($hosts_filter);
		$data = ["count" => $total - $i, "hosts" => $hosts_filter, "limit" => $limit, "currency" => getUserCurrency($this->request->uid)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function contractList()
	{
		$param = $this->request->param();
		$page = !empty($param["page"]) ? intval($param["page"]) : 1;
		$limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
		$order = !empty($param["order"]) ? trim($param["order"]) : "a.id";
		$sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
		$where = function (\think\db\Query $query) use($param) {
			if (!empty($param["domainstatus"])) {
				$query->where("b.domainstatus", $param["domainstatus"]);
			}
			if (isset($param["status"]) && \strval($param["status"]) !== "") {
				$query->where("a.status", $param["status"]);
			}
			$query->where("a.uid", $this->request->uid);
		};
		$total = \App\Support\ThinkDbBridge::name("contract_pdf")->alias("a")->leftJoin("host b", "a.host_id=b.id")->leftJoin("products c", "b.productid=c.id")->leftJoin("contract d", "a.contract_id=d.id")->leftJoin("orders e", "b.orderid=e.id")->where($where)->count();
		$lists = \App\Support\ThinkDbBridge::name("contract_pdf")->alias("a")->field("a.id,a.pdf_num,c.name,b.domain,b.dedicatedip,b.amount,e.create_time,b.nextduedate,b.domainstatus,d.force,
            b.domainstatus as domainstatus_zh,a.status,a.status as status_zh,a.express_company,a.express_order,a.cancel_post,a.host_id")->leftJoin("host b", "a.host_id=b.id")->leftJoin("products c", "b.productid=c.id")->leftJoin("contract d", "a.contract_id=d.id")->leftJoin("orders e", "b.orderid=e.id")->where($where)->withAttr("domainstatus_zh", function ($value) {
			return config("public.domainstatus")[$value] ?? "";
		})->withAttr("status_zh", function ($value) {
			return config("contract_status")[$value] ?? "";
		})->withAttr("create_time", function ($value) {
			return empty($value) ? "" : date("Y-m-d H:i", $value);
		})->withAttr("nextduedate", function ($value) {
			return empty($value) ? "" : date("Y-m-d H:i", $value);
		})->limit($limit)->page($page)->order($order, $sort)->select()->toArray();
		$invoiceIds = [];
		$postalIds = array_column(array_filter($lists, static fn ($row) => $row["status"] == 3), "id");
		if ($postalIds) {
			$items = \App\Support\ThinkDbBridge::name("contract_pdf")->alias("a")->leftJoin("invoice_items b", "a.id=b.rel_id")->whereIn("a.id", $postalIds)->where("b.type", "contract")->field("a.id,b.invoice_id")->select()->toArray();
			foreach ($items as $item) {
				$invoiceIds[$item["id"]] ??= $item["invoice_id"];
			}
		}
		foreach ($lists as &$v) {
			if ($v["status"] != 3) {
				continue;
			}
			$v["invoice_id"] = $invoiceIds[$v["id"]] ?? null;
		}
		$contract_status = config("contract_status");
		$contract_status = array_reverse($contract_status);
		$contract_status["All"] = "全部";
		$data = ["total" => $total, "lists" => $lists, "domainstatus" => config("domainstatus"), "status" => array_reverse($contract_status), "currency" => getUserCurrency($this->request->uid), "bases" => (new \app\common\logic\Contract())->getUnsignedBaseContract($this->request->uid)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function postPage()
	{
		$uid = $this->request->uid;
		$voucher = \App\Support\ThinkDbBridge::name("voucher_post")->field("id,username,detail,phone")->where("uid", $uid)->where("default", 1)->find();
		$data = ["voucher" => $voucher ?: []];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
