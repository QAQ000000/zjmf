<?php

namespace App\Services\Clients\Admin;

use App\Http\Requests\Admin\ClientProfileRequest;
use App\Models\Customfield;
use App\Support\ThinkDbBridge;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientCreation
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 创建客户页面提交
     * @description 接口说明:创建客户页面提交
     * @param .name:username type:string require:1 default:1 other: desc:用户名
     * @param .name:password type:string require:1 default:1 other: desc:密码
     * @param .name:sex type:int require:1 default:1 other: desc:性别（0未知，1男，2女）
     * @param .name:avatar type:string require:0 default:1 other: desc:头像
     * @param .name:profession type:string require:0 default:1 other: desc:职业
     * @param .name:signature type:string require:0 default:1 other: desc:个性签名
     * @param .name:companyname type:string require:0 default:1 other: desc:所在公司
     * @param .name:email type:string require:0 default:0 other: desc:邮件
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
     * @param .name:custom[id] type:string require:0 default:0 other: desc:自定义字段值.形式：custom[id] = value;
     * @param .name:is_sale type:string require:0 default:0 other: desc:是否是销售;
     * @param .name:sale_is_use type:string require:0 default:0 other: desc:销售是否启用;
     * @author wyh
     * @url /admin/create_client_post
     * @method POST
     */
    public function createClientPost(ClientProfileRequest $request)
    {
        if ($request->isMethod("POST")) {
            $params = $request->validationData();
            if (($this->context->callbacks["hasInvalidClientFields"])($params)) {
                return jsonrule(["status" => 400, "msg" => "客户资料格式错误"]);
            }
            $hookreturns = hook("client_details_validate", [
                "username" => $params["username"] ?? "", "marketing_emails_opt_in" => $params["marketing_emails_opt_in"] ?? null,
            ] + ($this->context->callbacks["clientHookDetails"])($params));
            if (is_array($hookreturns) && !empty($hookreturns[0])) {
                active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], implode("\r\n", $hookreturns)));
                return jsonrule(["status" => 400, "msg" => implode("\r\n", $hookreturns)]);
            }
            if (($error = $request->validationError()) !== null) {
                active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], $error));
                return jsonrule(["status" => 400, "msg" => $error]);
            }
            $params = $request->validated();
            if (empty($params["email"]) && empty($params["phonenumber"])) {
                active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], lang("SERVER_USER_PHONE_EMAIL")));
                return jsonrule(["status" => 400, "msg" => lang("SERVER_USER_PHONE_EMAIL")]);
            }
            if (!empty($params["password"])) {
                $params["password"] = cmf_password($params["password"]);
            }
            if (!empty($params["phonenumber"])) {
                $phone_exist = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $params["phonenumber"])->count();
                if ($phone_exist > 0) {
                    active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail_phone"]));
                    return jsonrule(["status" => 400, "msg" => lang("手机已存在用户使用")]);
                }
            }
            if (!empty($params["email"])) {
                $email_exist = \App\Support\ThinkDbBridge::name("clients")->where("email", $params["email"])->count();
                if ($email_exist > 0) {
                    active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail_email"]));
                    return jsonrule(["status" => 400, "msg" => lang("邮箱已存在用户使用")]);
                }
            }
            $default_id = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
            $currency = filter_var($params["currency"] ?? $default_id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
            if ($currency === false || !ThinkDbBridge::name("currencies")->where("id", $currency)->value("id")) {
                active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], lang("CURRENCY_INVALID")));
                return jsonrule(["status" => 400, "msg" => lang("CURRENCY_INVALID")]);
            }
            $group = $params["groupid"] ?? 0;
            if ($group != 0) {
                $groupValid = \App\Support\ThinkDbBridge::name("client_groups")->where("id", $group)->find();
                if (!$groupValid) {
                    active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], lang("GROUP_INVALID")));
                    return jsonrule(["status" => 400, "msg" => lang("GROUP_INVALID")]);
                }
            }
            $language = isset($params["language"]) ? trim($params["language"]) : "zh-cn";
            if (!array_key_exists($language, get_language_list())) {
                active_log(sprintf($this->context->lang["UserManage_user_createClientPost_fail"], lang("LANGUAGE_INVALID")));
                return jsonrule(["status" => 400, "msg" => lang("LANGUAGE_INVALID")]);
            }
            $params["create_time"] = time();
            $customs = $params["custom"] ?? [];
            unset($params["custom"]);
            if (($error = ($this->context->callbacks["clientCustomError"])($customs)) !== null) {
                return jsonrule(["status" => 400, "msg" => $error]);
            }
            $gateways = array_column(gateway_list(), "name");
            $defaultgateway = $params["defaultgateway"] ?? $gateways[0] ?? null;
            if ($defaultgateway === null || !in_array($defaultgateway, $gateways, true)) {
                return jsonrule(["status" => 400, "msg" => lang("无效支付方式")]);
            }
            $params["currency"] = $currency;
            $params["language"] = $language;
            $params["defaultgateway"] = $defaultgateway;
            $hasAvatar = !empty($params["avatar"]);
            if (!$hasAvatar) {
                $params["avatar"] = "用户头像2-" . rand(10, 20) . ".jpg";
            }
            $params["api_password"] = aesPasswordEncode(randStrToPass(12, 0));
            $params["api_open"] = 0;
            try {
                $userid = $this->context->clients->createClient($params, $customs, $hasAvatar, ($this->context->callbacks["moveClientAvatar"])(...));
            } catch (\Throwable $e) {
                report($e);
                return jsonrule(["status" => 400, "msg" => $e instanceof \DomainException ? $e->getMessage() : lang("ADD FAIL")]);
            }
            hook("client_add", ["userid" => $userid, "username" => $params["username"], "password" => $params["password"] ?? "",
                "initiative_renew" => 0] + ($this->context->callbacks["clientHookDetails"])($params));
            active_log(sprintf($this->context->lang["UserManage_user_createClientPost_success"], $params["username"], $userid), $userid);
            active_log(sprintf($this->context->lang["UserManage_user_createClientPost_success"], $params["username"], $userid), $userid, "", 2);
            return json(["status" => 200, "msg" => lang("ADD SUCCESS")]);
        }
        return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    public function hasInvalidClientFields(array $params): bool
    {
        foreach ($params as $key => $value) {
            if ($key !== "custom" && $value !== null && !is_scalar($value)) {
                return true;
            }
        }
        return false;
    }

    public function clientHookDetails(array $params): array
    {
        $keys = ["sex", "avatar", "profession", "signature", "companyname", "email", "country", "province", "city", "region",
            "address1", "postcode", "phone_code", "phonenumber", "notes", "groupid"];
        $defaults = array_fill_keys($keys, null);
        return array_replace($defaults, array_intersect_key($params, $defaults));
    }

    public function clientCustomError(mixed $values): ?string
    {
        if (!is_array($values)) {
            return "客户自定义字段格式错误";
        }
        foreach ($values as $value) {
            if ($value !== null && !is_scalar($value)) {
                return "客户自定义字段格式错误";
            }
        }
        $fields = (new Customfield())->getCustomfields(0, "client", "id,fieldname,fieldtype,fieldoptions,required,regexpr");
        foreach ($fields as $field) {
            $value = (string) ($values[$field["id"]] ?? "");
            if ($value === "" && $field["required"]) {
                return $field["fieldname"] . "必须";
            }
            if ($value === "") {
                continue;
            }
            $pattern = $field["regexpr"];
            if (($pattern && !preg_match("/" . str_replace("/", "\\/", $pattern) . "/", $value))
                || ($field["fieldtype"] === "dropdown" && !in_array($value, explode(",", $field["fieldoptions"]), true))) {
                return $field["fieldname"] . "格式错误";
            }
        }
        return null;
    }

    public function moveClientAvatar(string $filename): void
    {
        $avatar = app(\App\Services\Logic\Upload::class)->moveTo($filename, config("client_avatar"));
        if (is_array($avatar) && isset($avatar["error"])) {
            throw new \DomainException($avatar["error"]);
        }
    }
}
