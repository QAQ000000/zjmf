<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class AffiliateLadderSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 阶梯列表页
     * @description 接口说明:阶梯列表页(含搜索)
     * @param .name:page type:int require:1 default:1 other: desc:第几页
     * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
     * @param .name:order type:string require:1 default:10 other: desc:排序字段
     * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
     * @return total:阶梯列表页总数
     * @return list:阶梯列表页数据@
     * @list  group_name:营业额
     * @list  bates:比例
     * @list  is_flag:是否开启
     * @url /admin/affladder
     * @method GET
     */
    public function ladderList()
    {
        $params = $data = $this->context->request->param();
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "turnover";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "ASC";
        $total = \App\Support\ThinkDbBridge::name("affiliate_ladder")->count();
        $list = \App\Support\ThinkDbBridge::name("affiliate_ladder")->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $list]);
    }

    /**
     * @title 添加阶梯
     * @description 接口说明:添加阶梯
     * @author 刘国栋
     * @url /admin/aff/add_affladder
     * @method POST
     * @param .name:turnover type:string require:1 default:0 other: desc:营业额
     * @param .name:bates type:float require:1 default:0 other: desc:比例
     * @param .name:is_flag type:int require:1 default:0 other: desc:是否开启
     */
    public function addAffLadder()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            $data["turnover"] = isset($param["turnover"]) ? floatval($param["turnover"]) : 0;
            $data["bates"] = isset($param["bates"]) ? floatval($param["bates"]) : 0;
            $data["is_flag"] = isset($param["is_flag"]) ? intval($param["is_flag"]) : 0;
            $cid = \App\Support\ThinkDbBridge::name("affiliate_ladder")->insertGetId($data);
            if (!$cid) {
                return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
            }
            active_log_final(sprintf($this->context->language["Aff_admin_addSaleladder"], $cid));
            return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 编辑阶梯页面
     * @description 接口说明:编辑阶梯页面
     * @param .name:id type:int require:1  other: desc:阶梯ID
     * @throws
     * @author 刘国栋
     * @url /admin/aff/edit_affladderpage
     * @method get
     * @return spg:分组@
     * @spg id:组id turnover:营业额 bates:比例 is_flag:是否开启@
     */
    public function editAffLadderPage()
    {
        $params = $this->context->request->param();
        $id = intval($params["id"] ?? 0);
        if (empty($id)) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $spg = \App\Support\ThinkDbBridge::name("affiliate_ladder")->where("id", $id)->find();
        $data = ["ladder" => $spg];
        return jsonrule(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 编辑阶梯
     * @description 接口说明: 编辑阶梯
     * @param .name:id type:int require:1  other: desc:分组ID
     * @param .name:turnover type:string require:1 default:1 other: desc:营业额
     * @param .name:bates type:float require:1 default:0 other: desc:提成比例
     * @param .name:is_flag type:int require:1 default:0 other: desc:是否开启
     * @throws
     * @author lgd
     * @url /admin/aff/edit_affladder
     * @method post
     */
    public function editAffLadder()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            $id = intval($param["id"] ?? 0);
            if (empty($id)) {
                return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
            }
            $data["turnover"] = isset($param["turnover"]) ? floatval($param["turnover"]) : 0;
            $data["bates"] = isset($param["bates"]) ? floatval($param["bates"]) : 0;
            $data["is_flag"] = isset($param["is_flag"]) ? intval($param["is_flag"]) : 0;
            $desc = "";
            $spg = \App\Support\ThinkDbBridge::name("affiliate_ladder")->where("id", $id)->find();
            if (empty($spg)) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            if ($spg["turnover"] != $param["turnover"]) {
                $desc .= " 营业额" . $spg["turnover"] . "改为" . $param["turnover"];
            }
            if ($spg["bates"] != $param["bates"]) {
                $desc .= " 提成比例" . $spg["bates"] . "改为" . $param["bates"];
            }
            if ($spg["is_flag"] != $param["is_flag"]) {
                if ($spg["is_flag"] == 1) {
                    $desc .= " 开启";
                } else {
                    $desc .= " 不开启";
                }
            }
            \App\Support\ThinkDbBridge::name("affiliate_ladder")->where("id", $id)->update($data);
            active_log_final(sprintf($this->context->language["Aff_admin_editSaleladder"], $id, $desc));
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 删除阶梯
     * @description 接口说明:删除阶梯
     * @param .name:id type:int require:1  other: desc:阶梯ID
     * @throws
     * @author 刘国栋
     * @url /admin/aff/del_affladder
     * @method get
     */
    public function delAffLadder()
    {
        $params = $this->context->request->param();
        $id = intval($params["id"] ?? 0);
        $res = \App\Support\ThinkDbBridge::name("affiliate_ladder")->where("id", $id)->find();
        if (!empty($res)) {
            \App\Support\ThinkDbBridge::name("affiliate_ladder")->where("id", $id)->delete();
            active_log_final(sprintf($this->context->language["Aff_admin_delSaleladder"], $id));
            return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
        }
    }
}
