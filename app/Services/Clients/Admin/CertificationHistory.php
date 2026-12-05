<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class CertificationHistory
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 认证列表
     * @description 接口说明:认证列表
     * @param .name:order type:string require:0 default:id other: desc:排序字段
     * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
     * @param .name:page type:int require:0 default:1 other: desc:页码
     * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
     * @param .name:type type:int require:1 default:1 other: desc:认证类型1=公司2=个人
     * @return .auth_user_id:用户id
     * @return .auth_rela_name:真实姓名
     * @return .auth_card_type:认证方式1=大陆 0 =非大陆
     * @return .auth_card_number:认证卡号
     * @return .company_name:公司名称
     * @return .company_organ_code:公司代码
     * @return .img_one:正面照片
     * @return .img_two:反面照片
     * @return .img_three:公司执照
     * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
     * @return .cerify_id:阿里认证id
     * @return .auth_fail:失败原因
     * @return .create_time:创建时间
     * @return .update_time:修改时间
     * @author liyongjun
     * @url /admin/cerify_list
     * @method GET
     */
    public function cerify_list(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $page = isset($param["page"][0]) && $param["page"] >= 1 ? \intval($param["page"]) : 1;
        $limit = isset($param["limit"][0]) && $param["limit"] >= 10 ? \intval($param["limit"]) : 10;
        $order = isset($param["order"][0]) ? \strval($param["order"]) : "id";
        $sort = isset($param["sort"][0]) && $param["sort"] === "ASC" ? "ASC" : "DESC";
        $where = [];
        $table_name = "certifi_person";
        if (isset($param["type"]) === 2) {
            $table_name = "certifi_company";
        }
        $list = \App\Support\ThinkDbBridge::name($table_name)->where($where)->order($order, $sort)->page($page, $limit)->select();
        $count = \App\Support\ThinkDbBridge::name($table_name)->where($where)->count();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $list, "total" => $count, "page" => $page, "limit" => $limit]]);
    }

    /**
     * @title 实名认证日志列表
     * @description 接口说明:实名认证日志列表
     * @param .name:order type:string require:0 default:id other: desc:排序字段
     * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
     * @param .name:page type:int require:0 default:1 other: desc:页码
     * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
     * @param .name:type type:int require:0 default:1 other: desc:认证类型1=公司2=个人3=个人转公司
     * @param .name:status  type:int require:0 default:1 other: desc:1已认证，2未通过，3待审核，4已提交资料
     * @param .name:uid  type:int require:0 default:1 other: desc:用户id
     * @param .name:keywords  type:string require:0 default:1 other: desc:关键字
     * @return .auth_user_id:用户id
     * @return .auth_rela_name:真实姓名
     * @return .auth_card_type:认证方式1=大陆 0 =非大陆
     * @return .auth_card_number:认证卡号
     * @return .company_name:公司名称
     * @return .company_organ_code:公司代码
     * @return .pic:照片集合
     * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
     * @return .error:失败原因
     * @return .create_time:创建时间
     * @return .type:认证类型1=个人2=企业3=个人转企业
     * @return .is_newest:是否最新false/true
     * @author liyongjun
     * @url /admin/cerify_log_list
     * @method GET
     */
    public function cerifyLogList22(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $page = isset($param["page"][0]) && $param["page"] >= 1 ? \intval($param["page"]) : 1;
        $limit = isset($param["limit"][0]) && $param["limit"] >= 10 ? \intval($param["limit"]) : 10;
        $order = isset($param["order"][0]) ? \strval($param["order"]) : "id";
        $sort = isset($param["sort"][0]) && $param["sort"] === "ASC" ? "ASC" : "DESC";
        $where = [];
        if (isset($param["type"]) && $param["type"] > 0) {
            $where[] = ["a.type", "=", $param["type"]];
        }
        if (isset($param["status"]) && $param["status"] > 0) {
            $where[] = ["a.status", "=", $param["status"]];
        }
        if (isset($param["uid"]) && $param["uid"] > 0) {
            $where[] = ["a.uid", "=", $param["uid"]];
        }
        [$count, $list] = $this->context->clients->certificationLogDetails($where, $param["keywords"] ?? "", $page, $limit, $order, $sort);
        [$latest, $clients, $plugins] = $this->context->clients->certificationRelations(array_column($list, "uid"));
        $url = $this->context->getImage;
        foreach ($list as &$v) {
            $v["is_newest"] = false;
            $v["is_newest"] = $v["id"] === ($latest[$v["uid"]] ?? null);
            if (isset($v["pic"][0])) {
                $tmp = explode(",", $v["pic"]);
                $v["pic"] = array_map(function ($v1) use($url) {
                    return $url . $v1;
                }, $tmp);
            } else {
                $v["pic"] = [];
            }
            $v["user"] = $clients[$v["uid"]] ?? (object) [];
            $name = $plugins[$v["certifi_type"]] ?? null;
            $v["certype"] = $name ?: "人工审核";
            $v["custom_fields_log"] = json_decode($v["custom_fields_log"], true) ?: [];
            $v["custom_fields_log_arr"] = [];
            if ($v["custom_fields_log"]) {
                $cname = cmf_parse_name($v["certifi_type"]);
                $customfields = getCertificationCustomFields($cname, "certification");
                $i = 0;
                foreach ($customfields as $customfield) {
                    $i++;
                    $i <= 10 && ($v["custom_fields_log_arr"][] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $v["custom_fields_log"]["custom_fields" . $i] ?? ""]);
                }
            }
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $list, "total" => $count, "page" => $page, "limit" => $limit]]);
    }

    /**
     * @title 实名认证日志列表
     * @description 接口说明:实名认证日志列表
     * @param .name:order type:string require:0 default:id other: desc:排序字段
     * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
     * @param .name:page type:int require:0 default:1 other: desc:页码
     * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
     * @param .name:type type:int require:0 default:1 other: desc:认证类型1=公司2=个人3=个人转公司
     * @param .name:status  type:int require:0 default:1 other: desc:1已认证，2未通过，3待审核，4已提交资料
     * @param .name:uid  type:int require:0 default:1 other: desc:用户id
     * @param .name:keywords  type:string require:0 default:1 other: desc:关键字
     * @return .auth_user_id:用户id
     * @return .auth_rela_name:真实姓名
     * @return .auth_card_type:认证方式1=大陆 0 =非大陆
     * @return .auth_card_number:认证卡号
     * @return .company_name:公司名称
     * @return .company_organ_code:公司代码
     * @return .pic:照片集合
     * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
     * @return .error:失败原因
     * @return .create_time:创建时间
     * @return .type:认证类型1=个人2=企业3=个人转企业
     * @return .is_newest:是否最新false/true
     * @author liyongjun
     * @url /admin/cerify_log_list
     * @method GET
     */
    public function cerifyLogList(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $page = max(1, intval($param["page"] ?? config("page")));
        $limit = max(1, intval($param["limit"] ?? config("limit")));
        [$count, $model] = $this->context->clients->certificationLogPage($param, $page, $limit);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => ($this->context->callbacks["getCerifyPackData"])($model), "total" => $count, "page" => $page, "limit" => $limit]]);
    }

    /**
     * @title 实名认证日志历史记录列表
     * @description 接口说明:实名认证日志历史记录列表
     * @param .name:id  type:int require:1 default: other: desc:记录id
     * @return .auth_user_id:用户id
     * @return .auth_rela_name:真实姓名
     * @return .auth_card_type:认证方式1=大陆 0 =非大陆
     * @return .auth_card_number:认证卡号
     * @return .company_name:公司名称
     * @return .company_organ_code:公司代码
     * @return .pic:照片集合
     * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
     * @return .error:失败原因
     * @return .create_time:创建时间
     * @return .type:认证类型1=个人2=企业3=个人转企业
     * @return .is_newest:是否最新false/true
     * @author xue
     * @url /admin/cerify_history_log
     * @method GET
     */
    public function getCerifyHistoryLog(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $id = intval($param["id"] ?? 0);
        if ($id <= 0) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $record = ThinkDbBridge::name("certifi_log")->where("id", $id)->find();
        if (!$record) {
            return jsonrule(["status" => 400, "msg" => "记录不存在"]);
        }
        if (!($this->context->callbacks["mayAccessClientId"])((int) ($record["uid"] ?? 0))) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $page = max(1, intval($param["page"] ?? config("page")));
        $limit = max(1, intval($param["limit"] ?? config("limit")));
        [$count, $model] = $this->context->clients->certificationHistory($id);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => ($this->context->callbacks["getCerifyPackData"])($model), "total" => $count, "page" => $page, "limit" => $limit]]);
    }

    public function getCerifyPackData($model)
    {
        $plugin_name = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")->select()->toArray();
        $certifi_type = $plugin_name ? array_column($plugin_name, "title", "name") : [];
        $url = $this->context->getImage;
        foreach ($model as &$v) {
            $v["is_newest"] = true;
            if (isset($v["pic"][0])) {
                $tmp = explode(",", $v["pic"]);
                $v["pic"] = array_map(function ($v1) use($url) {
                    return $v1 ? $url . $v1 : "";
                }, $tmp);
            } else {
                $v["pic"] = [];
            }
            $v["certype"] = $certifi_type[$v["certifi_type"]] ?? "人工审核";
            $v["custom_fields_log"] = json_decode($v["custom_fields_log"], true) ?: [];
            $v["custom_fields_log_arr"] = [];
            if ($v["custom_fields_log"]) {
                $cname = cmf_parse_name($v["certifi_type"]);
                $customfields = getCertificationCustomFields($cname, "certification");
                $i = 0;
                foreach ($customfields as $customfield) {
                    $i++;
                    $i <= 10 && ($v["custom_fields_log_arr"][] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $v["custom_fields_log"]["custom_fields" . $i] ?? ""]);
                }
            }
        }
        return $model;
    }
}
