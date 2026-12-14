<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientDirectory
{
    public function __construct(private readonly ClientManagementContext $context) {}

    public function getUser(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = isset($params["uid"]) ? intval($params["uid"]) : "";
        if (!$uid) {
            return json(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $client = \App\Support\ThinkDbBridge::name("clients")->field("id,currency,username,companyname,activation,is_open_credit_limit")->where("id", $uid)->find();
        $developer = \App\Support\ThinkDbBridge::name("developer")->where("uid", $uid)->where("status", "Active")->order("id", "desc")->find();
        $client["developer"] = !empty($developer) ? 1 : 0;
        $client["edition"] = getEdition();
        $client["uncertifi"] = checkCertify($uid) ? 1 : 0;
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $client]);
    }

    /**
     * @title 客户列表
     * @description 接口说明:客户列表页(含搜索)
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @param .name:username type:string require:0 default:1 other: desc:按客户名搜索
     * @param .name:companyname type:string require:0 default:1 other: desc:按公司名搜索
     * @param .name:email type:string require:0 default:1 other: desc:按邮件搜索
     * @param .name:phonenumber type:string require:0 default:1 other: desc:按手机号搜索
     * @param .name:status type:string require:0 default:1 other: desc:按客户状态搜索
     * @param .name:qq type:string require:0 default:1 other: desc:按qq搜索
     * @param .name:custom[自定义字段ID] type:array require:0 default:1 other: desc:值
     * @param .name:level type:int require:0 default:1 other: desc:等级ID
     * @return  total:客户总数
     * @return  list:客户列表数据@
     * @return  search:搜索字段+自定义字段搜索 键为ID的是自定义字段
     * @return  search_level:客户等级搜索@
     * @search_level  id:等级ID
     * @search_level  level_name:名称
     * @list  id:客户ID
     * @list  username:客户用户名
     * @list  company:公司
     * @list  phonenumber:手机号
     * @list  email:邮件
     * @list  sale:所属销售
     * @list  amount_in:收入
     * @list  amount_out:支出
     * @list  credit:余额
     * @list  create_time:创建时间
     * @list  company_status:企业认证状态（空：未认证，1已认证，2未通过，3待审核）
     * @list  person_status:个人认证状态（空：未认证，1已认证，2未通过，3待审核）
     * @list  wechat_id:微信绑定（空：未绑定；有值：绑定）
     * @list  lastlogin:最后登录时间
     * @list  client_status:客户状态(1激活，0未激活，2关闭)
     * @list  level:客户等级 新增 20201124
     * @list  track_status:跟踪状态 新增 20201124
     * @list  track_status_zh:跟踪状中文 新增 20201124
     * @list  group_name:客户分类
     * @list  group_colour:客户分类颜色
     * @list  credit_limit:信用额
     * @list  api_open:api状态,1开启，0关闭，2锁定 api_open_zh:对应中文
     * @list  free_products:豁免产品数量
     * @return api_status:第一个搜索框选择API状态时，对应的第二个搜索框数据
     * @return allow_resource_api:当该值为0时,不显示api状态
     * @author wyh
     *
     * @url /admin/client_list
     * @method POST
     */
    public function clientList(Request $request)
    {
        $search1 = ["username" => "姓名", "companyname" => "公司名", "email" => "邮件", "phonenumber" => "手机号", "status" => "客户状态", "qq" => "QQ", "api_status" => "API状态", "client_groups" => "客户分组", "sale" => "销售"];
        $api_status = ["关闭", "开启", "锁定"];
        [$clientGroups, $customfields, $level_search] = $this->context->clients->listingMetadata();
        $clientGroupsFilter = [];
        foreach ($clientGroups as $key => $clientGroup) {
            $clientGroupsFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $clientGroup);
        }
        array_unshift($clientGroupsFilter, ["id" => 0, "group_name" => lang("NULL")]);
        $search2 = [];
        foreach ($customfields as $customfield) {
            $search2[$customfield["id"]] = $customfield["fieldname"];
        }
        $search = $search1 + $search2;
        $params = $data = AdminRequestInput::all($request);
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        if ($order != "amount_in" && $order != "amount_out") {
            $order = "cli." . $order;
        }
        $scope = ($this->context->callbacks["restrictsClientScope"])() ? $this->context->str : null;
        [$total, $list] = $this->context->clients->clientPage($data, $scope, $page, $limit, $order, $sort);
        $listFilter = [];
        $salespeople = get_sale();
        $sale = array_column($salespeople, "user_nickname", "id");
        [$accounts, $hosts, $freeProducts, $balances] = $this->context->clients->listClientTotals(array_column($list, "id"));
        foreach ($list as $key => $value) {
            $uid = $value["id"];
            $value["amount_in"] = round($accounts[$uid]["amount_in"] ?? 0, 2);
            $value["amount_out"] = round($accounts[$uid]["amount_out"] ?? 0, 2);
            $host_total = $hosts[$uid]["total"] ?? 0;
            $host_active = $hosts[$uid]["active"] ?? 0;
            $value["host_total"] = $host_active . "(" . $host_total . ")";
            $value["status"] = $value["client_status"];
            $value["sale"] = $sale[$value["sale_id"]] ?? (object) [];
            $value["client_status"] = config("client_status1")[$value["client_status"]]["name"] ?? "";
            $value["company_status"] = config("client_certifi_status")[$value["company_status"]];
            $value["person_status"] = config("client_certifi_status")[$value["person_status"]];
            $value["wechat_id"] = empty($value["wechat_id"]) ? lang("USER_WECHAT_NO") : lang("USER_WECHAT_IS");
            $value["track_status_zh"] = config("client_track_status")[$value["track_status"]];
            $value["api_open_zh"] = $api_status[$value["api_open"]];
            $value["free_products"] = (int) ($freeProducts[$uid] ?? 0);
            $value["amount_to_be_settled"] = ($balances[$uid]["unsettled"] ?? 0) + 0;
            $unpaid = $balances[$uid]["unpaid"] ?? 0;
            $value["credit_limit_used"] = round($value["amount_to_be_settled"] + $unpaid, 2);
            $listFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $value);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $listFilter, "search" => $search ?? [], "level_search" => $level_search ?? [], "api_status" => $api_status, "seachData" => ["sale" => $salespeople, "client_groups" => $clientGroupsFilter], "allow_resource_api" => configuration("allow_resource_api") ?? 0]);
    }

    /**
     * @title 客户资源列表
     * @description 接口说明:客户资源列表(含搜索)
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @param .name:username type:string require:0 default:1 other: desc:按客户名搜索
     * @param .name:companyname type:string require:0 default:1 other: desc:按公司名搜索
     * @param .name:email type:string require:0 default:1 other: desc:按邮件搜索
     * @param .name:phonenumber type:string require:0 default:1 other: desc:按手机号搜索
     * @param .name:status type:string require:0 default:1 other: desc:按客户状态搜索
     * @param .name:qq type:string require:0 default:1 other: desc:按qq搜索
     * @return total:客户总数
     * @return list:客户列表数据@
     * @list  id:客户ID
     * @list  username:客户用户名
     * @list  amount_in:收入
     * @list  credit:余额
     * @list  create_time:创建时间
     * @author wyh
     *
     * @url /admin/client_list_resource
     * @method GET
     */
    public function clientListRe(Request $request)
    {
        $params = $data = AdminRequestInput::all($request);
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        if ($order != "amount_in" && $order != "amount_out") {
            $order = "cli." . $order;
        }
        $scope = ($this->context->callbacks["restrictsClientScope"])() ? $this->context->str : null;
        [$total, $list] = $this->context->clients->resourceClientPage($data, $scope, $page, $limit, $order, $sort);
        $listFilter = [];
        foreach ($list as $key => $value) {
            $listFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $value);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $listFilter]);
    }

    /**
     * @title 绑定销售
     * @description 接口说明:绑定销售
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @param .name:sale_id type:int require:1 default:1 other: desc:销售ID
     * @author lgd
     * @url /admin/bind_sale
     * @method POST
     */
    public function hostBindSale(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = $params["uid"] ?? 0;
        $sale_id = $params["sale_id"] ?? 0;
        if (empty($uid) || empty($sale_id)) {
            return jsonrule(["status" => 400, "msg" => "用户id或者销售id为空"]);
        }
        $re = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["sale_id" => $sale_id]);
        if ($re) {
            return jsonrule(["status" => 200, "msg" => "绑定成功"]);
        } else {
            return jsonrule(["status" => 400, "msg" => "绑定失败"]);
        }
    }
}
