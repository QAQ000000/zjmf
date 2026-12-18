<?php

namespace App\Http\Controllers\Admin;

use App\Support\ThinkDbBridge;

/**
 * @title 货币配置
 * @description 接口说明：汇率接口用哪个?:https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml
 */
class CurrencyController extends AdminBaseController
{
	private const FORMATS = [1, 2, 3, 4, "1", "2", "3", "4", "1234.56", "1,234.56", "1.234,56", "1,234"];

	private $getUrlMethod = "json";
	private $validate;
	public function initialize()
	{
		parent::initialize();
		$this->lang = get_system_langs();
		$this->validate = new \app\admin\validate\CurrencyValidate();
	}
	/**
	 * @title 货币配置首页Currencies
	 * @description 接口说明:货币配置首页
	 * @author wyh
	 * @url /admin/currency/currency_list
	 * @method GET
	 * @param .name:page type:int require:0 default:1 other: desc:第几页
	 * @param .name:limit type:int require:0 default:1 other: desc:每页几条
	 * @return .total:总数
	 * @return .totalPage:总页数
	 * @return .currencies:货币信息
	 * @return .currencies.code:
	 * @return .currencies.prefix:
	 * @return .currencies.suffix:
	 * @return .currencies.format:
	 * @return .currencies.rate:
	 * @return .currencies.default:默认为1，，否则为0
	 */
	public function currencyList()
	{
		$data = $this->request->param();
		$order = isset($data["order"][0]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"][0]) ? trim($data["sort"]) : "DESC";
		$page = isset($data["page"]) && !empty($data["page"]) ? intval($data["page"]) : config("page");
		$limit = isset($data["page"]) && !empty($data["limit"]) ? intval($data["limit"]) : config("limit");
		$total = \App\Support\ThinkDbBridge::name("product_config_groups")->count("id");
		$totalPage = ceil($total / $limit);
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->order($order, $sort)->limit($limit * ($page - 1), $limit)->select();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "totalPage" => $totalPage, "currencies" => $currencies]);
	}
	/**
	 * @title 添加货币种类
	 * @description 接口说明:添加货币种类
	 * @author wyh
	 * @url /admin/currency/add_currency
	 * @method POST
	 * @param .name:code type:string require:1 default:1 other: desc:币种
	 * @param .name:prefix type:string require:1 default:1 other: desc:
	 * @param .name:suffix type:string require:1 default:1 other: desc:
	 * @param .name:format type:string require:0 default:1 other: desc:货币格式(下拉框)：1：1234.56；2：1,234.56 ;3:1.234,56; 4:1,234
	 * @param .name:rate type:float require:1 default:1 other: desc:税率
	 */
	public function addCurrency()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			$param = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $param);
			$param += ["format" => "1"];
			if (!in_array($param["format"], self::FORMATS, true)) {
				return jsonrule(["status" => 400, "msg" => lang("CURRENCY_FORMAT_IN")]);
			}
			$currency = ["code" => $param["code"] ?? "", "prefix" => $param["prefix"] ?? "", "suffix" => $param["suffix"] ?? "", "format" => $param["format"], "rate" => $param["rate"] ?? ""];
			if (!$this->validate->scene("add_currency")->check($currency)) {
				return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
			}
			$exist = \App\Support\ThinkDbBridge::name("currencies")->where("code", $param["code"])->find();
			if ($exist) {
				return jsonrule(["status" => 400, "msg" => lang("CURRENCY_EXIST")]);
			}
			$cid = \App\Support\ThinkDbBridge::name("currencies")->insertGetId($currency);
			if (!$cid) {
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
			active_log(sprintf($this->lang["Currency_admin_addCurrency"], $cid));
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 编辑货币种类页面
	 * @description 接口说明:编辑货币种类页面
	 * @author wyh
	 * @url /admin/currency/edit_currency/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:货币ID
	 * @return .currency:货币信息
	 * @return .currency.code:
	 * @return .currency.prefix:
	 * @return .currency.suffix:
	 * @return .currency.format:货币格式(下拉框)：1：1234.56；2：1,234.56 ;3:1.234,56; 4:1,234
	 * @return .currency.rate:
	 * @return .currency.default:默认为1，，否则为0
	 */
	public function editCurrency()
	{
		$id = $this->request->param("id");
		$currency = \App\Support\ThinkDbBridge::name("currencies")->where("id", intval($id))->find();
		if ($currency) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "currency" => $currency]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
	/**
	 * @title 编辑货币种类页面提交
	 * @description 接口说明:编辑货币种类页面提交
	 * @author wyh
	 * @url /admin/currency/edit_currency_post
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:币种ID
	 * @param .name:code type:string require:1 default:1 other: desc:币种
	 * @param .name:prefix type:string require:1 default:1 other: desc:
	 * @param .name:suffix type:string require:1 default:1 other: desc:
	 * @param .name:format type:string require:0 default:原值 other: desc: 货币格式(下拉框)：1：1234.56；2：1,234.56 ;3:1.234,56; 4:1,234
	 * @param .name:rate type:number require:1 default:1 other: desc:税率
	 * @param .name:updatepricing type:string require:0 default:1 other: desc:是否更新价格信息：是(on) , 否(不传此值)
	 */
	public function editCurrencyPost()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			$id = isset($param["id"]) && !empty($param["id"]) ? intval($param["id"]) : "";
			if (!$id) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$param = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $param);
			try {
				return ThinkDbBridge::transaction(function () use ($id, $param) {
					$current = ThinkDbBridge::name("currencies")->where("id", $id)->lock()->find();
					if (!$current) {
						return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
					}
					$fields = ["code" => "货币代码", "prefix" => "前缀", "suffix" => "后缀", "format" => "格式", "rate" => "汇率"];
					$currency = array_intersect_key($param + $current, $fields);
					if ($currency["format"] !== $current["format"] && !in_array($currency["format"], self::FORMATS, true)) {
						return jsonrule(["status" => 400, "msg" => lang("CURRENCY_FORMAT_IN")]);
					}
					if (!$this->validate->scene("add_currency")->check($currency)) {
						return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
					}
					if (ThinkDbBridge::name("currencies")->where("id", "<>", $id)->where("code", $currency["code"])->exists()) {
						return jsonrule(["status" => 400, "msg" => lang("CURRENCY_EXIST")]);
					}
					$dev = "";
					foreach ($fields as $field => $label) {
						if ($current[$field] != $currency[$field]) {
							$dev .= $label . "由“" . $current[$field] . "”改为“" . $currency[$field] . "”，";
						}
					}
					ThinkDbBridge::name("currencies")->where("id", $id)->update($currency);
					if (($param["updatepricing"] ?? "") === "on" && !$this->currencyUpdatePricing($id)) {
						throw new \DomainException(lang("UPDATE_PRICE_FAIL"));
					}
					active_log(sprintf($this->lang["Currency_admin_updateCurrency"], $id, $dev ?: "没有任何修改"));
					return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
				});
			} catch (\DomainException $e) {
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			} catch (\Throwable $e) {
				report($e);
				return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 删除货币种类
	 * @description 接口说明:删除货币种类
	 * @author wyh
	 * @url /admin/currency/delete_currency/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:币种ID
	 */
	public function deleteCurrency()
	{
		$id = $this->request->param("id");
		$currency = \App\Support\ThinkDbBridge::name("currencies")->where("id", intval($id))->find();
		$client_exist = \App\Support\ThinkDbBridge::name("clients")->where("currency", intval($id))->find();
		if ($currency["default"] == 1) {
			return jsonrule(["status" => 400, "msg" => lang("DEFAULT_CURRENCY_NOT_DELETE")]);
		} else {
			if ($client_exist > 0) {
				return jsonrule(["status" => 400, "msg" => lang("存在用户使用此货币，不可删除")]);
			} else {
				\App\Support\ThinkDbBridge::startTrans();
				try {
					\App\Support\ThinkDbBridge::name("currencies")->where("id", $id)->delete();
					\App\Support\ThinkDbBridge::name("pricing")->where("currency", $id)->delete();
					\App\Support\ThinkDbBridge::commit();
					active_log(sprintf($this->lang["Currency_admin_deleteCurrency"], $id));
				} catch (\Exception $e) {
					\App\Support\ThinkDbBridge::rollback();
					return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
				}
				return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
			}
		}
	}
	/**
	 * @title 更新汇率
	 * @description 接口说明:更新汇率
	 * @author wyh
	 * @url /admin/currency/update_rate
	 * @method GET
	 */
	public function updateRate()
	{
		active_log($this->lang["Currency_admin_updateRate"]);
		$method = $this->getUrlMethod;
		$exchangerate = $this->getRate($method);
		if (empty($exchangerate)) {
			return jsonrule(["status" => 400, "msg" => lang("GET_RATE_FAIL")]);
		}
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("code,rate")->select();
		$basecurrecy = \App\Support\ThinkDbBridge::name("currencies")->field("code")->where("default", 1)->find();
		if (!array_key_exists($basecurrecy["code"], $exchangerate)) {
			return jsonrule(["status" => 400, "msg" => lang("BASE_CURRENCY_ERROR")]);
		}
		$msg = [];
		$msg["status"] = 200;
		foreach ($currencies as $key => $currency) {
			$code = $currency["code"];
			if (!array_key_exists($code, $exchangerate)) {
				$result = ["status" => 400, "msg" => lang("UPDATE_CURRENCY_RATE") . $code . lang("UPDATE_CURRENCY_RATE_FAIL")];
				array_push($msg, $result);
			} else {
				$baserate = $exchangerate[$basecurrecy["code"]];
				$rate = $exchangerate[$code];
				$updaterate = $rate / $baserate;
				$updatedata["rate"] = $updaterate;
				\App\Support\ThinkDbBridge::name("currencies")->where("code", $code)->update($updatedata);
				$result = ["msg" => lang("UPDATE_CURRENCY_RATE") . $code . lang("UPDATE_CURRENCY_RATE_SUCCESS")];
				$msg["data"][] = $result;
			}
		}
		return jsonrule($msg);
	}
	private function getRate($method)
	{
		$rawFeed = getCurlRequest(config("app.getRateUrl." . $method));
		if ($method == "xml") {
			$rawFeed = explode("\n", $rawFeed);
			$exchangeRates = [];
			$exchangeRates["EUR"] = 1;
			foreach ($rawFeed as $line) {
				$line = trim($line);
				$matchString = "currency='";
				$pos1 = strpos($line, $matchString);
				if ($pos1) {
					$currencySymbol = substr($line, $pos1 + strlen($matchString), 3);
					$matchString = "rate='";
					$pos2 = strpos($line, $matchString);
					$rateString = substr($line, $pos2 + strlen($matchString));
					$pos3 = strpos($rateString, "'");
					$rate = substr($rateString, 0, $pos3);
					$exchangeRates[$currencySymbol] = $rate;
				}
			}
			return $exchangeRates;
		}
		if ($method == "json") {
			// 汇率接口不可达时 json_decode 返回 null，直接访问 ->rates 会致命错误
			$decoded = json_decode((string) $rawFeed);
			$exchangeRates = ($decoded && isset($decoded->rates)) ? (array) $decoded->rates : [];
			return $exchangeRates;
		}
		exit;
	}
	/**
	 * @title 选择默认货币(可能不需要)
	 * @description 接口说明:选择默认货币
	 * @author wyh
	 * @url /admin/currency/default_currency/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:货币ID
	 */
	public function defaultCurrency()
	{
		$id = $this->request->param("id");
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->update(["default" => 0]);
			\App\Support\ThinkDbBridge::name("currencies")->where("id", intval($id))->update(["default" => 1]);
			\App\Support\ThinkDbBridge::commit();
			(new \App\Services\Logic\Product())->deleteListCache();
			active_log(sprintf($this->lang["Currency_admin_default"], $id));
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 更新价格
	 * @description 更新价格,所有涉及到价格的都要按当前汇率进行价格更新!
	 * @author wyh
	 * @url /admin/currency/update_price
	 * @method GET
	 */
	public function updatePrice()
	{
		$result = $this->currencyUpdatePricing();
		active_log($this->lang["Currency_admin_updatePrice"]);
		if ($result) {
			return jsonrule(["status" => 200, "msg" => lang("UPDATE_PRICE_SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("UPDATE_PRICE_FAIL")]);
		}
	}
	private function currencyUpdatePricing(?int $editedId = null)
	{
		$defaultid = (int) ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
		if (!$defaultid) {
			return false;
		}
		ThinkDbBridge::startTrans();
		try {
			// 始终以默认币种为基准，避免重复保存时对已换算的价格再次乘汇率。
			$targets = ThinkDbBridge::name("currencies")->field("id,rate")->where("id", "<>", $defaultid);
			if ($editedId !== null && $editedId !== $defaultid) {
				$targets->where("id", $editedId);
			}
			$currencies = $targets->select();
			$defaultpricings = ThinkDbBridge::name("pricing")->where("currency", $defaultid)->select();
			foreach ($defaultpricings as $defaultpricing) {
				$type = $defaultpricing["type"];
				$relid = $defaultpricing["relid"];
				unset($defaultpricing["id"]);
				unset($defaultpricing["type"]);
				unset($defaultpricing["currency"]);
				unset($defaultpricing["relid"]);
				foreach ($currencies as $currency) {
					$currencyid = $currency["id"];
					$rate = $currency["rate"];
					$fun = function ($price) use($rate) {
						if ($price == "-1.00") {
							return $price;
						}
						return round($price * $rate, 2);
					};
					$newpricing = array_map($fun, $defaultpricing);
					$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", $type)->where("relid", $relid)->where("currency", $currencyid)->find();
					if (!empty($pricing)) {
						\App\Support\ThinkDbBridge::name("pricing")->where("type", $type)->where("relid", $relid)->where("currency", $currencyid)->update($newpricing);
					}
				}
			}
			ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			ThinkDbBridge::rollback();
			report($e);
			return false;
		}
		return true;
	}
}
