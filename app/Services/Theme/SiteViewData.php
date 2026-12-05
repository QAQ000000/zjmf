<?php

namespace App\Services\Theme;

use Illuminate\Support\Facades\DB;

final class SiteViewData
{
    public function setting($domain)
    {
        // VIEW_TEMPLATE_DIRECTORY 由各入口控制器（如 ViewCartController）按需 define，
        // 未定义时直接引用会抛 "Undefined constant"，这里统一按未定义处理。
        $directory = defined("VIEW_TEMPLATE_DIRECTORY") ? VIEW_TEMPLATE_DIRECTORY : "";
        $themes_templates = ThemeSelection::current($directory);
        $yaml = ThemeSelection::metadata($directory, $themes_templates);
        if (ThemeSelection::exists($directory, $yaml["config-parent-theme"] ?? null)) {
            $themes_templates = $yaml["config-parent-theme"];
        }
        $uid = !empty(request()->uid) ? request()->uid : "";
        $unread_count = [];
        $unread_count_num = 0;
        $system_message_type = [1 => "work_order_message", 2 => "product_news", 3 => "on_site_news", 4 => "event_news"];
        $unreadByType = DB::table("system_message")->where("delete_time", 0)->where("read_time", 0)
            ->where("uid", $uid)->whereIn("type", array_keys($system_message_type))
            ->selectRaw("type, COUNT(*) AS unread_count")->groupBy("type")->pluck("unread_count", "type");
        foreach ($system_message_type as $key => $type_item) {
            $temp_message["id"] = $key;
            $temp_message["name"] = $type_item;
            $temp_message["unread_num"] = (int) ($unreadByType[$key] ?? 0);
            $unread_count_num += $temp_message["unread_num"];
            $unread_count[] = $temp_message;
        }
        $setting["company_record"] = configuration("record_no");
        $setting["company_email"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("company_email") ?? ""));
        $setting["company_profile"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("company_profile") ?? ""));
        $setting["company_address"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("main_address") ?? ""));
        $setting["company_phone"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("main_phone") ?? ""));
        $setting["company_name"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("company_name") ?? ""));
        $setting["company_qq"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("company_qq") ?? ""));
        $setting["map"] = configuration("map");
        $setting["allow_user_language"] = configuration("allow_user_language");
        if (configuration("login_header_footer")) {
            $setting["login_header"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("login_header")));
            $setting["login_footer"] = htmlspecialchars_decode(htmlspecialchars_decode(configuration("login_footer")));
        } else {
            $setting["login_header"] = "";
            $setting["login_footer"] = "";
        }
        $setting["web_logo"] = configuration("logo_url");
        $setting["web_logo_home"] = configuration("logo_url_home");
        $setting["logo_url_home_mini"] = configuration("logo_url_home_mini");
        $setting["logo_url_bill"] = configuration("logo_url_bill");
        $setting["web_www_logo"] = configuration("www_logo");
        $setting["web_seo_keywords"] = configuration("seo_keywords");
        $setting["web_seo_desc"] = configuration("seo_desc");
        $setting["web_tos_url"] = configuration("server_clause_url");
        $setting["web_privacy_url"] = configuration("privacy_clause_url");
        $setting["cart_product_description"] = configuration("cart_product_description");
        $setting["web_close_mode_message"] = configuration("main_tenance_mode") ? configuration("main_tenance_mode_message") : "";
        $setting["web_url"] = $domain;
        $setting["system_url"] = $domain;
        $setting["web_jump_url"] = configuration("system_url");
        $setting["templates"] = $themes_templates;
        $setting["web_view"] = $domain . "/themes/" . $directory . "/" . $themes_templates;
        $setting["custom_login_background_img"] = configuration("custom_login_background_img") ?? "";
        $setting["custom_login_background_char"] = configuration("custom_login_background_char") ?? "";
        $setting["custom_login_background_description"] = configuration("custom_login_background_description") ?? "";
        $setting["msfntk"] = md5(time() + rand(0, 9999));
        $setting["unread_nav"] = $unread_count;
        $setting["unread_num"] = $unread_count_num;
        $setting["certifi_open"] = configuration("certifi_open");
        return $setting;
    }

    public function businessUpload()
    {
        $keys = ["certifi_open", "certifi_is_upload", "certifi_business_open", "certifi_business_is_upload", "certifi_business_is_author", "certifi_business_author_path"];
        $conf = configuration($keys) + array_fill_keys($keys, "");
        $conf["certifi_is_upload"] = $conf["certifi_is_upload"] == 2 ? 0 : 1;
        $conf["certifi_open"] = $conf["certifi_open"] == 2 ? 0 : 1;
        if (!getEdition()) {
            $conf["certifi_business_open"] = 0;
        }
        if (!$conf["certifi_open"]) {
            $conf["certifi_business_open"] = 0;
        }
        $data = ["certifi_is_upload" => $conf["certifi_open"] ? $conf["certifi_is_upload"] : 0, "certifi_business_is_author" => $conf["certifi_business_open"] ? $conf["certifi_business_is_author"] : 0, "certifi_business_author_path" => $conf["certifi_business_author_path"] ? config("author_attachments_url") . $conf["certifi_business_author_path"] : ""];
        $data["certifi_business_is_upload"] = $conf["certifi_business_open"] ? $conf["certifi_business_is_upload"] : $data["certifi_is_upload"];
        return $data;
    }

    public function getDepot()
    {
        return app(\App\Support\SiteDataCache::class)->remember('depot', fn (): array => $this->depotValues());
    }

    private function depotValues(): array
    {
        $model = \App\Support\ThinkDbBridge::name("customfields")->field("fieldname,id")->where("type", "depot")->order("id", "desc")->select()->toArray();
        if (!$model) {
            return [];
        }
        $ids = array_column($model, "id");
        $vals_data = \App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $ids)->select()->toArray();
        $vals = array_column($vals_data, "value", "fieldid");
        foreach ($model as $key => $val) {
            $model[$key]["value"] = $vals[$val["id"]] ?? '';
        }
        return array_column($model, "value", "fieldname");
    }
}
