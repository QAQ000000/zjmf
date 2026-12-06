<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

class Contract
{
    public function templateList(array $data, array $notes): array
    {
        $page = !empty($data['page']) ? intval($data['page']) : 1;
        $limit = !empty($data['limit']) ? intval($data['limit']) : 10;
        $order = !empty($data['order']) ? trim($data['order']) : 'id';
        $sort = !empty($data['sort']) ? trim($data['sort']) : 'DESC';
        $where = static function (\think\db\Query $query) use ($data): void {
            if (isset($data['status'])) {
                $query->where('status', intval($data['status']));
            }
            if (isset($data['keyword'])) {
                $query->where('name|notes|remark', 'like', "%{$data['keyword']}%");
            }
        };
        $total = \App\Support\ThinkDbBridge::name('contract')->where($where)->count('id');
        $contracts = \App\Support\ThinkDbBridge::name('contract')->field('id,name,status,force,notes,product_id,remark,create_time')
            ->where($where)->limit($limit)->page($page)->order($order, $sort)->select()->toArray();
        $counts = $pids = $products = [];
        foreach ($contracts as &$contract) {
            $contract = array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value, $contract);
            if ($contract['product_id'] !== '') {
                array_push($pids, ...explode(',', $contract['product_id']));
            }
        }
        unset($contract);
        if ($contracts !== []) {
            $counts = DB::table('contract_pdf')->whereIn('contract_id', array_column($contracts, 'id'))
                ->whereIn('status', [1, 2, 3, 4, 5])->groupBy('contract_id')->selectRaw(
                    'contract_id, SUM(CASE WHEN status IN (1, 3, 4, 5) THEN 1 ELSE 0 END) AS signed,
                    SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS sign'
                )->get()->keyBy('contract_id')->all();
        }
        if ($pids !== []) {
            $products = DB::table('products')->whereIn('id', array_unique($pids))->pluck('name', 'id')->all();
        }
        $legacyProducts = [];
        foreach ($contracts as &$contract) {
            $contract['signed'] = (int) ($counts[$contract['id']]->signed ?? 0);
            $contract['sign'] = (int) ($counts[$contract['id']]->sign ?? 0);
            $productNames = [];
            foreach ($contract['product_id'] === '' ? [] : explode(',', $contract['product_id']) as $pid) {
                if (ctype_digit(trim($pid))) {
                    $name = $products[(int) $pid] ?? null;
                } else {
                    // Keep MySQL's original ID comparison for nonstandard historical CSV tokens.
                    if (!array_key_exists($pid, $legacyProducts)) {
                        $legacyProducts[$pid] = \App\Support\ThinkDbBridge::name('products')->where('id', $pid)->value('name');
                    }
                    $name = $legacyProducts[$pid];
                }
                if ($name === null) {
                    continue;
                }
                $name = htmlspecialchars_decode($name, ENT_QUOTES);
                $productNames[] = '<a class="el-link el-link--primary is-underline" href="#/edit-product?id='.$pid.'"><span class="el-link--inner" style="display: block;">'.$name.'</span></a>';
            }
            $contract['product_name'] = implode(',', $productNames);
            $contract['notes'] = $notes[$contract['notes']];
            unset($contract['product_id']);
        }

