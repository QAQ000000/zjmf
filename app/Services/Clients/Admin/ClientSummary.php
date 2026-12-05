<?php

namespace App\Services\Clients\Admin;

use App\Services\Logic\Currencies;
use App\Services\Logic\Host;
use App\Services\Logic\Invoices;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientSummary
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 单个客户资料详情
     * @description 接口说明:单个客户资料详情
     * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
     * @return  summary:客户资料@
     * @summary  username:用户名
     * @summary  companyname:公司
     * @summary  country:国家
     * @summary  province:省
     * @summary  city:城市
     * @summary  address1:地址1
     * @summary  know_us:从何了解我们
     * @summary  phonenumber:手机号
     * @summary  email:邮箱
     * @summary  sale_id:销售id
     * @summary  initiative_renew:余额是否自动续费(1是0否)
     * @summary  certifi_status:认证情况
     * @return  invoices:财务/账单@
     * @invoices  paid:已支付@
     * @paid  status_zh:中文名
     * @paid  num:数量
     * @paid  total:总价
     * @return  intotal:总收入
     * @return  outtotal:总支出
     * @return  income:收入
     * @return  credit:余额
     * @return  other_info:其他信息@
     * @other_info  status:用户状态
     * @other_info  groupname:用户组
     * @other_info  create_time:创建时间
     * @other_info  register_time:注册时长
     * @other_info  last_login:最后登录时间
     * @other_info  last_login_ip:最后登录IP
     * @other_info  host:最后登录主机
     * @return  hsot_server:产品/服务@
     * @hsot_server  server:VPS/独服@
     * @server  total:总量
     * @server  active:激活数
     * @server  type_zh:中文名
     * @return  hosts:产品/服务列表@
     * @hosts  hid:产品/服务ID
     * @hosts  hostname:产品/服务
     * @hosts  amount:金额
     * @hosts  billingcycle:付款周期
     * @hosts  regdate:开通时间
     * @hosts  nextduedate:到期时间
     * @hosts  domainstatus:状态('Pending':待审核,'Active'已激活,'Suspended'已暂停,'Terminated'已终止,'Cancelled'已取消,'Fraud'欺诈,'Completed'已完成)
     * @return  hid:hostid
     * @return  accounts_count:总收入 笔数
     * @return  accounts_out_count:总支出 笔数
     * @return  being_due_host:即将过期 count笔数，total总计
     * @return  due_host:已过期 count笔数，total总计
     * @return  ticket:工单，total总数，reply已回复，deal处理中，close已关闭
     * @author wyh
     * @url /admin/summary
     * @method GET
     */
    public function summary(Request $request)
    {
        $re = [];
        $re["status"] = 200;
        $re["msg"] = lang("SUCCESS MESSAGE");
        $clientId = (int) ($request->input("client_id", $request->route("client_id")) ?? 0);
        if (!($this->context->callbacks["check1"])($clientId)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $summary = $this->context->clients->summary($clientId);
        if (!isset($summary["username"])) {
            active_log(sprintf($this->context->lang["UserManage_user_summary_fail"], $clientId, lang("USER_NOT")));
            return jsonrule(["status" => 404, "msg" => lang("USER_NOT"), "data" => (object) []]);
        }
        $summary["status"] = config("client_status")[$summary["status"]]["status"];
        $summary["certifi_status"] = getClientCeritfi($clientId);
        $currencyId = $summary["currency"];
        $currency = app(Currencies::class)->displayCurrency($currencyId);
        $currencyId = $currency["id"];
        $re["currency"] = $currency;
        $invoices = [];
        $unpaid = ($this->context->callbacks["getInvoice2"])($clientId, "Unpaid", $currency);
        $invoices["unpaid"] = $unpaid;
        $re["invoices"] = $invoices;
        $accounts = $this->context->clients->accountSummary($clientId);
        $inTotal = $accounts["amount_in"] ?? 0;
        $outTotal = $accounts["amount_out"] ?? 0;
        $feeTotal = $accounts["fees"] ?? 0;
        $re["accounts_count"] = (int) $accounts["accounts_count"];
        $re["accounts_out_count"] = (int) $accounts["accounts_out_count"];
        $income = $inTotal - $outTotal - $feeTotal;
        $credit = $summary["credit"];
        $re["intotal"] = $currency["prefix"] . number_format(round($inTotal, 2), 2) ?? "0" . $currency["suffix"];
        $re["outtotal"] = $currency["prefix"] . number_format(round($outTotal, 2), 2) ?? "0" . $currency["suffix"];
        $re["income"] = $currency["prefix"] . number_format(round($income, 2), 2) ?? "0" . $currency["suffix"];
        $re["credit"] = $currency["prefix"] . number_format(round($credit, 2), 2) ?? "0" . $currency["suffix"];
        $otherInfo = [];
        $otherInfo["status"] = $summary["status"];
        $otherInfo["groupname"] = !empty($summary["group_name"]) ? $summary["group_name"] : config("custom_brokerage")["none"];
        $otherInfo["create_time"] = $summary["create_time"];
        $otherInfo["register_time"] = floor((time() - $summary["create_time"]) / 24 / 60 / 60) . config("billing_cycle")["day"];
        $otherInfo["last_login"] = $summary["lastlogin"];
        $otherInfo["last_login_ip"] = $summary["lastloginip"];
        $otherInfo["host"] = $summary["host"];
        $re["other_info"] = $otherInfo;
        $due = app(Host::class)->clientDueSummary($clientId, time());
        $re["being_due_host"] = ["count" => $due["upcoming_count"], "total" => $currency["prefix"] . number_format(round($due["upcoming_amount"] ?? 0.0, 2), 2)];
        $re["due_host"] = ["count" => $due["overdue_count"], "total" => $currency["prefix"] . number_format(round($due["overdue_amount"] ?? 0.0, 2), 2)];
        $hostserver = [];
        $gethost = ($this->context->callbacks["getHost1"])($clientId);
        $hostserver = $gethost;
        $ticket = [];
        $ticketCounts = $this->context->clients->ticketSummary($clientId);
        $ticket["total"] = "总数量 " . $ticketCounts["total"];
        $ticket["active"] = (int) $ticketCounts["active"];
        $ticket["type_zh"] = "工单";
        $hostserver["ticket"] = $ticket;
        $re["ticket"] = [
            "total" => (int) $ticketCounts["total"], "deal" => (int) $ticketCounts["deal"],
            "reply" => (int) $ticketCounts["reply"], "close" => (int) $ticketCounts["close"],
        ];
        $re["host_server"] = $hostserver;
        $re["contacts"] = $this->context->clients->contacts($clientId);
        unset($summary["currency"]);
        unset($summary["credit"]);
        unset($summary["status"]);
        unset($summary["group_name"]);
        unset($summary["create_time"]);
        unset($summary["lastlogin"]);
        unset($summary["lastloginip"]);
        unset($summary["host"]);
        $re["summary"] = array_map(function ($v) {
            return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
        }, $summary);
        $re["hid"] = $this->context->clients->activeHostId($clientId);
        $re["customfields"] = $this->context->clients->customValues($clientId, "fieldname");
        $plugins_oauth = [];
        $list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => "oauth", "status" => 1])->order("order", "asc")->select();
        $clients_oauth = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["uid" => $clientId])->select()->toArray();
        $clients_oauth = array_column($clients_oauth, "oauth", "type");
        foreach ($list as $k => $plugin) {
            if (!$plugin["config"]) {
                continue;
            }
            if (!empty($clients_oauth[$plugin["name"]])) {
                $oauth = json_decode($clients_oauth[$plugin["name"]], true);
                $plugins_oauth[$k]["username"] = $oauth["username"];
                $plugins_oauth[$k]["oauth"] = "bind";
                $plugins_oauth[$k]["name"] = $plugin["title"];
                $plugins_oauth[$k]["dirName"] = $plugin["name"];
                $class = "oauth\\{$plugin["name"]}\\{$plugin["name"]}";
                $obj = new $class();
                $meta = $obj->meta();
                $oauth_img = plugin_root() . "oauth/{$plugin["name"]}/{$meta["logo_url"]}";
                if (!file_exists($oauth_img)) {
                    $oauth_img = CMF_ROOT . "public/plugins/oauth/{$plugin["name"]}/{$meta["logo_url"]}";
                }
                if (stripos($oauth_img, ".svg") === false) {
                    $plugins_oauth[$k]["img"] = "<img width=30 height=30 src=\"" . base64EncodeImage($oauth_img) . "\" />";
                } else {
                    $plugins_oauth[$k]["img"] = file_get_contents($oauth_img);
                }
            }
        }
        $re["plugins_oauth"] = array_merge($plugins_oauth);
        return jsonrule($re);
    }

    public function getHost($clientId, $type)
    {
        [$total, $active] = $this->context->clients->countHostsByType($clientId, $type);
        $re["total"] = "总数量 " . $total;
        $re["active"] = $active;
        $re["type_zh"] = config("product_type")[$type];
        return $re;
    }

    public function getHost1($clientId)
    {
        $counts = $this->context->clients->hostStatusByType($clientId);
        $hostserver = ["server", "hostingaccount", "other", "dcimcloud", "dcim", "cdn", "software", "cloud", "ssl"];
        $arr = [];
        foreach ($hostserver as $type) {
            $arr[$type] = [
                "active" => $counts[$type]["active"] ?? 0,
                "type_zh" => config("product_type")[$type],
                "total" => "总数量 " . ($counts[$type]["total"] ?? 0),
            ];
        }
        return $arr;
    }

    public function getInvoice2($clientId, $status, $currency)
    {
        $prefix = $currency["prefix"];
        $suffix = $currency["suffix"];
        $re = [];
        $re["status_zh"] = config("invoice_payment_status")[$status];
        $subtotals = app(Invoices::class)->clientSubtotal($clientId, $status);
        $re["num"] = $subtotals["count"];
        $re["total"] = $prefix . number_format(round($subtotals["subtotal"] ?? 0.0, 2), 2);
        return $re;
    }

    public function getInvoice1($clientId, $currency)
    {
        $prefix = $currency["prefix"];
        $suffix = $currency["suffix"];
        $re = [];
        $subtotals = $this->context->clients->invoiceStatusTotals($clientId);
        $arr = [];
        foreach (config("invoice_payment_status") as $key => $value) {
            $flag = false;
            foreach ($subtotals as $k => $v) {
                if ($v["status"] == $key) {
                    $flag = true;
                    $re["status_zh"] = $value["name"];
                    $re["num"] = $v["count"];
                    $re["total"] = $prefix . number_format(round($v["subtotal"], 2), 2) . $suffix;
                    break;
                }
            }
            if (!$flag) {
                $re["status_zh"] = $value["name"];
                $re["num"] = 0;
                $re["total"] = $prefix . number_format(round(0, 2), 2) . $suffix;
            }
            $arr[$key] = $re;
        }
        return $arr;
    }

    public function getInvoices($clientId, $status, $currencyId)
    {
        if ($currencyId) {
            $currency = \App\Support\ThinkDbBridge::name("currencies")->field("code,prefix,suffix")->where("id", $currencyId)->find();
        } else {
            $currency = \App\Support\ThinkDbBridge::name("currencies")->field("code,prefix,suffix")->where("default", 1)->find();
        }
        $prefix = $currency["prefix"];
        $suffix = $currency["suffix"];
        $re = [];
        $re["status_zh"] = config("invoice_payment_status")[$status];
        $subtotals = app(Invoices::class)->clientSubtotal($clientId, $status);
        $num = $subtotals["count"];
        $total = $subtotals["subtotal"] ?? 0;
        $re["num"] = $num;
        $re["total"] = $prefix . number_format(round($total, 2), 2) . $suffix;
        return $re;
    }
}
