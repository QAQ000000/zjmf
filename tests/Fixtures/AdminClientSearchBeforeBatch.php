<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

use App\Support\ThinkDbBridge;

/** Client search rows, custom fields, counts, and the existing sales scope. */
final class AdminClientSearchBeforeBatch
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchClients_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $where = [];
        $param = [];
        if ($flag == 0) {
            $key = $key[0];
            $where[] = [$key, "=", $value];
        } else {
            $param = $key;
            $key = $key[0];
        }
        $total = \App\Support\ThinkDbBridge::name("clients")->alias("cli")->field("cli.id,cli.id as url,cli.username,cli.sale_id,cg.group_colour,cli.companyname,cli.phonenumber,cli.email,cli.create_time,cli.qq,
            cc.status as company_status,cp.status as person_status,wu.id as wechat_id,cli.lastlogin,cli.status as client_status,u.user_nickname")->leftJoin("certifi_company cc", "cc.auth_user_id = cli.id")->leftJoin("certifi_person cp", "cp.auth_user_id = cli.id")->leftJoin("wechat_user wu", "cli.wechat_id = wu.id")->leftJoin("client_groups cg", "cg.id = cli.groupid")->leftJoin("user u", "cli.sale_id=u.id");
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $total->whereIn("cli.id", $this->context->scope->str);
        }
        $total = $total->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        })->where($where)->count();
        $list = \App\Support\ThinkDbBridge::name("clients")->alias("cli")->fieldRaw("LENGTH(substring_index(" . $key . ",?,1)) as order1,LENGTH(" . $key . ") as order2,cli.id,cli.id as url,cli.username,cli.sale_id,cg.group_colour,cli.companyname,cli.phonenumber,cli.email,cli.create_time,cli.qq,
            cc.status as company_status,cp.status as person_status,wu.id as wechat_id,cli.lastlogin,cli.status as client_status,u.user_nickname", [is_array($value) ? implode(",", $value) : $value])->leftJoin("certifi_company cc", "cc.auth_user_id = cli.id")->leftJoin("certifi_person cp", "cp.auth_user_id = cli.id")->leftJoin("wechat_user wu", "cli.wechat_id = wu.id")->leftJoin("client_groups cg", "cg.id = cli.groupid")->leftJoin("user u", "cli.sale_id=u.id")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $url = "#/customer-view/abstract?id=" . $value;
            return $url;
        })->where($where);
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $list->whereIn("cli.id", $this->context->scope->str);
        }
        $list = $list->order("order1,order2")->order("cli.create_time", "desc")->page($page)->limit($limit)->select()->toArray();
        $listFilter = [];
        $sale = array_column(get_sale(), "user_nickname", "id");
        foreach ($list as $key => $value) {
            $host_total = \App\Support\ThinkDbBridge::name("host")->where("uid", $value["id"])->count();
            $host_active = \App\Support\ThinkDbBridge::name("host")->where("uid", $value["id"])->where("domainstatus", "Active")->count();
            $value["host_total"] = $host_active . "(" . $host_total . ")";
            $value["status"] = $value["client_status"];
            $value["sale"] = $sale[$value["sale_id"]] ?? (object) [];
            $value["client_status"] = config("client_status")[$value["client_status"]]["status"];
            $value["company_status"] = config("client_certifi_status")[$value["company_status"]];
            $value["person_status"] = config("client_certifi_status")[$value["person_status"]];
            $value["wechat_id"] = empty($value["wechat_id"]) ? lang("USER_WECHAT_NO") : lang("USER_WECHAT_IS");
            $listFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $value);
        }
        return ["total" => $total, "data" => $listFilter];
    }

    public function searchClients_left_custom($page, $limit, $custom = [])
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $obj = \App\Support\ThinkDbBridge::name("clients")->alias("cli")->field("cli.id,cli.id as url,cli.username,cli.sale_id,cg.group_colour,cli.companyname,cli.phonenumber,cli.email,cli.create_time,cli.qq,
            cc.status as company_status,cp.status as person_status,wu.id as wechat_id,cli.lastlogin,cli.status as client_status,u.user_nickname")->leftJoin("certifi_company cc", "cc.auth_user_id = cli.id")->leftJoin("certifi_person cp", "cp.auth_user_id = cli.id")->leftJoin("wechat_user wu", "cli.wechat_id = wu.id")->leftJoin("client_groups cg", "cg.id = cli.groupid")->leftJoin("user u", "cli.sale_id=u.id");
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $obj->whereIn("cli.id", $this->context->scope->str);
        }
        if (!empty($custom)) {
            $obj = $obj->leftJoin("customfieldsvalues cfv", "cfv.relid = cli.id")->leftJoin("customfields cf", "cf.id = cfv.fieldid")->where("cf.type", "client")->where("cf.id", array_keys($custom)[0])->where("cfv.value", "like", "%" . array_values($custom)[0] . "%");
        }
        $total = $obj->count();
        $list = $obj->withAttr("url", function ($value, $data) {
            $url = "#/customer-view/abstract?id=" . $value;
            return $url;
        })->order("cli.create_time", "desc")->page($page)->limit($limit)->select()->toArray();
        $listFilter = [];
        $sale = array_column(get_sale(), "user_nickname", "id");
        foreach ($list as $key => $value) {
            $host_total = \App\Support\ThinkDbBridge::name("host")->where("uid", $value["id"])->count();
            $host_active = \App\Support\ThinkDbBridge::name("host")->where("uid", $value["id"])->where("domainstatus", "Active")->count();
            $value["host_total"] = $host_active . "(" . $host_total . ")";
            $value["status"] = $value["client_status"];
            $value["sale"] = $sale[$value["sale_id"]] ?? (object) [];
            $value["client_status"] = config("client_status")[$value["client_status"]]["status"];
            $value["company_status"] = config("client_certifi_status")[$value["company_status"]];
            $value["person_status"] = config("client_certifi_status")[$value["person_status"]];
            $value["wechat_id"] = empty($value["wechat_id"]) ? lang("USER_WECHAT_NO") : lang("USER_WECHAT_IS");
            $listFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $value);
        }
        return ["total" => $total, "data" => $listFilter];
    }
}
