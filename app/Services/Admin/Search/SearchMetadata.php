<?php

namespace App\Services\Admin\Search;

use App\Support\ThinkDbBridge;

/** Filter choices and table fields for the legacy advanced-search page. */
final class SearchMetadata
{
    public function __construct(private readonly SearchContext $context) {}

    /**
     * 时间 2020/9/08 16:48
     * @title 条件搜索页面
     * @desc void
     * @url tablelist
     * @method  get
     * @return  array list - 搜索返回列表
     * @author lgd
     * @version v1
     */
    public function tableList()
    {
        $users = (new \app\common\model\ClientModel())->clientList("id as value,username as label");
        $data1["clientlist"] = $users;
        $list = \App\Support\ThinkDbBridge::name("user")->field("id as value,user_nickname as label")->where("is_sale", 1)->select()->toArray();
        $data1["salelist"] = $list;
        $list = \App\Support\ThinkDbBridge::name("client_groups")->field("id as value,group_name as label")->select()->toArray();
        $data1["client_group"] = $list;
        $type_arr = config("billing_cycle");
        $arr = [];
        foreach ($type_arr as $k => $v) {
            $arr[] = ["value" => $k, "label" => $v];
        }
        $data1["product_billingcycle"] = $arr;
        $product_groups = ThinkDbBridge::name("product_groups")->field("id as value,name as label")->select()->toArray();
        $byGroup = [];
        if ($product_groups !== []) {
            foreach (ThinkDbBridge::name("products")->field("id as value,name as label,gid")->whereIn("gid", array_column($product_groups, "value"))->select() as $product) {
                $gid = $product['gid'];
                unset($product['gid']);
                $byGroup[$gid][] = $product;
            }
        }
        $product_list = [];
        foreach ($product_groups as $group) {
            $group['clild'] = $byGroup[$group['value']] ?? [];
            $product_list[] = $group;
        }
        $data1["product_list"] = $product_list;
        $type_arr = config("domainstatus");
        $arr = [];
        foreach ($type_arr as $k => $v) {
            $arr[] = ["value" => $k, "label" => $v];
        }
        $data1["product_domainstatus"] = $arr;
        $type_arr = config("product_type");
        $arr = [];
        foreach ($type_arr as $k => $v) {
            $arr[] = ["value" => $k, "label" => $v];
        }
        $data1["product_type"] = $arr;
        $status = \App\Support\ThinkDbBridge::name("ticket_status")->field("id as value,title as label")->select()->toArray();
        $data1["Ticket_status"] = $status;
        $ids = (new \app\admin\model\TicketDepartmentAdminModel())->getAllow();
        $list = \App\Support\ThinkDbBridge::name("ticket_department")->field("id as value,name as label")->where("id", "in", $ids)->select();
        $data1["Ticket_department"] = $list;
        $type_arr = config("invoice_type_all");
        $arr = [];
        foreach ($type_arr as $k => $v) {
            $arr[] = ["value" => $k, "label" => $v];
        }
        $data1["invoice_type"] = $arr;
        $type_arr = config("invoice_payment_status");
        $arr = [];
        foreach ($type_arr as $k => $v) {
            $arr[] = ["value" => $k, "label" => $v["name"]];
        }
        $data1["Invoice_status"] = $arr;
        $time_type = config("time_type1");
        $time_types = [];
        foreach ($time_type as $k => $v) {
            $time_types[$k] = ["value" => $v["nextduedate"], "label" => $v["name"]];
        }
        $data1["Order_time_type"] = $time_types;
        return jsons(["status" => 200, "name" => $this->context->tables, "data" => $this->context->fields, "search" => $data1]);
    }
}
