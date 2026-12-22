<?php

namespace App\Services\Clients\Home;

use App\Services\Logic\CertificationMethod;

final class CertificationApplications
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
        private mixed &$type,
    ) {}

    public function personCertifiPost()
    {
        $certifi_open = configuration("certifi_open");
        if ($certifi_open != 1) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
        }
        $re = [];
        $clientid = $uid = $this->request->uid;
        $tmp = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
        if (isset($tmp["id"]) && $tmp["status"] !== 2) {
            if ($tmp["status"] === 1) {
                $msg = lang("CERTIFI_COMPANY_COMPLETE");
            } elseif ($tmp["status"] === 3) {
                $msg = "企业认证待审核,不可提交";
            } elseif ($tmp["status"] === 4) {
                $msg = "企业认证已提交资料,不可提交";
            } else {
                $msg = "状态错误";
            }
            return json(["status" => 400, "msg" => $msg]);
        }
        $data = $this->request->param();
        foreach (["idcard", "real_name", "certifi_type", "bank", "phone"] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                return json(["status" => 400, "msg" => "认证资料格式错误"]);
            }
        }
        $cardtype = $data["card_type"] ?? 1;
        if (!in_array($cardtype, [0, 1, "0", "1"], true)) {
            return json(["status" => 400, "msg" => "证件类型错误"]);
        }
        $certifi_type = $data["certifi_type"] ?? "";
        if (empty($certifi_type)) {
            return json(["status" => 400, "msg" => lang("CFCATION_TYPE_IS_NOT_NULL")]);
        }
        if ($failure = CertificationMethod::failure($certifi_type, "personal", "认证方式错误")) {
            return json($failure);
        }
        $validate = new \app\home\validate\CertificationValidate();
        if (!$validate->scene($cardtype == 0 ? "gatRegion" : "personedit")->check(["auth_card_number" => $data["idcard"] ?? "", "auth_real_name" => $data["real_name"] ?? ""])) {
            return json(["status" => 406, "msg" => $validate->getError()]);
        }
        $idcard = $data["idcard"];
        $certifimodel = new \app\home\model\CertificationModel();
        if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
        }
        $custom_fields_log = [];
        if ($certifi_type != "artificial") {
            $cname = cmf_parse_name($certifi_type);
            $customfields = getCertificationCustomFields($cname, "certification");
            if (!empty($customfields[0])) {
                $i = 0;
                foreach ($customfields as $customfield) {
                    if ($customfield["type"] == "text") {
                        if ($customfield["required"] && empty($data[$customfield["field"]])) {
                            return json(["status" => 400, "msg" => $customfield["title"] . "必须填写"]);
                        }
                    } elseif ($customfield["type"] == "file") {
                        if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
                            return json(["status" => 400, "msg" => $customfield["title"] . "必须上传"]);
                        }
                        $image = request()->file($customfield["field"]);
                        if ($image === null) {
                            continue;
                        }
                        $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
                        if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                            return json(["status" => 400, "msg" => "文件名只允许数字，字母，还有汉字"]);
                        }
                        $upload = new \app\common\logic\Upload();
                        $resultUpload = $upload->uploadHandle($image);
                        if ($resultUpload["status"] != 200) {
                            return json(["status" => 400, "msg" => $resultUpload["msg"]]);
                        }
                        $avatar = $upload->moveTo($resultUpload["savename"], config("certificate"));
                        if (isset($avatar["error"])) {
                            return json(["status" => 400, "msg" => $avatar["error"]]);
                        }
                        $data[$customfield["field"]] = $avatar;
                    } else {
                        if ($customfield["type"] == "select" && (!isset($data[$customfield["field"]]) || !in_array($data[$customfield["field"]], array_keys($customfield["options"])))) {
                            return json(["status" => 400, "msg" => $customfield["title"] . "在" . implode(",", array_values($customfield["options"])) . "之中"]);
                        }
                    }
                    $i++;
                    if ($i <= 10) {
                        $certifi["custom_fields" . $i] = $data[$customfield["field"]];
                        $custom_fields_log["custom_fields" . $i] = $data[$customfield["field"]];
                    }
                }
            }
        }
        if (configuration("certifi_isbindphone") == 1 && !empty($data["phone"])) {
            $id = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber")->where("id", $clientid)->find();
            if (!empty($id["phonenumber"]) && $id["phonenumber"] != $data["phone"]) {
                return json(["status" => 400, "msg" => lang("CFCATION_ISBINDPHONE_ERROR")]);
            }
        }
        $data_re = [];
        if ($cardtype == 0) {
            $othercard["auth_user_id"] = $clientid;
            $othercard["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
            $othercard["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
            $othercard["auth_real_name"] = $data["real_name"];
            $othercard["auth_card_type"] = 0;
            $othercard["auth_card_number"] = $idcard;
            $pic = "";
            $othercard["img_one"] = "";
            $othercard["img_two"] = "";
            $othercard["idimage"] = $this->request->param("idimage");
            if (!isset($othercard["idimage"][0][0])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_IMAGE1");
                return json($re);
            }
            if (!isset($othercard["idimage"][1][0])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_IMAGE2");
                return json($re);
            }
            if (isset($othercard["idimage"][0][0])) {
                $upload = new \app\common\logic\Upload();
                $avatar = $upload->moveTo($othercard["idimage"], config("certificate"));
                if (isset($avatar["error"])) {
                    return json(["status" => 400, "msg" => $avatar["error"]]);
                }
                $pic = implode(",", $othercard["idimage"]);
                $othercard["img_one"] = $avatar[0] ?? "";
                $othercard["img_two"] = $avatar[1] ?? "";
                unset($othercard["idimage"]);
            }
            $othercard["status"] = 3;
            $checkuser = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->find();
            if (!empty($checkuser)) {
                $othercard["update_time"] = time();
                \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->update($othercard);
            } else {
                $othercard["create_time"] = time();
                \App\Support\ThinkDbBridge::name("certifi_person")->insertGetId($othercard);
            }
            $othercard["pic"] = $pic;
            $this->save_log($othercard, $this->type, $certifi_type, $othercard["status"], $custom_fields_log);
            active_logs(sprintf($this->lang["Certification_home_personCertifiPost"], $othercard["auth_real_name"]), $clientid);
            active_logs(sprintf($this->lang["Certification_home_personCertifiPost"], $othercard["auth_real_name"]), $clientid, "", 2);
        }
        if ($cardtype == 1) {
            $certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
            $certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
            $certifi["auth_user_id"] = $clientid;
            $certifi["auth_real_name"] = $data["real_name"];
            $certifi["auth_card_type"] = $cardtype;
            $certifi["auth_card_number"] = $idcard;
            $pic = "";
            $othercard["img_one"] = "";
            $othercard["img_two"] = "";
            $certifi_is_upload = configuration("certifi_is_upload");
            if ($certifi_is_upload == 1) {
                $othercard["idimage"] = $this->request->param("idimage");
                if (!isset($othercard["idimage"][0][0])) {
                    $re["status"] = 400;
                    $re["msg"] = lang("CERTIFI_CARD_IMAGE1");
                    return json($re);
                }
                if (!isset($othercard["idimage"][1][0])) {
                    $re["status"] = 400;
                    $re["msg"] = lang("CERTIFI_CARD_IMAGE2");
                    return json($re);
                }
                if (isset($othercard["idimage"][0][0])) {
                    $upload = new \app\common\logic\Upload();
                    $avatar = $upload->moveTo($othercard["idimage"], config("certificate"));
                    if (isset($avatar["error"])) {
                        return json(["status" => 400, "msg" => $avatar["error"]]);
                    }
                    $pic = implode(",", $othercard["idimage"]);
                    $certifi["img_one"] = $othercard["idimage"][0];
                    $certifi["img_two"] = $othercard["idimage"][1];
                }
            }
            $isPerson = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->find();
            if ($certifi_type == "artificial") {
                $certifi["status"] = 3;
            } else {
                $certifi["status"] = 4;
            }
            $flag = true;
            \App\Support\ThinkDbBridge::startTrans();
            try {
                if (!empty($isPerson)) {
                    $certifi["update_time"] = time();
                    $res1 = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->update($certifi);
                } else {
                    $certifi["create_time"] = time();
                    $res1 = \App\Support\ThinkDbBridge::name("certifi_person")->insertGetId($certifi);
                }
                $certifi["pic"] = $pic;
                $this->save_log($certifi, $this->type, $certifi_type, $certifi["status"], $custom_fields_log);
                \App\Support\ThinkDbBridge::commit();
            } catch (\Exception $e) {
                $flag = false;
                \App\Support\ThinkDbBridge::rollback();
            }
            if ($flag && $certifi_type != "artificial") {
                $_config = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")->where("status", 1)->where("name", $certifi_type)->value("config");
                $_config = json_decode($_config, true);
                $free = intval($_config["free"]);
                $count = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->where("card_type", 1)->where("certifi_type", $certifi_type)->count();
                $pay = false;
                if ($free == 0 || $free > 0 && $free < $count) {
                    $pay = true;
                }
                if (floatval($_config["amount"]) > 0 && $pay) {
                    $amount = floatval($_config["amount"]);
                    $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
                    $invoices_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "paid_time" => 0, "last_capture_attempt" => 0, "subtotal" => $amount, "credit" => 0, "tax" => 0, "tax2" => 0, "total" => $amount, "taxrate" => 0, "taxrate2" => 0, "status" => "Unpaid", "payment" => $client["defaultgateway"] ?: "", "notes" => "", "type" => "certifi_person", "url" => "verified?action=personal&step=authstart&type={$certifi_type}"];
                    $invoices_items = ["uid" => $uid, "type" => "certifi_person", "description" => "个人认证", "description2" => "个人认证", "amount" => $amount, "due_time" => time(), "payment" => $client["defaultgateway"] ?: "", "rel_id" => $uid];
                    \App\Support\ThinkDbBridge::startTrans();
                    try {
                        $invoiceid = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoices_data);
                        $invoices_items["invoice_id"] = $invoiceid;
                        \App\Support\ThinkDbBridge::name("invoice_items")->insert($invoices_items);
                        \App\Support\ThinkDbBridge::commit();
                        $data_re["invoice_id"] = $invoiceid;
                    } catch (\Exception $e) {
                        \App\Support\ThinkDbBridge::rollback();
                        return json(["status" => 400, "msg" => "生成账单失败:" . $e->getMessage()]);
                    }
                }
            }
        }
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data_re]);
    }

    public function companyCertifiPost()
    {
        $data_re = null;
        if ($this->request->isPost()) {
            $certifi_open = configuration("certifi_open");
            if ($certifi_open == 2) {
                return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
            }
            if ($this->type === 1) {
                $this->type = 2;
            }
            $clientid = $uid = $this->request->uid;
            $data = $this->request->param();
            $certifi_type = $data["certifi_type"] ?? "";
            if ($failure = CertificationMethod::failure($certifi_type, "company", "认证方式错误")) {
                return json($failure);
            }
            try {
                $img_three = $this->companyBusinessUpload();
                $img_four = $this->companyAuthorUpload();
            } catch (\Throwable $e) {
                return json(["status" => 400, "msg" => $e->getMessage()]);
            }
            $custom_fields_log = [];
            if ($certifi_type != "artificial") {
                $cname = cmf_parse_name($certifi_type);
                $customfields = getCertificationCustomFields($cname, "certification");
                if (!empty($customfields[0])) {
                    $i = 0;
                    foreach ($customfields as $customfield) {
                        if ($customfield["type"] == "text") {
                            if ($customfield["required"] && empty($data[$customfield["field"]])) {
                                return json(["status" => 400, "msg" => $customfield["title"] . "必须填写"]);
                            }
                        } elseif ($customfield["type"] == "file") {
                            if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
                                return json(["status" => 400, "msg" => $customfield["title"] . "必须上传"]);
                            }
                            $image = request()->file($customfield["field"]);
                            if ($image === null) {
                                continue;
                            }
                            $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
                            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                                return json(["status" => 400, "msg" => "文件名只允许数字，字母，还有汉字"]);
                            }
                            $upload = new \app\common\logic\Upload();
                            $resultUpload = $upload->uploadHandle($image);
                            if ($resultUpload["status"] != 200) {
                                return json(["status" => 400, "msg" => $resultUpload["msg"]]);
                            }
                            $avatar = $upload->moveTo($resultUpload["savename"], config("certificate"));
                            if (isset($avatar["error"])) {
                                return json(["status" => 400, "msg" => $avatar["error"]]);
                            }
                            $data[$customfield["field"]] = $avatar;
                        } else {
                            if ($customfield["type"] == "select" && (!isset($data[$customfield["field"]]) || !in_array($data[$customfield["field"]], array_keys($customfield["options"])))) {
                                return json(["status" => 400, "msg" => $customfield["title"] . "在" . implode(",", array_values($customfield["options"])) . "之中"]);
                            }
                        }
                        $i++;
                        if ($i <= 10) {
                            $certifi["custom_fields" . $i] = $data[$customfield["field"]];
                            $custom_fields_log["custom_fields" . $i] = $data[$customfield["field"]];
                        }
                    }
                }
            }
            $certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
            $certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
            $certifi["auth_user_id"] = $clientid;
            $certifi["company_name"] = $data["company_name"] ?? "";
            $certifi["company_organ_code"] = $data["company_organ_code"] ?? "";
            $certifi["auth_real_name"] = $data["real_name"] ?? "";
            $certifi["auth_card_number"] = $data["idcard"] ?? "";
            $certifi["idimage"] = $data["idimage"] ?? [];
            $certifimodel = new \app\home\model\CertificationModel();
            $idcard = $certifi["auth_card_number"];
            if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
                return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
            }
            $cardtype = isset($data["card_type"]) ? $data["card_type"] : 1;
            $certifi["auth_card_type"] = $cardtype;
            $validate = new \app\home\validate\CertificationValidate();
            if ($cardtype == 0) {
                if (!$validate->scene("companygatregion")->check($certifi)) {
                    $re["status"] = 400;
                    $re["msg"] = $validate->getError();
                    return $re;
                }
                $res = $this->checkCompanyUpload($certifi);
                if (($res["status"] ?? null) === 400) {
                    return $res;
                }
                unset($certifi["idimage"]);
                $certifi["img_one"] = "";
                $certifi["img_two"] = "";
                $certifi["img_three"] = $img_three;
                $certifi["img_four"] = $img_four;
                if (isset($res[0])) {
                    $certifi["img_one"] = $res[0];
                    $certifi["img_two"] = $res[1];
                }
                $pic = implode(",", [$certifi["img_one"], $certifi["img_two"], $certifi["img_three"], $certifi["img_four"]]);
                $certifi["status"] = 3;
                $checkuser = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
                if (!empty($checkuser)) {
                    $certifi["update_time"] = time();
                    \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->update($certifi);
                } else {
                    $certifi["create_time"] = time();
                    \App\Support\ThinkDbBridge::name("certifi_company")->insertGetId($certifi);
                }
                $certifi["pic"] = $pic;
                $this->save_log($certifi, $this->type, $certifi_type, $certifi["status"], $custom_fields_log);
            }
            if ($cardtype == 1) {
                if (!$validate->scene("companyedit")->check($certifi)) {
                    $re["status"] = 400;
                    $re["msg"] = $validate->getError();
                    return $re;
                }
                $upload = $this->checkCompanyUpload($certifi);
                if (($upload["status"] ?? null) === 400) {
                    return json($upload);
                }
                unset($certifi["idimage"]);
                $certifi["img_one"] = "";
                $certifi["img_two"] = "";
                $certifi["img_three"] = $img_three;
                $certifi["img_four"] = $img_four;
                if (isset($upload[0])) {
                    $certifi["img_one"] = $upload[0];
                    $certifi["img_two"] = $upload[1];
                }
                $pic = implode(",", [$certifi["img_one"], $certifi["img_two"], $certifi["img_three"], $certifi["img_four"]]);
                $isCompany = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
                $certifi["status"] = $certifi_type === "artificial" ? 3 : 4;
                if (!empty($isCompany)) {
                    $certifi["update_time"] = time();
                    $res1 = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->update($certifi);
                } else {
                    $certifi["create_time"] = time();
                    $res1 = \App\Support\ThinkDbBridge::name("certifi_company")->insertGetId($certifi);
                }
                if ($res1 && $certifi_type != "artificial") {
                    $_config = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")->where("status", 1)->where("name", $certifi_type)->value("config");
                    $_config = json_decode($_config, true);
                    $free = intval($_config["free"]);
                    $count = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->where("card_type", 1)->where("certifi_type", $certifi_type)->count();
                    $pay = false;
                    if ($free == 0 || $free > 0 && $free <= $count) {
                        $pay = true;
                    }
                    if (floatval($_config["amount"]) > 0 && $pay) {
                        $amount = floatval($_config["amount"]);
                        $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
                        $invoices_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "paid_time" => 0, "last_capture_attempt" => 0, "subtotal" => $amount, "credit" => 0, "tax" => 0, "tax2" => 0, "total" => $amount, "taxrate" => 0, "taxrate2" => 0, "status" => "Unpaid", "payment" => $client["defaultgateway"] ?: "", "notes" => "", "type" => "certifi_company", "url" => "verified?action=enterprises&step=authstart&type={$certifi_type}"];
                        $invoices_items = ["uid" => $uid, "type" => "certifi_company", "description" => "企业认证", "description2" => "企业认证", "amount" => $amount, "due_time" => time(), "payment" => $client["defaultgateway"] ?: "", "rel_id" => $uid];
                        \App\Support\ThinkDbBridge::startTrans();
                        try {
                            $invoiceid = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoices_data);
                            $invoices_items["invoice_id"] = $invoiceid;
                            \App\Support\ThinkDbBridge::name("invoice_items")->insert($invoices_items);
                            \App\Support\ThinkDbBridge::commit();
                            $data_re["invoice_id"] = $invoiceid;
                        } catch (\Exception $e) {
                            \App\Support\ThinkDbBridge::rollback();
                            return json(["status" => 400, "msg" => "生成账单失败:" . $e->getMessage()]);
                        }
                    }
                }
            }
            $certifi["pic"] = $pic;
            $this->save_log($certifi, $this->type, $certifi_type, $certifi["status"], $custom_fields_log);
            active_logs(sprintf($this->lang["Certification_home_companyCertifiPost"], $certifi["company_name"]), $clientid);
            active_logs(sprintf($this->lang["Certification_home_companyCertifiPost"], $certifi["company_name"]), $clientid, "");
        }
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data_re]);
    }

    protected function companyBusinessUpload()
    {
        $img_three = "";
        $conf = $this->getConfInfo();
        if (!$conf["certifi_business_is_upload"]) {
            return $img_three;
        }
        if (empty($_FILES["business_license"]["name"][0])) {
            throw new \think\Exception(lang("CERTIFI_CARD_IMAGE3"));
        }
        $attachments = request()->file("business_license");
        foreach ($attachments as $image) {
            $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                throw new \think\Exception("文件名只允许数字，字母，还有汉字");
            }
        }
        $upload = new \app\common\logic\Upload(config("certificate"));
        foreach ($attachments as $image) {
            $resultUpload = $upload->uploadHandle($image);
            if (!$resultUpload) {
                throw new \think\Exception(lang("ERROR MESSAGE"));
            }
            if ($resultUpload["status"] == 200) {
                $img_three = $resultUpload["savename"];
            } else {
                throw new \think\Exception(lang("ERROR MESSAGE"));
            }
        }
        return $img_three;
    }

    protected function companyAuthorUpload()
    {
        $img_four = "";
        $conf = $this->getConfInfo();
        if (!$conf["certifi_business_is_author"]) {
            return $img_four;
        }
        if (empty($_FILES["certifi_author"]["name"][0])) {
            throw new \think\Exception(lang("CERTIFI_CARD_IMAGE4"));
        }
        $attachments = request()->file("certifi_author");
        foreach ($attachments as $image) {
            $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                throw new \think\Exception("文件名只允许数字，字母，还有汉字");
            }
        }
        $upload = new \app\common\logic\Upload(config("certificate"));
        foreach ($attachments as $image) {
            $resultUpload = $upload->uploadHandle($image);
            if (!$resultUpload) {
                throw new \think\Exception(lang("ERROR MESSAGE"));
            }
            if ($resultUpload["status"] == 200) {
                $img_four = $resultUpload["savename"];
            } else {
                throw new \think\Exception(lang("ERROR MESSAGE"));
            }
        }
        return $img_four;
    }

    private function checkCompanyUpload($arr = [])
    {
        $re = [];
        $certifi_is_upload = configuration("certifi_is_upload");
        if ($certifi_is_upload == 1) {
            if (empty($arr["idimage"][0])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_IMAGE1");
                return $re;
            }
            if (empty($arr["idimage"][1])) {
                $re["status"] = 400;
                $re["msg"] = lang("CERTIFI_CARD_IMAGE2");
                return $re;
            }
            if (!empty($arr["idimage"][0])) {
                $upload = new \app\common\logic\Upload();
                $avatar = $upload->moveTo($arr["idimage"], config("certificate"));
                if (isset($avatar["error"])) {
                    return ["status" => 400, "msg" => $avatar["error"]];
                }
                return $avatar;
            }
        }
        return [];
    }

    private function save_log($arr, $type, $certifi_type, $status, $custom_fields_log = [])
    {
        $data = ["uid" => $this->request->uid, "certifi_name" => $arr["auth_real_name"], "card_type" => $arr["auth_card_type"], "idcard" => $arr["auth_card_number"], "company_name" => $arr["company_name"] ?? "", "bank" => $arr["bank"] ?? "", "phone" => $arr["phone"] ?? "", "company_organ_code" => $arr["company_organ_code"] ?? "", "pic" => $arr["pic"], "create_time" => $this->request->time(), "status" => $status, "type" => $type, "certifi_type" => $certifi_type, "custom_fields_log" => json_encode($custom_fields_log)];
        $res = \App\Support\ThinkDbBridge::name("certifi_log")->insert($data);
        return $res;
    }

    protected function getConfInfo()
    {
        $conf = configuration(["certifi_open", "certifi_is_upload", "certifi_business_open", "certifi_business_is_upload", "certifi_business_is_author", "certifi_business_author_path"]);
        $conf["certifi_is_upload"] = $conf["certifi_is_upload"] == 2 ? 0 : 1;
        $conf["certifi_open"] = $conf["certifi_open"] == 2 ? 0 : 1;
        if (!$conf["certifi_open"]) {
            $conf["certifi_business_open"] = 0;
        }
        $data = ["certifi_is_upload" => $conf["certifi_open"] ? $conf["certifi_is_upload"] : 0, "certifi_business_is_author" => $conf["certifi_business_open"] ? $conf["certifi_business_is_author"] : 0, "certifi_business_author_path" => $conf["certifi_business_author_path"] ? config("author_attachments_url") . $conf["certifi_business_author_path"] : ""];
        $data["certifi_business_is_upload"] = $conf["certifi_business_open"] ? $conf["certifi_business_is_upload"] : $data["certifi_is_upload"];
        return $data;
    }
}
