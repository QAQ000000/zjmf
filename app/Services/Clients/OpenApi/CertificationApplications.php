<?php

namespace App\Services\Clients\OpenApi;

use App\Services\Logic\CertificationMethod;
use App\Services\Logic\CertificationSubmission;

final class CertificationApplications
{
    public function __construct(
        private readonly \think\Request $request,
        private mixed &$type,
        private readonly \Closure $companyBusinessUpload,
        private readonly \Closure $companyAuthorUpload,
    ) {}

    public function personRealNameAuth()
    {
        $certifi_open = configuration("certifi_open");
        if ($certifi_open != 1) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
        }
        $re = [];
        $clientid = $this->request->uid;
        $tmp = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
        if (isset($tmp["id"]) && $tmp["status"] !== 2) {
            if ($tmp["status"] === 1) {
                $msg = lang("CERTIFI_COMPANY_COMPLETE");
            } elseif ($tmp["status"] === 3) {
                $msg = "Enterprise certification is pending review and cannot be submitted";
            } elseif ($tmp["status"] === 4) {
                $msg = "Enterprise certification has submitted materials, which cannot be submitted";
            } else {
                $msg = "Status error";
            }
            return json(["status" => 400, "msg" => $msg]);
        }
        $data = $this->request->param();
        if (!$this->normalizeCertificationParameters($data)) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $idcard = $data["idcard"];
        $certifimodel = new \app\home\model\CertificationModel();
        if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
        }
        $certifi_type = $data["certifi_type"] ?? "";
        if (empty($certifi_type)) {
            return json(["status" => 400, "msg" => lang("CFCATION_TYPE_IS_NOT_NULL")]);
        }
        if ($failure = CertificationMethod::failure($certifi_type, "personal", "Authentication method error")) {
            return json($failure);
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
                            return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
                        }
                    } elseif ($customfield["type"] == "file") {
                        if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
                            return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
                        }
                        $image = request()->file($customfield["field"]);
                        $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
                        if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                            return json(["status" => 400, "msg" => "Only numbers, letters and Chinese characters are allowed for file names"]);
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
                        if ($customfield["type"] == "select" && !in_array($data[$customfield["field"]], array_keys($customfield["options"]))) {
                            return json(["status" => 400, "msg" => $customfield["title"] . " in " . implode(",", array_values($customfield["options"]))]);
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
        $validate = new \app\home\validate\CertificationValidate();
        $cardtype = isset($data["card_type"]) ? $data["card_type"] : 1;

        if ($cardtype == 0) {
            $othercard["auth_user_id"] = $clientid;
            $othercard["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
            $othercard["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
            $othercard["auth_real_name"] = $data["real_name"];
            $othercard["auth_card_type"] = 0;
            $othercard["auth_card_number"] = $idcard;
            if (!$validate->scene("gatRegion")->check($othercard)) {
                $re["status"] = 400;
                $re["msg"] = $validate->getError();
                return json($re);
            }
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
            return $this->saveCertification($certifi_type, $othercard + ($certifi ?? []), $pic, $custom_fields_log);
        }
        if ($cardtype == 1) {
            $certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
            $certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
            $certifi["auth_user_id"] = $clientid;
            $certifi["auth_real_name"] = $data["real_name"];
            $certifi["auth_card_type"] = $data["card_type"];
            $certifi["auth_card_number"] = $data["idcard"];
            if (!$validate->scene("personedit")->check($certifi)) {
                $re["status"] = 400;
                $re["msg"] = $validate->getError();
                return json($re);
            }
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
            return $this->saveCertification($certifi_type, $certifi, $pic, $custom_fields_log);
        }

        return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    public function companyRealNameAuth()
    {
        if ($this->request->isPost()) {
            $certifi_open = configuration("certifi_open");
            if ($certifi_open != 1) {
                return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
            }
            if ($this->type === 1) {
                $this->type = 2;
            }
            $clientid = $this->request->uid;
            $data = $this->request->param();
            if (!$this->normalizeCertificationParameters($data)) {
                return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
            }
            $certifi_type = $data["certifi_type"] ?? "";
            if ($failure = CertificationMethod::failure($certifi_type, "company", "Authentication method error")) {
                return json($failure);
            }
            try {
                $img_three = ($this->companyBusinessUpload)();
                $img_four = ($this->companyAuthorUpload)();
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
                                return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
                            }
                        } elseif ($customfield["type"] == "file") {
                            if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
                                return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
                            }
                            $image = request()->file($customfield["field"]);
                            $str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
                            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                                return json(["status" => 400, "msg" => "Only numbers, letters and Chinese characters are allowed for file names"]);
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
                            if ($customfield["type"] == "select" && !in_array($data[$customfield["field"]], array_keys($customfield["options"]))) {
                                return json(["status" => 400, "msg" => $customfield["title"] . " in " . implode(",", array_values($customfield["options"]))]);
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
            $certifi["idimage"] = $data["idimage"] ?? "";
            $certifimodel = new \app\home\model\CertificationModel();
            $idcard = $certifi["auth_card_number"];
            if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
                return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
            }
            $cardtype = isset($data["card_type"]) ? $data["card_type"] : 1;
            $certifi["auth_card_type"] = $cardtype;
            $validate = new \app\home\validate\CertificationValidate();
            $scene = $cardtype == 0 ? "companygatregion" : "companyedit";
            if (!$validate->scene($scene)->check($certifi)) {
                return json(["status" => 400, "msg" => $validate->getError()]);
            }
            $upload = $this->checkCompanyUpload($certifi);
            if (($upload["status"] ?? null) === 400) {
                return json($upload);
            }
            unset($certifi["idimage"]);
            $certifi["img_one"] = $upload[0] ?? "";
            $certifi["img_two"] = $upload[1] ?? "";
            $certifi["img_three"] = $img_three;
            $certifi["img_four"] = $img_four;
            $pic = implode(",", [$certifi["img_one"], $certifi["img_two"], $img_three, $img_four]);

            return $this->saveCertification($certifi_type, $certifi, $pic, $custom_fields_log);
        }

        return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    private function normalizeCertificationParameters(array &$data): bool
    {
        if (!in_array($data["card_type"] ?? null, ["0", "1", 0, 1], true)) {
            return false;
        }
        $data["card_type"] = (string) $data["card_type"];
        foreach (["idcard", "real_name", "bank", "phone", "company_name", "company_organ_code"] as $field) {
            $value = $data[$field] ?? "";
            if (!is_string($value) && !is_int($value)) {
                return false;
            }
            $data[$field] = (string) $value;
        }

        return true;
    }

    private function saveCertification(string $method, array $materials, string $pictures, array $customFields)
    {
        try {
            $result = app(CertificationSubmission::class)->submit(
                (int) $this->request->uid, $this->type, $method, $materials, $pictures, $customFields
            );
        } catch (\Throwable $exception) {
            report($exception);

            return json(["status" => 400, "msg" => "Failed to save certification submission"]);
        }

        return json($result);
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
}