        return ['total' => $total, 'contracts' => $contracts];
    }

	public function getHostContract($hid)
	{
		$host = \App\Support\ThinkDbBridge::name("host")->field("productid,uid")->where("id", $hid)->whereIn("domainstatus", ["Active", "Suspended"])->find();
		if (!$host) {
			return [];
		}
		$pid = $host["productid"];
		$uid = intval($host["uid"]);
		$tpls = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->select()->toArray();
		$tpl_filter = [];
		if (!empty($pid) && !empty($tpls)) {
			$signed = DB::table("contract_pdf")->whereIn("contract_id", array_column($tpls, "id"))
				->whereIn("status", [1, 3, 4])
				->where(fn ($query) => $query->where("host_id", $hid)->orWhere("uid", $uid))
				->groupBy("contract_id")->selectRaw(
					"contract_id, MAX(CASE WHEN host_id = ? THEN 1 ELSE 0 END) AS for_host,
					MAX(CASE WHEN uid = ? THEN 1 ELSE 0 END) AS for_client", [$hid, $uid]
				)->get()->keyBy("contract_id");
			foreach ($tpls as $tpl) {
				$contract = $signed->get($tpl["id"]);
				$pids = explode(",", $tpl["product_id"]);
				if (empty($contract->for_host) && in_array($pid, $pids) || empty($contract->for_client) && !empty($tpl["base"])) {
					$tpl_filter[] = $tpl;
				}
			}
		}
		if (!empty($tpl_filter[0])) {
			foreach ($tpl_filter as $v) {
				if ($v["force"]) {
					return $v;
				}
			}
			return $tpl_filter[0];
		}
		return [];
	}
	public function getUnsignedBaseContract($user_id)
	{
		$contracts = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->where("base", 1)->select()->toArray();
		if (!$contracts) {
			return [];
		}
		$signed = DB::table("contract_pdf")->where("uid", $user_id)->whereIn("contract_id", array_column($contracts, "id"))
			->whereIn("status", [1, 3, 4])->distinct()->pluck("contract_id")->flip();
		$contracts_filter = [];
		foreach ($contracts as $contract) {
			if (!$signed->has($contract["id"])) {
				$contracts_filter[] = $contract;
			}
		}
		return $contracts_filter;
	}
	public function createContractNum()
	{
		$type = configuration("contract_number_custom");
		$len = intval(configuration("contract_number"));
		if ($len < 8) {
			$len = 15;
		}
		if ($len > 25) {
			$len = 25;
		}
		if ($type == 0) {
			$len = 15;
		}
		$pdf_num = randpw($len, $format = "NUMBER");
		if ($type == 1) {
			$pre = configuration("contract_number_prefix");
			$pdf_num = $pre . $pdf_num;
		}
		$count = \App\Support\ThinkDbBridge::name("contract_pdf")->where("pdf_num", $pdf_num)->count();
		if ($count >= 1) {
			$this->createContractNum();
		}
		return $pdf_num;
	}
	public function getTplId($hid)
	{
		$pid = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("productid");
		$contracts = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->select()->toArray();
		foreach ($contracts as $contract) {
			if (in_array($pid, explode(",", $contract["product_id"]))) {
				return intval($contract["id"]);
			}
		}
		return 0;
	}
	public function replaceArg($content, $hostid, $base = 0, $userid = 0, bool $forHtml = false)
	{
		$host = null;
		if (empty($base)) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("h")->field("h.uid,p.name,h.domain,h.domainstatus,h.regdate,h.termination_date,h.nextduedate,h.billingcycle,h.firstpaymentamount,h.amount")->leftJoin("products p", "h.productid = p.id")->where("h.id", $hostid)->find();
			if (!$host) {
				throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "合同关联产品不存在"]));
			}
			$uid = $host["uid"];
		} else {
			$uid = $userid;
		}
		$currency = getUserCurrency($uid);
		$client = \App\Support\ThinkDbBridge::name("clients")->field("username,companyname,phonenumber,email,address1")->where("id", $uid)->find();
		if (!$client) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "合同关联客户不存在"]));
		}
		$search = ["{\$client_username}", "{\$client_company_name}", "{\$client_telephone}", "{\$client_email}", "{\$client_address}", "{\$client_product_name}", "{\$client_product_domain}", "{\$client_product_status}", "{\$client_product_startdate}", "{\$client_product_enddate}", "{\$client_product_billingcycle}", "{\$client_product_price}", "{\$client_product_pricewrite}", "{\$client_product_validtime}"];
		$hostValues = $host ? [
			$host["name"], $host["domain"], config("domainstatus")[$host["domainstatus"]] ?? "",
			date("Y-m-d H:i:s", $host["regdate"]), date("Y-m-d H:i:s", $host["termination_date"]),
			config("billing_cycle")[$host["billingcycle"]] ?? "", $host["firstpaymentamount"],
			($currency["prefix"] ?? "") . $host["firstpaymentamount"],
			$this->getMonthNum($host["nextduedate"], $host["regdate"]) . "个月",
		] : array_fill(0, 9, "");
		$replace = [$client["username"], $client["companyname"], $client["phonenumber"], $client["email"], $client["address1"], ...$hostValues];
		if ($forHtml) {
			$content = html_entity_decode((string) $content, ENT_QUOTES | ENT_HTML5, "UTF-8");
			$replace = array_map(e(...), $replace);
		}
		return strtr((string) $content, array_combine($search, $replace));
	}
	public function getMonthNum($date1, $date2)
	{
		$date1_stamp = is_numeric($date1) ? $date1 : strtotime($date1);
		$date2_stamp = is_numeric($date2) ? $date2 : strtotime($date2);
		list($date_1["y"], $date_1["m"]) = explode("-", date("Y-m", $date1_stamp));
		list($date_2["y"], $date_2["m"]) = explode("-", date("Y-m", $date2_stamp));
		return abs(($date_2["y"] - $date_1["y"]) * 12 + $date_2["m"] - $date_1["m"]);
	}
	public function getContractProducts()
	{
		$contracts = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->column("product_id");
		$str = "";
		foreach ($contracts as $contract) {
			if (empty($str)) {
				$str = $contract;
			} else {
				$str .= "," . $contract;
			}
		}
		return explode(",", $str) ?: [];
	}
	public function createContract($tplid = null, $hid = null, $uid = null)
	{
		$uid = !is_null($uid) ? $uid : request()->uid;
		$pdf_num = $this->createContractNum();
		if (is_null($hid) && is_null($tplid)) {
			$hid = 0;
			$contract_id = 27;
		} else {
			if (empty($hid)) {
				$hid = 0;
				$contract_id = $tplid;
			} else {
				$contract_id = $this->getTplId($hid);
			}
		}
		if (empty($contract_id)) {
			return false;
		}
		$res = [];
		$res["pdf_num"] = $pdf_num;
		$res["contract_id"] = $contract_id;
		$res["uid"] = $uid;
		$res["host_id"] = $hid;
		$res["status"] = 2;
		$res["pdf_address"] = "";
		$res["information"] = $_SERVER["HTTP_USER_AGENT"] ?? "";
		$res["ip"] = get_client_ip();
		$res["create_time"] = time();
		$res["remark"] = "";
		$id = \App\Support\ThinkDbBridge::name("contract_pdf")->insertGetId($res);
		return $id;
	}
}
