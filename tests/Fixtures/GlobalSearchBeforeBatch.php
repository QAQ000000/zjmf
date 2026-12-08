<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

use App\Support\ThinkDbBridge;

/** Result projections for the legacy global search. */
final class GlobalSearchBeforeBatch
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchClients($value, $key, $flag = 0, $type = "client")
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            if (!empty($key)) {
                $where[] = ["c." . $key, "eq", $value];
            } else {
                $param = ["c.id", "c.username", "c.email", "c.companyname", "c.qq", "c.phonenumber"];
            }
        } else {
            $param = $flag;
        }
        if ($type == "custom") {
            $datac = \App\Support\ThinkDbBridge::name("clients")->field("c.id,c.id as url,c.email as values3,c.status,cf.fieldname as values1,cfv.value as values2")->alias("c")->leftJoin("customfieldsvalues cfv", "cfv.relid = c.id")->leftJoin("customfields cf", "cf.id = cfv.fieldid")->where("cf.type", "client")->where(function (\think\db\Query $query) use($param, $value) {
                $query->where("cfv.value", "like", "%{$value}%");
            })->withAttr("url", function ($value, $data) {
                $url = "#/customer-view/abstract?id=" . $value;
                return $url;
            });
            if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
                $datac->whereIn("c.id", $this->context->scope->str);
            }
            $datac = $datac->where($where)->select()->toArray();
        } else {
            $datac = \App\Support\ThinkDbBridge::name("clients")->field("c.id,c.id as url,c.username as values1,c.companyname as values2,c.email as values3,c.status")->alias("c")->where(function (\think\db\Query $query) use($param, $value) {
                $certifi_uid = \App\Support\ThinkDbBridge::name("certifi_log")->where("certifi_name", "like", "%" . trim($value) . "%")->where("status", 1)->column("uid");
                if (empty($certifi_uid)) {
                    $certifi_uid = [0];
                }
                foreach ($param as $v) {
                    $query->whereOr($v, "like", "%{$value}%");
                }
                $query->whereOr("c.id", "in", $certifi_uid);
            })->withAttr("url", function ($value, $data) {
                $url = "#/customer-view/abstract?id=" . $value;
                return $url;
            });
            if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
                $datac->whereIn("c.id", $this->context->scope->str);
            }
            $datac = $datac->where($where)->select()->toArray();
        }
        foreach ($datac as $key => $value) {
            $datac[$key]["status_color"] = config("client_status1")[$value["status"]]["color"];
            $datac[$key]["status"] = config("client_status1")[$value["status"]]["name"];
        }
        return $datac;
    }

    public function searchCeriClients($value, $flag = 0)
    {
        if ($flag == 0) {
            $param = ["cl.bank", "cl.certifi_name", "cl.company_name", "cl.idcard", "cl.company_organ_code", "cl.phone"];
        } else {
            $param = $flag;
        }
        $datacl = \App\Support\ThinkDbBridge::name("clients")->field("c.id,c.id as url,c.email as values1,c.username as values2,c.email as values3,c.status")->alias("c")->leftJoin("certifi_log cl", "cl.uid=c.id")->whereRaw("cl.status=2")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->whereOr($v, "like", "%{$value}%");
            }
        })->withAttr("status", function ($value, $data) {
            switch ($value) {
                case 1:
                    $value = "正常";
                    break;
                case 0:
                    $value = "停用";
                    break;
                case 2:
                    $value = "关闭";
                    break;
            }
            return $value;
        })->withAttr("url", function ($value, $data) {
            $url = "#/customer-view/abstract?id=" . $value;
            return $url;
        })->select()->toArray();
        return $datacl;
    }

    public function searchProducts($value, $key, $flag = 0)
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            if (!empty($key)) {
                $where[] = [$key, "eq", $value];
            } else {
                $param1 = ["h.domain", "h.dedicatedip", "h.assignedips"];
                $param = ["h.domain", "h.dedicatedip", "h.assignedips"];
            }
        } else {
            $param = $flag;
        }
        $data = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")->join("product_groups pg", "pg.id=p.gid")->join("clients c", "c.id=h.uid")->leftJoin("promo_code pc", "pc.id=h.promoid")->field("c.id,h.id as url,p.name as values1,h.domain as values2,h.domainstatus as status,c.username as values3")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->whereOr($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.uid")->where("a.id", $value)->find();
            $url = "#/customer-view/product-innerpage?hid=" . $value . "&id=" . $host["uid"];
            return $url;
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $data->whereIn("c.id", $this->context->scope->str);
        }
        $data = $data->where($where)->select()->toArray();
        foreach ($data as &$v) {
            $v["status_color"] = config("public.domainstatus")[$v["status"]]["color"];
            $v["status"] = config("public.domainstatus")[$v["status"]]["name"];
        }
        return $data;
    }

    public function searchOrders($value, $key, $flag = 0)
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            if (!empty($key)) {
                $where[] = [$key, "eq", $value];
            } else {
                $param = ["p.name", "p.description", "p.host", "p.welcome_email", "p.qty", "p.prorata_date", "pg.name", "pg.headline", "pg.tagline", "pg.order_frm_tpl", "c.username", "c.status", "c.email", "c.companyname", "c.qq", "c.country", "c.province", "c.city", "c.region", "c.address1", "c.postcode", "c.phonenumber", "c.defaultgateway", "c.credit", "c.lastloginip", "c.ip", "c.language", "h.regdate", "h.domain", "h.firstpaymentamount", "h.amount", "h.last_settle", "h.nextduedate", "h.nextinvoicedate", "h.termination_date", "h.completed_date", "h.username", "h.notes", "h.subscriptionid", "h.suspendreason", "h.overideautosuspend", "h.overidesuspenduntil", "h.dedicatedip", "h.assignedips", "h.ns1", "h.ns2", "h.bwusage", "h.bwlimit", "h.lastupdate", "h.create_time", "h.update_time", "h.suspend_time", "h.auto_terminate_reason", "h.os", "h.os_url", "h.reinstall_info", "h.port", "h.dcim_area", "h.stream_info", "o.ordernum", "o.amount"];
            }
        } else {
            $param = $flag;
        }
        $data = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("host h", "o.id=h.orderid")->join("products p", "p.id=h.productid")->join("product_groups pg", "pg.id=p.gid")->join("clients c", "c.id=o.uid")->field("c.id,o.id as url,p.name as values1,h.dedicatedip as values2,o.status,c.username as values3")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->whereOr($v, "like", "%{$value}%");
            }
        })->withAttr("status", function ($value, $data) {
            return config("order_status")[$value]["name"];
        })->withAttr("url", function ($value, $data) {
            $url = "#/order-detail?id=" . $value;
            return $url;
        })->where($where)->select()->toArray();
        return $data;
    }

    public function searchInvoice($value, $key, $flag = 0)
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            if (!empty($key)) {
                $where[] = [$key, "eq", $value];
            } else {
                $param1 = ["i.invoice_num"];
                $param = ["i.id"];
            }
        } else {
            $param = $flag;
        }
        $data = \App\Support\ThinkDbBridge::name("Invoices")->alias("i")->join("clients c", "c.id=i.uid")->field("c.id,i.id as url,i.id as values2,c.username as values3,i.status")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->whereOr($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $url = "#/bill-detail?id=" . $value;
            return $url;
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $data->whereIn("c.id", $this->context->scope->str);
        }
        $data = $data->where($where)->select()->toArray();
        foreach ($data as $key => $value) {
            $data[$key]["values1"] = "账单#";
            $data[$key]["status_color"] = config("invoice_payment_status")[$value["status"]]["color"];
            $data[$key]["status"] = config("invoice_payment_status")[$value["status"]]["name"];
        }
        return $data;
    }

    public function searchTickets($value, $key, $flag = 0)
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            if (!empty($key)) {
                $where[] = [$key, "eq", $value];
            } else {
                $param1 = ["t.name", "t.title", "t.content", "t.tid"];
                $param = ["t.title", "t.tid"];
            }
        } else {
            $param = $flag;
        }
        $data = \App\Support\ThinkDbBridge::name("Ticket")->alias("t")->join("ticket_department td", "td.id=t.dptid")->join("clients c", "c.id=t.uid")->field("c.id,t.id as url,t.tid as values2,t.status,t.title,c.username as values3")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->whereOr($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $t = \App\Support\ThinkDbBridge::name("Ticket")->field("tid")->where("id", $value)->find();
            $url = "#/support-ticket-detail?id=" . $value . "&tid=" . $t["tid"];
            return $url;
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $data->whereIn("c.id", $this->context->scope->str);
        }
        $data = $data->where($where)->select()->toArray();
        foreach ($data as $key => $value) {
            $ts = \App\Support\ThinkDbBridge::name("Ticket_status")->field("title,color")->where("id", $value["status"])->find();
            $data[$key]["values1"] = "工单#";
            $data[$key]["values2"] = $value["values2"] . "-" . $value["title"];
            $data[$key]["status_color"] = $ts["color"];
            $data[$key]["status"] = $ts["title"];
        }
        return $data;
    }
}
