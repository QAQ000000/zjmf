<?php

namespace App\Services\Clients\Admin;

use App\Services\Logic\Currencies;
use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientProfileReader
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 客户资料修改页
     * @description 接口说明:客户资料修改页
     * @param  .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @return profile:客户基本信息@
     * @profile  username:用户名
     * @profile  sex:性别
     * @profile  avatar:头像
     * @profile  profession:职业
     * @profile  signature:个性签名
     * @profile  companyname:所在公司
     * @profile  email:邮件
     * @profile  country:国家
     * @profile  province:省份
     * @profile  city:城市
     * @profile  region:区
     * @profile  address1:具体地址1
     * @profile  postcode:邮编
     * @profile  phone_code:电话区号
     * @profile  phonenumber:电话
     * @profile  currency:使用货币ID
     * @profile  defaultgateway:选择默认支付接口
     * @profile  notes:管理员备注
     * @profile  groupid:用户组ID
     * @profile  status:状态（1激活，0未激活，2关闭）
     * @profile  language:语言
     * @profile  sale_id:销售id
     * @profile  know_us:了解途径
     * @return currencies:货币种类(所有默认值都在profile中找)
     * @return country:国家列表
     * @return areas:区域列表
     * @return sms_country:国际电话区号:nicename(名称)+phone_code(区号)
     * @return gateway:支付方式
     * @return language:语言列表
     * @return sale:销售列表
     * @return client_groups:用户组列表
     * @return client_status:用户状态列表
     * @return customs:用户自定义字段@
     * @customs  id:自定义字段ID
     * @customs  fieldname:字段名称
     * @customs  fieldtype:类型:text 文本框 link 链接 password 密码 dropdown 下拉 tickbox 选项框 textarea 文本区
     * @customs  description:描述
     * @customs  fieldoptions:选项
     * @customs  regexpr:正则匹配
     * @customs  required:1必填，0非必填
     * @customs  sortorder:排序
     * @return custom_value:用户自定义字段的值@
     * @custom_value  id:自定义字段ID
     * @custom_value  value:值
     * @author wyh
     * @url /admin/profile/:client_id
     * @method GET
     */
    public function profile(Request $request)
    {
        $re = [];
        $clientId = $request->input("client_id", $request->route("client_id"));
        if (!($this->context->callbacks["check1"])($clientId)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $customs = $this->context->clients->customFields();
        $client_customs = $this->context->clients->customValues($clientId);
        $profile = $this->context->clients->clientProfile($clientId);
        // 客户不存在时 find() 返回 null（PHP 8 下 array_map(null) 致命错误）
        if (empty($profile)) {
            return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
        }
        $profileFilter = array_map(function ($v) {
            return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
        }, $profile);
        $profileFilter["currency"] = empty($profileFilter["currency"]) ? "" : $profileFilter["currency"];
        $profileFilter["aff_id_uid"] = $this->context->clients->affiliateUid($clientId);
        if ($profileFilter["aff_id_uid"] > 0) {
            $profileFilter["aff_id_username"] = \App\Support\ThinkDbBridge::name("clients")->where("id", $profileFilter["aff_id_uid"])->value("username");
        }
        $profileFilter["aff_id_uid"] = $profileFilter["aff_id_uid"] ?: 0;
        $profileFilter["aff_id_username"] = ($profileFilter["aff_id_username"] ?? "") ?: "";
        $country = config("country.country");
        $language = get_language_list();
        $re["sale"] = get_sale();
        $re["status"] = 200;
        $re["msg"] = lang("SUCCESS MESSAGE");
        $re["profile"] = $profileFilter;
        $re["language"] = $language;
        $re["client_status"] = config("client_status");
        $re["custom"] = $customs;
        $re["custom_value"] = $client_customs;
        return jsonrule($re);
    }

    /**
     * @title 获取推介人
     * @description 接口说明:获取除了自己以外的用户
     * @param .name:username type:int require:0  other: desc:用户名
     * @author xiong
     * @url /admin/profile/getclients/:client_id
     * @method get
     */
    public function getClients(Request $request)
    {
        $clientId = $request->input("client_id", $request->route("client_id"));
        if ((int) $clientId <= 0) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($clientId)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $params = AdminRequestInput::all($request);
        $username = $params["username"] ?? "";
        $where[] = ["id", "<>", $clientId];
        $clents = (new \app\common\model\ClientModel())->checkclient($username, $where);
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $clents]);
    }

    /**
     * @title 创建客户页面
     * @description 接口说明:创建客户页面
     * @return currencies:货币种类(所有默认值都在profile中找)
     * @return country:国家列表
     * @return areas:区域列表
     * @return sms_country:国际电话区号:nicename(名称)+phone_code(区号)
     * @return gateway:支付方式
     * @return language:语言列表
     * @return client_groups:用户组列表
     * @return client_status:用户状态列表（0未激活，1激活，2关闭）
     * @return customs:用户自定义字段@
     * @customs  id:自定义字段ID
     * @customs  fieldname:字段名称
     * @customs  fieldtype:类型:text 文本框 link 链接 password 密码 dropdown 下拉 tickbox 选项框 textarea 文本区
     * @customs  description:描述
     * @customs  fieldoptions:选项
     * @customs  regexpr:正则匹配
     * @customs  required:1必填，0非必填
     * @customs  sortorder:排序
     * @author wyh
     * @url /admin/create_client
     * @method GET
     */
    public function createClient()
    {
        $re = [];
        $currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->select();
        foreach ($currencies as $key => $currency) {
            $currenciesFilter[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $currency);
        }
        $country = config("country.country");
        $language = get_language_list();
        $customs = $this->context->clients->customFields();
        $re["status"] = 200;
        $re["msg"] = lang("SUCCESS MESSAGE");
        $re["currencies"] = $currenciesFilter;
        $re["language"] = $language;
        $re["sale"] = get_sale();
        $re["client_status"] = config("client_status");
        $re["country"] = $country;
        $re["customs"] = $customs;
        return jsonrule($re);
    }

    public function relationUserList()
    {
        $users = model("client")->userList();
        return $users;
    }

    /**
     * @title 单个客户产品
     * @description 接口说明:单个客户产品
     * @param .name:uid type:int require:1 default:1 other: desc:客户ID
     * @param .name:currency type:int require:1 default:1 other: desc:货币id
     * @param .name:search_all type:int require:1 default:1 other: desc:1是否查询全部
     * @param .name:source type:string require:1 default:1 other: desc:工单ticket
     * @param .name:hostid type:int require:1 default:1 other: desc:hostid
     * @return  :客户资料@
     * @return  hosts:产品/服务列表@
     * @hosts  hid:产品/服务ID
     * @hosts  hostname:产品/服务
     * @hosts  amount:金额
     * @hosts  billingcycle:付款周期
     * @hosts  regdate:开通时间
     * @hosts  nextduedate:到期时间
     * @hosts  domainstatus:状态('Pending':待审核,'Active'已激活,'Suspended'已暂停,'Terminated'已终止,'Cancelled'已取消,'Fraud'欺诈,'Completed'已完成)
     * @return  hid:hostid
     * @author wyh
     * @url /admin/hostbyuid
     * @method GET
     */
    public function hostByUid(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = intval($params["uid"] ?? 0);
        if ($uid <= 0) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["mayAccessClientId"])($uid)) {
            return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
        }
        $page = max(1, intval($params["page"] ?? config("page")));
        $limit = max(1, intval($params["limit"] ?? config("limit")));
        if (($params["source"] ?? null) == "ticket") {
            $searchAll = (int) ($params["search_all"] ?? 0) === 1;
            $order = $params["order"] ?? "h.id";
            $sort = $params["sort"] ?? "desc";
            $hostid = intval($params["hostid"] ?? 0);
            [$count, $host_list] = $this->context->clients->ticketHostPage($uid, $searchAll, $page, $limit, $order, $sort);
            $tmp = app(Currencies::class)->getCurrencies();
            $currency = array_column($tmp, null, "id");
            foreach ($host_list as &$v) {
                if ($v["id"] == $hostid) {
                    $v["related"] = 1;
                } else {
                    $v["related"] = 0;
                }
                $v["domainstatus_en"] = $v["domainstatus"];
                $v["billingcycle"] = config("billing_cycle")[$v["billingcycle"]] ?? "";
                $v["billingcycle_en"] = [$v["billingcycle"]];
                if ($v["type"] == "ssl") {
                    $v["status_color"] = config("public.sslDomainStatus")[$v["domainstatus"]]["color"] ?? "";
                    $v["domainstatus"] = config("public.sslDomainStatus")[$v["domainstatus"]]["name"] ?? "";
                } else {
                    $v["status_color"] = config("public.domainstatus")[$v["domainstatus"]]["color"] ?? "";
                    $v["domainstatus"] = config("public.domainstatus")[$v["domainstatus"]]["name"] ?? "";
                }
                $v["amount"] = ($currency[$v["currency"]]["prefix"] ?? "") . $v["amount"] . ($currency[$v["currency"]]["suffix"] ?? "");
                $v["firstpaymentamount"] = ($currency[$v["currency"]]["prefix"] ?? "") . $v["firstpaymentamount"] . ($currency[$v["currency"]]["suffix"] ?? "");
            }
            $result["status"] = 200;
            $result["hosts"] = $host_list;
            $result["total"] = $count;
            return jsonrule($result);
            exit;
        }
        $order = is_string($params["order"] ?? null) ? $params["order"] : "id";
        $sort = $params["sort"] ?? "desc";
        $currencyId = $params["currency"] ?? 0;
        if ($currencyId) {
            $currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("id", $currencyId)->find();
        } else {
            $currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
        }
        $product_type = config("product_type");
        [$count, $hosts] = $this->context->clients->hostPage($uid, $page, $limit, $order, $sort);
        $hostsFilter = [];
        foreach ($hosts as $hkey => $host) {
            $host["host_type"] = $product_type[$host["host_type"]] ?? "";
            $host["billingcycle"] = config("billing_cycle")[$host["billingcycle"]] ?? "";
            if ($host["billingcycle"] == "一次性") {
                $host["amount"] = ($currency["prefix"] ?? "") . $host["firstpaymentamount"] . ($currency["suffix"] ?? "");
            } else {
                $host["amount"] = ($currency["prefix"] ?? "") . $host["amount"] . ($currency["suffix"] ?? "");
            }
            $host["domainstatus_en"] = $host["domainstatus"];
            if ($host["ptype"] == "ssl") {
                $host["status_color"] = config("public.sslDomainStatus")[$host["domainstatus"]]["color"] ?? "";
                $host["domainstatus"] = config("sslDomainStatus")[$host["domainstatus"]] ?? "";
            } else {
                $host["status_color"] = config("public.domainstatus")[$host["domainstatus"]]["color"] ?? "";
                $host["domainstatus"] = config("domainstatus")[$host["domainstatus"]] ?? "";
            }
            $hostsFilter[$hkey] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $host);
        }
        $re["status"] = 200;
        $re["total"] = $count;
        $re["hosts"] = $hostsFilter;
        return jsonrule($re);
    }
}
