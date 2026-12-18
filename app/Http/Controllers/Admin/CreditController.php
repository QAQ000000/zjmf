<?php

namespace App\Http\Controllers\Admin;

use App\Support\ThinkDbBridge;

/**
 * @title 后台 用户余额管理
 */
class CreditController extends GetUserController
{
	/**
	 * @title 用户余额列表
	 * @description 接口说明:
	 * @author 上官刀
	 * @url /admin/credit
	 * @method get
	 * @param .name:uid type:int require:0  other: desc:
	 * @param .name:page type:int require:0  other: desc:起始页
	 * @param .name:size type:int require:0  other: desc:长度
	 * @return .username:用户名
	 * @throws
	 */
	public function index()
	{
		$data = $this->request->param();
		$order = isset($data["order"][0]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"][0]) ? trim($data["sort"]) : "DESC";
		$uid = (int) input("uid/d");
		if (!$this->mayAccessClientId($uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$page = input("page/d") ?? config("page");
		$page_size = input("size/d") ?? config("limit");
		$en = ["Credit Applied to Invoice", "Credit Applied to Renew Invoice", "Add Funds Invoice", "Credit Removed from Invoice", "Credit from Refund of Invoice", "Upgrade/Downgrade Credit", "Recharge", "Promotion program activity reward", "Credit Applied Invoice"];
		$cn = ["应用余额至账单", "应用余额至续费账单", "用户充值", "从账单移除余额", "账单退款至余额", "增/减余额", "充值至余额", "推介计划活动奖励", "合并账单"];
		$res = \App\Support\ThinkDbBridge::name("credit")->where("uid", $uid)->order($order, $sort)->limit($page_size)->page($page)->select()->toArray();
		$count = db("credit")->where("uid", $uid)->count();
		$user = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("username,credit,b.prefix,b.suffix")->leftJoin("currencies b", "a.currency = b.id")->where("a.id", $uid)->find();
		foreach ($res as $key => &$val) {
                unset($val["operation_type"], $val["invoice_id"]);
			$val["detailed"] = $val["balance"];
			if (strpos($val["description"], "Invoice") && preg_match('/\d+/', $val["description"], $arr) === 1) {
				$relid = $arr[0];
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/bill-detail?id=" . $relid . "&uid=" . $uid . "\"><span class=\"el-link--inner\">" . $relid . "</span></a>";
				$value = str_replace($relid, $url, $val["description"]);
				$value = str_replace($en, $cn, $value);
				$val["description"] = $value;
			} else {
				$val["description"] = str_replace($en, $cn, $val["description"]);
			}
		}
		return jsonrule(["data" => $res, "count" => $count, "user" => $user, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 创建余额
	 * @description 接口说明:
	 * @author 上官刀
	 * @url /admin/credit
	 * @method post
	 * @param .name:uid type:int require:0  other: desc:
	 * @param .name:amount type:int require:0  other: desc: 金额
	 * @param .name:description type:int require:0  other: desc:描述
	 * @throws
	 */
	public function save()
	{
		$uid = input("uid/d");
		$value = input("amount");
		$amount = is_numeric($value) ? round((float) $value, 2) : 0;
		if ($uid <= 0 || !is_finite($amount) || $amount <= 0) {
			return jsonrule(["status" => 400, "msg" => "请选择客户并输入正数金额"]);
		}
		$description = input("description", "", "trim");
		$flag = true;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			if (!$this->mayAccessClientId($uid, lock: true)) {
				ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
			}
			if (db("clients")->where("id", $uid)->setInc("credit", $amount) !== 1) {
				throw new \RuntimeException("客户余额更新失败");
			}
			credit_log(["uid" => $uid, "amount" => $amount, "desc" => $description ?: "添加余额"]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			$flag = false;
			\App\Support\ThinkDbBridge::rollback();
		}
		if ($flag) {
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
	}
	/**
	 * @title 余额详情
	 * @description 接口说明:
	 * @author 上官刀
	 * @url /admin/credit/:id
	 * @method get
	 * @param .name:id type:int require:0  other: desc:余额id
	 * @throws
	 */
	public function read($id)
	{
		$res = db("credit")->where("id", intval($id))->find();
		if ($res && !$this->mayAccessClientId((int) $res["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
        if ($res) {
            unset($res["operation_type"], $res["invoice_id"]);
        }
		return jsonrule(["data" => $res, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 更新余额
	 * @description 接口说明:
	 * @author 上官刀
	 * @url /admin/credit/:id
	 * @method put
	 * @param .name:id type:int require:0  other: desc:余额id
	 * @param .name:description type:int require:0  other: desc:余额id
	 * @throws
	 */
	public function update($id)
	{
		$description = input("description", "", "htmlspecialchars");
		if (!is_string($description)) {
			return jsonrule(["status" => 400, "msg" => lang("FORMAT_ERROR")]);
		}
		$res = $this->changeCreditRecord((int) $id, $description);
		if ($res === null) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if ($res) {
			return jsonrule(["data" => $res, "status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		}
		if (!db("credit")->where("id", (int) $id)->find()) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		return jsonrule(["data" => 0, "status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
	/**
	 * @title 减少余额
	 * @description 接口说明:
	 * @author wyh
	 * @url /admin/credit/reduce
	 * @method post
	 * @param .name:uid type:int require:0  other: desc:客户ID
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @throws
	 */
	public function reduce()
	{
		$uid = input("uid/d");
		$value = input("amount");
		$amount = is_numeric($value) ? round((float) $value, 2) : 0;
		if ($uid <= 0 || !is_finite($amount) || $amount <= 0) {
			return jsonrule(["status" => 400, "msg" => "请选择客户并输入正数金额"]);
		}
		$description = input("description", "", "trim");
		\App\Support\ThinkDbBridge::startTrans();
		try {
			if (!$this->mayAccessClientId($uid, lock: true)) {
				ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
			}
			if (db("clients")->where("id", $uid)->setDec("credit", $amount) !== 1) {
				throw new \RuntimeException("客户余额更新失败");
			}
			credit_log(["uid" => $uid, "amount" => -$amount, "desc" => $description ?: "减少余额"]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
	}
	/**
	 * @title 删除余额
	 * @description 接口说明:
	 * @author 上官刀
	 * @url /admin/credit/:id
	 * @method delete
	 * @param .name:id type:int require:0  other: desc:余额id
	 * @throws
	 */
	public function delete($id)
	{
		$res = $this->changeCreditRecord((int) $id, null);
		if ($res === null) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if ($res) {
			return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
	}

	private function changeCreditRecord(int $id, ?string $description): ?int
	{
		return ThinkDbBridge::transaction(function () use ($id, $description): ?int {
			$query = ThinkDbBridge::name("credit")->where("id", $id);
			$uid = (clone $query)->lock()->value("uid");
			if ($uid === null) {
				return 0;
			}
			if (!$this->mayAccessClientId((int) $uid, lock: true)) {
				return null;
			}
			$query->where("uid", $uid);
			return $description === null ? $query->delete() : $query->update(["description" => $description]);
		});
	}
}
