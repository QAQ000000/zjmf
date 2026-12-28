<?php

namespace App\Services\Settings;

use App\Services\Captcha\CaptchaSettings;
use App\Services\Security\RegistrationEmailAllowlist;
use App\Support\ThinkDbBridge;
use InvalidArgumentException;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class RegistrationSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 注册登录--页面
     * @description 接口说明:注册登录--页面
     * @author wyh
     * @url /admin/config_general/register_login_page
     * @method get
     */
    public function registerLoginPage()
    {
        $data = app(RegistrationEmailAllowlist::class)->values();
        $data["clients_profoptional_list"] = config("login_register_custom_require");
        $data["clients_profoptional_checked"] = !!configuration("clients_profoptional") ? explode(",", configuration("clients_profoptional")) : [];
        $data["allow_phone"] = !configuration("allow_phone") ? 0 : 1;
        $data["allow_email"] = !configuration("allow_email") ? 0 : 1;
        $data["allow_id"] = !configuration("allow_id") ? 0 : 1;
        $data["allow_wechat"] = !configuration("allow_wechat") ? 0 : 1;
        $data["allow_email_register_code"] = !configuration("allow_email_register_code") ? 0 : 1;
        $data["wechat_login_appid"] = configuration("wechat_login_appid") ?? "";
        $data["wechat_login_secret"] = configuration("wechat_login_secret") ?? "";
        $allow_phone = !configuration("allow_phone") ? 0 : 1;
        $allow_email = !configuration("allow_email") ? 0 : 1;
        $allow_wechat = !configuration("allow_wechat") ? 0 : 1;
        $data["allow_register_phone"] = configuration("allow_register_phone") == null ? $allow_phone : intval(configuration("allow_register_phone"));
        $data["allow_register_email"] = configuration("allow_register_email") == null ? $allow_email : intval(configuration("allow_register_email"));
        $data["allow_register_wechat"] = configuration("allow_register_wechat") == null ? $allow_wechat : intval(configuration("allow_register_wechat"));
        $data["allow_login_phone"] = configuration("allow_login_phone") == null ? $allow_phone : intval(configuration("allow_login_phone"));
        $data["allow_login_email"] = configuration("allow_login_email") == null ? $allow_email : intval(configuration("allow_login_email"));
        $data["allow_login_wechat"] = configuration("allow_login_wechat") == null ? $allow_wechat : intval(configuration("allow_login_wechat"));
        // configuration() returns null for an unset key, and PHP 8.1+ deprecates
        // passing null to json_decode().
        $customRequireRaw = configuration("login_register_custom_require");
        $data["login_register_custom_require"] = is_string($customRequireRaw) && $customRequireRaw !== ""
            ? (json_decode($customRequireRaw, true) ?? [])
            : [];
        $data["login_register_custom_require_list"] = config("login_register_custom_require");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 注册登录
     * @description 接口说明:注册登录相关配置
     * @author wyh
     * @url /admin/config_general/register_login
     * @method POST
     * @param .name:allow_phone type:string require:0 default:0 other: desc:1允许手机注册登录,0否
     * @param .name:allow_email type:string require:0 default:0 other: desc:1允许邮箱注册登录，0否
     * @param .name:allow_wechat type:string require:0 default:0 other: desc:1允许微信注册登录，0否
     * @param .name:allow_email_register_code type:string require:0 default:0 other: desc:1允许邮件注册发送验证码，0否
     * @param .name:register_email_allowlist_enabled type:int require:0 default:0 other: desc:注册邮箱白名单开关
     * @param .name:register_email_allowlist type:string require:0 other: desc:允许的邮箱域名
     * @param .name:wechat_login_appid type:string require:0 default:0 other: desc:微信注册登录APPID
     * @param .name:wechat_login_secret type:string require:0 default:0 other: desc:微信注册登录秘钥
     * @param .name:clients_profoptional type:array require:0 default:0 other: desc:选填的客户配置字段(username:姓名,profession:职业,companyname:公司,email:邮箱,phonenumber:手机号)
     * @param .name:allow_register_phone type:int require:0 default:0 other: desc:
     * @param .name:allow_register_email type:int require:0 default:0 other: desc:
     * @param .name:allow_register_wechat type:int require:0 default:0 other: desc:
     * @param .name:allow_login_phone type:int require:0 default:0 other: desc:
     * @param .name:allow_login_email type:int require:0 default:0 other: desc:
     * @param .name:allow_login_wechat type:int require:0 default:0 other: desc:
     * @param .name:login_register_custom_require[0][name] type:int require:0 default:0 other: desc:名称
     * @param .name:login_register_custom_require[0][require] type:int require:0 default:0 other: desc:是否必填
     */
    public function registerLogin()
    {
        $params = $this->context->request->param();
        try {
            $updates = app(RegistrationEmailAllowlist::class)->updates($params);
            if (array_key_exists("login_register_custom_require", $params)) {
                $params["login_register_custom_require"] = RegistrationFields::forSave($params["login_register_custom_require"]);
            }
        } catch (InvalidArgumentException $exception) {
            return jsonrule(["status" => 400, "msg" => $exception->getMessage()]);
        }

        $labels = [
            "allow_phone" => "手机登录", "allow_email" => "邮箱登录", "allow_id" => "ID 登录",
            "wechat_login_appid" => "微信登录 AppID", "wechat_login_secret" => "微信登录密钥",
            "allow_email_register_code" => "邮箱注册验证码", "allow_register_phone" => "手机注册",
            "allow_register_email" => "邮箱注册", "allow_register_wechat" => "微信注册",
            "allow_login_phone" => "手机登录", "allow_login_email" => "邮箱登录", "allow_login_wechat" => "微信登录",
        ];
        foreach (array_intersect_key($params, $labels) as $key => $value) {
            if (!is_scalar($value)) {
                return jsonrule(["status" => 400, "msg" => "注册登录设置格式错误"]);
            }
            $updates[$key] = $value;
        }

        // The original form serializer omits empty arrays when all optional fields are unchecked.
        if (isset($params["allow_phone"], $params["allow_email"], $params["allow_register_email"])) {
            $params += ["clients_profoptional" => [], "login_register_custom_require" => []];
        }
        foreach (["clients_profoptional" => "选填资料", "login_register_custom_require" => "注册必填资料"] as $key => $label) {
            if (!array_key_exists($key, $params)) {
                continue;
            }
            if (!is_array($params[$key])) {
                return jsonrule(["status" => 400, "msg" => "注册资料配置格式错误"]);
            }
            $updates[$key] = $key === "clients_profoptional"
                ? implode(",", array_filter($params[$key], static fn ($field) => in_array($field, ["username", "companyname", "qq", "address1"], true)))
                : json_encode($params[$key]);
            $labels[$key] = $label;
        }

        $labels += [RegistrationEmailAllowlist::ENABLED => "注册邮箱白名单开关", RegistrationEmailAllowlist::DOMAINS => "允许的邮箱域名"];
        $stored = configuration(array_keys($updates));
        $changed = [];
        foreach ($updates as $key => $value) {
            if ((string) $value !== ($stored[$key] ?? null)) {
                $changed[] = $labels[$key];
            }
        }
        if ($changed !== []) {
            app(ConfigurationStore::class)->save($updates);
            active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], implode("、", array_unique($changed))));
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 修改最大错误次数
     * @description 接口说明:修改最大错误次数
     * @author xue
     * @url /admin/config_general/loginErrorMax
     * @param .name:login_error_max_num type:string require:0 default:0 other: desc:1允许手机注册登录,0否
     * @method post
     */
    public function postLoginErrorMax()
    {
        $value = $this->context->request->param("login_error_max_num");
        $validator = \Illuminate\Support\Facades\Validator::make(["value" => $value], [
            "value" => ["required", "integer", "between:1,30"],
        ]);
        if ($validator->fails()) {
            return jsonrule(["status" => 400, "msg" => "登录错误次数必须在 1～30 之间"]);
        }

        return \App\Support\ThinkDbBridge::transaction(function () use ($value) {
            $previous = configuration("login_error_max_num");
            foreach (app(CaptchaSettings::class)->policyChanges(["login_error_max_num" => $value]) as $key => $setting) {
                updateConfiguration($key, $setting);
            }
            $dec = $previous != $value ? " 登录错误次数" . $previous . "改为" . $value : "什么都没修改";
            active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $dec));
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        });
    }

    /**
     * @title 验证码设置
     * @description 接口说明:验证码设置
     * @author lgd
     * @url /admin/config_general/captcha_page
     * @method get
     */
    public function getcaptcha_page()
    {
        $data = [];
        $data["is_captcha"] = !configuration("is_captcha") ? 0 : 1;
        $data["captcha_length"] = configuration("captcha_length");
        $data["captcha_combination"] = configuration("captcha_combination");
        $data["allow_register_phone_captcha"] = !configuration("allow_register_phone_captcha") ? 0 : 1;
        $data["allow_register_email_captcha"] = !configuration("allow_register_email_captcha") ? 0 : 1;
        $data["allow_login_phone_captcha"] = !configuration("allow_login_phone_captcha") ? 0 : 1;
        $data["allow_login_email_captcha"] = !configuration("allow_login_email_captcha") ? 0 : 1;
        $data["allow_login_code_captcha"] = !configuration("allow_login_code_captcha") ? 0 : 1;
        $data["allow_login_id_captcha"] = !configuration("allow_login_id_captcha") ? 0 : 1;
        $data["allow_phone_forgetpwd_captcha"] = !configuration("allow_phone_forgetpwd_captcha") ? 0 : 1;
        $data["allow_email_forgetpwd_captcha"] = !configuration("allow_email_forgetpwd_captcha") ? 0 : 1;
        $data["allow_resetpwd_captcha"] = !configuration("allow_resetpwd_captcha") ? 0 : 1;
        $data["allow_phone_bind_captcha"] = !configuration("allow_phone_bind_captcha") ? 0 : 1;
        $data["allow_email_bind_captcha"] = !configuration("allow_email_bind_captcha") ? 0 : 1;
        $data["allow_cancel_sms_captcha"] = !configuration("allow_cancel_sms_captcha") ? 0 : 1;
        $data["allow_cancel_email_captcha"] = !configuration("allow_cancel_email_captcha") ? 0 : 1;
        $data["allow_login_admin_captcha"] = !configuration("allow_login_admin_captcha") ? 0 : 1;
        $data["allow_setpwd_captcha"] = !configuration("allow_setpwd_captcha") ? 0 : 1;
        $data["captcha_configuration"] = json_decode((string) configuration("captcha_configuration"), true);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data + app(CaptchaSettings::class)->describe()]);
    }

    /**
     * @title 验证码设置
     * @description 验证码设置
     * @author lgd
     * @url /admin/config_general/register_login_captcha
     * @method POST
     * @param .name:is_captcha type:string require:0 default:0 other: desc:是否开启验证码
     * @param .name:captcha_length type:string require:0 default:0 other: desc:验证码长度
     * @param .name:captcha_combination type:string require:0 default:0 other: desc:验证码组合1数字2字母加数字3字母
     * @param .name:allow_register_email_captcha type:string require:0 default:0 other: desc:允许邮件注册显示验证码
     * @param .name:allow_register_phone_captcha type:string require:0 default:0 other: desc:允许手机注册显示验证码
     * @param .name:allow_login_phone_captcha type:string require:0 default:0 other: desc:允许手机登录显示验证码
     * @param .name:allow_login_email_captcha type:array require:0 default:0 other: desc:允许邮件登录显示验证码
     * @param .name:allow_login_code_captcha type:int require:0 default:0 other: desc:允许验证码登录显示验证码
     * @param .name:allow_login_id_captcha type:int require:0 default:0 other: desc:允许id登录显示验证码
     * @param .name:allow_phone_forgetpwd_captcha type:int require:0 default:0 other: desc:允许手机忘记密码显示验证码
     * @param .name:allow_email_forgetpwd_captcha type:int require:0 default:0 other: desc:允许邮件忘记密码显示验证码
     * @param .name:allow_resetpwd_captcha type:int require:0 default:0 other: desc:允许重置密码显示验证码
     * @param .name:allow_phone_bind_captcha type:int require:0 default:0 other: desc:允许手机绑定显示验证码
     * @param .name:allow_email_bind_captcha type:int require:0 default:0 other: desc:允许邮件绑定显示验证码
     *
     * @param .name:allow_cancel_sms_captcha type:int require:0 default:0 other: desc:允许取消登录短信提醒显示验证码
     * @param .name:allow_cancel_email_captcha type:int require:0 default:0 other: desc:允许取消登录邮件提醒显示验证码
     * @param .name:allow_login_admin_captcha type:int require:0 default:0 other: desc:允许后台登录显示验证码
     * @param .name:allow_setpwd_captcha type:int require:0 default:0 other: desc:设置密码
     */
    public function postregister_login_captcha()
    {
        try {
            $updates = app(CaptchaSettings::class)->changes($this->context->request->param());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return jsonrule(["status" => 400, "msg" => $exception->validator->errors()->first()]);
        }

        return \App\Support\ThinkDbBridge::transaction(function () use ($updates) {
            $previous = configuration(array_keys($updates));
            $changes = [];
            foreach ($updates as $key => $value) {
                $before = $previous[$key] ?? null;
                if ((string) $before === (string) $value) {
                    continue;
                }
                updateConfiguration($key, $value);
                $label = $this->context->validation->param_log_arr[$key] ?? null;
                if (is_array($label)) {
                    $changes[] = $label[$value];
                } elseif ($key === "captcha_length") {
                    $changes[] = "验证码长度由:“{$before}”改为“{$value}”";
                } elseif ($key === "captcha_combination") {
                    $options = [1 => "数字", 2 => "字母加数字", 3 => "字母"];
                    $changes[] = "验证码组合由:“" . ($options[$before] ?? "") . "”改为“" . $options[$value] . "”";
                } else {
                    // Module configuration may contain sensitive values.
                    $changes[] = "更新验证码设置（{$key}）";
                }
            }
            active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $changes ? implode("，", $changes) : "什么都没修改"));
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        });
    }
}
