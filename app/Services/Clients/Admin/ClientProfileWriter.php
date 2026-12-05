<?php

namespace App\Services\Clients\Admin;

use App\Http\Requests\Admin\ClientProfileRequest;
use App\Support\ThinkDbBridge;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientProfileWriter
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 客户资料修改页提交
     * @description 接口说明:客户资料修改页提交(文件name:idfront,idback,license)
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @param .name:username type:string require:1 default:1 other: desc:用户名
     * @param .name:sex type:int require:1 default:1 other: desc:性别（0未知，1男，2女）
     * @param .name:avatar type:string require:0 default:1 other: desc:头像
     * @param .name:profession type:string require:0 default:1 other: desc:职业
     * @param .name:signature type:string require:0 default:1 other: desc:个性签名
     * @param .name:companyname type:string require:0 default:1 other: desc:所在公司
     * @param .name:email type:string require:0 default:0 other: desc:邮件
     * @param .name:qq type:string require:0 default:0 other: desc:qq
     * @param .name:sale_id type:string require:0 default:0 other: desc:销售id
     * @param .name:country type:string require:0 default:0 other: desc:国家
     * @param .name:province type:string require:0 default:0 other: desc:省份
     * @param .name:city type:string require:0 default:0 other: desc:城市
     * @param .name:region type:string require:0 default:0 other: desc:区
     * @param .name:address1 type:string require:0 default:1 other: desc:具体地址1
     * @param .name:postcode type:string require:0 default:1 other: desc:邮编
     * @param .name:phone_code type:int require:0 default:1 other: desc:电话区号
     * @param .name:phonenumber type:string require:0 default:1 other: desc:电话
     * @param .name:currency type:int require:0 default:1 other: desc:使用货币ID
     * @param .name:defaultgateway type:string require:1 default:1 other: desc:选择默认支付接口
     * @param .name:notes type:string require:0 default:0 other: desc:管理员备注
     * @param .name:groupid type:int require:0 default:0 other: desc:用户组ID
     * @param .name:status type:int require:0 default:0 other: desc:状态（0未激活，1激活，2关闭）
     * @param .name:language type:string require:0 default:0 other: desc:语言(传zh_cn/zh_xg/en_us等)
     * @param .name:know_us type:string require:0 default:0 other: desc:了解途径
     * @param .name:custom[id] type:string require:1 default:0 other: desc:自定义字段值.形式：custom[id] = value;此参数必传，没有值传custom[];
     * @author wyh
     * @url /admin/profile_post
     * @method POST
     */
    public function profilePost(ClientProfileRequest $request)
    {
        if ($request->isMethod("POST")) {
            $params = $request->validationData();
            $uid = filter_var($params["client_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
            if ($uid === false) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            if (!($this->context->callbacks["check1"])($uid)) {
                return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
            }
            if (($this->context->callbacks["hasInvalidClientFields"])($params)) {
                return jsonrule(["status" => 400, "msg" => "客户资料格式错误"]);
            }
            $resultuid = $this->context->clients->client($uid);
            if (!$resultuid) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            if (($error = $request->validationError()) !== null) {
                return jsonrule(["status" => 400, "msg" => $error]);
            }
            $params = $request->validated();
            if (empty($params["email"]) && empty($params["phonenumber"])) {
                return jsonrule(["status" => 400, "msg" => lang("SERVER_USER_PHONE_EMAIL")]);
            }
            if (!empty($params["phonenumber"])) {
                $phone_exist = \App\Support\ThinkDbBridge::name("clients")->where("id", "<>", $uid)->where("phonenumber", $params["phonenumber"])->count();
                if ($phone_exist > 0) {
                    return jsonrule(["status" => 400, "msg" => lang("手机已存在用户使用")]);
                }
            }
            if (!empty($params["email"])) {
                $email_exist = \App\Support\ThinkDbBridge::name("clients")->where("id", "<>", $uid)->where("email", $params["email"])->count();
                if ($email_exist > 0) {
                    return jsonrule(["status" => 400, "msg" => lang("邮箱已存在用户使用")]);
                }
            }
            if (!empty($params["password"])) {
                $params["password"] = cmf_password($params["password"]);
            } else {
                unset($params["password"]);
            }
            $currency = filter_var($params["currency"] ?? $resultuid["currency"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
            if ($currency === false || !ThinkDbBridge::name("currencies")->where("id", $currency)->value("id")) {
                return jsonrule(["status" => 400, "msg" => lang("CURRENCY_INVALID")]);
            }
            if (isset($params["currency"])) {
                $params["currency"] = $currency;
            }
            $group = $params["groupid"] ?? 0;
            if ($group != 0) {
                $groupValid = \App\Support\ThinkDbBridge::name("client_groups")->where("id", $group)->find();
                if (!$groupValid) {
                    return jsonrule(["status" => 400, "msg" => lang("GROUP_INVALID")]);
                }
            }
            $language = isset($params["language"]) ? trim($params["language"]) : null;
            if ($language !== null && !array_key_exists($language, get_language_list())) {
                return jsonrule(["status" => 400, "msg" => lang("LANUAGE_INVALID")]);
            }
            if ($language !== null) {
                $params["language"] = $language;
            }
            if (isset($params["defaultgateway"]) && !in_array($params["defaultgateway"], array_column(gateway_list(), "name"), true)) {
                return jsonrule(["status" => 400, "msg" => lang("无效支付方式")]);
            }
            $affiliate = $params["aff_id_uid"] ?? null;
            if ($affiliate !== null && $affiliate !== "") {
                $affiliate = filter_var($affiliate, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
                if ($affiliate === false) {
                    return jsonrule(["status" => 400, "msg" => "推荐用户ID格式错误"]);
                }
            }
            $customs = $params["custom"] ?? null;
            if ($customs !== null && ($error = ($this->context->callbacks["clientCustomError"])($customs)) !== null) {
                return jsonrule(["status" => 400, "msg" => $error]);
            }
            unset($params["client_id"], $params["aff_id_uid"], $params["custom"]);
            if (empty($params["avatar"])) {
                unset($params["avatar"]);
            }
            $params["update_time"] = time();
            try {
                $saved = $this->context->clients->updateClient($uid, $currency, $params, $customs, $affiliate, ($this->context->callbacks["moveClientAvatar"])(...));
            } catch (\Throwable $e) {
                report($e);
                return jsonrule(["status" => 400, "msg" => $e instanceof \DomainException ? $e->getMessage() : lang("UPDATE FAIL")]);
            }
            if (isset($saved["error"])) {
                return jsonrule(["status" => 400, "msg" => $saved["error"]]);
            }
            if ($resultuid = $saved["client"] ?? null) {
                if (isset($params["password"])) {
                    \App\Services\Logic\ClientPasswordChange::mark($uid);
                }
                hook("client_edit", ["userid" => $uid] + ($this->context->callbacks["clientHookDetails"])($params + $resultuid));
                $dec = "";
                if (!empty($params["username"]) && $params["username"] != $resultuid["username"]) {
                    $dec .= "客户名由“" . $resultuid["username"] . "”改为“" . $params["username"] . "”，";
                }
                if (!empty($params["password"]) && $params["password"] != $resultuid["password"]) {
                    $dec .= "修改密码，";
                }
                if (!empty($params["sex"]) && $params["sex"] != $resultuid["sex"]) {
                    $arr = ["未知", "男", "女"];
                    $dec .= "性别由“" . $arr[$resultuid["sex"]] . "”改为“" . $arr[$params["sex"]] . "”，";
                }
                if (!empty($params["qq"]) && $params["qq"] != $resultuid["qq"]) {
                    $dec .= "qq由“" . $resultuid["qq"] . "”改为“" . $params["qq"] . "”，";
                }
                if (!empty($params["avatar"]) && $params["avatar"] != $resultuid["avatar"]) {
                    $dec .= "头像由“" . $resultuid["avatar"] . "”改为“" . $params["avatar"] . "”，";
                }
                if (!empty($params["profession"]) && $params["profession"] != $resultuid["profession"]) {
                    $dec .= "职业由“" . $resultuid["profession"] . "”改为“" . $params["profession"] . "”，";
                }
                if (!empty($params["signature"]) && $params["signature"] != $resultuid["signature"]) {
                    $dec .= "个性签名由”" . $resultuid["signature"] . "“改为”" . $params["signature"] . "“，";
                }
                if (!empty($params["companyname"]) && $params["companyname"] != $resultuid["companyname"]) {
                    $dec .= "所在公司由“" . $resultuid["companyname"] . "”改为“" . $params["companyname"] . "”，";
                }
                if (!empty($params["email"]) && $params["email"] != $resultuid["email"]) {
                    $dec .= "邮件由“" . $resultuid["email"] . "”改为“" . $params["email"] . "”，";
                }
                if (!empty($params["country"]) && $params["country"] != $resultuid["country"]) {
                    $dec .= "国家由“" . $resultuid["country"] . "”改为“" . $params["country"] . "”，";
                }
                if (!empty($params["province"]) && $params["province"] != $resultuid["province"]) {
                    $dec .= "省份由“" . $resultuid["province"] . "”改为“" . $params["province"] . "”，";
                }
                if (!empty($params["city"]) && $params["city"] != $resultuid["city"]) {
                    $dec .= "城市由“" . $resultuid["city"] . "”改为“" . $params["city"] . "”，";
                }
                if (!empty($params["region"]) && $params["region"] != $resultuid["region"]) {
                    $dec .= "区由“" . $resultuid["region"] . "”改为“" . $params["region"] . "”，";
                }
                if (!empty($params["address1"]) && $params["address1"] != $resultuid["address1"]) {
                    $dec .= "具体地址1由“" . $resultuid["address1"] . "”改为“" . $params["address1"] . "”，";
                }
                if (!empty($params["address2"]) && $params["address2"] != $resultuid["address2"]) {
                    $dec .= "具体地址2由“" . $resultuid["address2"] . "”改为“" . $params["address2"] . "”，";
                }
                if (!empty($params["postcode"]) && $params["postcode"] != $resultuid["postcode"]) {
                    $dec .= "邮编由“" . $resultuid["postcode"] . "”改为“" . $params["postcode"] . "”，";
                }
                if (!empty($params["phone_code"]) && $params["phone_code"] != $resultuid["phone_code"]) {
                    $dec .= "国际电话区号由“" . $resultuid["phone_code"] . "”改为“" . $params["phone_code"] . "”，";
                }
                if (!empty($params["phonenumber"]) && $params["phonenumber"] != $resultuid["phonenumber"]) {
                    $dec .= "电话由“" . $resultuid["phonenumber"] . "”改为“" . $params["phonenumber"] . "”，";
                }
                if (!empty($params["defaultgateway"]) && $params["defaultgateway"] != $resultuid["defaultgateway"]) {
                    $arr = gateway_list();
                    $arr = array_column($arr, "title", "name");
                    $dec .= "选择默认支付接口由“" . ($arr[$resultuid["defaultgateway"]] ?? $resultuid["defaultgateway"]) . "”改为“" . ($arr[$params["defaultgateway"]] ?? $params["defaultgateway"]) . "”，";
                }
                if (!empty($params["notes"]) && $params["notes"] != $resultuid["notes"]) {
                    $dec .= "管理员备注由“" . $resultuid["notes"] . "”改为“" . $params["notes"] . "”，";
                }
                if (!empty($params["groupid"]) && $params["groupid"] != $resultuid["groupid"]) {
                    $clientGroups = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name")->where("id", $resultuid["groupid"])->find();
                    $clientGroups1 = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name")->where("id", $params["groupid"])->find();
                    $dec .= "客户分组由“" . ($clientGroups["group_name"] ?? "") . "”改为“" . ($clientGroups1["group_name"] ?? "") . "”，";
                }
                if ($params["status"] != $resultuid["status"]) {
                    $str = "";
                    switch ($resultuid["status"]) {
                        case 1:
                            $str = "正常";
                            break;
                        case 2:
                            $str = "关闭";
                            break;
                        default:
                            $str = "禁用";
                            break;
                    }
                    if ($params["status"] == 1) {
                        $dec .= "状态由\"" . $str . "\"改为\"正常\"，";
                    } elseif ($params["status"] == 2) {
                        $dec .= "状态由\"" . $str . "\"改为\"关闭\"，";
                    } else {
                        $dec .= "状态由\"" . $str . "\"改为\"禁用\"，";
                    }
                }
                if (!empty($params["language"]) && $params["language"] != $resultuid["language"]) {
                    $arr = ["zh-xg" => "中文繁体", "zh-cn" => "中文简体", "en-us" => "英语"];
                    $dec .= "语言由“" . ($arr[$resultuid["language"]] ?? $resultuid["language"]) . "”改为“" . ($arr[$params["language"]] ?? $params["language"]) . "”，";
                }
                if (!empty($params["know_us"]) && $params["know_us"] != $resultuid["know_us"]) {
                    $dec .= "了解途径由“" . $resultuid["know_us"] . "”改为“" . $params["know_us"] . "”，";
                }
                if (!empty($params["sale_id"]) && $params["sale_id"] != $resultuid["sale_id"]) {
                    $uspre = \App\Support\ThinkDbBridge::name("user")->where("id", $resultuid["sale_id"])->field("user_nickname")->find();
                    $us = \App\Support\ThinkDbBridge::name("user")->where("id", $params["sale_id"])->field("user_nickname")->find();
                    $dec .= "销售由“" . ($uspre["user_nickname"] ?? "") . "”改为“" . ($us["user_nickname"] ?? "") . "”，";
                }
                if ($dec == "") {
                    $dec = "什么也没修改";
                }
                active_log(sprintf($this->context->lang["UserManage_user_profilePost_success"], $uid, $dec), $uid, "", 1, 1, true);
                active_log(sprintf($this->context->lang["UserManage_user_profilePost_success_home"]), $uid, "", 2);
                unset($dec);
                return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
            } else {
                return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }
}
