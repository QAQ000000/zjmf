<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminLogDescription;
use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientCrm
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 日志记录
     * @description 接口说明:日志记录
     * @author 刘国栋
     * @url log_record
     * @method GET
     * @time 2020-05-21
     * @param name:page type:int  require:0  default:1 other: desc:页码
     * @param name:limit type:int  require:0  default:1 other: desc:每页条数
     * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
     * @param name:search_desc type:string  require:0  default: other: desc:通过描述查询
     * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
     * @param name:orderby type:string  require:0  default:id other: desc:排序字段
     * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
     * @param name:type type:string  require:0  default:asc other: desc:可选参数(值：host),服务器里的日志
     * @param name:keywords type:string  require:0  default:asc other: desc:keywords关键字搜索
     * @param name:uid type:int  require:0  default:1 other: desc:用户id
     * @return log_list:日志数据@
     * @log_list  create_time:时间
     * @log_list  description:描述
     * @log_list  user:用户
     * @log_list  ipaddr:ip地址
     * @return count:数量
     */
    public function logRecord(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $page = isset($param["page"]) ? intval($param["page"]) : config("page");
        $limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sorting = $param["sorting"] ?? "DESC";
        [$count, $logs] = $this->context->clients->activityPage($uid, $param, $page, $limit, $orderby, $sorting);
        foreach ($logs as &$log) {
            if (!empty($log["port"])) {
                $log["ipaddr"] .= ":" . $log["port"];
            }
        }
        unset($log);
        $returndata = [];
        $returndata["count"] = $count;
        $returndata["log_list"] = AdminLogDescription::rows($logs, "description");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
    }

    /**
     * @title  添加跟踪记录
     * @description 接口说明: 添加跟踪记录
     * @param .name:stime type:int require:1 default:1 other: desc:时间戳(前端除1000,用秒)
     * @param .name:record type:string require:1 default:1 other: desc:记录
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @throws
     * @author wyh
     * @time 2020-11-24
     * @url admin/add_record_log
     * @method POST
     */
    public function addRecordLog(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
        if (empty($client)) {
            return jsonrule(["status" => 400, "msg" => "客户不存在"]);
        }
        if (empty($param["record"])) {
            return jsonrule(["status" => 400, "msg" => "请填写记录"]);
        }
        $record = trim($param["record"]);
        $time = intval($param["stime"]);
        $id = \App\Support\ThinkDbBridge::name("clients_track_record")->insertGetId(["uid" => $uid, "des" => $record, "create_time" => $time ?: time(), "update_time" => 0]);
        if ($id) {
            return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
    }

    /**
     * @title  添加跟踪记录 补充说明
     * @description 接口说明: 添加跟踪记录 补充说明
     * @param .name:id type:int require:1 default:1 other: desc:记录ID
     * @param .name:remark type:string require:1 default:1 other: desc:补充说明
     * @throws
     * @author wyh
     * @time 2020-11-24
     * @url admin/add_remark_log
     * @method POST
     */
    public function addRemarkLog(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $id = intval($param["id"] ?? 0);
        $tmp = \App\Support\ThinkDbBridge::name("clients_track_record")->where("id", $id)->find();
        if (empty($tmp)) {
            return jsonrule(["status" => 400, "msg" => "记录不存在"]);
        }
        if (empty($param["remark"])) {
            return jsonrule(["status" => 400, "msg" => "请填写补充说明"]);
        }
        \App\Support\ThinkDbBridge::name("clients_track_remark")->insert(["track_id" => $id, "remark" => trim($param["remark"]), "create_time" => time()]);
        if ($id) {
            return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
    }

    /**
     * @title  获取跟踪记录
     * @description 接口说明: 获取跟踪记录
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @param .name:start_time type:int require:0 default:1 other: desc:非必传 搜索 开始时间 时间戳(s 除1000)
     * @param .name:end_time type:int require:0 default:1 other: desc:非必传 搜索 结束时间时间 时间戳(s 除1000)
     * @return  track_status:跟踪状态,1待开始，2跟进中，3已完成
     * @return  track_status_zh:跟踪状态,1待开始，2跟进中，3已完成
     * @return  list:记录@
     * @list  id:记录ID
     * @list  des:记录
     * @list  remark:补充说明@
     * @remark  remark:补充说明
     * @list  create_time:创建时间
     * @throws
     * @author wyh
     * @time 2020-11-24
     * @url admin/track_record
     * @method GET
     */
    public function getTrackRecord(Request $request)
    {
        $data = [];
        $track_status = config("client_track_status");
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
        if (empty($client)) {
            return jsonrule(["status" => 400, "msg" => "客户不存在"]);
        }
        if (!($this->context->callbacks["mayAccessClient"])($client)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $list = $this->context->clients->trackingRecords($uid, $param);
        $data["list"] = $list;
        $data["track_status"] = $client["track_status"];
        $data["track_status_zh"] = $track_status[$client["track_status"]] ?? "";
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title  修改跟踪记录状态
     * @description 接口说明: 修改跟踪记录状态
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @param .name:track_status type:int require:1 default:1 other: desc:跟踪状态：1待开始，2跟进中，3已完成
     * @throws
     * @author wyh
     * @time 2020-11-24
     * @url admin/track_status
     * @method POST
     */
    public function clientTrackStatus(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
        if (empty($client)) {
            return jsonrule(["status" => 400, "msg" => "客户不存在"]);
        }
        if (!($this->context->callbacks["mayAccessClient"])($client)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $track_status = intval($param["track_status"] ?? 0);
        if (!in_array($track_status, array_keys(config("client_track_status")))) {
            return jsonrule(["status" => 400, "msg" => "状态只能为1,2,3"]);
        }
        \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["track_status" => $track_status]);
        return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
    }

    /**
     * @title  获取备注
     * @description 接口说明: 获取备注
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @throws
     * @author wyh
     * @time 2020-12-11
     * @url admin/get_client_notes
     * @method GET
     */
    public function getClientNotes(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        $client = ThinkDbBridge::name("clients")->where("id", $uid)->find();
        if (!$client) {
            return jsonrule(["status" => 400, "msg" => "客户不存在"]);
        }
        if (!($this->context->callbacks["mayAccessClient"])($client)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $data = ["notes" => ($client["notes"] ?? "") ?: ""];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title  获取备注
     * @description 接口说明: 获取备注
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @param .name:notes type:string require:1 default:1 other: desc:备注
     * @throws
     * @author wyh
     * @time 2020-12-11
     * @url admin/post_client_notes
     * @method POST
     */
    public function postClientNotes(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"] ?? 0);
        if ($uid <= 0 || !array_key_exists("notes", $param)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["mayAccessClientId"])($uid)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $notes = $param["notes"];
        if (strlen($notes) > 500) {
            return jsonrule(["status" => 400, "msg" => "备注不超过500个字符"]);
        }
        \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["notes" => $notes, "update_time" => time()]);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
