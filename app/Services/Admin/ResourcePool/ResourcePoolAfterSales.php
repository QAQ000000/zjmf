<?php

namespace App\Services\Admin\ResourcePool;

use App\Support\ThinkDbBridge;

final class ResourcePoolAfterSales
{
    private const UPLOAD_DIRECTORY = CMF_ROOT . "public/upload/tmp/";

    public function __construct(private readonly ResourcePoolAccount $account)
    {
    }

    public function caseDetails(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/afterSaleDetail", $param, 30, "GET");
        return jsonrule($res);
    }

    public function refundDetails(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/refundDetail", $param, 30, "GET");
        if ($res["status"] == 200) {
            $refund = $res["data"]["refund"];
            $amount = $refund["amount"];
            $subtotal = $refund["subtotal"];
            $percent = bcdiv($amount, $subtotal, 20);
            $hids = [$refund["hostid"], $refund["vhostid"]];
            $invoice = ThinkDbBridge::name("invoices")->alias("a")->field("a.subtotal")->leftJoin("invoice_items b", "a.id=b.invoice_id")->leftJoin("upgrades c", "b.rel_id=c.id")->leftJoin("host d", "(b.rel_id=d.id AND b.type in ('host','renew')) OR (c.relid=d.id AND b.type in ('upgrade'))")->leftJoin("products e", "d.productid=e.id")->where("e.zjmf_api_id", $id)->whereIn("d.dcimid", $hids)->find();
            $res["data"]["refund"]["amount"] = $refund["agent_amount"];
            $res["data"]["refund"]["subtotal"] = $invoice["subtotal"];
        }
        return jsonrule($res);
    }

    public function requestRefund(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/resourcerefundfromagent", $param);
        return jsonrule($res);
    }

    public function openCase(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $file = [];
        if (!empty($param["agent_img"]) && is_array($param["agent_img"])) {
            $upload = new \app\common\logic\Upload();
            foreach ($param["agent_img"] as $item) {
                $ret = $upload->moveTo($item, self::UPLOAD_DIRECTORY);
                if (isset($ret["error"])) {
                    return jsons(["status" => 400, "mag" => "文件上传失败"]);
                }
                $agent_img = self::UPLOAD_DIRECTORY . $item;
                $file["agent_img"][] = $agent_img;
            }
        }
        unset($param["agent_img"]);
        if (!empty($file["agent_img"])) {
            $res = zjmfCurlHasFile($id, "resource/resourceaftersalefromagent", $param, 30, $file);
        } else {
            $res = zjmfCurl($id, "resource/resourceaftersalefromagent", $param);
        }
        if ($res["status"] == 200) {
            foreach (($file["agent_img"] ?? []) as $item2) {
                if ($item2 && file_exists($item2)) {
                    unlink($item2);
                }
            }
            return jsonrule(["status" => 200, "msg" => "请求成功"]);
        } else {
            return jsonrule(["status" => 400, "msg" => $res["msg"]]);
        }
    }

    public function cancelCase(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/resourceunaftersalefromagent", $param);
        return jsonrule($res);
    }

