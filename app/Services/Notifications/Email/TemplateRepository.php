<?php

namespace App\Services\Notifications\Email;

final class TemplateRepository
{
    public function byId($templateId, $language = "")
    {
        if ($templateId) {
            $template = \App\Support\ThinkDbBridge::name("email_templates")->field("type,subject,message,attachments,fromname,fromemail,copyto,blind_copy_to")->where("id", intval($templateId))->where("disabled", 0)->find();
            $template = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $template);
            return $template;
        } else {
            return false;
        }
    }

    public function byName($name, $type, $uid = "")
    {
        if (!$uid) {
            if ($type == "admin") {
                $language = \App\Support\ThinkDbBridge::name("user")->where("id", $uid)->value("language");
            } else {
                $language = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("language");
            }
            $language = $language ?? configuration("language");
        } else {
            $language = configuration("language");
        }
        if ($language == "zh-cn") {
            $language = "";
        }
        $type = $type == "credit_limit" ? "invoice" : $type;
        $email_template = \App\Support\ThinkDbBridge::name("email_templates")->where("type", $type)->where(function (\think\db\Query $query) use($name) {
            $query->where("name", $name)->whereOr("name_en", $name);
        })->where("disabled", 0)->where("language", $language)->find();
        if (empty($email_template)) {
            $email_template = \App\Support\ThinkDbBridge::name("email_templates")->where("type", $type)->where(function (\think\db\Query $query) use($name) {
                $query->where("name", $name)->whereOr("name_en", $name);
            })->where("disabled", 0)->where("language", "")->find();
        }
        return $email_template ?? [];
    }

    public function replaceLegacyTable($table_name = "email_tpl_replace")
    {
        return \App\Support\ThinkDbBridge::transaction(function () use($table_name) {
            $replace_model = \App\Support\ThinkDbBridge::name($table_name)->where("custom", 0)->select()->toArray();
            $model = \App\Support\ThinkDbBridge::name("email_templates")->where("custom", 0)->select()->toArray();
            if (empty($replace_model) || empty($model)) {
                return true;
            }
            $replace_model = array_column($replace_model, null, "id");
            $model = array_column($replace_model, null, "id");
            foreach ($replace_model as $key => $val) {
                if (!isset($model[$key]) || $val["message"] == $model[$key]["message"]) {
                    continue;
                }
                \App\Support\ThinkDbBridge::name("email_templates")->where("id", $key)->update(["message" => $val["message"]]);
            }
            \App\Support\ThinkDbBridge::query("DROP TABLE `" . $table_name . "`");
            return true;
        });
    }
}
