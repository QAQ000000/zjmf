<?php

namespace App\Services\Downloads\Admin;

final class FileUploads
{
    public function postUploadFile(\think\Request $request)
    {
        if ($request->isPost()) {
            $rule = ["uploadfile" => "file"];
            $msg = [];
            $param = $request->param();
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $file = request()->file("uploadfile");
            if (empty($file)) {
                return jsonrule(["status" => 400, "msg" => "uploadfile不能为空"]);
            }
            $str = explode(pathinfo($file->getInfo()["name"])["extension"], $file->getInfo()["name"])[0];
            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                $re["status"] = 400;
                $re["msg"] = "文件名只允许数字，字母，还有汉字";
                return json($re);
            }
            if (is_dir(UPLOAD_PATH_DWN . "support")) {
                $arr = get_file_list(UPLOAD_PATH_DWN . "support", $file->getInfo()["name"]);
                if (!$arr) {
                    return jsonrule(["status" => 400, "msg" => "public/upload/support目录下已经存在此文件,不可重复上传"]);
                }
            }
            $upload = new \app\common\logic\Upload(UPLOAD_PATH_DWN . "support/");
            $re = $upload->uploadHandles($file, true);
            if ($re["status"] == 200 && is_file(UPLOAD_PATH_DWN . "support/" . $re["savename"])) {
                return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $re]);
            } else {
                return jsonrule(["status" => 400, "msg" => $re["msg"]]);
            }
        }
    }

    public function postUploadUserFile(\think\Request $request)
    {
        if ($request->isPost()) {
            $rule = ["uploadfile" => "file"];
            $msg = [];
            $param = $request->param();
            $uid = $param["uid"] ?? 0;
            if (empty($uid)) {
                return jsonrule(["status" => 400, "msg" => \lang("ID_ERROR")]);
            }
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $file = request()->file("uploadfile");
            if (empty($file)) {
                return jsonrule(["status" => 400, "msg" => "uploadfile不能为空"]);
            }
            $str = explode(pathinfo($file->getInfo()["name"])["extension"], $file->getInfo()["name"])[0];
            if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
                $re["status"] = 400;
                $re["msg"] = "文件名只允许数字，字母，还有汉字";
                return json($re);
            }
            $upload = new \app\common\logic\Upload(UPLOAD_PATH_DWN . "clients/" . $uid . "/");
            $re = $upload->uploadHandles1($file, true);
            if ($re["status"] == 200 && is_file(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $re["savename"])) {
                return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $re]);
            } else {
                return jsonrule(["status" => 400, "msg" => $re["msg"]]);
            }
        }
    }
}
