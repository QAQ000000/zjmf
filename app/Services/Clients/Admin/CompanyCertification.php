<?php

namespace App\Services\Clients\Admin;

use App\Http\Requests\Admin\ClientCertificationRequest;
use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class CompanyCertification
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 客户企业实名认证详情
     * @description 接口说明:客户企业实名认证详情
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @return .uid:用户id
     * @return .name:用户名
     * @return .card_type:身份证类型：1大陆，0非大陆
     * @return .idcard:身份证号码
     * @return .company_name:企业名称
     * @return .company_organ_code:营业执照号码
     * @return .status:认证状态:（空：未认证，1已认证，2未通过，3待审核，4提交资料）
     * @return .img_one:身份证正面地址
     * @return .img_two:身份证反面地址
     * @return .img_three:公司营业执照地址
     * @return .auth_fail:认证失败原因
     * @return .certify_id:认证ID
     * @return .create_time:
     * @return .update_time:
     * @author wyh
     * @url /admin/certifi_company_detail/:client_id
     * @method GET
     */
    public function certifiCompanyDetail(Request $request)
    {
        $params = AdminRequestInput::all($request);
        if (!($this->context->callbacks["check1"])($params["client_id"])) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $company = \App\Support\ThinkDbBridge::name("certifi_company")->field("auth_user_id,auth_real_name,auth_card_type,auth_card_number,
            company_name,company_organ_code,
            status,img_one,img_two,img_three,auth_fail,certify_id,create_time,update_time")->where("auth_user_id", intval($params["client_id"]))->find();
        // 该客户未提交企业认证时 find() 返回 null，PHP 8 下 array_map(null) 会致命错误
        if (empty($company)) {
            return jsonrule(["status" => 400, "msg" => "该客户暂无企业认证信息"]);
        }
        $company = array_map(function ($v) {
            return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
        }, $company);
        $companyFilter["uid"] = $company["auth_user_id"];
        $companyFilter["name"] = $company["auth_real_name"];
        $companyFilter["card_type"] = $company["auth_card_type"];
        $companyFilter["idcard"] = $company["auth_card_number"];
        $companyFilter["company_name"] = $company["company_name"];
        $companyFilter["company_organ_code"] = $company["company_organ_code"];
        $companyFilter["status"] = $company["status"];
        $companyFilter["img_one"] = $company["img_one"] ? $this->context->getImage . $company["img_one"] : "";
        $companyFilter["img_two"] = $company["img_two"] ? $this->context->getImage . $company["img_two"] : "";
        $companyFilter["img_three"] = $company["img_three"] ? $this->context->getImage . $company["img_three"] : "";
        $companyFilter["auth_fail"] = $company["auth_fail"];
        $companyFilter["create_time"] = $company["create_time"];
        $companyFilter["update_time"] = $company["update_time"];
        $description = "查看客户企业实名认证详情 -  User ID:" . $params["client_id"] . " - 成功";
        active_log($description, $params["client_id"]);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $companyFilter, "card_type" => $this->context->cardType]);
    }

    /**
     * @title 客户企业实名认证修改
     * @description 接口说明:客户企业实名认证修改
     * @param .name:company_name type:string require:1 default:1 other: desc:企业名称
     * @param .name:company_organ_code type:string require:1 default:1 other: desc:营业执照号码
     * @param .name:real_name type:string require:1 default:1 other: desc:提交人姓名
     * @param .name:card_type type:tinyint require:1 default:1 other: desc:card类型：1内地身份证(默认)；0港澳台身份证
     * @param .name:idcard type:string require:1 default:1 other: desc:身份证号
     * @param .name:idimage[] type:image require:1 default:1 other: desc:身份证正面、反面、公司营业执照（多文件上传）
     * @author wyh
     * @url /admin/certifi_company_modify
     * @method POST
     */
    public function certifiCompanyModify(ClientCertificationRequest $request)
    {
        if ($request->isMethod("POST")) {
            $re = [];
            $data = $request->validationData();
            $clientid = $data["client_id"];
            $idcard = $data["idcard"];
            if (!is_string($idcard)) {
                return jsonrule(["status" => 406, "msg" => $request->validationError()]);
            }
            $result = checkOtherUsed($idcard, $clientid);
            if ($result["status"] == 1001) {
                return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
            }
            $certifi["auth_user_id"] = $clientid;
            if (!($this->context->callbacks["check1"])($clientid)) {
                return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
            }
            $cardtype = $data["card_type"] ?? 1;
            if (!is_scalar($cardtype) || ($cardtype != 0 && $cardtype != 1)) {
                return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_TYPE_INVALID")]);
            }
            if (($error = $request->validationError()) !== null) {
                return jsonrule(["status" => 406, "msg" => $error]);
            }
            if ($cardtype == 0 && !preg_match("/^((\\s?[A-Za-z])|([A-Za-z]{2}))\\d{6}(\\([0−9aA]\\)|[0-9aA])\$/", $idcard) && !preg_match("/^[a-zA-Z][0-9]{9}\$/", $idcard) && !preg_match("/^[1|5|7][0-9]{6}\\([0-9Aa]\\)/", $idcard)) {
                return jsonrule(["status" => 406, "msg" => lang("CERTIFI_CARD_INVALID")]);
            }
            $data = $request->validated();
            $certifi["company_name"] = $data["company_name"];
            $certifi["company_organ_code"] = $data["company_organ_code"];
            $certifi["auth_real_name"] = $data["real_name"];
            $certifi["auth_card_number"] = $data["idcard"];
            $certifi["auth_card_type"] = $data["card_type"];
            $files = $request->file("idimage", []);
            $files = is_array($files) ? $files : [];
            if (empty($files[0])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_FRONT");
                return jsonrule($re);
            }
            if (empty($files[1])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_BACK");
                return jsonrule($re);
            }
            if (empty($files[2])) {
                $re["status"] = 400;
                $re["msg"] = lang("LICENSE_SCAN");
                return $re;
            }
            $upload = new \app\common\logic\Upload();
            $result = $upload->uploadMultiHandle($files);
            if ($result["status"] == 200) {
                $addresses = explode(",", $result["savename"]);
                $certifi["img_one"] = $addresses[0];
                $certifi["img_two"] = $addresses[1];
                $certifi["img_three"] = $addresses[2];
            } else {
                return jsonrule($result);
            }
            $certifi["status"] = 3;
            $checkuser = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
            if (!empty($checkuser)) {
                $imgone = $checkuser["img_one"];
                $imgtwo = $checkuser["img_two"];
                $imgthree = $checkuser["img_three"];
                if ($imgone) {
                    unlink($this->context->getImage . $imgone);
                }
                if ($imgtwo) {
                    unlink($this->context->getImage . $imgtwo);
                }
                if ($imgthree) {
                    unlink($this->context->getImage . $imgthree);
                }
                $certifi["update_time"] = time();
                $res = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->update($certifi);
            } else {
                $certifi["create_time"] = time();
                $res = \App\Support\ThinkDbBridge::name("certifi_company")->insertGetId($certifi);
            }
            if ($res) {
                $description = "客户企业实名认证修改成功 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - 成功";
                active_log($description, $clientid);
                $re["status"] = 200;
                $re["msg"] = lang("UPLOAD SUCCESS");
                return jsonrule($re);
            } else {
                $description = "客户企业实名认证修改成功 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - 错误:" . lang("UPLOAD FAIL");
                active_log($description, $clientid);
                $re["status"] = 400;
                $re["msg"] = lang("UPLOAD FAIL");
                return jsonrule($re);
            }
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }
}
