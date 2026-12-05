<?php

namespace App\Services\Tickets\Admin;

/** Admin ticket use cases behind the existing controller and department checks. */
final class ClientHostLookup
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 工单信息获取产品
     * @description 工单信息获取产品
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段,username,create_time,gateway,description,amount_in,fees,amount_out
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @param .name:uid type:int require:1 default: other: desc:用户id
     * @param .name:hostid type:int require:1 default: other: desc:hostid
     * @author lgd
     * @url         admin/ticket_detail_host
     * @method      GET
     * @time        2020-10-09
     */
    public function getTicketDetailHost()
    {
        $params = request()->query();
        $page = max(1, intval($params["page"] ?? config("page")));
        $uid = intval($params["uid"] ?? 0);
        $limit = max(1, intval($params["limit"] ?? config("limit")));
        if ($uid <= 0) {
            return jsonrule(["status" => 406, "msg" => "用户不能为空"]);
        }
        if (!$this->context->mayAccessClientId($uid)) {
            return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
        }
        $order = $params["order"] ?? "h.id";
        $sort = $params["sort"] ?? "desc";
        $hostid = intval($params["hostid"] ?? 0);
        $host_list = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.initiative_renew,h.domain,h.uid,h.regdate as create_time,h.productid,h.billingcycle,h.domain,h.payment,h.nextduedate,h.amount,h.domainstatus,c.username,p.name as productname,c.currency,p.type,h.serverid")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("clients c", "c.id=h.uid")->where("h.uid", $uid)->order("h.id", "desc")->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.initiative_renew,h.domain,h.uid,h.regdate as create_time,h.productid,h.billingcycle,h.domain,h.payment,h.nextduedate,h.amount,h.domainstatus,c.username,p.name as productname,c.currency,p.type,h.serverid")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("clients c", "c.id=h.uid")->where("h.uid", $uid)->order("h.id", "desc")->count();
        $tmp = \App\Support\ThinkDbBridge::name("currencies")->select()->toArray();
        $currency = array_column($tmp, null, "id");
        foreach ($host_list as &$v) {
            if ($v["id"] == $hostid) {
                $v["related"] = 1;
            } else {
                $v["related"] = 0;
            }
            $v["billingcycle"] = config("billing_cycle")[$v["billingcycle"]] ?? "";
            $v["status_color"] = config("public.domainstatus")[$v["domainstatus"]]["color"] ?? "";
            $v["domainstatus"] = config("public.domainstatus")[$v["domainstatus"]]["name"] ?? "";
            $v["amount"] = ($currency[$v["currency"]]["prefix"] ?? "") . $v["amount"] . ($currency[$v["currency"]]["suffix"] ?? "");
        }
        $result["status"] = 200;
        $result["data"] = $host_list;
        $result["total"] = $count;
        return jsonrule($result);
    }
}
