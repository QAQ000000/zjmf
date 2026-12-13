<?php

namespace App\Services\Theme\Clientarea;

use App\Services\Clients\Home\CertificationApplications;
use App\Services\Clients\Home\CertificationStatus;
use App\Services\Logic\CertificationSubmission;
use App\Services\Logic\InvoiceBalance;

final class CertificationPage
{
    public function __construct(
        private readonly \Closure $view,
        private readonly mixed $ViewModel,
        private readonly \Closure $verifiedUploadImage,
    ) {}

    public function verified(\think\Request $request)
    {
        if (configuration("certifi_open") == 2) {
            header("location:{$this->ViewModel->domain}/clientarea");
            exit;
        }
        $param = $request->param();
        $action = $param["action"] ?? "";
        $step = $param["step"] ?? "";
        $plugin = $param["plugin"] ?? "";
        $uid = (int) $request->uid;
        $certifi = app(CertificationStatus::class)->read($request);
        $data = [
            "Verified" => $certifi["data"] ?? [],
            "Url" => false,
            "QrcodeUrl" => "",
            "CertifiHtml" => "",
            "CertifiPlugin" => "",
            "PersonalCertifiStatus" => 0,
        ];
        if (($certifi["status"] ?? 400) != 200 || empty($data["Verified"])) {
            $data["ErrorMsg"] = $certifi["msg"] ?? lang("ERROR MESSAGE");
            $data["Title"] = get_title_lang("title_verified");
            return ($this->view)("verified", $data);
        }
        if (empty($plugin)) {
            $plugin = $data["Verified"]["default"] ?? "";
        }
        if (empty($action)) {
            if (($data["Verified"]["certifi_message"]["type"] ?? "") == "certifi_person") {
                $action = "personal";
            } else {
                $action = "enterprises";
            }
        }
        $attemptType = $action === "personal" ? 1 : 2;
        $linkedAttempt = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->where("type", $attemptType)
            ->order("id", "desc")->find();
        if (isset($linkedAttempt["invoice_id"])) {
            $plugin = $linkedAttempt["certifi_type"];
        }
        $data["Verified"]["step"] = $step;
        $data["Verified"]["plugin"] = $plugin;
        $data["Verified"]["action"] = $action;
        $data["Title"] = get_title_lang("title_verified");
        $phone = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("phonenumber") ?? "";
        $is_phone = isset($param["phone"]);
        if (!$phone && configuration("certifi_isbindphone") == 1 && $is_phone) {
            $data["ErrorMsg"] = "需要先绑定手机号！";
            $error = 1;
        }
        if (configuration("certifi_isbindphone") == 1 && $phone) {
            $data["Verified"]["phonenumber"] = $phone;
            $data["Verified"]["disabled"] = "readonly";
        }
        if ($request->isPost() && empty($error)) {
            $type = 1;
            $applications = new CertificationApplications($request, home_system_lang(), $type);
            if ($action == "personal") {
                if ($step == "info") {
                    $uploadImage = ($this->verifiedUploadImage)();
                    if ($uploadImage["status"] !== 200) {
                        $data["ErrorMsg"] = $uploadImage["msg"];
                    } else {
                        if ($uploadImage["idimage"]) {
                            $request->idimage = $uploadImage["idimage"];
                        }
                        $result = $applications->personCertifiPost();
                        if ($result["status"] == 200) {
                            $certifi_type = $param["certifi_type"];
                            header("location:{$this->ViewModel->domain}/verified?action={$action}&step=authstart&plugin={$certifi_type}");
                            exit;
                        } else {
                            $data["ErrorMsg"] = $result["msg"];
                        }
                    }
                }
            } elseif ($action == "enterprises") {
                if ($step == "info") {
                    $uploadImage = ($this->verifiedUploadImage)();
                    if ($uploadImage["status"] !== 200) {
                        $data["ErrorMsg"] = $uploadImage["msg"];
                    } else {
                        if ($uploadImage["idimage"]) {
                            $request->idimage = $uploadImage["idimage"];
                        }
                        $result = $applications->companyCertifiPost();
                        if ($result["status"] == 200) {
                            $certifi_type = $param["certifi_type"];
                            header("location:{$this->ViewModel->domain}/verified?action={$action}&step=authstart&plugin={$certifi_type}");
                            exit;
                        } else {
                            $data["ErrorMsg"] = $result["msg"];
                        }
                    }
                }
            }
        }
        if ($plugin != "artificial" && in_array($action, ["personal", "enterprises"], true)) {
            $_config = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")->where("status", 1)->where("name", $plugin)->value("config");
            $_config = json_decode((string) $_config, true) ?? [];
            $table = $action === "personal" ? "certifi_person" : "certifi_company";
            $free = (int) ($_config["free"] ?? 0);
            $count = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->where("status", "<>", 4)->where("card_type", 1)->where("certifi_type", $plugin)->count();
            $pay = false;
            if ($free == 0 || $free > 0 && $free <= $count) {
                $pay = true;
            }
            $flag = true;
            $data["Verified"]["freetimes"] = $free;
            $data["Verified"]["freetimes_use"] = $count <= $free ? $free - $count : 0;
            $data["Verified"]["paid"] = false;
            if (isset($linkedAttempt["invoice_id"])) {
                $submission = app(CertificationSubmission::class);
                $invoice = $submission->invoiceForAttempt((object) $linkedAttempt);
                $data["Verified"]["paid"] = $invoice?->status === "Paid";
                $flag = !$submission->isAwaitingPayment((object) $linkedAttempt, $invoice);
                if (!$flag && $invoice !== null && in_array($invoice->status, InvoiceBalance::PAYABLE_STATUSES, true)) {
                    $data["Verified"]["invoiceid"] = (int) $invoice->id;
                    $data["Verified"]["total"] = $invoice->subtotal;
                } elseif (!$flag) {
                    $data["ErrorMsg"] = "认证账单不可用，请重新提交认证资料。";
                }
            } elseif (floatval($_config["amount"] ?? 0) > 0 && $pay) {
                $invoice = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->field("b.status,b.id,b.url,b.subtotal")->leftJoin("invoices b", "a.invoice_id = b.id")->where("a.uid", $uid)->where("a.rel_id", $uid)->where("a.type", $table)->order("a.id", "desc")->find();
                $invoiceStatus = $invoice["status"] ?? "";
                if ($invoiceStatus == "Unpaid") {
                    $invoiceid = $invoice["id"];
                    $data["Verified"]["invoiceid"] = $invoiceid;
                    $data["Verified"]["total"] = $invoice["subtotal"];
                    $flag = false;
                } elseif ($invoiceStatus == "Paid") {
                    $data["Verified"]["paid"] = true;
                } else {
                    $amount = floatval($_config["amount"]);
                    $gateway = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway") ?? "";
                    $invoices_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "paid_time" => 0, "last_capture_attempt" => 0, "subtotal" => $amount, "credit" => 0, "tax" => 0, "tax2" => 0, "total" => $amount, "taxrate" => 0, "taxrate2" => 0, "status" => "Unpaid", "payment" => $gateway, "notes" => "", "type" => "certifi_person", "url" => "verified?action=personal&step=authstart&type={$plugin}"];
                    $invoices_items = ["uid" => $uid, "type" => "certifi_person", "description" => "个人认证", "description2" => "个人认证", "amount" => $amount, "due_time" => time(), "payment" => $gateway, "rel_id" => $uid];
                    \App\Support\ThinkDbBridge::startTrans();
                    try {
                        $invoiceid = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoices_data);
                        $invoices_items["invoice_id"] = $invoiceid;
                        \App\Support\ThinkDbBridge::name("invoice_items")->insert($invoices_items);
                        \App\Support\ThinkDbBridge::commit();
                        $data["Verified"]["invoiceid"] = $invoiceid;
                        $data["Verified"]["total"] = $amount;
                    } catch (\Exception $e) {
                        \App\Support\ThinkDbBridge::rollback();
                        report($e);
                        $data["ErrorMsg"] = "认证账单不可用，请重新提交认证资料。";
                    }
                    $flag = false;
                }
            }
            if ($request->isGet()) {
                $tmp = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
                if ($step == "authstart") {
                    if (empty($tmp)) {
                        header("location:{$this->ViewModel->domain}/verified?action={$action}&step=info");
                        exit;
                    }
                }
                if (($tmp["status"] ?? null) == 4 && $flag) {
                    $postdata = ["name" => $tmp["auth_real_name"] ?: "", "card" => $tmp["auth_card_number"] ?: "", "phone" => $tmp["auth_card_number"] ?: "", "bank" => $tmp["bank"] ?: "", "company_name" => $tmp["company_name"] ?? "", "company_organ_code" => $tmp["company_organ_code"] ?? ""];
                    $customfields = getCertificationCustomFields($plugin, "certification");
                    $customfield_plugin = [];
                    if (!empty($customfields[0])) {
                        foreach ($customfields as $key => $customfield) {
                            if ($customfield["type"] == "file") {
                                if (!empty($tmp["custom_fields" . ($key + 1)])) {
                                    $customfield_plugin[$customfield["field"]] = config("certificate") . $tmp["custom_fields" . ($key + 1)];
                                } else {
                                    $customfield_plugin[$customfield["field"]] = "";
                                }
                            } else {
                                $customfield_plugin[$customfield["field"]] = $tmp["custom_fields" . ($key + 1)] ?? "";
                            }
                        }
                    }
                    $postdata = array_merge($postdata, $customfield_plugin);
                    $method = $action === "personal" ? "personal" : "company";
                    $res_data = zjmfhook($plugin, "certification", $postdata, $method);
                    if (is_array($res_data) && ($res_data["status"] ?? null) == 400) {
                        $data["ErrorMsg"] = $res_data["msg"] ?? "认证方式不可用";
                    } elseif (!is_array($res_data) && !is_string($res_data)) {
                        $data["ErrorMsg"] = "认证方式不可用";
                    } else {
                        $data["Url"] = true;
                        $data["CertifiPlugin"] = $plugin;
                        if (is_array($res_data)) {
                            if (($res_data["type"] ?? null) == "html") {
                                $data["QrcodeUrl"] = $res_data["data"] ?? "";
                            }
                        } else {
                            $data["CertifiHtml"] = $res_data;
                        }
                    }
                }
            }
        }
        $certifi_person = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
        $certifi_company = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $uid)->find();
        if (isset($certifi_person["id"])) {
            if ($certifi_person["status"] == 1 && isset($certifi_company["status"]) && $certifi_company["status"] == 2) {
                $data["PersonalCertifiStatus"] = 1;
            }
        }
        if (isset($param["status"]) && $param["status"] == "closed") {
            if ($data["PersonalCertifiStatus"]) {
                $data["Verified"]["certifi_message"]["status"] = 1;
                $data["Verified"]["certifi_message"]["type"] = "certifi_person";
            } else {
                header("location:{$this->ViewModel->domain}/verified?status=home");
                exit;
            }
        }
        return ($this->view)("verified", $data);
    }
}
