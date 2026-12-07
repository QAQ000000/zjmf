<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class CertificationReview
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 客户认证图片下载
     * @description 接口说明:客户认证图片下载
     * @param .name:id type:int require:1 default:1 other: desc:记录id
     * @param .name:type type:int require:1 default:1 other: desc:图片类型0=正面1=反面2=执照
     * @author wyh
     * @url /admin/certifi_download
     * @method GET
     */
    public function certifiDownload(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $id = intval($params["id"] ?? 0);
        $type = filter_var($params["type"] ?? null, FILTER_VALIDATE_INT);
        if ($id <= 0 || $type === false || $type < 0) {
            return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
        }
        $log = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $id)->find();
        if ($log && !($this->context->callbacks["mayAccessClientId"])((int) ($log["uid"] ?? 0))) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $pic = isset($log["pic"][0]) ? explode(",", $log["pic"]) : [];
        if (isset($pic[$type][0])) {
            $filenameParts = explode("^", $pic[$type]);
            return download($this->context->saveImage . $pic[$type], end($filenameParts));
        }
        $description = "下载客户认证图片 -  认证id:" . $id . "- 类型:" . $type . " - 成功";
        active_log($description);
        return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
    }

    /**
     * @title 修改认证状态
     * @description 接口说明:修改认证状态
     * @param .name:uid type:int require:1 default:1 other: desc:用户id
     * @param .name:type type:int require:1 default:1 other: desc:认证类型1=个人2=企业
     * @param .name:status type:int require:1 default:1 other: desc:状态1已认证，2未通过，3待审核，4已提交资料
     * @param .name:error type:int require:0 default:1 other: desc:驳回原因
     * @author wyh
     * @url /admin/certifi_status
     * @method POST
     */
    public function certifiStatus(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $error = "";
        if (isset($params["error"][0])) {
            $error = $params["error"];
        }
        if (!isset($params["status"]) || $params["status"] >= 5 || $params["status"] <= 0) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
        }
        $uid = $params["uid"] ?? 0;
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        if (!in_array((int) ($params["type"] ?? 0), [1, 2], true)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $table = $params["type"] == 1 ? "certifi_person" : "certifi_company";
        $certifi = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
        if (empty($certifi["id"])) {
            active_log("修改认证状态 -  User ID:" . $uid . " - 类型:" . $table . " - 错误:" . lang("USER_UNCERTIFI"), $uid);
            return jsonrule(["status" => 400, "msg" => lang("USER_UNCERTIFI")]);
        }
        if ($params["status"] == 1) {
            $certifimodel = new \app\home\model\CertificationModel();
            if ($certifimodel->checkOtherUsed($certifi["auth_card_number"], $uid)) {
                $description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . lang("CERTIFI_CARD_HAS_USED_BY_OTHER");
                active_log($description, $params["uid"]);
                return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
            }
        }
        if ($certifi["status"] == $params["status"]) {
            $description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . lang("CERTIFI_CARD_INVALID");
            active_log($description, $params["uid"]);
            return jsonrule(["status" => 406, "msg" => lang("CERTIFI_CARD_INVALID")]);
        }
        try {
            $this->context->clients->setCertificationStatus($table, $uid, $certifi["id"], $params, $error, ($this->context->callbacks["passSendSms"])(...));
        } catch (\Exception $e) {
            $description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . $e->getMessage();
            active_log($description, $params["uid"]);
            return jsonrule(["status" => 406, "msg" => $e->getMessage()]);
        }
        unsuspendAfterCertify($uid);
        $description = "";
        switch ($params["status"]) {
            case 1:
                $description = "实名认证通过 -  User ID:" . $params["uid"];
                break;
            case 2:
                $description = "实名认证驳回 -  User ID:" . $params["uid"];
                break;
            case 3:
                $description = "实名认证待审核通过 -  User ID:" . $params["uid"];
                break;
            case 4:
                $description = "实名认证已提交资料 -  User ID:" . $params["uid"];
                break;
        }
        active_log($description, $params["uid"]);
        return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
    }

    public function passSendSms($param)
    {
        $conf = ($this->context->callbacks["getConfInfo"])();
        if (!$conf["artificial_auto_send_msg"] || !getEdition()) {
            return false;
        }
        $message_template_type = array_column(config("message_template_type"), "id", "name");
        $sms = new \app\common\logic\Sms();
        $sms_template = strtolower("realname_pass_remind");
        $client = check_type_is_use($message_template_type[$sms_template], $param["uid"], $sms);
        if ($client) {
            $sms->sendSms($message_template_type[$sms_template], $client["phone_code"] . $client["phonenumber"], ["username" => $client["username"]], false, $param["uid"]);
        }
    }

    public function getConfInfo()
    {
        $defaults = [
            "certifi_open" => 2, "artificial_auto_send_msg" => 0, "certifi_is_upload" => 2,
            "certifi_business_btn" => 0, "certifi_business_open" => 0, "certifi_business_is_upload" => 0,
            "certifi_business_is_author" => 0, "certifi_business_author_path" => "", "certifi_isbindphone" => 0,
        ];
        $conf = configuration(array_keys($defaults)) + $defaults;
        $conf["certifi_is_upload"] = $conf["certifi_is_upload"] == 2 ? 0 : 1;
        $conf["certifi_open"] = $conf["certifi_open"] == 2 ? 0 : 1;
        if (!$conf["certifi_open"]) {
            $conf["certifi_business_open"] = 0;
        }
        $data = ["artificial_auto_send_msg" => $conf["artificial_auto_send_msg"], "certifi_isbindphone" => $conf["certifi_isbindphone"], "certifi_is_upload" => $conf["certifi_open"] ? $conf["certifi_is_upload"] : 0, "certifi_business_is_author" => $conf["certifi_business_open"] ? $conf["certifi_business_is_author"] : 0, "certifi_business_author_path" => $conf["certifi_business_author_path"] ? config("author_attachments_url") . $conf["certifi_business_author_path"] : ""];
        $data["certifi_business_is_upload"] = $conf["certifi_business_open"] ? $conf["certifi_business_is_upload"] : $data["certifi_is_upload"];
        return $data;
    }
}
