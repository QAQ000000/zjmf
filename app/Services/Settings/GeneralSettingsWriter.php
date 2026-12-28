<?php

namespace App\Services\Settings;

use App\Services\Captcha\CaptchaSettings;
use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class GeneralSettingsWriter
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 系统设置统一修改接口（新）
     * @description 接口说明:系统设置统一修改接口（新）
     * @author xue
     * @url /admin/config_general/newGeneral
     * @method post
     */
    public function postNewGeneral()
    {
        try {
            $param = $this->context->request->post();
            unset($param["_token"], $param["Clients_profoptional_list"]);
            if (array_key_exists("login_register_custom_require", $param)) {
                $param["login_register_custom_require"] = RegistrationFields::forSave($param["login_register_custom_require"]);
            }
            $adminPolicy = array_key_exists("second_verify_admin", $param) || array_key_exists("second_verify_action_admin", $param);
            $homePolicy = array_intersect(array_keys($param), ["second_verify_home", "second_verify_action_home", "second_verify_action_home_type"]);
            if ($adminPolicy || $homePolicy) {
                if (!$this->context->canAccess(cmf_get_current_admin_id(), "postSecondVerify")) {
                    return jsonrule(["status" => 401, "msg" => "您没有修改二次验证设置的权限"]);
                }
            }
            unset($param["code"]);
            if (array_diff(array_keys($param), $this->context->allowedSettings) !== []) {
                return jsonrule(["status" => 400, "msg" => "包含不可写的系统配置项"]);
            }
            return \App\Support\ThinkDbBridge::transaction(function () use($param, $adminPolicy, $homePolicy) {
                $check_arr = [];
                $dec = "";
                foreach ($param as $key => $val) {
                    if (in_array($key, $this->context->validation->checkArr)) {
                        $check_arr[$key] = $val;
                    }
                }
                if (!empty($check_arr) && !$this->context->validation->only(array_keys($check_arr))->check($param)) {
                    return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
                }
                if (array_key_exists("second_verify_admin", $param) && !in_array($param["second_verify_admin"], [0, 1, "0", "1", false, true], true)) {
                    return jsonrule(["status" => 400, "msg" => "参数错误"]);
                }
                foreach ($param as $key => $value) {
                    if (in_array($key, SettingsOptions::SEO_FIELDS, true) && !is_string($value)) {
                        return jsonrule(["status" => 400, "msg" => "SEO 设置必须为文本"]);
                    }
                    // Captcha options include meaningful false, 0 and empty-string values.
                    if ($key === "captcha_configuration" && is_array($value)) {
                        continue;
                    }
                    $param[$key] = is_array($value) ? array_filter($value) : htmlspecialchars(trim($value));
                }
                if ($adminPolicy || $homePolicy) {
                    $verification = secondVerifyResultAdmin("second_verify_set", $adminPolicy && configuration("second_verify_admin") == 1);
                    if ($verification["status"] != 200) {
                        return jsonrule($verification);
                    }
                }
                $former_arr = configuration(array_keys($param)) + array_fill_keys(SettingsOptions::SEO_FIELDS, '');
                foreach ($param as $key => $val) {
                    $val = $this->context->options->changeParam($key, $val);
                    if (!isset($this->context->validation->param_log_arr[$key])) {
                        updateConfiguration($key, $val);
                        continue;
                    }
                    if ($val !== $former_arr[$key]) {
                        if (is_array($this->context->validation->param_log_arr[$key])) {
                            $dec .= $this->context->validation->param_log_arr[$key][$val];
                            updateConfiguration($key, $val);
                            continue;
                        }
                        $dec .= $this->context->validation->param_log_arr[$key] . $former_arr[$key] . "”改为“" . $val . "”， ";
                        updateConfiguration($key, $val);
                    }
                }
                foreach (app(CaptchaSettings::class)->policyChanges($param) as $key => $value) {
                    updateConfiguration($key, $value);
                }
                $this->context->options->configUpdateAfter($param);
                $dec && active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $dec));
                return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
            });
        } catch (\Throwable $e) {
            return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
        }
    }
}
