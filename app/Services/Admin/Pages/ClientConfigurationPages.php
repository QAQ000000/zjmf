<?php

namespace App\Services\Admin\Pages;

use Closure;

/** Assemble legacy client page data while the controller retains rendering and pagination. */
final class ClientConfigurationPages
{
    public function __construct(
        private readonly Closure $pagination,
        private readonly Closure $unwrapResponse,
    ) {}

    /**
     * 客户分组与折扣
     * @param Request $request
     * @return mixed|string
     */
    public function configclientgroups(\think\Request $request)
    {
        $param = $request->param();
        $result["seleTab"] = ($param["seleTab"] ?? null) ?: "client";
        $result["navTabs"] = [["label" => "客户分组", "name" => "client"], ["label" => "商品分组", "name" => "goods"], ["label" => "折扣设置", "name" => "discount"]];
        $result["tip"] = "系统内所有客户信息，点击姓名可查看更多详细信息并对客户进行管理。<a href='https://www.idcsmart.com/wiki_list/400.html' target='_blank'>帮助文档</a>";
        if ($result["seleTab"] == "client") {
            $result["titleList"] = ["客户组名称", "组颜色", "操作"];
            $result["btnText"] = "添加客服分组";
            $result["modalTitle"] = $result["btnText"];
            $ClientGroup = controller("admin/ClientGroup");
            $res = $ClientGroup->index();
            $result["data"] = $res["data"];
            $result["editData"] = json_encode($res["data"]);
        } elseif ($result["seleTab"] == "goods") {
            $result["titleList"] = ["分组名", "操作"];
            $result["btnText"] = "添加分组";
            $result["modalTitle"] = $result["btnText"];
            $result["page"] = ($param["page"] ?? null) ?: 1;
            $product = controller("admin/product");
            $res = $product->groupList();
            $result["pageSize"] = ($this->pagination)($res["list"], 10, $result["page"], $res["total"]);
            $result["data"] = $res["list"];
            $result["editData"] = json_encode($res["list"]);
        } elseif ($result["seleTab"] == "discount") {
        }
        return $result;
    }

    /**
     * 实名设置
     * @param Request $request
     * @return mixed|string
     */
    public function configauthentication(\think\Request $request)
    {
        $param = $request->param();
        $result["tip"] = "系统内所有客户信息，点击姓名可查看更多详细信息并对客户进行管理。<a href='https://bbs.idcsmart.com/forum.php?mod=viewthread&tid=67&extra=page%3D1%26filter%3Dtypeid%26typeid%3D7' target='_blank'>帮助文档</a>";
        $result["seleTab"] = ($param["seleTab"] ?? null) ?: "first";
        $result["navTabs"] = [["label" => "设置", "name" => "first"], ["label" => "接口设置", "name" => "second"]];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $config_certifi = controller("admin/config_certifi");
        $detail = $config_certifi->detail();
        $detail["data"]["certifi_select"] = explode(",", $detail["data"]["certifi_select"]);
        $detail["data"]["edit_certifi_select"] = json_encode($detail["data"]["certifi_select"]);
        $result["data"] = $detail["data"];
        $alipay_three_type = $config_certifi->alipay_three_type();
        $result["alipay_three_type"] = $alipay_three_type["data"];
        $types = $config_certifi->types();
        $result["types"] = $types["data"];
        $type = $config_certifi->type();
        $result["type"] = $type["data"];
        $alipay_biz_code = $config_certifi->alipay_biz_code();
        $result["alipay_biz_code"] = $alipay_biz_code["data"];
        return $result;
    }

    /**
     * 自定义客户字段
     * @param Request $request
     * @return mixed|string
     */
    public function configclientscustomfields(\think\Request $request)
    {
        $param = $request->param();
        $result["tip"] = "此处可以设置自定义字段，并在客户个人资料中显示。";
        $set = controller("admin/set");
        $res = $set->getCustomFields();
        $result["type_list"] = $res["data"]["type_list"];
        $result["customfields"] = $res["data"]["customfields"];
        return $result;
    }

    /**
     * 推介设置
     * @param Request $request
     * @return mixed|string
     */
    public function configaffiliates(\think\Request $request)
    {
        $param = $request->param();
        $result["tip"] = "推荐提成相关设置，用户激活推介计划后，获取推荐链接，访问链接会生成cookie信息。注册时cookie有效则绑定推荐关系，推荐人将会获得佣金奖励。<a href='https://www.idcsmart.com/wiki_list/359.html'>查看帮助文档</a>";
        $config_general = controller("admin/config_general");
        $affiliate = $config_general->getAffiliate();
        $result["data"] = $affiliate["data"]["config_value"];
        return $result;
    }

    /**
     * 客户等级
     * @param Request $request
     * @return mixed|string
     */
    public function configclientslevel(\think\Request $request)
    {
        $param = $request->param();
        $result["titleList"] = ["客户等级", "收入", "购买商品数量", "累计登录次数", "最近登录次数", "续费次数", "最近续费次数", "操作"];
        $result["btnText"] = "添加客服等级";
        $result["modalTitle"] = $result["btnText"];
        $result["page"] = ($param["page"] ?? null) ?: 1;
        $UserLevel = controller("admin/UserLevel");
        $res = $UserLevel->getList();
        $result["pageSize"] = ($this->pagination)($res["data"]["list"], 10, $result["page"], $res["data"]["total"]);
        $result["data"] = $res["data"]["list"];
        $result["editData"] = json_encode($res["data"]["list"]);
        $result["total"] = $res["data"]["total"];
        return $result;
    }
}
