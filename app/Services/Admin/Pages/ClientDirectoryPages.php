<?php

namespace App\Services\Admin\Pages;

use Closure;

/** Assemble legacy client page data while the controller retains rendering and pagination. */
final class ClientDirectoryPages
{
    public function __construct(
        private readonly Closure $pagination,
        private readonly Closure $unwrapResponse,
    ) {}

    /**
     * 客户列表
     * @param Request $request
     * @return mixed|string
     */
    public function clients(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["ID", "姓名", "手机号/邮箱", "服务", "收入/支出", "余额", "创建时间", "客户等级", "创建分组", "状态", "销售"];
        $result["tip"] = "系统内所有客户信息，点击姓名可查看更多详细信息并对客户进行管理。<a href='https://www.idcsmart.com/wiki_list/401.html' target='_blank'>帮助文档</a>";
        $result["btnText"] = "添加客服";
        $result["modalTitle"] = $result["btnText"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->clientList($request->laravelRequest());
        $result["search"] = $res["search"];
        $result["pageSize"] = ($this->pagination)($res["list"], 10, $result["page"], $res["total"]);
        foreach ($res["list"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["data"] = $res["list"];
        return $result;
    }

    /**
     * 实名认证
     * @param Request $request
     * @return mixed|string
     */
    public function clientsauthentication(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["ID", "姓名", "实名认证名称", "身份证号码", "认证方式", "认证类型", "状态/原因", "提交时间", "操作"];
        $result["tip"] = "客户在进行实名认证时提交的信息记录，可在此下载证件及人工审核。<a href='https://www.idcsmart.com/wiki_list/401.html' target='_blank'>帮助文档</a>";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $result["search"] = config("client_certifi_status");
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->cerifyLogList($request->laravelRequest());
        $result["pageSize"] = ($this->pagination)($res["data"]["list"], 10, $result["page"], $res["data"]["total"]);
        foreach ($res["data"]["list"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["total"] = $res["data"]["total"];
        $result["data"] = $res["data"]["list"];
        return $result;
    }

    /**
     * 客户资源池
     * @param Request $request
     * @return mixed|string
     */
    public function clientsresources(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["ID", "客户姓名", "收入", "余额", "创建时间", "添加销售"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $common = controller("admin/common");
        $saleList = $common->saleList();
        $result["saleList"] = $saleList["data"];
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->clientListRe($request->laravelRequest());
        $result["pageSize"] = ($this->pagination)($res["list"], 10, $result["page"], $res["total"]);
        foreach ($res["list"] as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["total"] = $res["total"];
        $result["data"] = $res["list"];
        return $result;
    }

    /**
     * 资源方入驻审核
     * @param Request $request
     * @return mixed|string
     */
    public function resourcepool(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["ID", "姓名", "手机号/邮箱", "服务", "收入/支出", "余额", "创建时间", "客户等级", "创建分组", "状态", "销售"];
        $result["tip"] = "系统内所有客户信息，点击姓名可查看更多详细信息并对客户进行管理。<a href='#'>帮助文档</a>";
        $result["btnText"] = "添加客服";
        $result["modalTitle"] = $result["btnText"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $UserManage = controller("admin/UserManage");
        $res = $UserManage->clientList($request->laravelRequest());
        $list = $res["list"] ?? [];
        $result["search"] = $res["search"] ?? [];
        $result["pageSize"] = ($this->pagination)($list, 10, $result["page"], $res["total"] ?? 0);
        foreach ($list as &$item) {
            $item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
        }
        $result["data"] = $list;
        return $result;
    }

    /**
     * 我的业绩
     * @param Request $request
     * @return mixed|string
     */
    public function salesstatistics(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["客户", "产品", "金额", "提成", "类型"];
        $result["tip"] = "有效查看销售人员的业绩。<a href=\"https://www.idcsmart.com/wiki_list/398.html\" target=\"_blank\">帮助文档</a>";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $sale = controller("admin/sale");
        $saleUsers = $sale->saleUsers();
        $result["saleUsers"] = $saleUsers["list"];
        $timetype = $sale->getTimetype($request);
        $result["timetype"] = $timetype["data"]["time_type"] ?? [];
        $saleStatistics = $sale->statisticsFor($param);
        $result["last_month"] = $saleStatistics["last_month"];
        $result["month"] = $saleStatistics["month"];
        $result["today"] = $saleStatistics["today"];
        $result["week"] = $saleStatistics["week"];
        $saleRecordsNew = $sale->saleRecordsNew();
        $result["last"] = $saleRecordsNew["last"];
        $result["ladder"] = $saleRecordsNew["now_ladder"];
        $result["data"] = $saleRecordsNew["record"];
        $result["type"] = $saleRecordsNew["type"];
        $result["month_sale_total"] = $saleRecordsNew["this_month_sale_total"];
        $result["month_commission_total"] = $saleRecordsNew["this_month_commission_total"];
        $result["total"] = $saleRecordsNew["total"];
        $result["pageSize"] = ($this->pagination)($result["data"], 10, $result["page"], $result["total"]);
        $saleStatistics2 = $sale->statisticsFor(array_replace($param, ["type" => 2]));
        $result["saleStatistics2"] = $saleStatistics2["array"];
        return $result;
    }

    /**
     * 推介计划
     * @param Request $request
     * @return mixed|string
     */
    public function affiliates(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["ID", "姓名(公司名)", "访问数量", "注册数量", "订购数量", "总佣金", "已提现佣金"];
        $result["seachList"] = [["type" => "text", "label" => "客户名", "name" => "username", "content" => ""], ["type" => "text", "label" => "可提现佣金", "name" => "balance", "content" => ""], ["type" => "text", "label" => "访问量", "name" => "visitors", "content" => ""], ["type" => "text", "label" => "已提现佣金", "name" => "withdrawn", "content" => ""], ["type" => "text", "label" => "注册数量", "name" => "registcount", "content" => ""]];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $affiliate = controller("admin/affiliate");
        $res = $affiliate->index($request);
        $result["pageSize"] = ($this->pagination)($res["data"], 10, $result["page"], $res["total"]);
        $result["total"] = $res["total"];
        $result["data"] = $res["data"];
        return $result;
    }

    /**
     * 营销推送
     * @param Request $request
     * @return mixed|string
     */
    public function massmailsms(\think\Request $request)
    {
        $param = $request->param();
        $result["tip"] = "根据不同客户的各种状态、销售、语言、国家及注册时长进行选择推送消息。<a href='https://bbs.idcsmart.com/forum.php?mod=viewthread&tid=67&extra=page%3D1%26filter%3Dtypeid%26typeid%3D7' target='_blank'>帮助文档</a>";
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $sendMessageBatch = controller("admin/sendMessageBatch");
        $searchParams = $sendMessageBatch->getSearchParams();
        $result["api_type"] = $searchParams["data"]["api_type"];
        $result["client_status"] = $searchParams["data"]["client_status"];
        $result["clients"] = $searchParams["data"]["clients"];
        $result["country"] = $searchParams["data"]["country"];
        $result["domainstatus"] = $searchParams["data"]["domainstatus"];
        $result["language"] = $searchParams["data"]["language"];
        $result["products"] = $searchParams["data"]["products"];
        $result["send_method"] = $searchParams["data"]["send_method"];
        $commons = controller("admin/common");
        $common = $commons->common();
        $result["data"] = $common["data"];
        return $result;
    }
}
