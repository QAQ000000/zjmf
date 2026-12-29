<?php

namespace App\Services\Clients\Home;

use App\Services\Logic\CertificationMethod;
use App\Services\Logic\CertificationSubmission;
use Illuminate\Support\Facades\Log;

final class CertificationApplications
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly int $type = 1,
    ) {}

    public function personCertifiPost()
    {
        $certifi_open = configuration("certifi_open");
        if ($certifi_open != 1) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
        }
        $clientid = $this->request->uid;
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
        $custom = $this->collectCustomFields($certifi_type, $data);
        if (array_key_exists('error', $custom)) {
            return json(['status' => 400, 'msg' => $custom['error']]);
        }
        $certifi = $custom['fields'];
        if (configuration("certifi_isbindphone") == 1 && !empty($data["phone"])) {
            $id = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber")->where("id", $clientid)->find();
            if (!empty($id["phonenumber"]) && $id["phonenumber"] != $data["phone"]) {
                return json(["status" => 400, "msg" => lang("CFCATION_ISBINDPHONE_ERROR")]);
            }
        }
        $certifi["auth_user_id"] = $clientid;
        $certifi["bank"] = $data["bank"] ?? "";
        $certifi["phone"] = $data["phone"] ?? "";
        $certifi["auth_real_name"] = $data["real_name"];
        $certifi["auth_card_type"] = $cardtype;
        $certifi["auth_card_number"] = $idcard;
        $images = $this->cardImages($this->request->param("idimage"), $cardtype == 0);
        if (isset($images["error"])) {
            return json(["status" => 400, "msg" => $images["error"]]);
        }
        if ($images) {
            [$certifi["img_one"], $certifi["img_two"]] = $images;
        }

        return $this->saveCertification(1, $certifi_type, $certifi, implode(",", $images), $custom['fields']);
    }

    public function companyCertifiPost()
    {
        if (!$this->request->isPost() || configuration("certifi_open") == 2) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
        }
        $clientid = $this->request->uid;
        $data = $this->request->param();
        $cardtype = $data["card_type"] ?? 1;
        if (!in_array($cardtype, [0, 1, "0", "1"], true)) {
            return json(["status" => 400, "msg" => "证件类型错误"]);
        }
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
        $custom = $this->collectCustomFields($certifi_type, $data);
        if (array_key_exists('error', $custom)) {
            return json(['status' => 400, 'msg' => $custom['error']]);
        }
        $certifi = $custom['fields'];
        $certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
        $certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
        $certifi["auth_user_id"] = $clientid;
        $certifi["company_name"] = $data["company_name"] ?? "";
        $certifi["company_organ_code"] = $data["company_organ_code"] ?? "";
        $certifi["auth_real_name"] = $data["real_name"] ?? "";
        $certifi["auth_card_number"] = $data["idcard"] ?? "";
        $certifimodel = new \app\home\model\CertificationModel();
        $idcard = $certifi["auth_card_number"];
        if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
            return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
        }
        $certifi["auth_card_type"] = $cardtype;
        $validate = new \app\home\validate\CertificationValidate();
        if (!$validate->scene($cardtype == 0 ? "companygatregion" : "companyedit")->check($certifi)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $images = $this->cardImages($data["idimage"] ?? []);
        if (isset($images["error"])) {
            return json(["status" => 400, "msg" => $images["error"]]);
        }
        $certifi["img_one"] = $images[0] ?? "";
        $certifi["img_two"] = $images[1] ?? "";
        $certifi["img_three"] = $img_three;
        $certifi["img_four"] = $img_four;
        $pictures = implode(",", [$certifi["img_one"], $certifi["img_two"], $img_three, $img_four]);

        return $this->saveCertification($this->type === 3 ? 3 : 2, $certifi_type, $certifi, $pictures, $custom['fields']);
    }

    private function saveCertification(int $type, string $method, array $materials, string $pictures, array $customFields)
    {
        try {
            $result = app(CertificationSubmission::class)->submit(
                (int) $this->request->uid, $type, $method, $materials, $pictures, $customFields
            );
        } catch (\Throwable $exception) {
            // SQL exceptions can contain the submitted identity details.
            Log::error('Certification submission failed', ['type' => $type, 'exception_class' => $exception::class, 'code' => $exception->getCode()]);

            return json(['status' => 400, 'msg' => '认证资料保存失败，请稍后重试。']);
        }

        if ($result['status'] !== 200) {
            $result['msg'] = match ($result['msg']) {
                CertificationSubmission::ALREADY_SUBMITTED => '认证资料已提交，请查看认证进度。',
                CertificationSubmission::PAYMENT_PENDING => '请先完成待支付的认证账单。',
                CertificationSubmission::UNRESOLVED_ATTEMPT => '认证账单不可用，请联系管理员核对。',
                default => $result['msg'],
            };
        }

        return json($result);
    }

    private function collectCustomFields(string $method, array &$data): array
    {
        if ($method === 'artificial') {
            return ['fields' => []];
        }

        $fields = [];
        foreach (getCertificationCustomFields(cmf_parse_name($method), 'certification') as $custom) {
            $key = $custom['field'];
            if ($custom['type'] === 'text') {
                if ($custom['required'] && empty($data[$key])) {
                    return ['error' => $custom['title'].'必须填写'];
                }
            } elseif ($custom['type'] === 'file') {
                if ($custom['required'] && empty($_FILES[$key]['name'])) {
                    return ['error' => $custom['title'].'必须上传'];
                }
                $image = request()->file($key);
                if ($image === null) {
                    continue;
                }
                $name = $image->getInfo()['name'];
                $str = explode(pathinfo($name)['extension'], $name)[0];
                if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                    return ['error' => '文件名只允许数字，字母，还有汉字'];
                }
                $upload = new \app\common\logic\Upload();
                $result = $upload->uploadHandle($image);
                if ($result['status'] != 200) {
                    return ['error' => $result['msg']];
                }
                $file = $upload->moveTo($result['savename'], config('certificate'));
                if (isset($file['error'])) {
                    return $file;
                }
                $data[$key] = $file;
            } elseif ($custom['type'] === 'select' && (!isset($data[$key]) || !in_array($data[$key], array_keys($custom['options'])))) {
                return ['error' => $custom['title'].'在'.implode(',', array_values($custom['options'])).'之中'];
            }

            if (count($fields) < 10) {
                $fields['custom_fields'.(count($fields) + 1)] = $data[$key];
            }
        }

        return ['fields' => $fields];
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

    private function cardImages(mixed $images, bool $required = false): array
    {
        if (!$required && configuration("certifi_is_upload") != 1) {
            return [];
        }
        foreach ([0, 1] as $index) {
            if (!is_array($images) || !is_string($images[$index] ?? null) || $images[$index] === '') {
                return ['error' => lang($index === 0 ? 'CERTIFI_CARD_IMAGE1' : 'CERTIFI_CARD_IMAGE2')];
            }
        }

        return app(\App\Services\Logic\Upload::class)->moveTo([$images[0], $images[1]], config("certificate"));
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
