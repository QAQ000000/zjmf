<?php

namespace App\Services\Admin\Sales;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\DB;

final class SalesCommissionRecords
{
    private array $saleRecordInputs = [];
    private ?array $saleRecordMetadata = null;

    public function list(array $params)
    {
        $this->saleRecordMetadata = null;

        $params["time"] ??= 1;
        $records = $this->saleRecordQuery($params);
        $record_count = $records->count("i.id");
        $this_month_sale = $this->get_this_month_sale($records);
        $record_list = $records->page((int) (($params["page"] ?? null) ?: config("page")))
            ->limit((int) (($params["limit"] ?? null) ?: config("limit")))->select()->toArray();
        $this->saleRecordInputs = $this->loadSaleRecordInputs($record_list);
        $this_month_commission_total = $this_month_sale["this_month_commission_total"];
        $this_month_sale_total = $this_month_sale["this_month_sale_total"];
        $data = [];
        if ($record_list) {
            foreach ($record_list as $key => $item) {
                $currency_info = $this->getInvoicesCurrencyInfo($item);
                $item["suffix"] = $currency_info["suffix"] ?? "";
                $item["prefix"] = $currency_info["prefix"] ?? "";
                $temp["pay_time"] = empty($item["paid_time"]) ? "N/A" : date("Y-m-d H:i", $item["paid_time"]);
                $item = $this->getProductInoviceDetail($item, $this_month_sale_total);
                $temp["invoice_id"] = $item["invoice_id"];
                $temp["username"] = $item["username"];
                $temp["name"] = $item["name"];
                $temp["amount"] = $item["total"] ?? 0;
                $temp["refound"] = $item["refund"] ?? 0;
                $temp["batesamount"] = $item["commission_sum"] ?? 0;
                $temp["type"] = $item["type_string"] ?? "";
                $temp["child"] = [];
                if ($item["child_invoice"]) {
                    foreach ($item["child_invoice"] as &$child_item) {
                        $child_temp["type"] = $child_item["label"];
                        $child_temp["amount"] = $child_item["amount"] ?? 0;
                        $child_temp["batesamount"] = round($child_item["commision_amount"], 2) ?? 0;
                        $child_temp["suffix"] = $child_item["suffix"] ?? "元";
                        $temp["child"][] = $child_temp;
                    }
                }
                $data[] = $temp;
            }
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "record" => $data, "total" => $record_count, "this_month_commission_total" => $this_month_commission_total, "this_month_sale_total" => $this_month_sale_total, "type" => $this->getCommisionInvoice(), "last" => $this->getLastLadder($this_month_sale_total), "now_ladder" => $this->getLastLadder($this_month_sale_total, "now")]);
    }

    private function loadSaleRecordInputs(array $records): array
    {
        $ids = $settings = $items = $currencies = $refunds = [];
        foreach ($records as $row) {
            $ids[$row["type"] == "upgrade" ? "upgrade" : "regular"][$row["invoice_id"]] = $row["invoice_id"];
        }
        foreach ($ids as $type => $typeIds) {
            foreach (array_chunk(array_values($typeIds), 500) as $invoiceIds) {
                $query = DB::table("invoice_items as im");
                if ($type === "upgrade") {
                    $query->join("upgrades as ug", "im.rel_id", "=", "ug.id")->join("host as h", "h.id", "=", "ug.relid");
                } else {
                    $query->join("host as h", "h.id", "=", "im.rel_id");
                }
                $rows = $query->join("products as p", "p.id", "=", "h.productid")
                    ->leftJoin("accounts as ac", "ac.invoice_id", "=", "im.invoice_id")
                    ->leftJoin("currencies as cu", "ac.currency", "=", "cu.code")
                    ->whereIn("im.invoice_id", array_values($invoiceIds))->where("im.delete_time", 0)->groupBy("im.id")
                    ->get(["h.id as host_id", "h.domain", "p.id as productid", "p.name as product_name",
                        "im.invoice_id", "im.type", "im.amount", "cu.prefix", "cu.suffix"]);
                foreach ($rows as $row) {
                    $items[$row->invoice_id][] = (array) $row;
                }
            }
        }
        foreach (array_chunk(array_values(array_unique(array_column($records, "invoice_id"))), 500) as $invoiceIds) {
            $accounts = DB::table("accounts as a")->leftJoin("currencies as cu", "cu.code", "=", "a.currency")
                ->whereIn("a.invoice_id", $invoiceIds)->get(["a.invoice_id", "cu.suffix", "cu.prefix"]);
            foreach ($accounts as $row) {
                $currencies[$row->invoice_id] ??= ["suffix" => $row->suffix, "prefix" => $row->prefix];
            }
        }
        $refunds = $this->loadSaleRefunds(array_column($records, 'invoice_id'));
        $productIds = array_unique(array_merge(array_column($records, "productid"),
            array_column(array_merge(...array_values($items)), "productid")));
        foreach (array_chunk($productIds, 500) as $chunk) {
            $query = DB::table("sales_product_groups")->select("*");
            foreach ($chunk as $id) {
                $query->selectRaw("FIND_IN_SET(?, pids) AS `batch_".(int) $id."`", [(string) $id]);
            }
            foreach ($query->get() as $row) {
                $group = array_diff_key((array) $row, array_fill_keys(array_map(static fn ($id) => "batch_".(int) $id, $chunk), true));
                foreach ($chunk as $id) {
                    if ($row->{"batch_".(int) $id}) {
                        $settings[$id] ??= $group;
                    }
                }
            }
        }
        return compact("items", "currencies", "refunds", "settings") + ($this->saleRecordMetadata ??= [
            "ladder_asc" => ThinkDbBridge::name("sale_ladder")->order("turnover", "asc")->select()->toArray(),
            "ladder_desc" => ThinkDbBridge::name("sale_ladder")->order("turnover", "desc")->select()->toArray(),
            "suffix" => ThinkDbBridge::name("currencies")->where("default", 1)->value("suffix"),
        ]);
    }

    private function loadSaleRefunds(array $ids): array
    {
        $refunds = [];
        // Keep the first refund from the unjoined ledger; currency joins can reorder accounts.
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            foreach (DB::table('accounts')->whereIn('invoice_id', $chunk)->where('refund', '>', 0)
                ->get(['invoice_id', 'amount_out']) as $row) {
                $refunds[$row->invoice_id] ??= ['amount_out' => $row->amount_out];
            }
        }
        return $refunds;
    }

    /** Resolve the current or next ladder against the same per-report metadata. */
    private function getLastLadder($this_month_sale_total = 0, $now_or_last = "last")
    {
        $ladder["turnover"] = 0;
        $ladder["bates"] = 0;
        $sale_ladder = $this->saleRecordInputs[$now_or_last == "last" ? "ladder_asc" : "ladder_desc"];
        if ($sale_ladder) {
            foreach ($sale_ladder as $key => $item) {
                if ($now_or_last == "last") {
                    if ($this_month_sale_total < $item["turnover"]) {
                        $ladder["turnover"] = $item["turnover"];
                        $ladder["bates"] = $item["bates"];
                        break;
                    }
                } elseif ($now_or_last == "now") {
                    if ($item["turnover"] <= $this_month_sale_total) {
                        $ladder["turnover"] = $item["turnover"];
                        $ladder["bates"] = $item["bates"];
                        break;
                    }
                }
            }
        }
        $ladder["suffix"] = $this->saleRecordInputs["suffix"];
        return $ladder;
    }

    private function get_this_month_sale(ThinkQueryBuilder $records)
    {
        $this_month_commission_total = 0;
        $this_month_sale_total = 0;
        $stream = DB::connection();
        $usesSeparateReader = $stream->getDriverName() === 'mysql';
        if ($usesSeparateReader) {
            // MySQL requires another connection for relation lookups while the unbuffered reader is open.
            $config = $stream->getConfig();
            $config['name'] = 'sales_statistics_stream';
            $config['options'][\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = false;
            $stream = DB::build($config);
            $stream->disableQueryLog();
        }
        $query = $records->getBuilder();
        try {
            foreach ([false, true] as $commission) {
                $rows = $stream->cursor($query->toSql(), $query->getBindings());
                $batch = [];
                foreach ($rows as $row) {
                    $batch[] = (array) $row;
                    if (count($batch) === 500) {
                        $this->accumulateSaleBatch($batch, $commission, $this_month_sale_total, $this_month_commission_total);
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    $this->accumulateSaleBatch($batch, $commission, $this_month_sale_total, $this_month_commission_total);
                }
            }
        } finally {
            unset($rows);
            $this->saleRecordInputs = [];
            if ($usesSeparateReader) {
                DB::purge($config['name']);
            }
        }
        return ["this_month_commission_total" => $this_month_commission_total, "this_month_sale_total" => $this_month_sale_total];
    }

    private function accumulateSaleBatch(array $batch, bool $commission, &$saleTotal, &$commissionTotal): void
    {
        $this->saleRecordInputs = $commission ? $this->loadSaleRecordInputs($batch)
            : ['refunds' => $this->loadSaleRefunds(array_column($batch, 'invoice_id'))];
        foreach ($batch as $item) {
            if ($commission) {
                $item = $this->getProductInoviceDetail($item, $saleTotal);
                $commissionTotal = bcadd($commissionTotal, $item['commission_sum_true_num'], 2);
            } else {
                $refund = $this->saleRecordInputs['refunds'][$item['invoice_id']] ?? null;
                $refundSum = $refund ? bcadd($refund['amount_out'], 0, 2) : 0;
                $saleTotal = bcadd($saleTotal, round($item['total'] - $refundSum, 2), 2);
            }
        }
    }

    private function getInvoicesCurrencyInfo($item)
    {
        $info = $this->saleRecordInputs["currencies"][$item["invoice_id"]] ?? null;
        return $info;
    }
    /** Preserve per-item BC Math scales, invoice rounding, first refund and then the ladder addition. */
    private function getProductInoviceDetail($item, $this_month_sale_total = 0)
    {
        if (empty($item["invoice_id"]) || empty($item["productid"])) {
            return [];
        }
        $item["child_invoice"] = [];
        $item["refund"] = "";
        $item["refund_sum"] = 0;
        $item["commission_sum"] = 0;
        $allow_invoice = $this->getCommisionInvoice();
        $allow_invoice_types_label = array_column($allow_invoice, "label", "name");
        $item["type_string"] = $allow_invoice_types_label[$item["type"]] ?? "";
        if ($item["type"] === "product") {
            $item["type_string"] = "新订购";
        }
        $item["name"] = $this->packageNewHostLabel($item, $item);
        $item["username"] = $this->packageClientLabel($item);
        $invoice_item_list = $this->saleRecordInputs["items"][$item["invoice_id"]] ?? [];
        $last_suffix = "";
        if ($invoice_item_list) {
            foreach ($invoice_item_list as $key => $child_item) {
                $sales_product_groups = $this->getCommissionSet($item, $child_item["productid"]);
                $child_invoice["label"] = $this->packageCommissionLabel($item, $child_item);
                $child_invoice["amount"] = $child_item["amount"];
                $child_invoice["commision_amount"] = $this->calculateCommisionAmount($child_item, $sales_product_groups);
                $child_invoice["commision_amount_str"] = round($child_invoice["commision_amount"], 2) . ($item["suffix"] ?? "");
                $item["commission_sum"] = bcadd($item["commission_sum"], $child_invoice["commision_amount"], 4);
                $child_invoice["suffix"] = $child_item["suffix"];
                $child_invoice["prefix"] = $child_item["prefix"];
                $last_suffix = $child_item["suffix"];
                $item["child_invoice"][] = $child_invoice;
            }
        }
        $item["commission_sum"] = round($item["commission_sum"], 2);
        $product_refund_bates = $this->getProductRefundBates($item["productid"], $item["type"], $item);
        $refund_info = $this->saleRecordInputs["refunds"][$item["invoice_id"]] ?? null;
        $item["refund_sum"] = 0;
        if ($refund_info) {
            $item["refund_sum"] = bcadd($refund_info["amount_out"], $item["refund_sum"], 2);
            $refund_commission = bcmul($item["refund_sum"] / 100, $product_refund_bates, 2);
            $item["refund"] = "-" . $item["refund_sum"] . $last_suffix . "，" . "提成-" . $refund_commission . $last_suffix;
            $item["commission_sum"] = bcsub($item["commission_sum"], $refund_commission, 2);
            if ($item["commission_sum"] < 0) {
                $item["commission_sum"] = 0;
            }
        }
        $item["sale_total"] = round($item["total"] - $item["refund_sum"], 2);
        $item["commission_sum_true_num"] = $item["commission_sum"];
        $ladder_commission = $this->getLadderCommission($item["total"], $item["refund_sum"], $this_month_sale_total);
        if ($ladder_commission > 0) {
            $item["commission_sum"] .= "+" . $ladder_commission;
            $item["commission_sum_true_num"] = bcadd($ladder_commission, $item["commission_sum_true_num"], 2);
        }
        return $item;
    }

    private function getLadderCommission($item_amount = 0, $refund_sum = 0, $this_month_sale_total = 0)
    {
        $ladder_commission = 0;
        $true_sale_amount = $item_amount - $refund_sum;
        $sale_ladder = $this->saleRecordInputs["ladder_desc"];
        if ($sale_ladder) {
            foreach ($sale_ladder as $item) {
                if ($item["turnover"] <= $this_month_sale_total) {
                    $ladder_commission = bcmul($true_sale_amount, $item["bates"] / 100, 2);
                    break;
                }
            }
        }
        return $ladder_commission;
    }
    /** Refund rates use the representative product and the invoice type, not each child product. */
    private function getProductRefundBates($productid = "", $product_type = "", $item = [])
    {
        if (empty($productid) || empty($product_type)) {
            return 0;
        }
        $refund_bates = 0;
        $bates_info = $this->getCommissionSet($item, $productid);
        if (!$bates_info) {
            return 0;
        }
        switch ($product_type) {
            case "product":
                $refund_bates = $bates_info["bates"];
                break;
            case "renew":
                $refund_bates = $bates_info["is_renew"] ? $bates_info["renew_bates"] : 0;
                break;
            case "upgrade":
                $refund_bates = $bates_info["updategrade"] ? $bates_info["upgrade_bates"] : 0;
                break;
            case "zjmf_flow_packet":
                $refund_bates = $bates_info["zjmf_flow_packet_bates"];
                break;
            case "zjmf_reinstall_times":
                $refund_bates = $bates_info["zjmf_reinstall_times_bates"];
                break;
            case "setup":
                $refund_bates = $bates_info["setup_bates"];
                break;
            case "discount":
                $refund_bates = $bates_info["discount_bates"];
                break;
            case "promo":
                $refund_bates = $bates_info["promo_bates"];
                break;
            default:
                break;
        }
        return $refund_bates;
    }

    private function packageCommissionLabel($item, $child_item): array
    {
        $label = "";
        switch ($child_item["type"]) {
            case "renew":
                $label = "续费";
                break;
            case "discount":
                $label = "客户折扣";
                break;
            case "host":
                return $this->packageNewHostLabel($item, $child_item);
            case "promo":
                $label = "优惠码";
                break;
            case "recharge":
                $label = "充值";
                break;
            case "setup":
                $label = "初装";
                break;
            case "upgrade":
                $label = "升级";
                break;
            case "zjmf_flow_packet":
                $label = "流量包";
                break;
            case "zjmf_reinstall_times":
                $label = "重装次数";
                break;
        }
        return ["text" => $label, "to" => null];
    }

    private function packageClientLabel($item): array
    {
        return [
            "text" => $item["client_username"] . "(" . $item["companyname"] . ")",
            "to" => [
                "path" => "/customer-view/abstract",
                "query" => ["id" => (int) $item["client_id"]],
            ],
        ];
    }

    private function packageNewHostLabel($item, $child_item): array
    {
        return [
            "text" => $child_item["product_name"] . "(" . $child_item["domain"] . ")",
            "to" => [
                "path" => "/customer-view/product-innerpage",
                "query" => ["hid" => (int) $child_item["host_id"], "id" => (int) $item["client_id"]],
            ],
        ];
    }

    private function calculateCommisionAmount($child_item, $sales_product_groups)
    {
        if (empty($child_item) || empty($sales_product_groups)) {
            return 0;
        }
        if ($child_item["type"] === "host" || $child_item["type"] === "product") {
            $bates_key = "bates";
        } else {
            $bates_key = $child_item["type"] . "_bates";
        }
        $sales_product_groups_bates = $sales_product_groups[$bates_key] ?? 0;
        $commision_amount = bcmul($child_item["amount"], $sales_product_groups_bates / 100, 4);
        return $commision_amount;
    }

    private function getCommissionSet($item, $child_invoice_productid = 0)
    {
        $sales_product_groups = $this->saleRecordInputs["settings"][$child_invoice_productid] ?? null;
        if ($sales_product_groups) {
            if ($sales_product_groups["is_renew"] == 0) {
                $sales_product_groups["renew_bates"] = 0;
            }
            if ($sales_product_groups["updategrade"] == 0) {
                $sales_product_groups["upgrade_bates"] = 0;
            }
            $sales_product_groups["zjmf_flow_packet_bates"] = $sales_product_groups["bates"];
            $sales_product_groups["zjmf_reinstall_times_bates"] = $sales_product_groups["bates"];
            $sales_product_groups["setup_bates"] = $sales_product_groups["bates"];
            $sales_product_groups["discount_bates"] = $this->getDiscountProductBates($item, $sales_product_groups);
            $sales_product_groups["promo_bates"] = $this->getPromoProductBates($item, $sales_product_groups);
        }
        return $sales_product_groups;
    }

    private function getDiscountProductBates($item, $sales_product_groups)
    {
        if ($item["type"] === "host" || $item["type"] === "product") {
            $bates_key = "bates";
        } else {
            $bates_key = $item["type"] . "_bates";
        }
        return $sales_product_groups[$bates_key];
    }

    private function getPromoProductBates($item, $sales_product_groups)
    {
        if ($item["type"] === "host" || $item["type"] === "product") {
            $bates_key = "bates";
        } else {
            $bates_key = $item["type"] . "_bates";
        }
        return $sales_product_groups[$bates_key];
    }

    private function saleRecordQuery(array $params): ThinkQueryBuilder
    {
        $items = static fn () => ThinkDbBridge::name("invoices")->alias("i")
            ->join("invoice_items im", "im.invoice_id = i.id")
            ->leftJoin("upgrades ug", "ug.id = im.rel_id AND im.type = 'upgrade'")
            ->join("host h", "h.id = CASE WHEN im.type = 'upgrade' THEN ug.relid ELSE im.rel_id END")
            ->join("products p", "p.id = h.productid")->join("clients c", "c.id = i.uid");

        $matching = $items()->where("i.status", "Paid")->where("i.delete_time", 0)
            ->where("im.delete_time", 0)->where("c.sale_id", !empty($params["id"]) ? (int) $params["id"] : session("ADMIN_ID"))
            ->whereIn("im.type", array_column($this->getCommisionInvoice(), "name"))
            ->where(function (\think\db\Query $types) {
                $types->where(function (\think\db\Query $upgrade) {
                    $upgrade->where("i.type", "upgrade")->where("im.type", "upgrade");
                })->whereOr(function (\think\db\Query $regular) {
                    $regular->where("i.type", "<>", "upgrade")->where("im.type", "<>", "upgrade");
                });
            });
        if (!empty($params["name"])) {
            $matching->where("c.username", "like", "%" . trim($params["name"]) . "%");
        }
        if (!empty($params["pname"])) {
            $matching->where("p.name", "like", "%" . trim($params["pname"]) . "%");
        }
        if (!empty($params["type"])) {
            $matching->where("im.type", trim($params["type"]));
        }
        $time = $params["time"] ?? 0;
        if ($time == 1) {
            $matching->where("i.paid_time", ">=", strtotime(date("Y-m-01")))
                ->where("i.paid_time", "<", strtotime(date("Y-m") . "+1 month"));
        } elseif ($time == 2) {
            $matching->where("i.paid_time", ">=", strtotime(date("Y-m-d", strtotime("-3 months"))))
                ->where("i.paid_time", "<", time());
        } elseif ($time == 4) {
            $range = $params["start_time"] ?? [];
            if (!empty($range[0])) {
                $matching->where("i.paid_time", ">=", $range[0]);
            }
            if (!empty($range[1])) {
                $matching->where("i.paid_time", "<=", $range[1]);
            }
        }

        // Use one matching item as the representative product for each invoice.
        $matchingIds = $matching->fieldRaw("MIN(im.id)")->group("i.id")->getBuilder();
        $records = $items()->field("i.id as invoice_id,i.subtotal as total,i.type,i.paid_time,
            p.id as productid,p.name as product_name,h.id as host_id,h.domain,
            c.id as client_id,c.username as client_username,c.companyname");
        $records->getBuilder()->whereIn(DB::raw("im.id"), $matchingIds);
        $order = !empty($params["order"]) ? trim($params["order"]) : "i.id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "desc";

        return $records->order(in_array($order, ["id", "invoice_id"], true) ? "i.id" : $order, $sort)
            ->order("i.id", $sort);
    }

    private function getCommisionInvoice()
    {
        return [["label" => "续费", "name" => "renew"], ["label" => "新订购", "name" => "host"], ["label" => "升级", "name" => "upgrade"], ["label" => "流量包订购", "name" => "zjmf_flow_packet"], ["label" => "重装次数", "name" => "zjmf_reinstall_times"]];
    }
}
