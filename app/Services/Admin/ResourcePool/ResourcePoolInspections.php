<?php

namespace App\Services\Admin\ResourcePool;

final class ResourcePoolInspections
{
    private const UPLOAD_DIRECTORY = CMF_ROOT . "public/upload/tmp/";

    public function __construct(private readonly ResourcePoolAccount $account)
    {
    }

    public function list(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/resourceinspectionlists", $param, 30, "GET");
        return jsonrule($res);
    }

    public function uploadImage()
    {
        $file = request()->file("file");
        $is_file = is_object($file);
        $image = request()->file("image");
        if (is_object($image)) {
            $is_file = false;
        }
        $upload = new \app\common\logic\Upload();
        $re = $upload->uploadHandle(is_object($image) ? $image : $file, $is_file);
        if ($re["status"] == 200) {
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "originname" => $re["origin_name"], "savename" => $re["savename"]]);
        } else {
            return jsonrule(["status" => 400, "msg" => $re["msg"]]);
        }
    }

    public function submit(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $data = ["police" => $param["police"], "agency" => $param["agency"], "ip" => $param["ip"], "orderid" => $param["orderid"], "email" => $param["email"], "phone" => $param["phone"]];
        $file = [];
        if (!empty($param["police_card"])) {
            $upload = new \app\common\logic\Upload();
            $ret = $upload->moveTo($param["police_card"], self::UPLOAD_DIRECTORY);
            if (isset($ret["error"])) {
                return jsons(["status" => 400, "mag" => "文件上传失败"]);
            }
            $police_card = self::UPLOAD_DIRECTORY . $param["police_card"];
            $file["police_card"] = $police_card;
        }
        if (!empty($param["law"])) {
            $upload = new \app\common\logic\Upload();
            $ret = $upload->moveTo($param["law"], self::UPLOAD_DIRECTORY);
            if (isset($ret["error"])) {
                return jsons(["status" => 400, "mag" => "文件上传失败"]);
            }
            $law = self::UPLOAD_DIRECTORY . $param["law"];
            $file["law"] = $law;
        }
        if (!empty($file)) {
            $res = zjmfCurlHasFile($id, "resource/resourceinspection", $data, 30, $file);
        } else {
            $res = zjmfCurl($id, "resource/resourceinspection", $data);
        }
        if ($res["status"] == 200) {
            if (!empty($police_card) && file_exists($police_card)) {
                unlink($police_card);
            }
            if (!empty($law) && file_exists($law)) {
                unlink($law);
            }
            return jsonrule(["status" => 200, "msg" => "请求成功"]);
        } else {
            return jsonrule(["status" => 400, "msg" => $res["msg"]]);
        }
    }

    public function matchingOrders(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/resourceinspectionip", $param, 30, "GET");
        return jsonrule($res);
    }

    public function details(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/resourceinspectiondetail", $param, 30, "GET");
        return jsonrule($res);
    }
}
