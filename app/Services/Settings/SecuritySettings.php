<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;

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
     * @return invalid_logins_banlength:管理员无法登录时间
     * @return pass_strength_list:密码强度下拉选项
     */
    public function getSafe()
    {
        $returndata = [];
        $config_files = ["required_pwstrength", "invalid_logins_banlength"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_files as $key => $val) {
            $config_value[$val] = "";
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        $returndata["config_value"] = $config_value;
        $returndata["pass_strength_list"] = ["none" => "禁用", "alpha_num" => "字母+数字", "catipal_alpha_num" => "大小写字母+数字", "alpha_num_special" => "字母+数字+特殊字符"];
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-安全页面提交
     * @description 接口说明:安全页面提交
     * @author 萧十一郎
     * @url /admin/config_general/safe
     * @method POST
     * @param .name:required_pwstrength type:string require:0 default:0 other: desc:密码强度
     * @param .name:invalid_logins_banlength type:number require:0 default:0 other: desc:管理员登录失败限制时间
     */
    public function postSafe()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            if (!$this->context->validation->scene("safe")->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            $trim = array_map("trim", $param);
            $param = array_map("htmlspecialchars", $trim);
            updateConfiguration("required_pwstrength", $param["required_pwstrength"]);
            updateConfiguration("invalid_logins_banlength", $param["invalid_logins_banlength"]);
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

    /**
     * @title Debug模式页面
     * @description 接口说明:Debug模式页面
     * @author wyh
     * @url /admin/config_general/debugmodel
     * @method GET
     * @time 2021-11-29
     * @return  shd_debug_model:1开启debug模式
     * @return  shd_debug_model_auth:debug模式授权码
     * @return  shd_debug_model_expire_time:到期时间
     */
    public function getDebugModel()
    {
        $data = ["shd_debug_model" => 0, "shd_debug_model_auth" => configuration("shd_debug_model_auth") ?: "", "shd_debug_model_expire_time" => configuration("shd_debug_model_expire_time") ?: time()];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title Debug模式
     * @description 接口说明:Debug模式
     * @author wyh
     * @url /admin/config_general/debugmodel
     * @method POST
     * @time 2021-11-29
     * @param .name:shd_debug_model type:tinyint require:0 default:0 other: desc:1开启debug模式
     */
    public function postDebugModel()
    {
        if ((int) $this->context->request->param("shd_debug_model") === 1) {
            return jsonrule(["status" => 400, "msg" => "旧版调试登录已停用"]);
        }

        Cache::forget("shd_debug_model_password");
        Cache::forget("shd_debug_model");
        updateConfiguration("shd_debug_model_auth", "");
        updateConfiguration("shd_debug_model_expire_time", time());
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
