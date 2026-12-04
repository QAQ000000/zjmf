<?php

namespace App\Services\Settings;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class LegacyGeneralSettingsWriter
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 常规设置页面提交(之前版本)
     * @description 接口说明:常规设置页面提交
     * @author 萧十一郎
     * @url /admin/config_general/general
     * @method POST
     * @param .name:company_name type:string require:0 default: other: desc:公司名
     * param .name:company_qq type:string require:0 default: other: desc:qq
     * @param .name:company_email type:email require:0 default: other: desc:默认邮箱地址
     * @param .name:domain type:string require:1 default: other: desc:网站域名
     * @param .name:logo_url type:string require:0 default: other: desc:logo地址
     * @param .name:invoice_payto type:string require:0 default: other: desc:付款条文
     * @param .name:system_url type:number require:1 default: other: desc:系统链接
     * @param .name:activity_limit type:number require:1 default: other: desc:系统活动日志限制
     * @param .name:num_records type:string require:1 default: other: desc:默认每页显示条数
     * @param .name:main_tenance_mode type:string require:1 default:0 other: desc:是否为维护模式
     * @param .name:main_tenance_mode_message type:string require: default:1 other: desc:维护模式信息
     * @param .name:main_tenance_mode_url type:string require: default: other: desc:维护模式重定向的链接
     * @param .name:home_ip_check type:int require: default:0 other: desc:前台登录是否禁用ip
     * @param .name:admin_ip_check type:int require: default:0 other: desc:后天登录是否禁用ip
     * @param .name:logo_url_home type:int require: default:0 other: desc:前台logo地址
     * @param .name:admin_application type:string require: default:0 other: desc:应用目录文件
     * @param .name:server_clause_url type:string require: default:0 other: desc:服务条款地址
     * @param .name:privacy_clause_url type:string require: default:0 other: desc:隐私条款地址
     * @param .name:main_phone type:string require: default:0 other: desc:手机
     * @param .name:main_address type:string require: default:0 other: desc:地址
     * @param .name:record_no type:string require: default:0 other: desc:备案号
     * @param .name:map type:string require: default:0 other: desc:坐标:29.543593,106.313324
     * @param .name:company_profile type:string require: default:0 other: desc:公司简介
     * @param .name:per_page_limit type:string require: default:0 other: desc:每页条数
     * @param .name:header type:string require:0 default: other: desc:头部
     * @param .name:footer type:string require:0 default: other: desc:底部
     * @param .name:sendmsgtimes type:string require:0 default: other: desc:每天短信发送次数
     * @param .name:sendmsgphone type:string require:0 default: other: desc:每天短信发送手机个数
     * @param .name:deletelogtime type:string require:0 default: other: desc:删除日志天数
     * @param .name:cancellation_time type:string require:0 default: other: desc:注销时间
     * @param .name:is_themes type:string require:0 default: other: desc:是否开启主题
     * @param .name:themes_templates type:string require:0 default: other: desc:主题模板
     * @param .name:login_header_footer type:int require:0 default: other: desc:是否开启前台登陆界面头部、底部 1开启，0关闭
     * @param .name:login_header type:string require:0 default: other: desc:登录头部
     * @param .name:login_footer type:string require:0 default: other: desc:登录底部
     * @param .name:cart_product_description type:string require:0 default: other: desc:购物车页面 应用说明
     * @param .name:custom_login_background_img type:string require:0 default: other: desc:前台登录背景图地址
     * @param .name:custom_login_background_char type:string require:0 default: other: desc:前台登录背景图文字
     * @param .name:custom_login_background_description type:string require:0 default: other: desc:登录页描述
     * @param .name:clientarea_default_themes type:string require:0 default: other: desc:客户中心模板
     * @param .name:credit_limit type:int require:0 default: other: desc:是否开启前台信用额 1开启，0关闭
     */
    public function postGeneral()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            if (!$this->context->validation->scene("general")->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            $dec = "";
            $headers = $param["header"];
            $footers = $param["footer"];
            $trim = array_map("trim", $param);
            $param = array_map("htmlspecialchars", $trim);
            updateConfiguration("custom_login_background_img", $param["custom_login_background_img"]);
            updateConfiguration("custom_login_background_char", $param["custom_login_background_char"]);
            updateConfiguration("custom_login_background_description", $param["custom_login_background_description"]);
            $sendmsgtimes = configuration("sendmsgtimes");
            if ($param["sendmsgtimes"] != $sendmsgtimes) {
                $dec .= "每天短信发送次数由“" . $sendmsgtimes . "”改为“" . $param["sendmsgtimes"] . "”，";
            }
            updateConfiguration("sendmsgtimes", $param["sendmsgtimes"]);
            $sendmsgphone = configuration("sendmsgphone");
            if ($param["sendmsgphone"] != $sendmsgphone) {
                $dec .= "每天短信发送手机个数由“" . $sendmsgphone . "”改为“" . $param["sendmsgphone"] . "”，";
            }
            updateConfiguration("sendmsgphone", $param["sendmsgphone"]);
            $deletelogtime = configuration("deletelogtime");
            if ($param["deletelogtime"] != $deletelogtime) {
                $dec .= "删除日志天数由“" . $deletelogtime . "”改为“" . $param["deletelogtime"] . "”，";
            }
            updateConfiguration("deletelogtime", $param["deletelogtime"]);
            $company_name = configuration("company_name");
            if ($param["company_name"] != $company_name) {
                $dec .= "品牌名由“" . $company_name . "”改为“" . $param["company_name"] . "”，";
            }
            updateConfiguration("company_name", $param["company_name"]);
            $company_qq = configuration("company_qq");
            if ($param["company_qq"] != $company_qq) {
                $dec .= "qq由“" . $company_qq . "”改为“" . $param["company_qq"] . "”，";
            }
            updateConfiguration("company_qq", $param["company_qq"]);
            $company_name = configuration("company_email");
            if ($param["company_email"] != $company_name) {
                $dec .= "网站邮箱由“" . $company_name . "”改为“" . $param["company_email"] . "”，";
            }
            updateConfiguration("company_email", $param["company_email"]);
            $company_name = configuration("domain");
            if ($param["domain"] != $company_name) {
                $dec .= "网站域名由“" . $company_name . "”改为“" . $param["domain"] . "”，";
            }
            updateConfiguration("domain", $param["domain"]);
            $company_name = configuration("logo_url");
            if ($param["logo_url"] != $company_name) {
                $dec .= "logo地址由“" . $company_name . "”改为“" . $param["logo_url"] . "”，";
            }
            updateConfiguration("logo_url", $param["logo_url"]);
            $company_name = configuration("invoice_payto");
            if ($param["invoice_payto"] != $company_name) {
                $dec .= "付款条文由“" . $company_name . "”改为“" . $param["invoice_payto"] . "”，";
            }
            updateConfiguration("invoice_payto", $param["invoice_payto"]);
            $company_name = configuration("system_url");
            if ($param["system_url"] != $company_name) {
                $dec .= "系统连接由“" . $company_name . "”改为“" . $param["system_url"] . "”，";
            }
            updateConfiguration("system_url", $param["system_url"]);
            updateConfiguration("activity_limit", $param["activity_limit"]);
            $company_name = configuration("num_records");
            if ($param["num_records"] != $company_name) {
                $dec .= "默认每页显示条数由“" . $company_name . "”改为“" . $param["num_records"] . "”，";
            }
            updateConfiguration("num_records", $param["num_records"]);
            $home_ip_check = configuration("home_ip_check");
            if ($param["home_ip_check"] != $home_ip_check) {
                if ($param["home_ip_check"] == 1) {
                    $dec .= "前台登录是否检测ip由“关闭”改为“开启”，";
                } else {
                    $dec .= "前台登录是否检测ip由“开启”改为“关闭”，";
                }
            }
            updateConfiguration("home_ip_check", \intval($param["home_ip_check"]));
            $admin_ip_check = configuration("admin_ip_check");
            if ($param["admin_ip_check"] != $admin_ip_check) {
                if ($param["admin_ip_check"] == 1) {
                    $dec .= "后台登录是否检测ip由“关闭”改为“开启”，";
                } else {
                    $dec .= "后台登录是否检测ip由“开启”改为“关闭”，";
                }
            }
            updateConfiguration("admin_ip_check", \intval($param["admin_ip_check"]));
            $company_name = configuration("main_tenance_mode");
            if ($param["main_tenance_mode"] != $company_name) {
                if ($param["main_tenance_mode"] == 1) {
                    $dec .= "维护模式由“关闭”改为“开启”，";
                } else {
                    $dec .= "维护模式由“开启”改为“关闭”，";
                }
            }
            updateConfiguration("main_tenance_mode", $param["main_tenance_mode"] ?: 0);
            $company_name = configuration("main_tenance_mode_message");
            if ($param["main_tenance_mode_message"] != $company_name) {
                $dec .= "维护模式信息由“" . $company_name . "”改为“" . $param["main_tenance_mode_message"] . "”，";
            }
            updateConfiguration("main_tenance_mode_message", $param["main_tenance_mode_message"]);
            $company_name = configuration("main_tenance_mode_url");
            if ($param["main_tenance_mode_url"] != $company_name) {
                $dec .= "维护模式重定向到的链接由“" . $company_name . "”改为“" . $param["main_tenance_mode_url"] . "”，";
            }
            updateConfiguration("main_tenance_mode_url", $param["main_tenance_mode_url"]);
            $company_name = configuration("logo_url_home");
            if ($param["logo_url_home"] != $company_name) {
                $dec .= "前台logo地址由“" . $company_name . "”改为“" . $param["logo_url_home"] . "”，";
            }
            updateConfiguration("logo_url_home", $param["logo_url_home"]);
            $company_name = configuration("server_clause_url");
            if ($param["server_clause_url"] != $company_name) {
                $dec .= "服务条款地址由“" . $company_name . "”改为“" . $param["server_clause_url"] . "”，";
            }
            updateConfiguration("server_clause_url", $param["server_clause_url"]);
            $company_name = configuration("privacy_clause_url");
            if ($param["privacy_clause_url"] != $company_name) {
                $dec .= "隐私条款地址由“" . $company_name . "”改为“" . $param["privacy_clause_url"] . "”，";
            }
            updateConfiguration("privacy_clause_url", $param["privacy_clause_url"]);
            $main_phone = configuration("main_phone");
            if ($param["main_phone"] != $main_phone) {
                $dec .= "联系方式由“" . $main_phone . "”改为“" . $param["main_phone"] . "”，";
            }
            updateConfiguration("main_phone", $param["main_phone"]);
            $main_address = configuration("main_address");
            if ($param["main_address"] != $main_address) {
                $dec .= "地址由“" . $main_address . "”改为“" . $param["main_address"] . "”，";
            }
            updateConfiguration("main_address", $param["main_address"]);
            $record_no = configuration("record_no");
            if ($param["record_no"] != $record_no) {
                $dec .= "备案号由“" . $record_no . "”改为“" . $param["record_no"] . "”，";
            }
            updateConfiguration("record_no", $param["record_no"]);
            $map = configuration("map");
            if ($param["map"] != $map) {
                $dec .= "坐标由“" . $map . "”改为“" . $param["map"] . "”，";
            }
            updateConfiguration("map", $param["map"]);
            $company_profile = configuration("company_profile");
            if ($param["company_profile"] != $company_profile) {
                $dec .= "公司简介由“" . $company_profile . "”改为“" . $param["company_profile"] . "”，";
            }
            updateConfiguration("company_profile", $param["company_profile"]);
            $www_logo = configuration("www_logo");
            if ($param["www_logo"] != $www_logo) {
                $dec .= "官网LOGO由“" . $www_logo . "”改为“" . $param["www_logo"] . "”，";
            }
            updateConfiguration("www_logo", $param["www_logo"]);
            $seo_keywords = configuration("seo_keywords");
            if ($param["seo_keywords"] != $seo_keywords) {
                $dec .= "关键字由“" . $seo_keywords . "”改为“" . $param["seo_keywords"] . "”，";
            }
            updateConfiguration("seo_keywords", $param["seo_keywords"]);
            $seo_desc = configuration("seo_desc");
            if ($param["seo_desc"] != $seo_desc) {
                $dec .= "描述由“" . $seo_desc . "”改为“" . $param["seo_desc"] . "”，";
            }
            updateConfiguration("seo_desc", $param["seo_desc"]);
            $web_widgets = configuration("web_widgets");
            if ($param["web_widgets"] != $web_widgets) {
                $dec .= "挂件由“" . $web_widgets . "”改为“" . $param["web_widgets"] . "”，";
            }
            updateConfiguration("web_widgets", $param["web_widgets"]);
            $per_page_limit = configuration("per_page_limit") ?? 50;
            if ($param["per_page_limit"] != $per_page_limit) {
                $dec .= "每页条数由“" . $per_page_limit . "”改为“" . $param["per_page_limit"] . "”，";
            }
            updateConfiguration("per_page_limit", $param["per_page_limit"]);
            $header = configuration("header");
            if ($headers != $header) {
                $dec .= "头部由“" . $header . "”改为“" . $headers . "”，";
            }
            updateConfiguration("header", $headers);
            $footer = configuration("footer");
            if ($footers != $footer) {
                $dec .= "底部由“" . $footer . "”改为“" . $footers . "”，";
            }
            updateConfiguration("footer", $footers);
            $cancellation_time = configuration("cancellation_time");
            if ($param["cancellation_time"] != $cancellation_time) {
                $dec .= "注销时间由“" . $cancellation_time . "”改为“" . $param["cancellation_time"] . "”，";
            }
            updateConfiguration("cancellation_time", $param["cancellation_time"]);
            $themes_templates = configuration("themes_templates");
            if ($param["themes_templates"] != $themes_templates) {
                $dec .= "主题模板由“" . $themes_templates . "”改为“" . $param["themes_templates"] . "”，";
            }
            updateConfiguration("themes_templates", $param["themes_templates"]);
            $login_header_footer = configuration("login_header_footer");
            if ($param["login_header_footer"] != $login_header_footer) {
                if ($param["login_header_footer"] == 1) {
                    $dec .= "前台登录是否显示头部底部由“关闭”改为“开启”，";
                } else {
                    $dec .= "前台登录是否显示头部底部由“开启”改为“关闭”，";
                }
            }
            updateConfiguration("login_header_footer", $param["login_header_footer"] ?: 0);
            $login_header = configuration("login_header");
            if ($param["login_header"] != $login_header) {
                $dec .= "前台登录头部由“" . $login_header . "”改为“" . $param["login_header"] . "”，";
            }
            updateConfiguration("login_header", $param["login_header"] ?: "");
            $login_footer = configuration("login_footer");
            if ($param["login_footer"] != $login_footer) {
                $dec .= "前台登录底部由“" . $login_footer . "”改为“" . $param["login_footer"] . "”，";
            }
            updateConfiguration("login_footer", $param["login_footer"] ?: "");
            $cart_product_description = configuration("cart_product_description");
            if ($param["cart_product_description"] != $cart_product_description) {
                $dec .= "前台登录底部由“" . $cart_product_description . "”改为“" . $param["cart_product_description"] . "”，";
            }
            updateConfiguration("cart_product_description", $param["cart_product_description"] ? trim($param["cart_product_description"]) : "");
            updateConfiguration("clientarea_default_themes", $param["clientarea_default_themes"] ? trim($param["clientarea_default_themes"]) : "default");
            $company_name = configuration("credit_limit");
            if ($param["credit_limit"] != $company_name) {
                if ($param["credit_limit"] == 1) {
                    $dec .= "前台信用额由“关闭”改为“开启”，";
                } else {
                    $dec .= "前台信用额由“开启”改为“关闭”，";
                }
            }
            updateConfiguration("credit_limit", $param["credit_limit"] ?: 0);
            active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $dec));
            unset($dec);
            unset($company_name);
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }
}
