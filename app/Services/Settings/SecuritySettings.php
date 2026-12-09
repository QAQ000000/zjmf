<?php

namespace App\Services\Settings;

use App\Services\Security\AuthenticationPolicy;
use App\Services\Security\AlternativeLoginPolicy;
use App\Services\Security\OAuthRedirectPolicy;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class SecuritySettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 常规设置页面-安全
     * @description 接口说明:
     * @author 萧十一郎
     * @url /admin/config_general/safe
     * @method GET
     * @return required_pwstrength:密码强度
     * @return config_value:密码策略、后台来源限流及重置验证码策略
     * @return pass_strength_list:密码强度下拉选项
     */
    public function getSafe()
    {
        $returndata["pass_strength_list"] = ["none" => "禁用", "alpha_num" => "字母+数字", "catipal_alpha_num" => "大小写字母+数字", "alpha_num_special" => "字母+数字+特殊字符"];
        $strength = configuration("required_pwstrength");
        $returndata["config_value"] = ["required_pwstrength" => isset($returndata["pass_strength_list"][$strength ?? '']) ? $strength : "none"]
            + ["oauth_redirect_allowlist" => (string) (configuration("oauth_redirect_allowlist") ?? "")]
            + app(AuthenticationPolicy::class)->values() + app(AlternativeLoginPolicy::class)->values();
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-安全页面提交
     * @description 接口说明:安全页面提交
     * @author 萧十一郎
     * @url /admin/config_general/safe
     * @method POST
     * @param .name:required_pwstrength type:string require:0 default:0 other: desc:密码强度
     * @param .name:admin_login_pair_limit type:int require:0 desc:同来源同账号失败次数
     * @param .name:admin_login_ip_limit type:int require:0 desc:单来源失败次数
     * @param .name:admin_login_window type:int require:0 desc:失败统计窗口（秒）
     * @param .name:admin_login_cooldown type:int require:0 desc:来源冷却时间（秒）
     * @param .name:password_reset_code_ttl type:int require:0 desc:重置码有效期（秒）
     * @param .name:password_reset_max_attempts type:int require:0 desc:每次重置码最大失败次数
     */
    public function postSafe()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            if (array_key_exists("invalid_logins_banlength", $param)) {
                return jsonrule(["status" => 400, "msg" => "安全设置已更新，请刷新页面"]);
            }
            $validator = Validator::make($param, [
                "required_pwstrength" => ["sometimes", "required", Rule::in(["none", "alpha_num", "catipal_alpha_num", "alpha_num_special"])],
                "oauth_redirect_allowlist" => ["sometimes", "string", "max:8192", function ($attribute, $value, $fail): void {
                    try {
                        app(OAuthRedirectPolicy::class)->normalizeAllowlist($value);
                    } catch (\InvalidArgumentException $error) {
                        $fail($error->getMessage());
                    }
                }],
            ] + app(AuthenticationPolicy::class)->rules()
                + array_fill_keys(array_keys(AlternativeLoginPolicy::FIELDS), ['sometimes', 'required', 'integer', 'in:0,1']));
            if ($validator->fails()) {
                return jsonrule(["status" => 400, "msg" => $validator->errors()->first()]);
            }
            $updates = $validator->validated();
            if (array_key_exists("oauth_redirect_allowlist", $updates)) {
                $updates["oauth_redirect_allowlist"] = app(OAuthRedirectPolicy::class)->normalizeAllowlist($updates["oauth_redirect_allowlist"]);
            }
            foreach (array_keys(AuthenticationPolicy::FIELDS) as $key) {
                if (array_key_exists($key, $updates)) {
                    $updates[$key] = (int) $updates[$key];
                }
            }
            if ($updates !== []) {
                app(ConfigurationStore::class)->save($updates);
                active_log_final("修改安全设置：" . implode("、", array_keys($updates)), 0, 2);
            }
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 二次验证设置
     * @description 接口说明:二次验证设置页面
     * @author wyh
     * @url /admin/config_general/secondverify
     * @method GET
     * @time 2020-09-23
     * @return .second_verify_home:是否开启前台二次验证
     * @return .home_action:前台所有动作
     * @return .second_verify_action_home:前台已选动作
     * @return .home_type:二次验证方式（所有）
     * @return .second_verify_action_home_type:已选二次验证方式
     * @return  second_verify_admin:是否开启后台二次验证
     * @return  admin_action:后台所有动作
     * @return  second_verify_action_admin:后台已选动作
     */
    public function getSecondVerify()
    {
        $second_verify_home = configuration("second_verify_home") ?? 1;
        $second_verify_action_home = configuration("second_verify_action_home") ?? "";
        $second_verify_action_home = explode(",", $second_verify_action_home) ?? [];
        $second_verify_action_home_type = configuration("second_verify_action_home_type") ?? "";
        $second_verify_action_home_type = explode(",", $second_verify_action_home_type) ?? [];
        $second_verify_admin = configuration("second_verify_admin") ?? 1;
        $second_verify_action_admin = configuration("second_verify_action_admin") ?? "";
        $second_verify_action_admin = explode(",", $second_verify_action_admin);
        $data = ["second_verify_home" => $second_verify_home, "home_action" => config("second_verify_action_home"), "second_verify_action_home" => $second_verify_action_home, "home_type" => config("second_verify_action_home_type"), "second_verify_action_home_type" => $second_verify_action_home_type, "second_verify_admin" => $second_verify_admin, "admin_action" => config("second_verify_action_admin"), "second_verify_action_admin" => $second_verify_action_admin];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 二次验证设置
     * @description 接口说明:二次验证设置
     * @author wyh
     * @url /admin/config_general/secondverify
     * @method POST
     * @time 2020-09-23
     * @param .name:second_verify_home type:tinyint require:0 default:0 other: desc:前台是否开启二次验证:1开启默认,0关闭
     * @param .name:second_verify_action_home[] type:array require:0 default:0 other: desc:前台动作,数组
     * @param .name:second_verify_action_home_type[] type:array require:0 default:0 other: desc:前台验证方式
     * @param .name:second_verify_admin type:tinyint require:0 default:0 other: desc:后台是否开启二次验证
     * @param .name:second_verify_action_admin[] type:array require:0 default:0 other: desc:后台动作
     * @param .name:code type:string require:0 default:0 other: desc:验证码
     */
    public function postSecondVerify()
    {
        $param = $this->context->request->param();
        $second_verify_home = intval($param["second_verify_home"] ?? 0);
        $second_verify_action_home = $param["second_verify_action_home"] ?? [];
        $second_verify_action_home_type = $param["second_verify_action_home_type"] ?? [];
        if (!is_array($second_verify_action_home) || !is_array($second_verify_action_home_type)) {
            return jsonrule(["status" => 400, "msg" => "参数错误"]);
        }
        $second_verify_admin = intval($param["second_verify_admin"] ?? 0);
        $second_verify_action_admin = $param["second_verify_action_admin"] ?? [];
        if (!is_array($second_verify_action_admin)) {
            return jsonrule(["status" => 400, "msg" => "参数错误"]);
        }
        if (!!array_diff($second_verify_action_home, array_column(config("second_verify_action_home"), "name"))) {
            return jsonrule(["status" => 400, "msg" => "参数错误"]);
        }
        if (!!array_diff($second_verify_action_home_type, array_column(config("second_verify_action_home_type"), "name"))) {
            return jsonrule(["status" => 400, "msg" => "参数错误"]);
        }
        if (!!array_diff($second_verify_action_admin, array_column(config("second_verify_action_admin"), "name"))) {
            return jsonrule(["status" => 400, "msg" => "参数错误"]);
        }
        $res = secondVerifyResultAdmin("second_verify_set", configuration("second_verify_admin") == 1);
        if ($res["status"] != 200) {
            return jsonrule($res);
        }
        $second_verify_action_home = implode(",", $second_verify_action_home);
        $second_verify_action_home_type = implode(",", $second_verify_action_home_type);
        $second_verify_action_admin = implode(",", $second_verify_action_admin);
        updateConfiguration("second_verify_home", $second_verify_home);
        updateConfiguration("second_verify_action_home", $second_verify_action_home);
        updateConfiguration("second_verify_action_home_type", $second_verify_action_home_type);
        updateConfiguration("second_verify_admin", $second_verify_admin);
        updateConfiguration("second_verify_action_admin", $second_verify_action_admin);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
