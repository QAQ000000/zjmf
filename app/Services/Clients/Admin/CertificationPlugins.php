<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class CertificationPlugins
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title  后台实名认证
     * @description 接口说明: 后台实名认证
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @throws
     * @author xue
     * @time 2020-12-11
     * @url admin/post_client_notes
     * @method get
     */
    public function authorInfo(Request $request)
    {
        try {
            $param = AdminRequestInput::all($request);
            $log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $param["uid"])->order("id", "desc")->find();
            if ($log) {
                if ($log["pic"]) {
                    $tmp = explode(",", $log["pic"]);
                    $log["pic"] = array_map(function ($v) {
                        return $v ? $this->context->getImage . $v : "";
                    }, $tmp);
                }
                if ($log["status"] != 1) {
                    $log["status"] = 2;
                }
                $log["custom_fields_log"] = json_decode($log["custom_fields_log"], true) ?: [];
                $log["custom_fields_log_arr"] = [];
                if ($log["custom_fields_log"]) {
                    $cname = cmf_parse_name($log["certifi_type"]);
                    $customfields = getCertificationCustomFields($cname, "certification");
                    $i = 0;
                    foreach ($customfields as $customfield) {
                        $i++;
                        $i <= 10 && ($log["custom_fields_log_arr"][$customfield["field"]] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $log["custom_fields_log"]["custom_fields" . $i] ?? ""]);
                    }
                }
            }
            $config = ($this->context->callbacks["getConfInfo"])();
            $config["certifi_business_is_author"] = 1;
            return jsons(["status" => 200, "data" => ["log" => $log, "company" => ($this->context->callbacks["getPluginsInfo"])("enterprises"), "person" => ($this->context->callbacks["getPluginsInfo"])("personal"), "config" => $config]]);
        } catch (\Throwable $e) {
            return jsons(["status" => 400, "msg" => $e->getMessage()]);
        }
    }

    /**
     * @title  后台实名认证提交
     * @description 接口说明: 后台实名认证提交
     * @throws
     * @author xue
     * @time 2020-12-11
     * @url admin/authorSubmit
     * @method POST
     */
    public function authorSubmit(Request $request)
    {
        try {
            $param = AdminRequestInput::all($request);
            $user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $param["uid"])->find();
            if (!$user_info) {
                throw new \Exception("用户信息不存在");
            }
            $table = (int) ($param["type"] ?? 0) === 2 ? "certifi_company" : "certifi_person";
            $existing = ThinkDbBridge::name($table)->where("auth_user_id", $param["uid"])->find();
            if (is_array($existing)) {
                foreach (["idcard" => "auth_card_number", "auth_real_name" => "auth_real_name"] as $input => $column) {
                    if (!isset($param[$input]) || trim((string) $param[$input]) === "") {
                        $param[$input] = $existing[$column] ?? "";
                    }
                }
            }
            if (trim((string) ($param["idcard"] ?? "")) === "") {
                throw new \think\Exception("身份证必填");
            }
            ($this->context->callbacks["checkOtherUsed"])($param["idcard"], $param["uid"]);
            if (!$param["certifi_type"]) {
                throw new \think\Exception("认证方式不能为空!");
            }
            ($this->context->callbacks["pluginIdcsmartauthor"])($param["certifi_type"]);
            if ($param["type"] == 1) {
                ($this->context->callbacks["authorPersonSubmit"])($param);
            }
            if ($param["type"] == 2) {
                ($this->context->callbacks["authorCompanySubmit"])($param);
            }
            return jsons(["status" => 200, "msg" => "修改成功"]);
        } catch (\Throwable $e) {
            return jsons(["status" => 400, "msg" => $e->getMessage()]);
        }
    }

    public function authorPersonSubmit($param)
    {
        $this->saveCertification($param, 1);
    }

    public function authorCompanySubmit($param)
    {
        $this->saveCertification($param, 2);
    }

    private function saveCertification(array $param, int $type): void
    {
        $table = $type === 1 ? 'certifi_person' : 'certifi_company';
        $existing = ThinkDbBridge::name($table)->where('auth_user_id', $param['uid'])->find();
        $images = $type === 1 ? ['img_one', 'img_two'] : ['img_one', 'img_two', 'img_three', 'img_four'];
        $fields = ['bank', 'phone', 'auth_real_name', ...$images];
        if ($type === 2) {
            $fields[] = 'company_name';
            $fields[] = 'company_organ_code';
        }
        $cardType = $type === 2 ? ($param['card_type'] ?? $param['auth_card_type'] ?? null) : ($param['auth_card_type'] ?? null);
        $data = [
            'auth_user_id' => $param['uid'],
            'auth_card_number' => $param['idcard'],
            'auth_card_type' => $cardType === null || $cardType === '' ? ($existing['auth_card_type'] ?? 1) : $cardType,
        ];
        foreach ($fields as $field) {
            $data[$field] = $param[$field] ?? $existing[$field] ?? '';
        }
        $custom = ($this->context->callbacks['pluginCustomField'])($param);
        foreach ($custom as $field => $value) {
            $custom[$field] = $value ?? '';
        }
        $data += $custom;
        $status = $param['status'] ?? null;
        $data['status'] = $existing['status'] ?? 3;
        if ($status == 1) {
            $data['status'] = 1;
            if (($existing['status'] ?? null) != 1) {
                ($this->context->callbacks['passSendSms'])($param);
            }
        } elseif ($status == 2 && $data['status'] == 1) {
            $data['status'] = 3;
        }
        if ($existing) {
            $data['update_time'] = time();
            ThinkDbBridge::name($table)->where('id', $existing['id'])->update($data);
        } else {
            $data['create_time'] = time();
            ThinkDbBridge::name($table)->insertGetId($data);
        }
        if ($data['status'] == 1) {
            unsuspendAfterCertify($param['uid']);
        }
        $data['pic'] = implode(',', array_map(static fn ($field) => $data[$field], $images));
        $this->save_log($data, $type, $param['certifi_type'], $data['status'], $custom);
    }

    public function pluginCustomField($param)
    {
        $data = [];
        $certifi_type = $param["certifi_type"];
        if ($certifi_type == "artificial") {
            return $data;
        }
        $cname = cmf_parse_name($certifi_type);
        $customfields = getCertificationCustomFields($cname, "certification");
        if (empty($customfields)) {
            return $data;
        }
        $i = 0;
        foreach ($customfields as $customfield) {
            $i++;
            if ($i <= 10) {
                $data["custom_fields" . $i] = $param[$customfield["field"]] ?? null;
            }
        }
        return $data;
    }

    private function save_log($arr, $type, $certifi_type, $status, $custom_fields_log = [])
    {
        $data = ["uid" => $arr["auth_user_id"], "certifi_name" => $arr["auth_real_name"], "card_type" => $arr["auth_card_type"], "idcard" => $arr["auth_card_number"], "company_name" => $arr["company_name"] ?? "", "bank" => $arr["bank"] ?? "", "phone" => $arr["phone"] ?? "", "company_organ_code" => $arr["company_organ_code"] ?? "", "pic" => $arr["pic"], "status" => $status, "type" => $type, "certifi_type" => $certifi_type, "custom_fields_log" => json_encode($custom_fields_log)];
        $data["create_time"] = ($_SERVER["REQUEST_TIME"] ?? time());
        return \App\Support\ThinkDbBridge::name("certifi_log")->insert($data);
    }

    public function checkOtherUsed($idcard, $clientid)
    {
        $where = [["auth_card_number", "=", $idcard], ["status", "<>", 2]];
        $companyUsed = \App\Support\ThinkDbBridge::name("certifi_company")->where($where)->find();
        $personalUsed = \App\Support\ThinkDbBridge::name("certifi_person")->where($where)->find();
        if (isset($companyUsed["id"]) && $companyUsed["auth_user_id"] != $clientid) {
            throw new \think\Exception("该身份信息已被他人使用!");
        }
        if (isset($personalUsed["id"]) && $personalUsed["auth_user_id"] != $clientid) {
            throw new \think\Exception("该身份信息已被他人使用!");
        }
    }

    public function pluginIdcsmartauthor($pluginName, $type = "personal")
    {
        $all_type = array_column(getPluginsList("certification", $type), "name") ?: [];
        array_unshift($all_type, "artificial");
        if (!in_array($pluginName, $all_type)) {
            throw new \think\Exception("认证方式错误");
        }
        if ($pluginName === 'artificial') {
            return;
        }
        $class = cmf_get_plugin_class_shd($pluginName, "certification");
        $methods = get_class_methods($class);
        if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
            $res = pluginIdcsmartauthorize($pluginName);
            if ($res["status"] != 200) {
                throw new \think\Exception($res["msg"]);
            }
        }
    }

    public function getPluginsInfo($type = "personal")
    {
        $all_plugins = getPluginsList("certification", $type);
        if (empty($all_plugins[0])) {
            $arr[] = ["name" => "人工审核", "value" => "artificial", "custom_fields" => []];
        } else {
            foreach ($all_plugins as $all_plugin) {
                $arr[] = ["name" => $all_plugin["title"], "value" => $all_plugin["name"], "custom_fields" => $all_plugin["custom_fields"] ?: []];
            }
        }
        return $arr ?? [];
    }
}
