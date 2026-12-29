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
            $action = ($data["Verified"]["certifi_message"]["type"] ?? "") === "certifi_person" ? "personal" : "enterprises";
        }
        $submission = app(CertificationSubmission::class);
        $linkedAttempt = $submission->latestAttempt($uid, $action === "personal" ? 1 : 2);
        if ($linkedAttempt && ($data["Verified"]["certifi_message"]["status"] ?? 0) == 4) {
            $plugin = $linkedAttempt->certifi_type;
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
        if ($request->isPost() && $step === "info" && in_array($action, ["personal", "enterprises"], true)) {
            if (!empty($error)) {
                return ($this->view)("verified", $data);
            }
            $uploadImage = ($this->verifiedUploadImage)();
            if ($uploadImage["status"] !== 200) {
                $data["ErrorMsg"] = $uploadImage["msg"];
                return ($this->view)("verified", $data);
            }
            if (!empty($uploadImage["idimage"])) {
                $request->idimage = $uploadImage["idimage"];
            }
            $applications = new CertificationApplications($request);
            $result = $action === "personal" ? $applications->personCertifiPost() : $applications->companyCertifiPost();
            if ($result["status"] == 200) {
                return redirect()->to("/verified?action={$action}&step=authstart&plugin=" . rawurlencode($param["certifi_type"]));
            }
            $data["ErrorMsg"] = $result["msg"];
            return ($this->view)("verified", $data);
        }
        if ($request->isGet() && $plugin !== "artificial" && in_array($action, ["personal", "enterprises"], true)) {
            $table = $action === "personal" ? "certifi_person" : "certifi_company";
            $record = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
            if ($step === "authstart" && !$record) {
                return redirect()->to("/verified?action={$action}&step=info");
            }
            if (($record["status"] ?? null) == 4 && $this->readyForVerification($submission, $linkedAttempt, $data)) {
                $this->startVerification($linkedAttempt->certifi_type, $action, $record, $data);
            }
        }
        $certifi_person = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
        $certifi_company = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $uid)->find();
        if (($certifi_person["status"] ?? 0) == 1 && ($certifi_company["status"] ?? 0) == 2) {
            $data["PersonalCertifiStatus"] = 1;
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

    private function readyForVerification(CertificationSubmission $submission, ?object $attempt, array &$data): bool
    {
        if (!$attempt) {
            $data["ErrorMsg"] = "未找到认证记录，请联系管理员核对。";
            return false;
        }
        $config = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")
            ->where("status", 1)->where("name", $attempt->certifi_type)->value("config");
        $config = json_decode((string) $config, true);
        if (!is_array($config)) {
            $data["ErrorMsg"] = "认证方式不可用，请联系管理员。";
            return false;
        }
        $free = (int) ($config["free"] ?? 0);
        $data["Verified"]["freetimes"] = $free;
        $data["Verified"]["freetimes_use"] = 0;
        $invoice = $submission->invoiceForAttempt($attempt);
        $data["Verified"]["paid"] = $invoice?->status === "Paid";
        if ($data["Verified"]["paid"]) {
            return true;
        }
        if ($invoice && in_array($invoice->status, InvoiceBalance::PAYABLE_STATUSES, true)) {
            $data["Verified"]["invoiceid"] = (int) $invoice->id;
            $data["Verified"]["total"] = $invoice->subtotal;
            return false;
        }
        if (!$invoice && $submission->isFreeAttempt($attempt)) {
            $count = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $attempt->uid)
                ->where("id", "<", $attempt->id)->where("card_type", 1)->where("certifi_type", $attempt->certifi_type)->count();
            $data["Verified"]["freetimes_use"] = max(0, $free - $count);
            return true;
        }

        $data["ErrorMsg"] = "认证账单不可用，请联系管理员核对。";
        return false;
    }

    private function startVerification(string $plugin, string $action, array $record, array &$data): void
    {
        $fields = [
            "name" => $record["auth_real_name"] ?? "",
            "card" => $record["auth_card_number"] ?? "",
            "phone" => $record["phone"] ?? "",
            "bank" => $record["bank"] ?? "",
            "company_name" => $record["company_name"] ?? "",
            "company_organ_code" => $record["company_organ_code"] ?? "",
        ];
        foreach (getCertificationCustomFields($plugin, "certification") as $key => $field) {
            $value = $record["custom_fields".($key + 1)] ?? "";
            $fields[$field["field"]] = $field["type"] === "file" && $value !== "" ? config("certificate").$value : $value;
        }

        $method = $action === "personal" ? "personal" : "company";
        $result = zjmfhook($plugin, "certification", $fields, $method);
        if (is_array($result) && ($result["status"] ?? null) == 400) {
            $data["ErrorMsg"] = $result["msg"] ?? "认证方式不可用";
            return;
        }
        if (!is_array($result) && !is_string($result)) {
            $data["ErrorMsg"] = "认证方式不可用";
            return;
        }
        $data["Url"] = true;
        $data["CertifiPlugin"] = $plugin;
        if (is_string($result)) {
            $data["CertifiHtml"] = $result;
        } elseif (($result["type"] ?? null) === "html") {
            $data["QrcodeUrl"] = $result["data"] ?? "";
        }
    }
}
