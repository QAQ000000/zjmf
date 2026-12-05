<?php

namespace App\Services\Admin\Pages;

use Closure;

/** Assemble legacy client page data while the controller retains rendering and pagination. */
final class ClientDetailPages
{
    public function __construct(
        private readonly Closure $pagination,
        private readonly Closure $unwrapResponse,
    ) {}

    /**
     * 客户摘要
     * @param Request $request
     * @return mixed|string
     */
    public function clientssummary(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = ($this->unwrapResponse)($UserManage->profile(request()));
        return $res;
    }

    /**
     * 个人资料
     * @param Request $request
     * @return mixed|string
     */
    public function clientsprofile(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $common = controller("admin/common");
        $getwaysRes = $common->getGetways();
        $result["getways"] = $getwaysRes["gateway"];
        $clientGroupsRes = $common->getClientGroups();
        $result["client_groups"] = $clientGroupsRes["client_groups"];
        $smsCountryRes = $common->getSmsCountry();
        $result["sms_country"] = $smsCountryRes["sms_country"];
        $UserManage = controller("admin/UserManage");
        $res = ($this->unwrapResponse)($UserManage->profile(request()));
        $custom = $res["custom"] ?? [];
        $custom_value = $res["custom_value"] ?? [];
        foreach ((array) $custom as &$item) {
            foreach ((array) $custom_value as $val) {
                if ($val["id"] == $item["id"]) {
                    $item["value"] = $val["value"];
                    $item["cid"] = $val["id"];
                }
            }
            if ($item["fieldtype"] == "dropdown") {
                $item["fieldoptions"] = explode(",", $item["fieldoptions"]);
            }
        }
        $res["custom"] = $custom;
        return $res;
    }

