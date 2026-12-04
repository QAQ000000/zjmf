<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class BillingSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 常规设置-充值页面
     * @description 接口说明:充值页面
     * @author 萧十一郎
     * @url /admin/config_general/recharge
     * @method GET
     * @return addfunds_enabled:1.客户可以在用户中心添加余额至账户中
     * @param addfunds_minimum:客户在单笔账单中可以支付的最小金额
     * @param addfunds_maximum:客户在单笔账单中可以支付的最大金额
     * @param addfunds_maximum_balance:客户可以添加进余额的最大金额
     * @param addfunds_require_order:1,0需要激活的订单
     * @param no_auto_apply_credit:1,0自动应用经常性发票
     * @param credit_on_downgrade:1,0降级退还至余额
     */
    public function getRecharge()
    {
        $returndata = [];
        $config_files = ["addfunds_enabled", "addfunds_minimum", "addfunds_maximum", "addfunds_maximum_balance", "addfunds_require_order", "no_auto_apply_credit", "credit_on_downgrade"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_files as $key => $val) {
            $config_value[$val] = "";
        }
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        $returndata["config_value"] = $config_value;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 充值页面提交
     * @description 接口说明:充值页面提交
     * @author 萧十一郎
     * @url /admin/config_general/recharge
     * @method POST
     * @param .name:addfunds_enabled type:array require:0 default:0 other: desc:1.0客户可以在用户中心添加余额至账户中
     * @param .name:addfunds_minimum type:array require:0 default:0 other: desc:客户在单笔账单中可以支付的最小金额
     * @param .name:addfunds_maximum type:number require:1 default:0 other: desc:客户在单笔账单中可以支付的最大金额
     * @param .name:addfunds_maximum_balance type:number require:1 default:0 other: desc:最高余额
     * @param .name:addfunds_require_order type:number require:0 default:0 other: desc:1,0需要激活的订单
     * @param .name:no_auto_apply_credit type:number require:0 default:0 other: desc:1,0自动应用经常性发票
     * @param .name:credit_on_downgrade type:number require:0 default:0 other: desc:1,0降级退还至余额
     */
    public function postRecharge()
    {
        if (!$this->context->request->isPost()) {
            return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $defaults = ["addfunds_enabled" => 0, "addfunds_minimum" => 0, "addfunds_maximum" => 0, "addfunds_maximum_balance" => 0,
            "addfunds_require_order" => 0, "no_auto_apply_credit" => 0, "credit_on_downgrade" => 0];
        $values = $this->context->request->only(array_keys($defaults)) + $defaults;
        if (!$this->context->validation->scene("recharge")->check($values)) {
            return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
        }
        $amounts = ["addfunds_minimum" => "最小金额", "addfunds_maximum" => "最大金额", "addfunds_maximum_balance" => "最高金额"];
        foreach ($amounts as $key => $label) {
            if (!is_numeric($values[$key]) || $values[$key] < 0) {
                return jsonrule(["status" => 400, "msg" => $label . "须为非负数"]);
            }
        }
        $previous = configuration(array_keys($defaults));
        $description = "";
        if ($values["addfunds_enabled"] != ($previous["addfunds_enabled"] ?? 0)) {
            $description .= $values["addfunds_enabled"] ? " - 启用充值" : " - 不启用充值";
        }
        foreach ($amounts as $key => $label) {
            $old = $previous[$key] ?? "";
            if ($values[$key] != $old) {
                $description .= " - " . $label . $old . "改为" . $values[$key];
            }
        }
        if ($values["addfunds_require_order"] != ($previous["addfunds_require_order"] ?? 0)) {
            $description .= $values["addfunds_require_order"] ? " - 需要已激活的订单" : " - 不需要已激活的订单";
        }
        try {
            $this->context->save($values);
        } catch (\Throwable $e) {
            report($e);
            return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
        }
        active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $description));
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 常规设置-账单页面
     * @description 接口说明:账单页面
     * @author 上官🔪
     * @url /admin/config_general/invoice
     * @method GET
     * @return in_circulation_create:在每个周期内都生成账单，即使之前的账单未支付
     * @return in_pdf:送包含 PDF 版本附件的账单邮件
     * @return in_save_user_info:生成账单时保留客户资料，防止客户资料更改影响现有的账单
     * @return in_batch_pay: 1,0在客户中心启用批量账单支付选项
     * @return in_select_payment:允许客户选择所需的支付网关
     * @return in_unpaid_tick: 未付订单启用形式发票
     * @return in_continuous_pay_num:启用自动连续付款账单号码
     * @return in_continuous_pay_num_type:可用的自动插入标签： {YEAR} {MONTH} {DAY} {NUMBER}
     * @return in_overdue_fine:滞纳金类型
     * @return in_overdue_fine_min:输入如果计算出来的滞纳金小于此值时，应收取的最低滞纳金金额
     */
    public function getInvoice()
    {
        $returndata = [];
        $config_files = ["in_batch_pay", "in_circulation_create", "in_pdf", "in_save_user_info", "in_select_payment", "in_unpaid_tick", "in_continuous_pay_num", "in_continuous_pay_num_type", "in_overdue_fine", "in_overdue_fine_min"];
        $config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
        $config_value = [];
        foreach ($config_data as $key => $val) {
            $config_value[$val["setting"]] = $val["value"];
        }
        $returndata["config_value"] = $config_value;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    /**
     * @title 账单配置
     * @description 接口说明:其他页面提交
     * @author 上官🔪
     * @url /admin/config_general/invoice
     * @method POST
     * @param .name:in_circulation_create type:int require:0 default:0 other: desc:在每个周期内都生成账单，即使之前的账单未支付
     * @param .name:in_pdf type:int require:0 default:0 other: desc:送包含 PDF 版本附件的账单邮件
     * @param .name:in_save_user_info type:int require:1 default:0 other: desc: 生成账单时保留客户资料，防止客户资料更改影响现有的账单
     * @param .name:in_batch_pay type:int require:1 default:0 other: desc: 1,0在客户中心启用批量账单支付选项
     * @param .name:in_select_payment type:int require:0 default:0 other: desc:允许客户选择所需的支付网关
     * @param .name:in_unpaid_tick type:int require:0 default:0 other: desc:未付订单启用形式发票
     * @param .name:in_continuous_pay_num type:int require:0 default:0 other: desc:启用自动连续付款账单号码
     * @param .name:in_continuous_pay_num_type type:string require:0 default:0 other: desc:可用的自动插入标签： {YEAR} {MONTH} {DAY} {NUMBER}
     * @param .name:in_overdue_fine type:string require:0 default:0 other: desc:滞纳金类型
     * @param .name:in_overdue_fine_min type:string require:0 default:0 other: desc:输入如果计算出来的滞纳金小于此值时，应收取的最低滞纳金金额
     */
    public function postInvoice()
    {
        $keys = ["in_circulation_create", "in_pdf", "in_save_user_info", "in_batch_pay", "in_select_payment",
            "in_unpaid_tick", "in_continuous_pay_num", "in_continuous_pay_num_type", "in_overdue_fine", "in_overdue_fine_min"];
        $param = $this->context->request->only($keys);
        if (!$this->context->validation->scene("invoice")->check($param)) {
            return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
        }
        try {
            $this->context->save($param + array_fill_keys($keys, 0));
        } catch (\Throwable $e) {
            report($e);
            return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 财务设置--页面
     * @description 接口说明:财务设置--页面
     * @author wyh
     * @url /admin/config_general/invoice_page
     * @return upgrade_down_product_config:降级退款至余额
     * @return allow_custom_invoice_id:允许自定义账单ID
     * @return custom_invoice_id_start:下个账单ID起始值
     * @return voucher_manager:发票管理:1开启,0关闭
     * @return buy_product_must_bind_phone:购买商品必须绑定手机:1开启,0关闭
     * @method get
     */
    public function invoicePage()
    {
        $data = [];
        $data["upgrade_down_product_config"] = configuration("upgrade_down_product_config");
        $data["allow_custom_invoice_id"] = configuration("allow_custom_invoice_id");
        $data["custom_invoice_id_start"] = configuration("custom_invoice_id_start");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 财务设置
     * @description 接口说明:财务设置
     * @author wyh
     * @url /admin/config_general/invoice_post
     * @method POST
     * @param .name:upgrade_down_product_config type:string require:0 default:0 other: desc:1允许降级退款,0否
     * @param .name:allow_custom_invoice_id type:string require:0 default:0 other: desc:1允许自定义账单ID,0否(勾选后，才展示下面的字段)
     * @param .name:custom_invoice_id_start type:string require:0 default:0 other: desc:下个账单ID起始值
     * @param .name:voucher_manager type:int require:0 default:0 other: desc:发票管理:1开启,0关闭
     * @param .name:buy_product_must_bind_phone type:int require:0 default:0 other: desc:购买商品必须绑定手机:1开启,0关闭
     */
    public function invoicePost()
    {
        $defaults = ["upgrade_down_product_config" => 0, "allow_custom_invoice_id" => 0];
        $params = $this->context->request->only([...array_keys($defaults), "custom_invoice_id_start"]) + $defaults;
        $values = [];
        foreach (array_keys($defaults) as $key) {
            if (!in_array($params[$key], [0, 1, "0", "1", false, true], true)) {
                return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
            $values[$key] = (int) $params[$key];
        }

        $previous = configuration(["upgrade_down_product_config", "allow_custom_invoice_id", "custom_invoice_id_start"]);
        $start = $params["custom_invoice_id_start"] ?? $previous["custom_invoice_id_start"] ?? 0;
        if ($start === "" && $values["allow_custom_invoice_id"] === 0) {
            $start = 0;
        }
        $nextId = filter_var($start, FILTER_VALIDATE_INT, ["options" => [
            "min_range" => $values["allow_custom_invoice_id"], "max_range" => 2147483647,
        ]]);
        if ($nextId === false) {
            return jsonrule(["status" => 400, "msg" => "账单起始ID须为有效整数"]);
        }
        $values["custom_invoice_id_start"] = $nextId;
        $needsSequence = $values["allow_custom_invoice_id"] === 1
            && ((int) ($previous["allow_custom_invoice_id"] ?? 0) !== 1 || (int) ($previous["custom_invoice_id_start"] ?? 0) !== $nextId);
        if ($needsSequence) {
            $id = (int) ThinkDbBridge::name("invoices")->order("id", "desc")->value("id");
            if ($nextId <= $id) {
                return jsonrule(["status" => 400, "msg" => "自增ID需大于当前账单最大ID:" . $id]);
            }
            try {
                $table = DB::connection()->getQueryGrammar()->wrapTable("invoices");
                // MySQL commits DDL implicitly. Apply it before any configuration writes.
                ThinkDbBridge::execute("ALTER TABLE {$table} AUTO_INCREMENT={$nextId}");
            } catch (\Throwable $e) {
                report($e);
                return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
        }
        try {
            $this->context->save($values);
        } catch (\Throwable $e) {
            report($e);
            return jsonrule(["status" => 400, "msg" => $needsSequence ? "账单起始ID已设置，保存财务配置失败，请重试" : lang("UPDATE FAIL")]);
        }
        $dec = "";
        if ($values["upgrade_down_product_config"] !== (int) ($previous["upgrade_down_product_config"] ?? 0)) {
            $dec = $values["upgrade_down_product_config"] ? " - 允许降级退款" : " - 不允许降级退款";
        }
        active_log_final(sprintf($this->context->language["ConfigGen_admin_postGeneral"], $dec));
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
