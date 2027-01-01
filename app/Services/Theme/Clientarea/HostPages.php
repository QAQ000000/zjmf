<?php

namespace App\Services\Theme\Clientarea;

use App\Services\Clients\Home\ClientRecordHistory;
use App\Services\Clients\Home\SecondaryVerification;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Products\Home\HostCancellation;
use App\Services\Products\Home\HostDetails;
use App\Services\Products\Home\HostHeader;
use App\Services\Products\Home\HostList;
use App\Services\Renewals\Home\HostRenewal;
use App\Services\Theme\ThemeSelection;
use App\Services\Upgrades\Home\ConfigurationWorkflow;
use App\Services\Upgrades\Home\ProductWorkflow;
use App\Support\ContactPermissions;

final class HostPages
{
    public function __construct(
        private readonly \Closure $view,
        private readonly \Closure $ajaxPages,
        private readonly mixed $ViewModel,
        private readonly mixed $lang,
        private readonly \Closure $recordLogViewRows,
    ) {}

    public function service(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $request->page = $page;
        $request->limit = $limit;
        $request->order = $orderby;
        $request->sort = $sort;
        $request->search = $param["keywords"] ?? "";
        $nav_list = (new \app\common\logic\Menu())->getOneNavs("client", null);
        $nav_info = $nav_list[$param["groupid"] ?? ""] ?? [];
        $theme = ThemeSelection::current("clientarea");
        $pageTemplate = $nav_info["templatePage"] ?? "";
        if (ThemeSelection::clientareaTemplateTheme($theme, $pageTemplate) === null) {
            $nav_info["templatePage"] = "service";
        }
        $request->navRelid = array_values(array_filter(array_map("trim", explode(",", (string) ($nav_info["relid"] ?? ""))), static fn ($id) => $id !== "")); // explode(',', '') is [''], truthy; a list filtering on "p.id in ('')" stayed empty.
        $domain_status_empty = 0;
        if (!$request->param("domain_status")) {
            $domain_status_empty = 1;
            $request->domain_status = ["Pending", "Active", "Suspended"];
        }
        if ($nav_info["templatePage"] == "service_ssl") {
            if ($domain_status_empty) {
                $request->domain_status = ["Pending", "Active", "Verifiy_Active", "Overdue_Active", "Issue_Active", "Cancelled", "Deleted"];
            }
        }
        $request->templatePage = $nav_info["templatePage"];
        $getList = (new HostList($this->lang))->getList($request);
        foreach (($getList["data"]["list"] ?? []) as $k => $v) {
            if (!empty($v["assignedips"])) {
                $dedicatedip = [];
                $dedicatedip[] = $v["dedicatedip"];
                $assignedips = array_merge($dedicatedip, $v["assignedips"]);
                $getList["data"]["list"][$k]["assignedips"] = array_unique($assignedips);
            }
        }
        $data["isSslPage"] = 0;
        if ($nav_info["templatePage"] == "service_ssl") {
            $getList["data"]["domainstatus"] = config("public.sslDomainStatus");
            unset($getList["data"]["domainstatus"]["Overdue_Active"]);
            unset($getList["data"]["domainstatus"]["Deleted"]);
            $data["isSslPage"] = 1;
            $data["certifi_log"] = ContactPermissions::allows($request->laravelRequest(), 'profile')
                ? \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $request->uid)->where("type", 1)->find() : null;
            if ($data["certifi_log"]) {
                $data["certifi_log"]["lastname"] = mb_substr($data["certifi_log"]["certifi_name"], 0, 1);
                $data["certifi_log"]["firstname"] = mb_substr($data["certifi_log"]["certifi_name"], 1);
                $data["certifi_log"]["orgName"] = $data["certifi_log"]["company_name"] ?: "";
                $data["certifi_log"]["creditCode"] = $data["certifi_log"]["company_organ_code"] ?: "";
            }
            $data["iso_arr"] = \App\Support\ThinkDbBridge::name("sms_country")->field("iso,name_zh")->select()->toArray();
        }
        $data["Currency"] = $getList["data"]["page"] ?? [];
        $data["Service"] = $getList["data"] ?? [];
        $data["Title"] = (new \app\common\logic\Menu())->getOneNavs("client", ($param["groupid"] ?? 0) ?: 0, "name") ?: get_title_lang("title_other_server");
        $data["Total"] = $getList["data"]["sum"] ?? 0;
        $data["Pages"] = ($this->ajaxPages)($getList["data"]["list"] ?? [], $limit, $page, $getList["data"]["sum"] ?? 0);
        $data["Limit"] = $limit;
        $data["nav_info"] = $nav_info;
        return ($this->view)($nav_info["templatePage"], $data);
    }

    public function servicedetail(\think\Request $request)
    {
        $param = $request->param();
        $hostId = ClientHostDetails::positiveId($param["id"] ?? null);
        $uid = (int) $request->uid;
        if (!ClientHostDetails::canView(request()) || !ClientHostDetails::stillOwned($hostId, $uid)) {
            return redirect("/service");
        }
        if ($request->isPost()) {
            ContactPermissions::require($request->laravelRequest(), 'orders');
        }
        $request->host_id = $hostId;
        $request->hostid = $hostId;
        $request->tplcloud = true;
        $action = $param["action"] ?? "";
        $isNat = $action === "nat" && $request->isGet();
        if ($isNat) {
            $request->nat = true;
        }
        $getHeader = (new HostHeader($request))->getHeader($request);
        if ($getHeader instanceof \Illuminate\Http\JsonResponse) {
            $getHeader = $getHeader->getData(true);
        }
        if (($getHeader["status"] ?? 0) != 200) {
            return redirect("/service");
        }
        $data = ["ForceContract" => []];
        $upgradeRequest = $request->withInput(["hid" => $hostId]);
        $productUpgrade = new ProductWorkflow($upgradeRequest);
        $configUpgrade = new ConfigurationWorkflow($upgradeRequest);
        $renewal = app(HostRenewal::class, ["request" => $request]);
        $cancellation = new HostCancellation($request);
        $regdate = $getHeader["data"]["host_data"]["regdate"];
        $tpl = (new \app\common\logic\Contract())->getHostContract($hostId);
        if (!empty($tpl) && configuration("contract_open") == 1) {
            $has_contract = \App\Support\ThinkDbBridge::name("contract_pdf")->where("host_id", $hostId)->where("contract_id", $tpl["id"])->order("id", "desc")->find();
            if (!empty($has_contract)) {
                $data["ForceContract"]["has_contract"] = true;
            }
            $data["ForceContract"]["force"] = $tpl["force"];
            $data["ForceContract"]["base"] = $tpl["base"] ?? null;
            $data["ForceContract"]["suspended_type"] = $tpl["suspended_type"] ?? null;
            $data["ForceContract"]["suspended"] = $tpl["suspended"] ?? null;
            if ($regdate + intval($tpl["suspended"] ?? 0) * 24 * 3600 <= time()) {
                $data["ForceContract"]["regdated"] = true;
            } else {
                $data["ForceContract"]["regdated"] = false;
            }
        }
        if ($isNat) {
            $data["Detail"] = $getHeader["data"] ?? [];
            return ($this->view)("servicedetail/nat", $data, ["autoinclude" => false]);
        }
        if ($request->isPost()) {
            if ($action == "cancel") {
                $result = $cancellation->postCancel($request);
            } elseif ($action == "delete_cancel") {
                $result = $cancellation->deleteCancel();
            } elseif ($action == "upgrade") {
                $result = $productUpgrade->upgradeProductPost();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $productUpgrade->getUpgradeProductPage();
                    $data["Upgrade"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgrade", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "upgrade_use_promo_code") {
                $result = $productUpgrade->addPromoToProduct();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $productUpgrade->getUpgradeProductPage();
                    $data["Upgrade"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgrade", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "upgrade_remove_promo_code") {
                $result = $productUpgrade->RemovePromoFromProduct();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $productUpgrade->getUpgradeProductPage();
                    $data["Upgrade"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgrade", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "renew") {
                $result = $renewal->postRenew();
                if ($result["status"] == 200) {
                    $invoiceid = $result["data"]["invoiceid"];
                    if (!empty($invoiceid)) {
                        $payment = $result["data"]["payment"];
                        header("location:{$this->ViewModel->domain}/viewbilling?id={$invoiceid}&payment={$payment}");
                        exit;
                    }
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
            } elseif ($action == "upgrade_config") {
                $result = $configUpgrade->upgradeConfigPost();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $configUpgrade->getUpgradeConfigPage();
                    $data["UpgradeConfig"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgradeoption", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "upgrade_config_use_promo_code") {
                $result = $configUpgrade->addPromoCodeToConfig();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $configUpgrade->getUpgradeConfigPage();
                    $data["UpgradeConfig"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgradeoption", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "upgrade_config_remove_promo_code") {
                $result = $configUpgrade->removePromoCodeFromConfig();
                if ($result["status"] == 200) {
                    $getUpgradeProductPage = $configUpgrade->getUpgradeConfigPage();
                    $data["UpgradeConfig"] = $getUpgradeProductPage["data"] ?? [];
                }
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
                $data["Action"] = $action;
                echo ($this->view)("includes/upgradeoption", $data, ["autoinclude" => false]);
                exit;
            }
            if ($result["status"] == 200) {
                $data["SuccessMsg"] = $result["msg"];
            } else {
                $data["ErrorMsg"] = $result["msg"];
            }
        }
        $getHeader["data"]["host_data"]["format_nextduedate"] = format_nextduedate($getHeader["data"]["host_data"]["nextduedate"]);
        $tpls = ["hostingaccount" => "hosting", "server" => "dedicated", "cloud" => "cloud", "dcimcloud" => "zjmfcloud", "dcim" => "zjmfdcim", "software" => "software", "cdn" => "cdn", "other" => "general"];
        if (!empty($action) && $request->isGet()) {
            $product_tpl = $tpls[$getHeader["data"]["host_data"]["type"]];
            $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
            $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
            if ($action == "log_page") {
                $orderby = strval($param["orderby"] ?? "") ?: "id";
                $sort = $param["sort"] ?? "DESC";
                $getUserLogDcs = app(ClientRecordHistory::class)->getUserLogDcs($request);
                $data["RecordLog"] = ($this->recordLogViewRows)($getUserLogDcs["data"]["log_list"]);
                $data["Total"] = $getUserLogDcs["data"]["count"];
                $data["Pages"] = ($this->ajaxPages)($getUserLogDcs["data"]["log_list"], $limit, $page, $getUserLogDcs["data"]["count"]);
                $data["Limit"] = $limit;
                echo ($this->view)("servicedetail/servicedetail-log", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "billing_page") {
                $orderby = strval($param["orderby"] ?? "") ?: "id";
                $sort = $param["sort"] ?? "DESC";
                $getHostRecharge = $renewal->getHostRecharge();
                if (($getHostRecharge["status"] ?? 0) != 200) {
                    return redirect("/service");
                }
                $data["HostRecharge"] = $getHostRecharge["data"]["invoices"];
                $data["Currency"] = $getHostRecharge["data"]["currency"];
                $data["Total"] = $getHostRecharge["data"]["count"];
                $data["Pages"] = ($this->ajaxPages)($getHostRecharge["data"]["invoices"], $limit, $page, $getHostRecharge["data"]["count"]);
                $data["Limit"] = $limit;
                return ($this->view)("servicedetail/servicedetail-billing", $data, ["autoinclude" => false]);
            } elseif ($action == "upgrade_page") {
                $upgradeProduct = $productUpgrade->upgradeProduct();
                $data["UpgradeProduct"] = $upgradeProduct["data"] ?? [];
                $data["Action"] = $action;
                echo ($this->view)("includes/upgrade", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "upgrade_configoption_page") {
                $upgradeConfig = $configUpgrade->index();
                $data["UpgradeConfig"] = $upgradeConfig["data"] ?? [];
                $data["Action"] = $action;
                echo ($this->view)("includes/upgradeoption", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "renew") {
                $getRenewPage = $renewal->getRenewPageView();
                $data["Renew"] = $getRenewPage["data"] ?? [];
                echo ($this->view)("includes/renew", $data, ["autoinclude" => false]);
                exit;
            } elseif ($action == "flowpacket") {
                $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
                $limit = 10;
                $flowpacket = HostHeaderUpstream::arraySection($getHeader["data"]["dcim"]["flowpacket"] ?? null);
                $data["Flowpacket"] = array_slice($flowpacket, ($page - 1) * $limit, $limit);
                $data["Total"] = count($flowpacket);
                $data["Pages"] = ($this->ajaxPages)($data["Flowpacket"], $limit, $page, $data["Total"]);
                $data["Limit"] = $limit;
                return ($this->view)("includes/orderflow", $data, ["autoinclude" => false]);
            }
        }
        $getCancel = (new HostDetails())->getCancel($request);
        $getRenewPage = $renewal->getRenewPage();
        if ($getHeader["data"]["second"]["second_verify"] == 1) {
            $getSecondVerifyPage = (new SecondaryVerification($request))->getSecondVerifyPage();
            $data["SecondVerify"] = $getSecondVerifyPage["data"] ?? [];
        }
        $getHeader["data"]["host_data"]["remark"] = htmlspecialchars($getHeader["data"]["host_data"]["remark"]);
        $cancelType = $getHeader["data"]["host_cancel"]["type"] ?? "";
        if ($cancelType == "Immediate") {
            $cron_day_start_time = configuration("cron_day_start_time");
            $getHeader["data"]["host_data"]["deletedate"] = strtotime(date("Y-m-d 00:00:00")) + $cron_day_start_time * 3600;
        } elseif ($cancelType == "Endofbilling") {
            if (configuration("cron_host_terminate") == 1) {
                if (configuration("cron_host_terminate_high") == 1) {
                    $cron_host_terminate_time = configuration("cron_host_terminate_time_" . $getHeader["data"]["host_data"]["type"]);
                } else {
                    $cron_host_terminate_time = configuration("cron_host_terminate_time");
                }
                $getHeader["data"]["host_data"]["deletedate"] = $getHeader["data"]["host_data"]["nextduedate"] + $cron_host_terminate_time * 24 * 3600;
            }
        }
        if (!empty($getHeader["data"]["host_data"]["assignedips"])) {
            $dedicatedip = [];
            $dedicatedip[] = $getHeader["data"]["host_data"]["dedicatedip"];
            $assignedips = array_merge($dedicatedip, $getHeader["data"]["host_data"]["assignedips"]);
            $getHeader["data"]["host_data"]["assignedips"] = array_unique($assignedips);
            if (count($getHeader["data"]["host_data"]["assignedips"]) == 1 && $getHeader["data"]["host_data"]["assignedips"][0] == $dedicatedip[0]) {
                $getHeader["data"]["host_data"]["assignedips"] = [];
            }
            $getHeader["data"]["host_data"]["ip_num"] = count($getHeader["data"]["host_data"]["assignedips"]);
        }
        $data["Detail"] = $getHeader["data"] ?? [];
        $data["Cancel"] = $getCancel["data"] ?? [];
        $data["Renew"] = $getRenewPage["data"] ?? [];
        $data["Title"] = get_title_lang("title_servicedetail");
        return ($this->view)("servicedetail", $data);
    }

    public function mulitrenew(\think\Request $request)
    {
        if ($request->isPost() && $request->param('action') === 'batchrenew') {
            ContactPermissions::require($request->laravelRequest(), 'orders');
        }
        $source = ClientHostDetails::positiveId($request->param('renew_invoice'));
        if ($source && $request->isGet()) {
            $cycles = ClientHostDetails::canView(request()) && ContactPermissions::allows(request(), 'orders')
                && ContactPermissions::allows(request(), 'invoices')
                ? \App\Services\Renewals\RenewalInvoiceOffer::cycles((int) $request->uid, $source) : [];
            if (!$cycles) {
                return redirect('/billing');
            }
            $request = $request->withInput(['host_ids' => array_keys($cycles), 'cycles' => $cycles]);
        }
        $data['RenewInvoice'] = $source;
        $code = $request->isPost() ? $request->param('renew_promo') : '';
        $data['RenewPromoInput'] = is_string($code) ? mb_substr(trim($code), 0, 50) : '';
        $renewal = app(HostRenewal::class, ["request" => $request]);
        $preview = $renewal->postBatchRenewPage();
        $data['MultiRenew'] = $preview['data'] ?? [];
        if ($request->isPost() && isset($data['MultiRenew']['original_total'])) {
            $data['MultiRenew']['total'] = $data['MultiRenew']['original_total'];
        }
        if ($preview["status"] != 200 || empty($data["MultiRenew"]["hosts"])) {
            $data["ErrorMsg"] = $preview["status"] != 200 ? ($preview["msg"] ?? lang("ERROR MESSAGE")) : lang("Host_EMPTY");
        } elseif ($request->isPost() && $request->param("action") === "batchrenew") {
            $result = $renewal->postBatchRenew();
            if (in_array($result["status"], [200, 1001])) {
                $id = (int) $result["data"]["invoice_id"];
                return redirect($id ? "/viewbilling?" . http_build_query(["id" => $id, "payment" => $result["data"]["payment"] ?? ""]) : "/service");
            }
            session()->forget("post");
            $data["ErrorMsg"] = $result["msg"] ?? lang("ERROR MESSAGE");
        }
        // The shared POST guard fingerprints all inputs. A re-rendered form must allow a fresh attempt.
        $data["RenewalFormId"] = (string) \Illuminate\Support\Str::uuid();
        $data["Title"] = get_title_lang("title_mulitrenew");
        return ($this->view)("mulitrenew", $data);
    }
}
