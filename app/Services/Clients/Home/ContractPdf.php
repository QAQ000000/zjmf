<?php

namespace App\Services\Clients\Home;

final class ContractPdf
{
    private function escapePdfValue($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
    }

    private function buildContractPdfContent(array $contract, array $party, array $partyB)
    {
        $title = $this->escapePdfValue($contract["name"] ?? "");
        $content = $contract["content"] ?? "";
        $date = date("Y年m月d日");
        $party = array_map([$this, "escapePdfValue"], $party);
        $partyB = array_map([$this, "escapePdfValue"], $partyB);
        return '<div style="text-align:center;margin-bottom:30px;"><h3>' . $title . '</h3></div>'
            . '<table border="0" cellspacing="0" cellpadding="7" style="width:100%;">'
            . '<tr><td style="width:50%">甲方：' . $party["institutions"] . '</td><td style="width:50%">乙方：' . $partyB["institutions"] . '</td></tr>'
            . '<tr><td>地址：' . $party["addr"] . '</td><td>地址：' . $partyB["addr"] . '</td></tr>'
            . '<tr><td>联系人：' . $party["username"] . '</td><td>联系人：' . $partyB["username"] . '</td></tr>'
            . '<tr><td>联系电话：' . $party["phone"] . '</td><td>联系电话：' . $partyB["phone"] . '</td></tr>'
            . '<tr><td>联系邮箱：' . $party["email"] . '</td><td>联系邮箱：' . $partyB["email"] . '</td></tr>'
            . '</table><div>' . $content . '</div>'
            . '<table border="0" cellspacing="0" cellpadding="7" style="width:100%;">'
            . '<tr><td style="width:50%">甲方：' . $party["institutions"] . '</td><td style="width:50%">乙方：' . $partyB["institutions"] . '</td></tr>'
            . '<tr><td>（签章）</td><td>（签章）</td></tr>'
            . '<tr><td>时间：' . $date . '</td><td>时间：' . $date . '</td></tr>'
            . '</table>';
    }

    private function buildContractEnclosure(array $host)
    {
        if (empty($host)) {
            return "";
        }
        $amount = $this->escapePdfValue($host["amount"] ?? "");
        $description = nl2br($this->escapePdfValue($host["description"] ?? ""));
        $name = $this->escapePdfValue($host["name"] ?? "");
        $orderNum = $this->escapePdfValue($host["ordernum"] ?? "");
        $nextDueDate = !empty($host["nextduedate"]) ? date("Y-m-d", intval($host["nextduedate"])) : "";
        return '<h5>附件</h5><div style="width:100%;font-weight:600;text-align:center;">服务清单</div>'
            . '<div>费用总计：' . $amount . '</div><table border="1" cellspacing="0" cellpadding="7" style="width:100%;">'
            . '<tr><th>序号</th><th>订单号</th><th>产品名称</th><th>产品详情</th><th>数量</th><th>单价</th><th>服务期限</th><th>费用</th></tr>'
            . '<tr><td>1</td><td>' . $orderNum . '</td><td>' . $name . '</td><td>' . $description . '</td><td>1</td><td>' . $amount . '</td><td>' . $nextDueDate . '</td><td>' . $amount . '</td></tr>'
            . '</table>';
    }

    public function findOwnedContractHost(int $hid, int $uid): ?array
    {
        $host = \App\Support\ThinkDbBridge::name("host")
            ->alias("a")
            ->field("b.ordernum,d.name,a.amount,a.create_time,a.nextduedate")
            ->leftJoin("orders b", "a.orderid=b.id")
            ->leftJoin("products d", "a.productid=d.id")
            ->where("a.id", $hid)
            ->where("a.uid", $uid)
            ->find();
        if (empty($host)) {
            return null;
        }
        $host["description"] = \App\Support\ThinkDbBridge::name("invoice_items")
            ->where("rel_id", $hid)
            ->where("type", "host")
            ->value("description") ?? "";

        return $host;
    }

