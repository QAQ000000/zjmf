<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientCancellation
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title  请求取消列表
     * @description 接口说明: 请求取消列表
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @throws
     * @author wyh
     * @url admin/request_cancel_list
     * @method get
     */
    public function requestCancelList(Request $request)
    {
        $params = $data = AdminRequestInput::all($request);
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        $type = ["Immediate" => "立即", "Endofbilling" => "到期"];
        if (!in_array($order, ["username", "companyname", "create_time", "name", "domain", "dedicatedip", "type", "reason", "domainstatus", "nextduedate"])) {
            $order = "a.id";
        }
        if ($order == "create_time") {
            $order = "a.create_time";
        } elseif ($order == "type") {
            $order = "a.type";
        } elseif ($order == "name") {
            $order = "d.name";
        } elseif ($order == "reason") {
            $order = "a.reason";
        } elseif ($order == "domainstatus") {
            $order = "b.domainstatus";
        }
        $scope = ($this->context->callbacks["restrictsClientScope"])() ? $this->context->str : null;
        [$count, $list, $hostsById] = $this->context->clients->cancelRequestPage($scope, $page, $limit, $order, $sort);
        $billingcycle = config("billing_cycle");
        foreach ($list as &$row) {
            $row["type"] = $type[$row["type"]] ?? "";
            $row["company_status"] = config("client_certifi_status")[$row["company_status"]];
            $row["person_status"] = config("client_certifi_status")[$row["person_status"]];
            $row["cancel_status"] = config("cancel_requests_status")[$row["cancel_status"]];
            $row["domainstatus"] = config("public.domainstatus")[$row["domainstatus"]] ?? [];
            $host = $hostsById[$row["hid"]] ?? null;
            if ($host !== null) {
                $host["billingcycle"] = $billingcycle[$host["billingcycle"]];
                $host["firstpaymentamount"] = $host["prefix"] . $host["firstpaymentamount"] . $host["suffix"];
            }
            $row["hosts"] = $host === null ? [] : [$host];
        }
        unset($row);
        $data = ["total" => $count ?? 0, "list" => $list ?? []];
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title  取消请求原因管理
     * @description 接口说明: 取消请求原因管理
     * @throws
     * @author wyh
     * @url admin/request_cancel_reason
     * @method get
     */
    public function requestCancelReason()
    {
        $cancel_reason = \App\Support\ThinkDbBridge::name("cancel_reason")->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $cancel_reason]);
    }

    /**
     * @title  取消请求原因增加修改
     * @description 接口说明: 取消请求原因增加修改
     * @param .name:type type:int require:1 default:1 other: desc:1添加2修改
     * @param .name:id type:int require:1 default:1 other: desc:id
     * @param .name:reason type:int require:1 default:10 other: desc:原因
     * @throws
     * @author wyh
     * @url admin/request_cancel_reason_post
     * @method post
     */
    public function requestCancelReasonPost(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $data = $params["reason"] ?? [];
        if (!is_array($data)) {
            return jsonrule(["status" => 400, "msg" => lang("FORMAT_ERROR")]);
        }
        foreach ($data as $key => $val) {
            if (!is_array($val) || !array_key_exists("reason", $val)) {
                return jsonrule(["status" => 400, "msg" => lang("FORMAT_ERROR")]);
            }
            if (empty($val["id"])) {
                $id = \App\Support\ThinkDbBridge::name("cancel_reason")->insertGetId(["reason" => htmlspecialchars_decode($val["reason"])]);
                active_log(sprintf($this->context->lang["Usermanage_add_reason"], $id, $val["reason"]));
            } else {
                $cr = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val["id"])->find();
                if (empty($cr)) {
                    return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
                }
                $desc = "";
                $data1 = ["reason" => htmlspecialchars_decode($val["reason"])];
                if ($cr["reason"] != $data1["reason"]) {
                    $desc .= "原因由:“" . $cr["reason"] . "”改为“" . $data1["reason"] . "”，";
                }
                $res = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val["id"])->update($data1);
                if ($desc != "") {
                    active_log(sprintf($this->context->lang["Usermanage_edit_reason"], $res, $desc));
                }
            }
        }
        $del = $params["del"] ?? [];
        if (!is_array($del)) {
            return jsonrule(["status" => 400, "msg" => lang("FORMAT_ERROR")]);
        }
        foreach ($del as $key => $val) {
            $cancel = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val)->find();
            if (empty($cancel)) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            active_log(sprintf($this->context->lang["Usermanage_del_reason"], $val, $cancel["reason"]));
            \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val)->delete();
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 删除请求原因
     * @description 接口说明: 删除请求原因
     * @param .name:id type:int require:1 default:1 other: desc:id
     * @throws
     * @author lgd
     * @url admin/del_reason
     * @method get
     */
    public function DelReason(Request $request)
    {
        $params = $data = AdminRequestInput::all($request);
        $id = $params["id"] ?? "";
        $cancel = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $id)->find();
        if (empty($cancel)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        active_log(sprintf($this->context->lang["Usermanage_del_reason"], $id, $cancel["reason"] ?? ""));
        \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $id)->delete();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title  删除取消请求
     * @description 接口说明: 删除取消请求
     * @param .name:id type:int require:1 default:1 other: desc:id
     * @throws
     * @author wyh
     * @url admin/request_cancel_list/:id
     * @method DELETE
     */
    public function deleteCancelRequest(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $id = intval($param["id"] ?? 0);
        if (!$id) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $cancel = $this->context->clients->cancelRequestHostStatus($id);
        if (empty($cancel)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if ($cancel["domainstatus"] == "Deleted") {
            return jsonrule(["status" => 400, "msg" => "取消已被删除"]);
        }
        \App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $id)->delete();
        return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
    }
}
