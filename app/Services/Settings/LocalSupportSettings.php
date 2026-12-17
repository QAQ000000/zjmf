<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class LocalSupportSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 支持设置页面
     * @description 支持设置页面
     * @author huanghao
     * @url /admin/config_general/support_index
     * @method GET
     * @return .nologin_send_ticket:未登录也可发工单
     * @return .ticket_reply_order:工单回复列表顺序asc升序,desc降序
     * @return .evaluate_ticket:允许为工单评价
     * @return .product_download:包括产品下载
     */
    public function supportIndex()
    {
        $key = ["nologin_send_ticket", "ticket_reply_order", "evaluate_ticket", "product_download"];
        $config = getConfig($key);
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        $result["data"] = ["nologin_send_ticket" => ($config["nologin_send_ticket"] ?? 0) ?: 0, "ticket_reply_order" => ($config["ticket_reply_order"] ?? "asc") ?: "asc", "evaluate_ticket" => ($config["evaluate_ticket"] ?? 0) ?: 0, "product_download" => ($config["product_download"] ?? 0) ?: 0];
        return jsonrule($result);
    }

    /**
     * @title 语言列表
     * @description 接口说明:语言列表
     * @author wyh
     * @url /admin/config_general/lang_list
     * @method POST
     * @return .lang:语言列表
     */
    public function langList()
    {
        $langs = config("language.list");
        $langsfilter = [];
        foreach ($langs as $key => $lang) {
            $langarray = [];
            $langarray["name"] = $key;
            $langarray["name_zh"] = $lang;
            array_push($langsfilter, $langarray);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "lang" => $langsfilter]);
    }

    /**
     * @title 设置后台系统语言(cookie设置)
     * @description 接口说明:设置后台系统语言
     * @author wyh
     * @url /admin/config_general/set_admin_lang
     * @method POST
     * @param .name:lang type:string require:1 default:1 other: desc:语言：zh-cn,en-us
     */
    public function setAdminLang()
    {
        if ($this->context->request->isPost()) {
            $data = $this->context->request->param();
            $lang = isset($data["lang"]) ? strtolower($data["lang"]) : "zh-cn";
            think_cookie("language", $lang);
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 常规设置页面-本地化
     * @description 接口说明:本地化设置页面
     * @author 萧十一郎
     * @url /admin/config_general/local
     * @method GET
     * @return charset:默认字符集(utf-8)
     * @return date_format:后台日期格式
     * @return client_date_format:前台用户显示的日期格式
     * @return default_country:默认国家
     * @return language:默认语言
     * @return allow_user_language:是否允许用户更改系统语言 1,0
     * @return tel_cc_input:是否自动格式化手机号码 1,0
     */
    public function getLocal()
    {
        $returndata = [];
        $config_files = ["charset", "date_format", "client_date_format", "default_country", "language", "allow_user_language", "tel_cc_input"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_files as $key => $val) {
            $config_value[$val] = "";
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        $returndata["config_value"] = $config_value;
        $date_format_option = ["DD.MM.YYYY" => "DD.MM.YYYY", "DD-MM-YYYY" => "DD-MM-YYYY", "MM/DD/YYYY" => "MM/DD/YYYY", "YYYY/MM/DD" => "YYYY/MM/DD", "YYYY-MM-DD" => "YYYY-MM-DD"];
        $returndata["date_format_option"] = $date_format_option;
        $client_date_format_option = ["full" => "2020年1月1日", "shortmonth" => "1月1日 2020年"];
        $returndata["client_date_format_option"] = $client_date_format_option;
        $language_list = get_lang();
        $returndata["language_option"] = $language_list;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-本地化页面提交
     * @description 接口说明:常规设置页面提交
     * @author 萧十一郎
     * @url /admin/config_general/local
     * @method POST
     * @param .name:charset type:string require:1 default: other: desc:默认字符集(utf-8)
     * @param .name:date_format type:string require:1 default: other: desc:后台日期格式
     * @param .name:client_date_format type:string require:1 default: other: desc:前台用户显示的日期格式
     * @param .name:default_country type:string require:1 default: other: desc:默认国家
     * @param .name:language type:string require:1 default: other: desc:默认语言
     * @param .name:allow_user_language type:int require:1 default:0 other: desc:是否允许用户更改系统语言 1,0
     * @param .name:tel_cc_input type:int require:1 default: other:0 desc:是否自动格式化手机号码 1,0
     */
    public function postLocal()
    {
        if (!$this->context->request->isPost()) {
            return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $keys = ["charset", "date_format", "client_date_format", "default_country", "language", "allow_user_language", "tel_cc_input"];
        $param = $this->context->request->only($keys);
        foreach ($param as $value) {
            if ($value !== null && !is_scalar($value)) {
                return jsonrule(["status" => 400, "msg" => "本地化配置格式错误"]);
            }
        }
        if (!$this->context->validation->scene("local")->check($param)) {
            return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
        }
        $param += ["allow_user_language" => 0, "tel_cc_input" => 0];
        $values = array_map(static fn ($value) => htmlspecialchars(trim((string) $value)), $param);
        $previousLanguage = configuration("language");
        try {
            $this->context->save($values);
        } catch (\Throwable $e) {
            report($e);
            return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
        }
        if ($values["language"] !== $previousLanguage) {
            think_cookie("lang", $values["language"]);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 常规设置页面-支持
     * @description 接口说明:支持设置页面
     * @author 萧十一郎
     * @url /admin/config_general/support
     * @method GET
     * @return nologin_send_ticket:不登录是否可提交工单
     * @return evaluate_ticket:是否允许客户为工作人员的回复进行评价
     * @return ticket_reply_order:工单回复列表排序
     * @return dl_incl_product:包括产品下载
     */
    public function getSupport()
    {
        $returndata = [];
        $config_files = ["nologin_send_ticket", "evaluate_ticket", "ticket_reply_order", "dl_incl_product"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_files as $key => $val) {
            $config_value[$val] = "";
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        $returndata["config_value"] = $config_value;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-支持页面提交
     * @description 接口说明:支持设置页面提交
     * @author 萧十一郎
     * @url /admin/config_general/support
     * @method POST
     * @param .name:nologin_send_ticket type:int require:1 default:0 other: desc:不登录是否可提交工单
     * @param .name:evaluate_ticket type:int require:1 default:0 other: desc:是否允许客户为工作人员的回复进行评价
     * @param .name:ticket_reply_order type:string require:1 default:asc other: desc:工单回复列表排序
     * @param .name:dl_incl_product type:int require:1 default:0 other: desc:包括产品下载
     */
    public function postSupport()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            foreach (["nologin_send_ticket", "evaluate_ticket", "ticket_reply_order", "dl_incl_product"] as $key) {
                if (!array_key_exists($key, $param)) {
                    return jsonrule(["status" => 400, "msg" => "参数错误"]);
                }
            }
            if (!$this->context->validation->scene("support")->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            $trim = array_map("trim", $param);
            $param = array_map("htmlspecialchars", $trim);
            updateConfiguration("nologin_send_ticket", $param["nologin_send_ticket"] ?: 0);
            updateConfiguration("evaluate_ticket", $param["evaluate_ticket"] ?: 0);
            updateConfiguration("ticket_reply_order", $param["ticket_reply_order"]);
            updateConfiguration("dl_incl_product", $param["dl_incl_product"] ?: 0);
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }
}