    public function tickets(array $params)
    {
        $api = $this->account->requireResourceAccount();

        $limit = input("get.limit", 50, "int");
        $page = input("get.page", 1, "int");
        $order = isset($params["order"][0]) ? trim($params["order"]) : "a.last_reply_time";
        $sort = isset($params["sort"][0]) ? trim($params["sort"]) : "DESC";
        $where[] = ["merged_ticket_id", "=", "0"];
        $tmp = model("TicketDepartmentAdmin")->getAllow();
        if (isset($params["dptid"][0]) && in_array($params["dptid"], $tmp)) {
            $where[] = ["dptid", "=", $params["dptid"], "AND"];
        } else {
            $where[] = ["dptid", "in", $tmp, "AND"];
        }
        if (isset($params["uid"][0]) && $params["uid"] > 0) {
            $where[] = ["a.uid", "=", \intval($params["uid"]), "AND"];
        }
        if (isset($params["priority"][0])) {
            $where[] = ["priority", "=", $params["priority"], "AND"];
        }
        if (isset($params["email"][0])) {
            $where[] = ["a.email", "=", $params["email"], "AND"];
        }
        if (isset($params["content"][0])) {
            $tmp = sprintf("%%%s%%", $params["content"]);
            $where[] = ["content|a.title", "like", $tmp, "OR"];
        }
        if (isset($params["tid"][0]) && $params["tid"] > 0) {
            $where[] = ["tid", "=", \intval($params["tid"]), "AND"];
        }
        if (isset($params["status"]) && $params["status"] > 0) {
            if ($params["status"] == 1) {
                $params["status"] = [1, 3];
            }
            $params["status"] = is_array($params["status"]) ? $params["status"] : [$params["status"]];
            $where[] = ["a.status", "in", $params["status"], "AND"];
        } else {
            if (!isset($params["status"]) || $params["status"] == "pending") {
                $where[] = ["a.status", "in", [1, 3, 5], "AND"];
            }
        }
        $api_id = intval($api["id"]);
        $other_where = function (\think\db\Query $query) use($api_id) {
            $query->where("p.api_type", "zjmf_api")->where("p.zjmf_api_id", $api_id);
        };
        $data = ThinkDbBridge::name("ticket")->alias("a")->field("a.id,a.tid,a.uid,a.admin_unread,a.title,a.name,a.status,a.create_time,a.is_deliver,a.is_receive,a.handle,t.color as statusColor,t.title as status_title,a.last_reply_time,b.user_login flag_admin,c.name department_name,d.username user_name,e.user_login handle_name")->leftJoin("user b", "a.flag=b.id")->leftJoin("ticket_department c", "a.dptid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("ticket_status t", "a.status = t.id")->leftJoin("user e", "a.handle=e.id")->leftJoin("host h", "a.host_id = h.id")->leftJoin("products p", "h.productid = p.id")->where($where)->where($other_where)->page($page)->order($order, $sort)->limit($limit)->select()->toArray();
        $count = ThinkDbBridge::name("ticket")->alias("a")->leftJoin("user b", "a.flag=b.id")->leftJoin("ticket_department c", "a.dptid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("ticket_status t", "a.status = t.id")->leftJoin("user e", "a.handle=e.id")->leftJoin("host h", "a.host_id = h.id")->leftJoin("products p", "h.productid = p.id")->where($where)->where($other_where)->count();
        foreach ($data as $k => $v) {
            if ($v["status"] == 3 && $v["is_receive"] == 1) {
                $ticket_reply = ThinkDbBridge::name("ticket_reply")->where("tid", $v["id"])->order("id", "desc")->find();
                if (($ticket_reply["is_receive"] ?? 0) == 1 && ($ticket_reply["source"] ?? null) == 0) {
                    $data[$k]["deliver_status"] = 1;
                    $data[$k]["deliver_status_title"] = "下游已回复";
                }
            } else {
                if ($v["status"] == 2 && $v["is_deliver"] == 1) {
                    $ticket_reply = ThinkDbBridge::name("ticket_reply")->where("tid", $v["id"])->order("id", "desc")->find();
                    if (($ticket_reply["is_receive"] ?? 0) == 1 && ($ticket_reply["source"] ?? null) == 1) {
                        $data[$k]["deliver_status"] = 2;
                        $data[$k]["deliver_status_title"] = "上游已回复";
                    }
                }
            }
            $data[$k]["user_name"] = !empty($v["uid"]) ? $v["user_name"] : $v["name"];
            $data[$k]["format_time"] = date("Y-m-d H:i:s", $v["last_reply_time"]);
            $data[$k]["flag_admin"] = $v["flag_admin"] ?: "";
            unset($data[$k]["name"]);
        }
        $status = ThinkDbBridge::name("ticket_status")->select();
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        $result["data"] = ["limit" => $limit, "ticket_status" => $status, "page" => $page, "sum" => $count, "max_page" => ceil($count / $limit), "list" => $data];
        return jsonrule($result);
    }

    public function submitEvaluation(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $file = [];
        if (!empty($param["img"]) && is_array($param["img"])) {
            $upload = new \app\common\logic\Upload();
            foreach ($param["img"] as $item) {
                $ret = $upload->moveTo($item, self::UPLOAD_DIRECTORY);
                if (isset($ret["error"])) {
                    return jsons(["status" => 400, "mag" => "文件上传失败"]);
                }
                $img = self::UPLOAD_DIRECTORY . $item;
                $file["img"][] = $img;
            }
        }
        unset($param["img"]);
        if (!empty($file["img"])) {
            $res = zjmfCurlHasFile($id, "resource/evaluation", $param, 30, $file);
        } else {
            $res = zjmfCurl($id, "resource/evaluation", $param, 30, "POST");
        }
        if ($res["status"] == 200) {
            foreach (($file["img"] ?? []) as $item2) {
                if ($item2 && file_exists($item2)) {
                    unlink($item2);
                }
            }
            return jsonrule(["status" => 200, "msg" => "请求成功"]);
        } else {
            return jsonrule(["status" => 400, "msg" => $res["msg"]]);
        }
    }
}
