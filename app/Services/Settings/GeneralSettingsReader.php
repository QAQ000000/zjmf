<?php

namespace App\Services\Settings;

use App\Services\Theme\ThemeSelection;
use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class GeneralSettingsReader
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 头部底部
     * @description 接口说明:头部底部
     * @author 萧十一郎
     * @url /admin/config_general/header
     * @method GET
     * @return header:头部
     * @return footer:底部
     */
    public function getHeader()
    {
        $config_files = ["header", "footer"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $returndata = [];
        $config_value = [];
        foreach ($config_files as $key => $val) {
            if ($val == "per_page_limit") {
                $config_value[$val] = "50";
            } else {
                $config_value[$val] = "";
            }
        }
        foreach ($config_data as $key => $val) {
            if ($val["setting"] == "header" || $val["setting"] == "footer") {
                $config_value[$val["setting"]] = htmlspecialchars_decode($val["value"]);
            } else {
                $config_value[$val["setting"]] = $val["value"];
            }
        }
        $returndata["config_value"] = $config_value;
        $res = [];
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置页面
     * @description 接口说明:常规设置页面
     * @author 萧十一郎
     * @url /admin/config_general/general
     * @method GET
     * @return company_name:公司名
     * @return company_email:默认邮箱地址
     * @return domain:网站域名
     * @return system_url:系统链接
     * @return logo_url:logo地址
     * @return invoice_payto:付款条文
     * @return activity_limit:系统活动日志限制
     * @return num_records:默认每页显示条数
     * @return main_tenance_mode:是否为维护模式
     * @return main_tenance_mode_message:维护模式信息
     * @return main_tenance_mode_url:维护模式重定向的链接
     * @return home_ip_check:前台登录是否禁用ip
     * @return admin_ip_check:后天登录是否禁用ip
     * @return main_phone:手机
     * @return main_address:地址
     * @return record_no:备案号
     * @return company_profile:公司简介
     * @return header:头部
     * @return footer:底部
     * @return map:坐标
     * @return sendmsgtimes  每天短信发送次数
     * @return sendmsgphone 每天短信发送手机个数
     * @return deletelogtime 删除日志天数
     * @return cancellation_time 登录注销时间
     * @return is_themes 是否开启主题
     * @return themes_templates 主题模板
     * @return login_header_footer:是否开启登录头部底部,1开启 0否
     * @return login_header:登录头部
     * @return login_footer:登录底部
     * @return cart_product_description:购物车页面 应用说明
     * @return custom_login_background_img:前台登录背景图地址
     * @return custom_login_background_char:前台登录背景图文字
     * @return custom_login_background_description:登录页描述
     * @return clientarea_default_themes:客户中心模板目录默认
     * @return clientarea_themes:客户中心模板目录
     */
    public function getGeneral()
    {
        $config_files = ["company_name", "company_qq", "system_url", "company_email", "domain", "logo_url", "logo_url_home", "invoice_payto", "activity_limit", "per_page_limit", "custom_login_background_img", "custom_login_background_char", "custom_login_background_description", "num_records", "main_tenance_mode", "main_tenance_mode_message", "main_tenance_mode_url", "home_ip_check", "admin_ip_check", "server_clause_url", "privacy_clause_url", "main_phone", "main_address", "record_no", "map", "company_profile", "header", "footer", "www_logo", "seo_keywords", "seo_desc", "sendmsgtimes", "sendmsgphone", "deletelogtime", "cancellation_time", "themes_templates", "login_header_footer", "login_header", "login_footer", "cart_product_description", "web_widgets", "clientarea_default_themes"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $returndata = [];
        $config_value = [];
        foreach ($config_files as $key => $val) {
            if ($val == "per_page_limit") {
                $config_value[$val] = "50";
            } else {
                $config_value[$val] = "";
            }
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
            if (in_array($val["setting"], SettingsOptions::SEO_FIELDS, true)) {
                $config_value[$val["setting"]] = htmlspecialchars_decode($val["value"] ?? '');
            } elseif (in_array($val["setting"], ["header", "footer", "login_header", "login_footer", "web_widgets", "custom_login_background_description", "company_email", "company_profile", "main_address", "main_phone", "company_name", "company_qq"])) {
                $config_value[$val["setting"]] = htmlspecialchars_decode(htmlspecialchars_decode($val["value"]));
            } else {
                $config_value[$val["setting"]] = $val["value"];
            }
        }
        $config_value["clientarea_default_themes"] = ThemeSelection::resolve("clientarea", $config_value["clientarea_default_themes"]);
        $returndata["config_value"] = $config_value;
        $returndata["themes_templates"] = ThemeSelection::installed("web");
        $returndata["clientarea_themes"] = ThemeSelection::installed("clientarea");
        $res = [];
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 系统设置统一获取接口（新）
     * @description 接口说明:统设置统一获取接口（新）
     * @author xue
     * @url /admin/config_general/getConfig
     * @method post
     */
    public function postGetConfig()
    {
        try {
            $param = $this->context->request->param();
            $keys = array_filter((array) $param["param"], static fn ($key) =>
                is_scalar($key) && !str_starts_with((string) $key, "captcha_driver_config_"));
            $data = configuration($keys);
            if (empty($data)) {
                foreach ($keys as $val) {
                    $data[$val] = null;
                }
            }
            foreach (array_intersect(SettingsOptions::SEO_FIELDS, $keys) as $key) {
                $data[$key] = htmlspecialchars_decode($data[$key] ?? '');
            }
            foreach ($data as $key => $val) {
                $data[$key] = $this->context->options->searchGetParam($val, $key);
            }
            return jsonrule(["status" => 200, "msg" => "success", "data" => $data]);
        } catch (\Throwable $e) {
            return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
        }
    }

    /**
     * @title 系统设置选项统一获取接口（新）
     * @description 接口说明:系统设置选项统一获取接口（新）
     * @author xue
     * @url /admin/config_general/getConfigOption
     * @method post
     */
    public function postGetConfigOption()
    {
        try {
            $data = [];
            $param = $this->context->request->param();
            $options = $param["param"] ?? [];
            if (!is_array($options)) {
                return jsonrule(["status" => 400, "msg" => "参数错误"]);
            }
            foreach ($options as $key => $val) {
                if (!is_string($val)) {
                    return jsonrule(["status" => 400, "msg" => "参数错误"]);
                }
                $action = "getOption" . ucfirst($val);
                $data[$val] = method_exists($this->context->options, $action) ? $this->context->options->{$action}() : [];
            }
            return jsonrule(["status" => 200, "data" => $data]);
        } catch (\Throwable $e) {
            return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
        }
    }
}
