<?php

function checkCertify($uid)
{
	$personcertify = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->where("status", 1)->find();
	$companycertify = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $uid)->where("status", 1)->find();
	if (!empty($personcertify) || !empty($companycertify)) {
		return true;
	} else {
		return false;
	}
}

/**
 * 检查实名认证身份证号是否被其他用户使用
 * @param $idcard:身份证号
 * @param $clientid:客户ID
 * @return array
 */
function checkOtherUsed($idcard, $clientid)
{
	$re = [];
	$personalUsed = \App\Support\ThinkDbBridge::name("certifi_person")->whereRaw("auth_user_id !=:userid", ["userid" => $clientid])->whereRaw("auth_card_number =:idcard", ["idcard" => $idcard])->find();
	$companyUsed = \App\Support\ThinkDbBridge::name("certifi_company")->whereRaw("auth_user_id !=:userid", ["userid" => $clientid])->whereRaw("auth_card_number =:idcard", ["idcard" => $idcard])->find();
	if (!empty($personalUsed) || !empty($companyUsed)) {
		$re["status"] = 1001;
		return $re;
	}
	$re["status"] = 1000;
	return $re;
}

/**
 * 时间 2020/5/15 17:42
 * @title certifi实名认证修改状态
 * @desc 实名认证修改状态
 * @param int $uid - 用户uid require
 * @param int $type - 类型 1=个人 2=企业 3=个人转企业 require
 * @param int $status - 状态1=未通过 2=通过
 * @return  string $token - 用户凭证
 * @author liyongjun
 * @version v1
 */
function update_certifi_log_status($uid, $type, $status)
{
	$log = \App\Support\ThinkDbBridge::name("certifi_log")->where([["uid", "=", $uid], ["type", "=", $type]])->order("id", "DESC")->find();
	if (isset($log["id"])) {
		\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->data(["status" => $status])->find();
	}
}

function getClientCeritfi($uid)
{
	$certifiPerson = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->where("status", 1)->find();
	$status = lang("USER_UNCERTIFI");
	if ($certifiPerson) {
		$status = lang("USER_CERTIFI_PERSON");
	}
	$certifiCompany = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $uid)->where("status", 1)->find();
	if ($certifiCompany) {
		$status = lang("USER_CERTIFI_COMPANY");
	}
	return $status;
}

function getCertificationCustomFields($cname, $module = "certification")
{
	$cname = cmf_parse_name($cname, 1);
	$class = cmf_get_plugin_class_shd($cname, $module);
	if (!method_exists($class, "collectionInfo")) {
		return [];
	}
	$customfields = (new $class())->collectionInfo();
	if (!is_array($customfields)) {
		return [];
	}
	$customfields_filter = [];
	foreach ($customfields as $key => $customfield) {
		$customfield["field"] = $key;
		$customfields_filter[] = $customfield;
	}
	return $customfields_filter;
}

function updatePersonalCertifiStatus($data)
{
	$param = ["status" => $data["status"] ?: 4, "auth_fail" => $data["auth_fail"] ?: "", "certify_id" => $data["certify_id"] ?: ""];
	$uid = request()->uid;
	\App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->order("id", "desc")->update($param);
	\App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "desc")->limit(1)->update(["status" => $data["status"] ?: 4, "error" => $data["auth_fail"] ?: "", "notes" => $data["notes"] ?: ""]);
	return true;
}

function updateCompanyCertifiStatus($data)
{
	$param = ["status" => $data["status"] ?: 2, "auth_fail" => $data["auth_fail"] ?: "", "certify_id" => $data["certify_id"] ?: ""];
	$uid = request()->uid;
	\App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $uid)->order("id", "desc")->update($param);
	\App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "desc")->limit(1)->update(["status" => $data["status"] ?: 4, "error" => $data["auth_fail"] ?: "", "notes" => $data["notes"] ?: ""]);
	return true;
}

function certifiBusinessBtn()
{
	$certifi_business_open = configuration("certifi_business_open");
	$certifi_business_btn = 0;
	if ($certifi_business_open) {
		$certifi_business_btn = 1;
	}
	updateconfiguration("certifi_business_btn", $certifi_business_btn);
}