    /**
     * 产品与服务
     * @param Request $request
     * @return mixed|string
     */
    public function clientsservices(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->currency = ($param["currency"] ?? null) ?: 1;
        $request->limit = ($param["limit"] ?? null) ?: 10;
        $result["titleList"] = ["id", "产品/服务", "IP", "金额", "产品类型", "付款周期", "订购时间", "到期时间", "状态", "操作"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $result["total"] = 0;
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->hostByUid(request());
        $result["pageSize"] = ($this->pagination)($res["hosts"], 10, $result["page"], $result["total"]);
        foreach ($res["hosts"] as &$item) {
            $item["regdate"] = date("Y-m-d H:i:s", $item["regdate"]);
            $item["nextduedate"] = date("Y-m-d H:i:s", $item["nextduedate"]);
        }
        $result["data"] = $res["hosts"];
        return $result;
    }

    /**
     * 账单
     * @param Request $request
     * @return mixed|string
     */
    public function clientsinvoices(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["uid"] = $param["uid"];
        $invoice = controller("admin/invoice");
        $searchPage = $invoice->searchPage();
        $gateway = [["label" => "", "value" => ""]];
        foreach ($searchPage["gateway"] as $key => $cc) {
            $gateway[] = ["label" => $cc["title"], "value" => $cc["name"]];
        }
        $status = [["label" => "", "value" => ""]];
        foreach ($searchPage["invoice_payment_status"] as $key => $cc) {
            $status[] = array_merge(["label" => $cc["name"], "value" => $key], ["color" => $cc["color"]]);
        }
        $result["titleList"] = ["账单ID", "账单生成日", "账单预期日", "账单支付日", "总计", "支付方式", "状态", "账单类型", "操作"];
        $result["btnText"] = "添加账单";
        $result["seachList"] = [["type" => "date", "label" => "账单生成日", "name" => "create_time", "content" => ""], ["type" => "date", "label" => "账单逾期日", "name" => "due_time", "content" => ""], ["type" => "select", "label" => "付款方式", "name" => "payment", "content" => "", "list" => $gateway], ["type" => "date", "label" => "账单支付日", "name" => "paid_time", "content" => ""], ["type" => "select", "label" => "付款状态", "name" => "status", "content" => "", "list" => $status], ["type" => "text", "label" => "总计从", "name" => "subtotal_small", "content" => ""], ["type" => "text", "label" => "至", "name" => "subtotal_big", "content" => ""]];
        $result["modalTitle"] = $result["btnText"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $result["total"] = 0;
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->userInvoice(request());
        $result["pageSize"] = ($this->pagination)($res["invocies"], 10, $result["page"], $result["total"]);
        foreach ($res["invocies"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
            $item["due_time"] = date("Y-m-d H:i:s", $item["due_time"]);
        }
        $result["data"] = $res["invocies"];
        return $result;
    }

    /**
     * 交易记录
     * @param Request $request
     * @return mixed|string
     */
    public function clientstransactions(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["titleList"] = ["ID", "交易记录号", "交易记录生成日", "付款方式", "描述", "收入", "手续费", "支出", "操作"];
        $result["btnText"] = "添加交易记录";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $account = controller("admin/account");
        $res = $account->index();
        $result["pageSize"] = ($this->pagination)($res["data"], 10, $result["page"], $res["page"]["total"]);
        $result["amount_in"] = $res["count"]["CNY"]["amount_in"];
        $result["amount_out"] = $res["count"]["CNY"]["amount_out"];
        $result["fees"] = $res["count"]["CNY"]["fees"];
        $result["surplus"] = $res["count"]["CNY"]["surplus"];
        $data = [];
        foreach ($res["data"] as $key => &$item) {
            $item["pay_time"] = date("Y-m-d H:i:s", $item["pay_time"]);
            $data[$key] = $item;
        }
        $result["data"] = $data;
        $result["editData"] = json_encode($data);
        $result["total"] = $res["page"]["total"];
        $create = $account->create();
        $result["currency"] = $create["data"]["currency"];
        $result["gateways"] = $create["data"]["gateways"];
        return $result;
    }

    /**
     * 信用管理
     * @param Request $request
     * @return mixed|string
     */
    public function clientscredit(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 工单
     * @param Request $request
     * @return mixed|string
     */
    public function clientssupporttickets(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["titleList"] = ["ID", "主题", "状态", "部门", "提交时间", "上次回复"];
        $result["btnText"] = "新建工单";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $ticket = controller("admin/ticket");
        $res = $ticket->getClientTicketPage();
        $result["pageSize"] = ($this->pagination)($res["data"]["ticket_data"], 10, $result["page"], $res["data"]["meta"]["total"]);
        foreach ($res["data"]["ticket_data"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["opened_last_month"] = $res["data"]["opened_last_month"];
        $result["opened_last_year"] = $res["data"]["opened_last_year"];
        $result["opened_this_month"] = $res["data"]["opened_this_month"];
        $result["opened_this_year"] = $res["data"]["opened_this_year"];
        $result["data"] = $res["data"]["ticket_data"];
        $result["total"] = $res["data"]["meta"]["total"];
        return $result;
    }

    /**
     * 日志
     * @param Request $request
     * @return mixed|string
     */
    public function clientslog(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["titleList"] = ["ID", "时间", "描述", "用户名", "IP地址"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->logRecord(request());
        if (($res["status"] ?? 200) !== 200) {
            return $res;
        }
        $logs = $res["data"]["log_list"] ?? [];
        $result["total"] = $res["data"]["count"] ?? 0;
        $result["pageSize"] = ($this->pagination)($logs, 10, $result["page"], $result["total"]);
        $result["data"] = $logs;
        return $result;
    }

    /**
     * 通知日志
     * @param Request $request
     * @return mixed|string
     */
    public function clientsnoticelog(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["navTabs"] = [["label" => "短信日志", "name" => "SMS"], ["label" => "邮件日志", "name" => "email"], ["label" => "站内信日志", "name" => "station"]];
        $result["type"] = ($param["type"] ?? null) ?: "SMS";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $logRecord = controller("admin/logRecord");
        if ($result["type"] == "SMS") {
            $result["titleList"] = ["ID", "时间", "短信内容", "用户名", "电话", "是否成功", "失败原因", "IP"];
            $res = $logRecord->getSmsLog();
            $result["pageSize"] = ($this->pagination)($res["data"], 10, $result["page"], $res["count"]);
            foreach ($res["data"] as $key => &$item) {
                $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
            }
            $result["data"] = $res["data"];
            $result["total"] = $res["count"];
        } elseif ($result["type"] == "email") {
            $result["titleList"] = ["ID", "时间", "主题", "收件人", "是否成功", "失败原因", "IP"];
            $res = $logRecord->getEmailLog();
            $result["pageSize"] = ($this->pagination)($res["data"], 10, $result["page"], $res["count"]);
            foreach ($res["data"] as $key => &$item) {
                $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
            }
            $result["data"] = $res["data"];
            $result["total"] = $res["count"];
        } else {
            $result["titleList"] = ["发送时间", "标题", "用户", "状态"];
            $res = $logRecord->getSystemMessageLog($request);
            $result["pageSize"] = ($this->pagination)($res["data"]["list"], 10, $result["page"], $res["data"]["count"]);
            $result["data"] = $res["data"]["list"];
            $result["total"] = $res["data"]["count"];
        }
        return $result;
    }

    /**
     * 附件
     * @param Request $request
     * @return mixed|string
     */
    public function clientsattach(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["titleList"] = ["附件名称", "上传时间", "上传人", "文件名", "备注", "操作"];
        $result["btnText"] = "上传";
        $result["modelTitle"] = $result["btnText"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $Downloads = controller("admin/Downloads");
        $res = $Downloads->getUserDownList($request);
        $result["pageSize"] = ($this->pagination)($res["data"], 10, $result["page"], $res["total"]);
        foreach ($res["data"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["editData"] = json_encode($res["data"]);
        $result["data"] = $res["data"];
        $result["total"] = $res["total"];
        return $result;
    }

    /**
     * 推介计划
     * @param Request $request
     * @return mixed|string
     */
    public function clientsaffiliate(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 跟进状态
     * @param Request $request
     * @return mixed|string
     */
    public function clientscrm(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 产品详情
     * @param Request $request
     * @return mixed|string
     */
    public function clientsviewservices(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $common = controller("admin/common");
        $client_groups = $common->getProductList();
        $promo_code = $common->getPromoCode();
        $gateway = $common->getGetways();
        $host_list = $common->getHostList();
        $ClientsServices = controller("admin/ClientsServices");
        $res = $ClientsServices->index($request);
        return $res;
    }

    /**
     * 工单详情
     * @param Request $request
     * @return mixed|string
     */
    public function clientssupportticketdetail(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 添加账单
     * @param Request $request
     * @return mixed|string
     */
    public function viewinvoices(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 添加订单
     * @param Request $request
     * @return mixed|string
     */
    public function ordersadd(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $result["uid"] = $param["uid"];
        $common = controller("admin/common");
        $getwaysRes = $common->getGetways();
        $result["getways"] = $getwaysRes["gateway"];
        $promoCode = $common->getPromoCode();
        $result["promo_code"] = $promoCode["promo_code"] ?? [];
        $getProductList = $common->getProductList();
        $result["client_groups"] = $getProductList["client_groups"];
        $order = controller("admin/order");
        $clients = $order->getClients();
        $result["clients"] = $clients["data"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }

    /**
     * 新建工单
     * @param Request $request
     * @return mixed|string
     */
    public function createsupporttickets(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $ticket = controller("admin/ticket");
        $res = $ticket->createPage();
        $result["department"] = $res["data"]["department"];
        $result["user"] = $res["data"]["user"];
        $order = controller("admin/order");
        $clients = $order->getClients();
        $result["clients"] = $clients["data"];
        return $result;
    }

    /**
     * 邮件详情
     * @param Request $request
     * @return mixed|string
     */
    public function clientsviewemail(\think\Request $request)
    {
        $param = $request->param();
        if (empty($param["uid"])) {
            $result["errorMsg"] = "缺少必须参数";
            return $result;
        }
        $request->client_id = $param["uid"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->profile(request());
        return $res;
    }
}
