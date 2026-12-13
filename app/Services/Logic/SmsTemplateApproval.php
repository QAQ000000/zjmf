<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class SmsTemplateApproval
{
    public static function submit(array $ids, string $operator): array
    {
        $templates = ThinkDbBridge::name('message_template')->whereIn('id', $ids)
            ->where('sms_operator', $operator)->select()->toArray();
        $config = pluginConfig(ucfirst($operator), 'sms');
        $messages = [];
        foreach ($templates as $template) {
            $method = match ((int) $template['range_type']) {
                0 => 'createCnTemplate',
                1 => 'createGlobalTemplate',
                2 => 'createCnProTemplate',
                default => null,
            };
            if ($method === null) {
                continue;
            }
            $result = zjmfhook(ucfirst($operator), 'sms', [
                'config' => $config, 'title' => $template['title'],
                'content' => $template['content'], 'remark' => $template['remark'],
            ], $method);
            if (($result['status'] ?? null) === 'success') {
                $templateId = $result['template']['template_id'];
                ThinkDbBridge::name('message_template')->where('id', $template['id'])
                    ->where('sms_operator', $operator)->update([
                        'template_id' => $templateId,
                        'status' => $result['template']['template_status'] ?: ($templateId ? 1 : 0),
                        'update_time' => time(),
                    ]);
                $messages[] = lang('MESSAGE_TEMPLATE_CHECK_SUCCESS', ['id' => $template['id']]);
            } else {
                $messages[] = lang('MESSAGE_TEMPLATE_CHECK_FAIL', ['id' => $template['id']]).($result['msg'] ?? '');
            }
        }

        return $messages;
    }

    public static function refresh($smsoperator, array $lang): bool
    {
        $message_template = \App\Support\ThinkDbBridge::name("message_template")->field("template_id,range_type,status")->where("sms_operator", $smsoperator)->select();
        $sms["config"] = pluginConfig(ucfirst($smsoperator), "sms");
        foreach ($message_template as $template) {
            if (empty($template["template_id"]) || $template["status"] != 1) {
                continue;
            }
            if ($template["range_type"] == 0) {
                $getTemplate = "getCnTemplate";
            } elseif ($template["range_type"] == 1) {
                $getTemplate = "getGlobalTemplate";
            } elseif ($template["range_type"] == 2) {
                $getTemplate = "getCnProTemplate";
            }
            $sms["template_id"] = $template["template_id"];
            $result = zjmfhook(ucfirst($smsoperator), "sms", $sms, $getTemplate);
            if ($result["status"] == "success") {
                if ($result["template"]["template_status"] == 1) {
                    $statuss = "正在审核";
                    $status = 1;
                } elseif ($result["template"]["template_status"] == 2) {
                    $statuss = "审核通过";
                    $status = 2;
                } elseif ($result["template"]["template_status"] == 3) {
                    $statuss = "未通过审核（" . $result["template"]["msg"] . "）";
                    $status = 3;
                }
                \App\Support\ThinkDbBridge::name("message_template")->where("sms_operator", $smsoperator)->where("template_id", $template["template_id"])->update(["status" => $status]);
                active_log(sprintf($lang["ConfigMessage_admin_update"], $template["template_id"], $statuss));
            }
        }
        return true;
    }

    public static function delete(array $param, array $lang): array
    {
        $type = isset($param["type"]) ? strtolower(trim($param["type"])) : "aliyun";
        if (isset($param["ids"]) && !empty($param["ids"])) {
            $ids = $param["ids"];
            if (is_string($ids) && !is_array($ids)) {
                $ids = [$ids];
            }
            $sms["config"] = pluginConfig(ucfirst($type), "sms");
            foreach ($ids as $id) {
                $temp = \App\Support\ThinkDbBridge::name("message_template")->field("template_id,range_type")->where("id", $id)->where("sms_operator", $type)->find();
                if (!empty($temp)) {
                    try {
                        \App\Support\ThinkDbBridge::name("message_template")->where("id", $id)->where("sms_operator", $type)->delete();
                        \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_temp_id", $id)->where("sms_operator", $type)->delete();
                        active_log(sprintf($lang["ConfigMessage_admin_delete"], $id));
                        $sms["template_id"] = $temp["template_id"];
                        if ($temp["range_type"] == 0) {
                            $deleteTemplate = "deleteCnTemplate";
                        } elseif ($temp["range_type"] == 1) {
                            $deleteTemplate = "deleteGlobalTemplate";
                        } elseif ($temp["range_type"] == 2) {
                            $deleteTemplate = "deleteCnProTemplate";
                        }
                        zjmfhook(ucfirst($type), "sms", $sms, $deleteTemplate);
                    } catch (\Exception $e) {
                        continue;
                    }
                }
            }
            return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
        }
        return ["status" => 400, "msg" => lang("MOBILE_SUBMAIL_BATCH_CHECK")];
    }
}
