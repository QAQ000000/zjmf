<?php

namespace App\Services\Notifications\Batch;

final class TemplateCatalogue
{
    public function mobiletemplateList()
    {
        $pluginModel = new \app\admin\model\PluginModel();
        $plugins = $pluginModel->getList("sms");
        $pluginsFilter = [];
        foreach ($plugins as $k => $v) {
            $sms_type = array_column($v["sms_type"], "name");
            if ($v["status"] == 1 && in_array("cnpro", $sms_type)) {
                $pluginsFilter[] = strtolower($v["name"]);
            }
        }
        $templates = \App\Support\ThinkDbBridge::name("message_template")->alias("mt")->field("mt.id,mt.title,mt.template_id,mt.range_type,mt.content,mt.status,mt.sms_operator")->where("mt.status", 2)->where("mt.range_type", 2)->whereIn("mt.sms_operator", $pluginsFilter)->select()->toArray();
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "templates" => $templates];
    }

    public function emailtemplateList($params)
    {
        $results = \App\Support\ThinkDbBridge::name("email_templates")->field("id,type,disabled,name,custom")->where(function (\think\db\Query $query) use ($params) {
            $data = $params;
            if (!empty($data["keyword"])) {
                $keyword = $data["keyword"];
                $query->where("name", "like", "%{$keyword}%");
            }
        })->where("type", "product")->where("language", "")->select();
        foreach ($results as $key => $value) {
            $elist[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $value);
        }
        return ["status" => 200, "msg" => "请求成功", "email_list" => $results];
    }

    public function getEmailTemplateParams($params)
    {
        $send_type = $params["send_type"] ?? "clients";
        $emailarg = new \app\common\logic\Email();
        $emailarg->is_admin = true;
        $args_base = $emailarg->getBaseArg();
        $args_clients = $emailarg->getReplaceArg("general");
        $args_product = [];
        if ($send_type == "clients_and_host") {
            $args_product = $emailarg->getReplaceArg("product");
        }
        if ($args_product) {
            $data[] = ["label" => "args_product", "name" => "产品/服务相关", "list" => $args_product];
        }
        $data[] = ["label" => "args_clients", "name" => "客户相关", "list" => $args_clients];
        $data[] = ["label" => "args_base", "name" => "其他", "list" => $args_base];
        return ["status" => 200, "msg" => "请求成功", "data" => $data];
    }

    public function editTemplate($params)
    {
        $emailarg = new \app\common\logic\Email();
        $emailarg->is_admin = true;
        $argsbase = $emailarg->getBaseArg();
        $argsarray["general"] = $emailarg->getReplaceArg("general");
        $argsarray["product"] = $emailarg->getReplaceArg("product");
        $argsarray["invoice"] = $emailarg->getReplaceArg("invoice");
        $argsarray["support"] = $emailarg->getReplaceArg("support");
        $argsarray["notification"] = $emailarg->getReplaceArg("notification");
        return ["status" => 200, "msg" => "请求成功", "base_args" => $argsbase, "combine" => $argsarray];
    }
}