    public function writeContractPdf(array $contract_pdf, int $uid, string $pdf_path, ?string $sign_image): ?string
    {
        $client = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber,username,email,address1,companyname")->where("id", $uid)->find();
        (new \app\home\model\ClientsModel())->replaceClientName($uid, $client);
        $contract = \App\Support\ThinkDbBridge::name("contract")->where("id", $contract_pdf["contract_id"])->where("status", 1)->find();
        if (empty($contract)) {
            return "合同模板不存在";
        }
        $host = [];
        $hid = intval($contract_pdf["host_id"]);
        $contract_logic = new \app\common\logic\Contract();
        if ($hid > 0) {
            $host = $this->findOwnedContractHost($hid, intval($uid));
            if (empty($host)) {
                return lang("THE_PRODUCT_WAS_NOT_FOUND");
            }
            $contract["content"] = $contract_logic->replaceArg($contract["content"], $hid, forHtml: true);
        } else {
            $contract["content"] = $contract_logic->replaceArg($contract["content"], 0, 1, $uid, forHtml: true);
        }
        if ($contract["inscribe_custom"]) {
            $party_b = ["institutions" => $contract["represent"], "addr" => configuration("contract_address"), "username" => configuration("contract_username"), "phone" => $contract["phonenumber"], "email" => $contract["email"]];
        } else {
            $party_b = ["institutions" => configuration("contract_institutions"), "addr" => configuration("contract_address"), "username" => configuration("contract_username"), "phone" => configuration("contract_phonenumber"), "email" => configuration("contract_email")];
        }
        $party = ["institutions" => $client["companyname"], "addr" => $client["address1"], "username" => $client["username"], "phone" => $client["phonenumber"], "email" => $client["email"]];
        if (file_exists(CMF_ROOT . "app/res/common.php") && function_exists("resourceCurl")) {
            if ($contract["id"] == 1) {
                $supplier = \App\Support\ThinkDbBridge::name("supplier")->where("uid", $uid)->find();
                $party["institutions"] = $supplier["company"];
                $party["addr"] = $supplier["address"];
                $party["username"] = $supplier["name"];
            } elseif ($contract["id"] == 2) {
                $agent = \App\Support\ThinkDbBridge::name("agent")->where("uid", $uid)->find();
                $party["institutions"] = $agent["company"] ?: $party["institutions"];
                $party["addr"] = $agent["address"];
                $party["username"] = $agent["name"];
            }
        }
        $info["user"] = $client["username"];
        $info["title"] = $contract["name"];
        $info["subject"] = "";
        $info["keywords"] = "";
        $info["content"] = $this->buildContractPdfContent($contract, $party, $party_b);
        $info["HT"] = true;
        $info["path"] = $pdf_path;
        $info["html_align"] = "";
        $locator_image = config("contract") . configuration("contract_company_logo");
        $cover_image = config("contract") . configuration("contract_pdf_logo");
        if (!is_file($locator_image)) {
            return "系统合同印章暂未准备就绪，目前暂不支持签订！";
        }
        $string = "浏览器:%s, 操作系统:%s, 时间:%s, IP:%s";
        $paf_head = sprintf($string, getUserAgent(), getOS(), date("Y-m-d H:i"), get_client_ip() . (getPort() ? ":" . getPort() : ""));
        $pdf_logic = new \app\common\logic\Pdf();
        $pdf_logic->setPdfHead($paf_head);
        $pdf_logic->createPDFConfig($info);
        $pdfObj = $pdf_logic->getPdfObject();
        $pdfObj->SetFont("stsongstdlight", "", 10);
        if (is_file($cover_image)) {
            $locator_data["p"] = 1;
            $locator_data["x"] = 15;
            $locator_data["y"] = 15;
            $pdf_logic->createSeal($cover_image, $pdfObj->getPageWidth(), $pdfObj->getPageHeight(), $locator_data);
            $pdfObj->lastPage();
            $pdfObj->AddPage();
        }
        $pdfObj->writeHTML($info["content"], true, false, true, false);
        $pdfObj->lastPage();
        $location_page = $pdfObj->getNumPages();
        $location_y = $pdfObj->getY();
        $location_x = $pdfObj->getPageWidth();
        $image_w = $image_h = 50;
        $locator_data["p"] = $location_page;
        $locator_data["x"] = $location_x - 95;
        $locator_data["y"] = $location_y - $image_h - 5;
        $pdf_logic->createSeal($locator_image, $image_w, $image_h, $locator_data);
        $image_user_w_h = 30;
        $locator_data["p"] = $location_page;
        $locator_data["x"] = $image_user_w_h;
        $locator_data["y"] = $location_y - $image_user_w_h - 5;
        if ($sign_image !== null) {
            $pdf_logic->createSeal($sign_image, $image_user_w_h * 2, $image_user_w_h, $locator_data);
        }
        if (empty($contract["base"]) && !empty($host)) {
            $pdfObj->AddPage();
            $pdfObj->writeHTML($this->buildContractEnclosure($host), true, false, true, false);
        }
        $pdfObj->Output($info["path"], "F");
        return null;
    }
}
