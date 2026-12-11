<?php

namespace App\Services\Clients\Admin;

use App\Http\Requests\Admin\ClientCertificationRequest;
use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class PersonalCertification
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 客户个人实名认证详情
     * @description 接口说明:客户个人实名认证详情
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @return .uid:用户id
     * @return .name:用户名
     * @return .card_type:身份证类型：1大陆，0非大陆
     * @return .idcard:身份证号码
     * @return .status:认证状态(1已认证，2未通过，3待审核，4提交资料）
     * @return .img_one:身份证正面地址
     * @return .img_two:身份证反面地址
     * @return .img_three:执照照片
     * @return .auth_fail:认证失败原因
     * @return .certify_id:认证ID
     * @return .create_time:认证时间
     * @return .company_name:企业名称
     * @return .company_organ_code:企业代码
     * @return .update_time:
     * @return .type:认证类型1=个人2=企业
     * @author wyh
     * @url /admin/certifi_person_detail/:client_id
     * @method GET
     */
    public function certifiPersonDetail(Request $request)
    {
        $data = ["status" => 0];
        $params = AdminRequestInput::all($request);
        $log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", intval($params["client_id"]))->order("id", "DESC")->find();
        if (!isset($log["id"])) {
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $data, "card_type" => $this->context->cardType]);
        }
        if (!($this->context->callbacks["check1"])($params["client_id"])) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $type = 1;
        $table = "certifi_person";
        $companyStatus = null;
        if ($log["type"] > 1) {
            $type = 2;
            $table = "certifi_company";
            $companyStatus = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", intval($params["client_id"]))->value("status");
            if ($companyStatus == 2) {
                $type = 1;
                $table = "certifi_person";
            }
        }
        $detail = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", intval($params["client_id"]))->find();
        if ($detail === null) {
            if ($companyStatus == 2) {
                $data = ["status" => 2, "type" => 2];
            }
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $data, "card_type" => $this->context->cardType]);
        }
        $person = array_map(function ($v) {
            return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
        }, $detail);
        $data["uid"] = $person["auth_user_id"];
        $data["name"] = $person["auth_real_name"];
        $data["card_type"] = $person["auth_card_type"];
        $data["idcard"] = $person["auth_card_number"];
        $data["company_name"] = $person["company_name"] ?? "";
        $data["company_organ_code"] = $person["company_organ_code"] ?? "";
        $data["status"] = $person["status"];
        $data["auth_fail"] = $person["auth_fail"];
        $data["certify_id"] = $person["certify_id"];
        $data["create_time"] = $person["create_time"];
        $data["update_time"] = $person["update_time"];
        $data["img_one"] = $person["img_one"] ? $this->context->getImage . $person["img_one"] : "";
        $data["img_two"] = $person["img_two"] ? $this->context->getImage . $person["img_two"] : "";
        $data["img_three"] = $person["img_three"] ? $this->context->getImage . $person["img_three"] : "";
        $data["type"] = $type;
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $data, "card_type" => $this->context->cardType]);
    }

    /**
     * @title 客户个人实名认证修改
     * @description 接口说明:客户个人实名认证修改
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @param .name:real_name type:int require:1 default:1 other: desc:真实姓名
     * @param .name:card_type type:int require:1 default:1 other: desc:卡类型：0非大陆，1大陆(默认)
     * @param .name:idcard type:int require:1 default:1 other: desc:身份证号
     * @param .name:idimage[] type:int require:1 default:1 other: desc:多文件上传:身份证正面照片、身份证反面照片
     * @author wyh
     * @url /admin/certifi_person_modify
     * @method POST
     */
    public function certifiPersonModify(ClientCertificationRequest $request)
    {
        if ($request->isMethod("POST")) {
            $re = [];
            $data = $request->validationData();
            $clientid = $data["client_id"];
            if (!($this->context->callbacks["check1"])($clientid)) {
                return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
            }
            $idcard = $data["idcard"];
            if (!is_string($idcard)) {
                return jsonrule(["status" => 406, "msg" => $request->validationError()]);
            }
            $result = checkOtherUsed($idcard, $clientid);
            if ($result["status"] == 1001) {
                return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
            }
            $certifi["auth_user_id"] = $clientid;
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
            $certifi["auth_real_name"] = $data["real_name"];
            $certifi["auth_card_type"] = $data["card_type"];
            $certifi["auth_card_number"] = $data["idcard"];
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
            $upload = new \app\common\logic\Upload();
            $result = $upload->uploadMultiHandle($files);
            if ($result["status"] == 200) {
                $addresses = explode(",", $result["savename"]);
                $certifi["img_one"] = $addresses[0];
                $certifi["img_two"] = $addresses[1];
            } else {
                return jsonrule($result);
            }
            $certifi["status"] = 3;
            $checkuser = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->find();
            if (!empty($checkuser)) {
                $imgone = $checkuser["img_one"];
                $imgtwo = $checkuser["img_two"];
                if ($imgone) {
                    unlink($this->context->getImage . $imgone);
                }
                if ($imgtwo) {
                    unlink($this->context->getImage . $imgtwo);
                }
                $certifi["update_time"] = time();
                $res = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->update($certifi);
            } else {
                $certifi["create_time"] = time();
                $res = \App\Support\ThinkDbBridge::name("certifi_person")->insertGetId($certifi);
            }
            if ($res) {
                $description = "客户个人实名认证修改 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . "- 成功";
                active_log($description, $clientid);
                $re["status"] = 200;
                $re["msg"] = lang("UPLOAD SUCCESS");
                return jsonrule($re);
            } else {
                $description = "客户个人实名认证修改 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - " . lang("UPLOAD FAIL");
                active_log($description, $clientid);
                $re["status"] = 400;
                $re["msg"] = lang("UPLOAD FAIL");
                return jsonrule($re);
            }
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 客户个人认证图片下载
     * @description 接口说明:客户个人认证图片下载
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @param .name:type type:string require:0 default:1 other: desc:图片类型：type=idfront(身份证正面照)或者type=idback(身份证反面)
     * @author wyh
     * @url /admin/certifi_person_download
     * @method GET
     */
    public function certifiPersonDownload(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $clientId = $params["client_id"] ?? 0;
        if (!($this->context->callbacks["check1"])($clientId)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $type = $params["type"] ?? "";
        $imageAddress = \App\Support\ThinkDbBridge::name("certifi_person")->field("img_one,img_two")->where("id", $clientId)->find();
        if ($type == "idfront" && !empty($imageAddress["img_one"])) {
            $file_dir = $this->context->saveImage . $imageAddress["img_one"];
            $download = new \think\response\Download($file_dir);
            return $download->name($clientId . "_idfront", true);
        }
        if ($type == "idback" && !empty($imageAddress["img_two"])) {
            $file_dir = $this->context->saveImage . $imageAddress["img_two"];
            $download = new \think\response\Download($file_dir);
            return $download->name($clientId . "_idback", true);
        }
        $description = "下载客户个人认证图片 -  User ID:" . $clientId . "- 类型:" . $type . " - 成功";
        active_log($description, $clientId);
        return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
    }
}
