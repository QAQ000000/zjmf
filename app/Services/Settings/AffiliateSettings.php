<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\DB;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class AffiliateSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 常规设置页面-推介
     * @description 接口说明:推介
     * @author 萧十一郎
     * @url /admin/config_general/affiliate
     * @method GET
     * @return affiliate_enabled:是否启用推介
     * @return affiliate_invited:是否启用应邀返利
     * @return affiliate_invited_type:应邀返利类型
     * @return affiliate_invited_money:应邀返利金额
     * @return affiliate_bonusde_posit:推介计划激活赠送金额
     * @return affiliate_bates:推介计划比例
     * @return affiliate_type:推介计划类型 1金额  2百分比
     * @return affiliate_cookie:推荐链接cookie有效期
     * @return affiliate_withdraw:提现最低金额
     * @return affiliate_is_authentication:是否要求先实名
     * @return affiliate_delay_commission:延迟订单支付的天数
     * @return affiliate_is_reorder:是否开启二次订单
     * @return affiliate_reorder:二次订单比例
     * @return affiliate_reorder_type:二次订单比例类型 1金额  2百分比
     * @return affiliate_is_renew:是否开启续费
     * @return affiliate_renew:续费比例
     * @return affiliate_renew_type:续费比例类型 1金额  2百分比
     */
    public function getAffiliate()
    {
        $returndata = [];
        $config_files = ["affiliate_enabled", "affiliate_bonusde_posit", "affiliate_bates", "affiliate_type", "affiliate_cookie", "affiliate_withdraw", "affiliate_is_authentication", "affiliate_delay_commission", "affiliate_is_reorder", "affiliate_reorder", "affiliate_reorder_type", "affiliate_is_renew", "affiliate_renew", "affiliate_renew_type", "affiliate_url", "affiliate_department", "affiliate_invited", "affiliate_invited_money", "affiliate_invited_type"];
        $config = configuration($config_files);
        $config["affiliate_bates"] ??= configuration("affiliate_percent") ?? 0;
        $config["affiliate_withdraw"] ??= configuration("affiliate_payout") ?? 0;
        $config["affiliate_url"] ??= configuration("affiliate_links") ?? "";
        $config["affiliate_type"] = $config["affiliate_type"] ?? 1;
        $config["affiliate_reorder_type"] = $config["affiliate_reorder_type"] ?? 1;
        $config["affiliate_renew_type"] = $config["affiliate_renew_type"] ?? 1;
        $config["affiliate_is_authentication"] = $config["affiliate_is_authentication"] ?? 0;
        $returndata["config_value"] = $config;
        $returndata["department_list"] = DB::table("ticket_department")->orderBy("id")->get(["id", "name"]);
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 常规设置-推介页面提交
     * @description 接口说明:推介页面提交
     * @author 萧十一郎
     * @url /admin/config_general/postaffiliate
     * @method POST
     * @param .name:affiliate_enabled type:int require:0 default:0 other: desc:是否启用推介
     * @param .name:affiliate_bonusde_posit type:float require:0 default:0 other: desc:推介计划激活赠送金额
     * @param .name:affiliate_bates type:float require:0 default:0 other: desc:推介计划比例
     * @param .name:affiliate_type type:int require:1 default:0 other:  desc:推介计划比例类型1金额2百分比
     * @param .name:affiliate_cookie type:float require:0 default:0 other: desc:推荐链接cookie有效期
     * @param .name:affiliate_withdraw type:float require:0 default:0 other: desc:提现最低金额
     * @param .name:affiliate_is_authentication type:int require:0 default:0 other: desc:是否要求先实名
     * @param .name:affiliate_delay_commission type:float require:0 default:0 other: desc:延迟订单支付的天数
     * @param .name:affiliate_is_reorder type:int require:0 default:0 other: desc:是否开启二次订单
     * @param .name:affiliate_reorder type:float require:0 default:0 other: desc:二次订单比例
     * @param .name:affiliate_reorder_type type:int require:1 default:0 other: desc:二次订单比例类型1金额2百分比
     * @param .name:affiliate_is_renew type:int require:0 default:0 other: desc:是否开启续费
     * @param .name:affiliate_renew type:float require:0 default:0 other: desc:续费比例
     * @param .name:affiliate_renew_type type:int require:1 default:0 other: desc:续费比例比例类型1金额2百分比
     * @param .name:affiliate_url type:string require:0 default:0 other: desc:推荐地址
     * @param .name:affiliate_department type:int require:0 default:0 other: desc:推介工单部门
     */
    public function postAffiliate()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            if (!array_key_exists("affiliate_enabled", $param)) {
                return jsonrule(["status" => 400, "msg" => "必填字段不能为空"]);
            }
            if (!$this->context->validation->scene("support")->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            $affiliateDepartment = null;
            if (array_key_exists("affiliate_department", $param)) {
                $affiliateDepartment = $param["affiliate_department"] === ""
                    ? 0 : filter_var($param["affiliate_department"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
                if ($affiliateDepartment === false || ($affiliateDepartment > 0
                    && !DB::table("ticket_department")->where("id", $affiliateDepartment)->exists())) {
                    return jsonrule(["status" => 400, "msg" => "请选择有效的工单部门"]);
                }
            }
            $affiliateUrl = $param["affiliate_url"] ?? null;
            if ($affiliateUrl !== null && !is_string($affiliateUrl)) {
                return jsonrule(["status" => 400, "msg" => "推荐地址格式无效"]);
            }
            $trim = array_map("trim", $param);
            $param = array_map("htmlspecialchars", $trim);
            $desc = "";
            $param += [
                "affiliate_bonusde_posit" => null, "affiliate_bates" => null, "affiliate_type" => null,
                "affiliate_cookie" => null, "affiliate_withdraw" => null, "affiliate_is_authentication" => null,
                "affiliate_delay_commission" => null, "affiliate_is_reorder" => null, "affiliate_reorder" => null,
                "affiliate_reorder_type" => null, "affiliate_is_renew" => null, "affiliate_renew" => null,
                "affiliate_renew_type" => null, "affiliate_invited" => null, "affiliate_invited_money" => null,
                "affiliate_invited_type" => null,
            ];
            if ($param["affiliate_enabled"] == 1) {
                if ($param["affiliate_enabled"] != null) {
                    if (configuration("affiliate_enabled") != $param["affiliate_enabled"]) {
                        if ($param["affiliate_enabled"] == 1) {
                            $desc .= "推介计划由“关闭”改为“开启”，";
                        } else {
                            $desc .= "推介计划由“开启”改为“关闭”，";
                        }
                    }
                    updateConfiguration("affiliate_enabled", $param["affiliate_enabled"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "必填字段不能为空"]);
                }
                if ($param["affiliate_bonusde_posit"] != null) {
                    if ($param["affiliate_bonusde_posit"] < 0) {
                        return jsonrule(["status" => 400, "msg" => "推介计划激活赠送金额不能为负数"]);
                    }
                    if (configuration("affiliate_bonusde_posit") != $param["affiliate_bonusde_posit"]) {
                        $desc .= "推介计划激活赠送金额由“" . configuration("affiliate_bonusde_posit") . "”改为“" . $param["affiliate_bonusde_posit"] . "”，";
                    }
                    updateConfiguration("affiliate_bonusde_posit", $param["affiliate_bonusde_posit"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "推介计划激活赠送金额不能为空"]);
                }
                if ($param["affiliate_invited"] != null) {
                    if (configuration("affiliate_invited") != $param["affiliate_invited"]) {
                        if ($param["affiliate_invited"] == 1) {
                            $desc .= "推介计划应邀返利由“关闭”改为“开启”，";
                        } else {
                            $desc .= "推介计划应邀返利由“开启”改为“关闭”，";
                        }
                    }
                    updateConfiguration("affiliate_invited", $param["affiliate_invited"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "推介计划应邀返利不能为空"]);
                }
                if ($param["affiliate_invited"] == 1) {
                    if ($param["affiliate_invited_money"] != null) {
                        if ($param["affiliate_invited_money"] < 0) {
                            return jsonrule(["status" => 400, "msg" => "推介计划应邀返利金额不能为负数"]);
                        }
                        if (configuration("affiliate_invited_money") != $param["affiliate_invited_money"]) {
                            $desc .= "推介计划应邀返利金额由“" . configuration("affiliate_invited_money") . "”改为“" . $param["affiliate_invited_money"] . "”，";
                        }
                        updateConfiguration("affiliate_invited_money", $param["affiliate_invited_money"]);
                    } else {
                        return jsonrule(["status" => 400, "msg" => "推介计划应邀返利金额不能为空"]);
                    }
                    if ($param["affiliate_invited_type"] != null) {
                        if (configuration("affiliate_invited_type") != $param["affiliate_invited_type"]) {
                            if (configuration("affiliate_invited_type") == 1) {
                                $str = "余额";
                            } else {
                                $str = "其他";
                            }
                            if ($param["affiliate_invited_type"] == 1) {
                                $str1 = "余额";
                            } else {
                                $str1 = "其他";
                            }
                            $desc .= "推介计划应邀返利方式由“" . $str . "”改为“" . $str1 . "”，";
                        }
                        updateConfiguration("affiliate_invited_type", $param["affiliate_invited_type"]);
                    }
                }
                if ($param["affiliate_bates"] != null) {
                    if ($param["affiliate_bates"] < 0) {
                        return jsonrule(["status" => 400, "msg" => "推介计划比例不能为负数"]);
                    }
                    if (configuration("affiliate_bates") != $param["affiliate_bates"]) {
                        $desc .= "推介计划比例由“" . configuration("affiliate_bates") . "”改为“" . $param["affiliate_bates"] . "”，";
                    }
                    updateConfiguration("affiliate_bates", $param["affiliate_bates"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "推介计划比例类型不能为空"]);
                }
                if ($param["affiliate_type"] != null) {
                    if (configuration("affiliate_type") != $param["affiliate_type"]) {
                        $str = "";
                        $str1 = "";
                        if (configuration("affiliate_type") == 1) {
                            $str = "金额";
                        } else {
                            $str = "百分比";
                        }
                        if ($param["affiliate_type"] == 1) {
                            $str1 = "金额";
                        } else {
                            $str1 = "百分比";
                        }
                        $desc .= "推介计划比例类型由“" . $str . "”改为“" . $str1 . "”，";
                    }
                    updateConfiguration("affiliate_type", $param["affiliate_type"]);
                }
                if ($param["affiliate_cookie"] != null) {
                    if (configuration("affiliate_cookie") != $param["affiliate_cookie"]) {
                        $desc .= "推荐链接cookie有效期由“" . configuration("affiliate_cookie") . "”改为“" . $param["affiliate_cookie"] . "”，";
                    }
                    updateConfiguration("affiliate_cookie", $param["affiliate_cookie"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "推荐链接cookie有效期不能为空"]);
                }
                if ($param["affiliate_withdraw"] != null) {
                    if ($param["affiliate_withdraw"] < 0) {
                        return jsonrule(["status" => 400, "msg" => "提现最低金额不能为负数"]);
                    }
                    if (configuration("affiliate_withdraw") != $param["affiliate_withdraw"]) {
                        $desc .= "提现最低金额由“" . configuration("affiliate_withdraw") . "”改为“" . $param["affiliate_withdraw"] . "”，";
                    }
                    updateConfiguration("affiliate_withdraw", $param["affiliate_withdraw"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "提现最低金额不能为空"]);
                }
                if ($param["affiliate_is_authentication"] != null) {
                    if (configuration("affiliate_is_authentication") != $param["affiliate_is_authentication"]) {
                        if ($param["affiliate_is_authentication"] == 1) {
                            $desc .= "提现实名由“关闭”改为“开启”，";
                        } else {
                            $desc .= "提现实名由“开启”改为“关闭”，";
                        }
                    }
                    updateConfiguration("affiliate_is_authentication", $param["affiliate_is_authentication"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "是否要求先实名不能为空"]);
                }
                if ($param["affiliate_delay_commission"] != null) {
                    if (configuration("affiliate_delay_commission") != $param["affiliate_delay_commission"]) {
                        $desc .= "延迟订单支付的天数由“" . configuration("affiliate_delay_commission") . "”改为“" . $param["affiliate_delay_commission"] . "”，";
                    }
                    updateConfiguration("affiliate_delay_commission", $param["affiliate_delay_commission"]);
                } else {
                    return jsonrule(["status" => 400, "msg" => "延迟订单支付的天数不能为空"]);
                }
                if (configuration("affiliate_is_reorder") != $param["affiliate_is_reorder"]) {
                    if ($param["affiliate_is_reorder"] == 1) {
                        $desc .= "二次订单由“关闭”改为“开启”，";
                    } else {
                        $desc .= "二次订单由“开启”改为“关闭”，";
                    }
                }
                updateConfiguration("affiliate_is_reorder", $param["affiliate_is_reorder"]);
                if ($param["affiliate_is_reorder"] == 1) {
                    if ($param["affiliate_reorder"] != null) {
                        if ($param["affiliate_reorder"] < 0) {
                            return jsonrule(["status" => 400, "msg" => "二次订单比例不能为负数"]);
                        }
                        if (configuration("affiliate_reorder") != $param["affiliate_reorder"]) {
                            $desc .= "二次订单比例由“" . configuration("affiliate_reorder") . "”改为“" . $param["affiliate_reorder"] . "”，";
                        }
                        updateConfiguration("affiliate_reorder", $param["affiliate_reorder"]);
                    } else {
                        return jsonrule(["status" => 400, "msg" => "二次订单比例不能为空"]);
                    }
                    if ($param["affiliate_reorder_type"] != null) {
                        if (configuration("affiliate_reorder_type") != $param["affiliate_reorder_type"]) {
                            $str = "";
                            $str1 = "";
                            if (configuration("affiliate_reorder_type") == 1) {
                                $str = "金额";
                            } else {
                                $str = "百分比";
                            }
                            if ($param["affiliate_reorder_type"] == 1) {
                                $str1 = "金额";
                            } else {
                                $str1 = "百分比";
                            }
                            $desc .= "二次订购比例类型由“" . $str . "”改为“" . $str1 . "”，";
                        }
                        updateConfiguration("affiliate_reorder_type", $param["affiliate_reorder_type"]);
                    }
                }
                if (configuration("affiliate_is_renew") != $param["affiliate_is_renew"]) {
                    if ($param["affiliate_is_renew"] == 1) {
                        $desc .= "续费由“关闭”改为“开启”，";
                    } else {
                        $desc .= "续费由“开启”改为“关闭”，";
                    }
                }
                updateConfiguration("affiliate_is_renew", $param["affiliate_is_renew"]);
                if ($param["affiliate_is_renew"] == 1) {
                    if ($param["affiliate_renew"] != null) {
                        if ($param["affiliate_renew"] < 0) {
                            return jsonrule(["status" => 400, "msg" => "续费比例不能为负数"]);
                        }
                        if (configuration("affiliate_renew") != $param["affiliate_renew"]) {
                            $desc .= "续费比例由“" . configuration("affiliate_renew") . "”改为“" . $param["affiliate_renew"] . "”，";
                        }
                        updateConfiguration("affiliate_renew", $param["affiliate_renew"]);
                    } else {
                        return jsonrule(["status" => 400, "msg" => "续费比例不能为空"]);
                    }
                    if ($param["affiliate_renew_type"] != null) {
                        if (configuration("affiliate_renew_type") != $param["affiliate_renew_type"]) {
                            $str = "";
                            $str1 = "";
                            if (configuration("affiliate_renew_type") == 1) {
                                $str = "金额";
                            } else {
                                $str = "百分比";
                            }
                            if ($param["affiliate_reorder_type"] == 1) {
                                $str1 = "金额";
                            } else {
                                $str1 = "百分比";
                            }
                            $desc .= "续费比例比例类型由“" . $str . "”改为“" . $str1 . "”，";
                        }
                        updateConfiguration("affiliate_renew_type", $param["affiliate_renew_type"]);
                    } else {
                        return jsonrule(["status" => 400, "msg" => "续费比例比例类型不能为空"]);
                    }
                }
            } else {
                updateConfiguration("affiliate_enabled", $param["affiliate_enabled"]);
            }
            foreach (["affiliate_department" => $affiliateDepartment, "affiliate_url" => $affiliateUrl !== null ? trim($affiliateUrl) : null] as $setting => $value) {
                if ($value !== null && (string) configuration($setting) !== (string) $value) {
                    updateConfiguration($setting, $value);
                    $desc .= ($setting === "affiliate_department" ? "修改推介工单部门，" : "修改推介链接，");
                }
            }
            if (empty($desc)) {
                $desc .= "什么都没修改";
            }
            active_log_final(sprintf($this->context->language["Aff_admin_aff"], $desc));
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }
}
