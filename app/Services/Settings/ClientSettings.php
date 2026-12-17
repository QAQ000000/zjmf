<?php

namespace App\Services\Settings;

use App\Services\Theme\ThemeSelection;
use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class ClientSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 常规设置页面-其他
     * @description 接口说明:
     * @author 萧十一郎
     * @url /admin/config_general/other
     * @method GET
     * @return clients_profoptional:选填的客户配置字段(username:姓名,profession:职业,companyname:公司,email:邮箱,phonenumber:手机号)
     * @return clients_profuneditable:锁定的客户配置字段(username:姓名,profession:职业,companyname:公司,email:邮箱,phonenumber:手机号)
     * @return show_cancel:显示取消链接
     * @return aff_report:每月推介报告
     * @return display_errors:开启显示php错误
     * @return sql_error_reporting:SQL 调试模式
     */
    public function getOther()
    {
        $returndata = [];
        $config_files = ["clients_profoptional", "clients_profuneditable", "show_cancel", "aff_report", "display_errors", "sql_error_reporting"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_files as $key => $val) {
            $config_value[$val] = "";
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        if (!empty($config_value["clients_profoptional"])) {
            $config_value["clients_profoptional_checked"] = explode(",", $config_value["clients_profoptional"]);
        } else {
            $config_value["clients_profoptional_checked"] = [];
        }
        if (!empty($config_value["clients_profuneditable"])) {
            $config_value["clients_profuneditable_checked"] = explode(",", $config_value["clients_profuneditable"]);
        } else {
            $config_value["clients_profuneditable_checked"] = [];
        }
        $returndata["config_value"] = $config_value;
        $returndata["clients_profoptional_list"] = ["username" => "姓名", "companyname" => "公司", "qq" => "QQ", "address1" => "地址"];
        $returndata["clients_profuneditable_list"] = ["username" => "姓名", "companyname" => "公司", "qq" => "QQ", "address1" => "地址"];
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-其他页面提交
     * @description 接口说明:其他页面提交
     * @author 萧十一郎
     * @url /admin/config_general/other
     * @method POST
     * @param .name:clients_profoptional type:array require:0 default:0 other: desc:选填的客户配置字段(username:姓名,profession:职业,companyname:公司,email:邮箱,phonenumber:手机号)
     * @param .name:clients_profuneditable type:array require:0 default:0 other: desc:锁定的客户配置字段(username:姓名,profession:职业,companyname:公司,email:邮箱,phonenumber:手机号)
     * @param .name:show_cancel type:number require:1 default:0 other: desc: 1,0在客户产品页面显示取消链接
     * @param .name:aff_report type:number require:1 default:0 other: desc: 1,0每月推介报告
     * @param .name:display_errors type:number require:0 default:0 other: desc:1,0开启显示php错误
     * @param .name:sql_error_reporting type:number require:0 default:0 other: desc:1,0SQL 调试模式
     */
    public function postOther()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            if (!$this->context->validation->scene("other")->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            foreach (["clients_profoptional", "clients_profuneditable"] as $key) {
                $param[$key] = $param[$key] ?? [];
                if (!is_array($param[$key]) || !array_is_list($param[$key])) {
                    return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
                }
                foreach ($param[$key] as $field) {
                    if (!is_string($field)) {
                        return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
                    }
                }
            }
            $allow = ["username", "companyname", "qq", "address1"];
            $filter = [];
            foreach ($param["clients_profoptional"] as $v) {
                if (in_array($v, $allow, true)) {
                    $filter[] = $v;
                }
            }
            $clients_profoptional = implode(",", $filter);
            $clients_profuneditable = implode(",", $param["clients_profuneditable"]);
            updateConfiguration("clients_profoptional", $clients_profoptional);
            updateConfiguration("clients_profuneditable", $clients_profuneditable);
            foreach (["show_cancel", "aff_report", "display_errors", "sql_error_reporting"] as $key) {
                updateConfiguration($key, (int) ($param[$key] ?? 0));
            }
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 订购商品设置页面
     * @description 接口说明:订购商品设置页面
     * @author wyh
     * @url /admin/config_general/buy_product_page
     * @method GET
     * @time 2020-12-21
     * @param .name:buy_product_must_bind_phone type:tinyint require:0 default:0 other: desc:购买商品必须绑定手机:1开启,0关闭
     * @param .name:certifi_isrealname type:tinyint require:0 default:0 other: desc:是否实名
     * @param .name:order_page_style type:tinyint require:0 default:0 other: desc:订购页样式0默认,1省份地区
     */
    public function getBuyProductPage()
    {
        $data = [];
        $data["buy_product_must_bind_phone"] = configuration("buy_product_must_bind_phone") ?? 0;
        $data["certifi_isrealname"] = configuration("certifi_isrealname") ?? 0;
        $data["order_page_style"] = ThemeSelection::resolve("cart", configuration("order_page_style"));
        $data["cart_themes"] = ThemeSelection::installed("cart");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 订购商品设置
     * @description 接口说明:订购商品设置
     * @author wyh
     * @url /admin/config_general/buy_product
     * @method POST
     * @time 2020-12-21
     * @param .name:buy_product_must_bind_phone type:tinyint require:0 default:0 other: desc:购买商品必须绑定手机:1开启,0关闭
     * @param .name:certifi_isrealname type:string require:1 default: other: desc:是否实名
     * @param .name:order_page_style type:tinyint require:0 default:0 other: desc:0默认,1省份地区
     */
    public function postBuyProduct()
    {
        $params = $this->context->request->param();
        if (!array_key_exists("order_page_style", $params)) {
            return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        updateConfiguration("buy_product_must_bind_phone", $params["buy_product_must_bind_phone"] ?? 0);
        updateConfiguration("certifi_isrealname", $params["certifi_isrealname"] ?? 0);
        updateConfiguration("order_page_style", $params["order_page_style"] ?: "default");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title API设置
     * @description 接口说明:魔方财务资源api设置页面
     * @author wyh
     * @url /admin/config_general/apiconfig
     * @method GET
     * @return .allow_resource_api:是否开启资源api
     */
    public function getApiConfig()
    {
        $data = ["allow_resource_api" => configuration("allow_resource_api") ?? 0, "allow_resource_api_realname" => configuration("allow_resource_api_realname") ?? 0, "allow_resource_api_phone" => configuration("allow_resource_api_phone") ?? 0];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 魔方财务资源api设置页面
     * @description 接口说明:魔方财务资源api设置页面
     * @author wyh
     * @url /admin/config_general/apiconfig
     * @method POST
     * @param .name:allow_resource_api type:int require:0 default:0 other:是否开启资源api:0否，1是
     */
    public function postApiConfig()
    {
        $params = $this->context->request->param();
        if (!array_key_exists("allow_resource_api", $params)) {
            return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $allow_resource_api = intval($params["allow_resource_api"]);
        updateConfiguration("allow_resource_api", $allow_resource_api);
        updateConfiguration("allow_resource_api_realname", intval($params["allow_resource_api_realname"] ?? 0));
        updateConfiguration("allow_resource_api_phone", intval($params["allow_resource_api_phone"] ?? 0));
        return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
    }

    public function getNewLoginPage()
    {
        $templates = $this->context->options->getOptionClientarea_default_themes();
        $allow = explode(",", configuration("allow_new_login_template") ?? "");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["templates" => $templates, "allow_new_login_template" => $allow]]);
    }

    public function postNewLoginPage()
    {
        $param = $this->context->request->param();
        $allow = implode(",", $param["allow_new_login_template"] ?? ["default"]);
        updateConfiguration("allow_new_login_template", $allow);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 实名认证配置页
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function certifiIndex()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（实名认证配置页）"]);
    }

    /**
     * @title 实名认证配置保存
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function certifiIndexPost()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（实名认证配置保存）"]);
    }

    /**
     * @title 移动端配置页
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function mobileIndex()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（移动端配置页）"]);
    }

    /**
     * @title 移动端配置保存
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function mobileIndexPost()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（移动端配置保存）"]);
    }

    /**
     * @title 批量发送邮件
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function batchSendEmail()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（批量发送邮件）"]);
    }

    /**
     * @title Submail 短信发送
     * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
     *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
     * @method 混合
     */
    public function SubmailSendMessage()
    {
        return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（Submail 短信发送）"]);
    }
}
