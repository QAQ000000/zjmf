<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\CertificationApplications;

/**
 * @title 前台实名认证资料提交
 * @description 接口说明
 */
class CertificationController extends CommonController
{
	private $getimage;
	private $type;
	public function initialize()
	{
		parent::initialize();
		$this->getimage = $this->request->host() . "/upload/home/certification/image/";
		$this->type = 1;
	}
	/**
	 * @title 认证首页(判断)
	 * @description 接口说明:认证首页（空：未认证，1已认证，2未通过，3待审核，4提交资料）验证此用户是否已认证（包括个人，企业）
	 * @return .certifi_message:认证信息，空，则未认证过;
	 * @return .auth_user_id:用户id
	 * @return .auth_rela_name:真实姓名
	 * @return .auth_card_type:认证方式1=大陆 0 =非大陆
	 * @return .auth_card_number:认证卡号
	 * @return .company_name:公司名称
	 * @return .company_organ_code:公司代码
	 * @return .img_one:正面照片
	 * @return .img_two:反面照片
	 * @return .img_three:公司执照
	 * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料0为认证
	 * @return .certifi_is_upload:是否上传图片1=上传2=不上传
	 * @return .cerify_id:阿里认证id
	 * @return .auth_fail:失败原因
	 * @return .create_time:创建时间
	 * @return .update_time:修改时间
	 * @return .certifi.type 认证类型certifi_company=企业认证，certifi_person=个人认证
	 * @author wyh
	 * @url /certifi
	 * @method GET
	 */
	public function certifi()
	{
		$uid = $this->request->uid;
		$data = ["type" => "certifi_company", "status" => 0, "certifi_person_status" => 0, "certifi_is_upload" => configuration("certifi_is_upload") ?? 1];
		$arr = [];
		$param = $this->request->param();
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "DESC")->find();
		if (isset($param["action"])) {
			$action = $param["action"];
			if ($action == "personal") {
				$data["type"] = "certifi_person";
			}
		} else {
			if (($log["type"] ?? null) == "1") {
				$data["type"] = "certifi_person";
				$action = "personal";
			} else {
				$action = "enterprises";
			}
		}
		if ($action) {
			$all_plugins = getPluginsList("certification", $action);
			if (empty($all_plugins[0])) {
				$arr[] = ["name" => "人工审核", "value" => "artificial", "custom_fields" => []];
			} else {
				foreach ($all_plugins as $all_plugin) {
					$arr[] = ["name" => $all_plugin["title"], "value" => $all_plugin["name"], "custom_fields" => $all_plugin["custom_fields"] ?: []];
				}
			}
		}
		$default = ($log["certifi_type"] ?? "") ?: ($arr[0]["value"] ?? "artificial");
		if (!isset($log["id"])) {
			$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"])) {
				$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
			}
		} else {
			$certifi = \App\Support\ThinkDbBridge::name($data["type"])->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"]) || $certifi["status"] == 2 && ($param["status"] ?? "") == "closed") {
				$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
				$certifi["type"] = "certifi_person";
			}
		}
		if (!isset($certifi["id"])) {
			$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
		}
		$certifi["auth_real_name"] = mb_substr($certifi["auth_real_name"], 0, 1) . "**";
		$certifi["auth_card_number"] = mb_substr($certifi["auth_card_number"], 0, 1) . str_repeat("*", strlen($certifi["auth_card_number"]) - 2) . mb_substr($certifi["auth_card_number"], strlen($certifi["auth_card_number"]) - 1, 1);
		$data = array_merge($data, $certifi);
		if (!isset($data["img_four"])) {
			$data["img_four"] = "";
		}
		if (!empty($data["img_one"])) {
			$data["img_one"] = $this->getimage . $data["img_one"];
		}
		if (!empty($data["img_two"])) {
			$data["img_two"] = $this->getimage . $data["img_two"];
		}
		if (!empty($data["img_three"])) {
			$data["img_three"] = $this->getimage . $data["img_three"];
		}
		if (!empty($data["img_four"])) {
			$data["img_four"] = $this->getimage . $data["img_four"];
		}
		unsuspendAfterCertify($uid);
		$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
	}
	public function personCertifiPost()
	{
		return (new CertificationApplications($this->request, $this->lang, $this->type))->personCertifiPost();
	}

	/**
	 * @title 企业认证资料提交
	 * @description 接口说明:企业认证资料提交接口
	 * @param .name:certifi_type type:string require:0 default:1 other: desc:选择类型
	 * @param .name:company_name type:string require:1 default:1 other: desc:企业名称
	 * @param .name:company_organ_code type:string require:1 default:1 other: desc:营业执照号码
	 * @param .name:real_name type:string require:1 default:1 other: desc:提交人姓名
	 * @param .name:card_type type:tinyint require:1 default:1 other: desc:card类型：1内地身份证(默认)；0港澳台身份证
	 * @param .name:idcard type:string require:1 default:1 other: desc:身份证号
	 * @param .name:idimage[] type:image require:1 default:1 other: desc:身份证正面、反面、公司营业执照（多文件上传）
	 * @author wyh
	 * @url /company_certifi_post
	 * @method POST
	 */
	public function companyCertifiPost()
	{
		return (new CertificationApplications($this->request, $this->lang, $this->type))->companyCertifiPost();
	}

	/**
	 * @title 个人认证转企业认证
	 * @description 接口说明:已认证时，个人认证转企业认证接口
	 * @param .name:company_name type:string require:1 default:1 other: desc:企业名称
	 * @param .name:company_organ_code type:string require:1 default:1 other: desc:营业执照号码
	 * @param .name:real_name type:string require:1 default:1 other: desc:提交人姓名
	 * @param .name:card_type type:tinyint require:1 default:1 other: desc:card类型：1内地身份证(默认)；0港澳台身份证
	 * @param .name:idcard type:string require:1 default:1 other: desc:身份证号
	 * @param .name:idimage[] type:image require:1 default:1 other: desc:身份证正面、反面、公司营业执照（多文件上传）
	 * @author wyh
	 * @url /person_to_company
	 * @method POST
	 */
	public function personToCompany()
	{
		$this->type = 3;
		$clientid = $this->request->uid;
		$res = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->where("status", 1)->find();
		if (!empty($res)) {
			$result = $this->companyCertifiPost();
			active_logs(sprintf($this->lang["Certification_home_companyCertifiPost"], $res["auth_real_name"]), $res["auth_user_id"]);
			active_logs(sprintf($this->lang["Certification_home_companyCertifiPost"], $res["auth_real_name"]), $res["auth_user_id"], "", 2);
			return $result;
		} else {
			return json(["status" => 400, "msg" => lang("CFCATION_PERSONAL_AUTH_NOT_PASS")]);
		}
	}
	/**
	 * @title 查询认证是否完成
	 * @description 接口说明:查询认证是否完成
	 * @return status:400失败，200成功
	 * @author wyh
	 * @url /certifi_ping
	 * @method get
	 */
	public function ping()
	{
		$uid = $this->request->uid;
		$param = $this->request->param();
		$type = $param["type"] ?? "";
		$data = [];
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "DESC")->find();
		if (!isset($log["id"])) {
			return json(["status" => 400, "msg" => lang("FAIL MESSAGE"), "certifi_message" => ["status" => 0]]);
		}
		$table = "certifi_company";
		if ($log["type"] == "1") {
			$table = "certifi_person";
		}
		$certifi = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
		if (empty($certifi["certify_id"])) {
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		$data = array_merge($data, $certifi);
		if (($data["status"] == 1 || $data["status"] == 2) && $log["certifi_type"] != "Ali" && $log["certifi_type"] != "Idcsmartali") {
			if ($data["status"] == 1) {
				$status = $table === "certifi_company" ? 3 : 1;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "auth_fail" => "", "update_time" => time()]);
				if ($status == 1 && configuration("certifi_realname") == 1) {
					$cl = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->find();
					\App\Support\ThinkDbBridge::name("clients")->where("id", $cl["uid"])->update(["username" => $cl["certifi_name"]]);
				}
				unsuspendAfterCertify($uid);
			}
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		if (($data["status"] == 4 || $data["status"] == 2) && $data["auth_card_type"] == 1) {
			try {
				$res = zjmfhook($type, "certification", ["certify_id" => $certifi["certify_id"]], "getStatus");
			} catch (\Exception $e) {
				return json(["status" => 400, "msg" => $e->getMessage()]);
			}
			if ($res["status"] == 1) {
				$status = $table === "certifi_company" ? 3 : 1;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "auth_fail" => "", "update_time" => time()]);
				if ($status == 1 && configuration("certifi_realname") == 1) {
					$cl = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->find();
					\App\Support\ThinkDbBridge::name("clients")->where("id", $cl["uid"])->update(["username" => $cl["certifi_name"]]);
				}
				unsuspendAfterCertify($uid);
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} elseif ($res["status"] == 2) {
				$status = 2;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status, "error" => $res["msg"]]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "update_time" => time(), "auth_fail" => $res["msg"]]);
			}
		}
		return json(["status" => 400, "msg" => lang("CFCATION_PERSONAL_AUTH_NOT_PASS")]);
	}

}
