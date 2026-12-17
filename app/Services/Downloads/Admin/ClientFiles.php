<?php

namespace App\Services\Downloads\Admin;

final class ClientFiles
{
    public function getUserDownList(\think\Request $request, \think\Request $controllerRequest)
    {
        $params = $data = $controllerRequest->param();
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        // The annex tab can be opened before a customer is chosen; a missing uid is an
        // empty list, not an undefined-index error that the handler turns into a 500.
        $uid = intval($params["uid"] ?? 0);
        $userdownloadcount = \App\Support\ThinkDbBridge::name("userdownloads")->alias("u")->field("u.id")->where("u.uid", $uid)->leftJoin("user c", "c.id=u.adminid")->count();
        $userdownloads = \App\Support\ThinkDbBridge::name("userdownloads")->alias("u")->field("u.*,c.user_nickname")->leftJoin("user c", "c.id=u.adminid")->where("u.uid", $uid)->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        return jsonrule(["status" => 200, "data" => $userdownloads, "total" => $userdownloadcount]);
    }

    public function getUserFile(\think\Request $request)
    {
        $param = $request->param();
        $id = intval($param["id"] ?? 0);
        $uid = intval($param["uid"] ?? 0);
        $download_data = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $id)->find();
        $filename = $download_data["url"] ?? "";
        if ($uid > 0 && $filename !== "" && file_exists(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $filename)) {
            \ob_clean();
            header("Access-Control-Expose-Headers: Content-disposition");
            return download(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $filename, explode("^", $filename)[1] ?? "");
        } else {
            return jsons(["status" => 406, "msg" => "资源走丢了"]);
        }
    }

    public function deleteUserFile(\think\Request $request, $lang)
    {
        $param = $request->param();
        $id = $param["id"] ?? "";
        if (empty($id)) {
            return jsonrule(["status" => 406, "msg" => "文件id错误"]);
        }
        if (is_array($id)) {
            $ids = "";
            foreach ($id as $k => $v) {
                if ($k == 0) {
                    $ids .= $v;
                } else {
                    $ids .= "," . $v;
                }
            }
        } else {
            $ids = $id;
        }
        $file_data = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", "in", $ids)->select()->toArray();
        if (empty($file_data[0])) {
            return jsonrule(["status" => 406, "msg" => "文件未找到"]);
        }
        $del_file = [];
        foreach ($file_data as $k => $v) {
            $filename = $v["url"];
            $displayName = explode("^", $filename)[1] ?? "";
            $del_file[] = ["url" => $filename, "uid" => $v["uid"]];
            \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $v["id"])->delete();
            $description = sprintf($lang["Download_admin_deleteuserfile"], $v["id"], $v["name"] . "文件名:" . $displayName . "备注:" . $v["remarks"]);
            active_logs($description, $v["uid"]);
            active_logs($description, $v["uid"], "", 2);
        }
        $logic_download = new \app\common\logic\Download();
        $logic_download->deleteFile1($del_file);
        return jsonrule(["status" => 200, "msg" => "删除文件成功"]);
    }

    public function postAddUserFile(\think\Request $request, $lang)
    {
        if ($request->isPost()) {
            $rule = ["uid" => "require|number", "name" => "require"];
            $msg = ["uid.require" => "用户id不能为空", "name.require" => "附件名不能为空"];
            $param = $request->param();
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $filename = $param["filename"] ?? "";
            $uid = $param["uid"];
            $name = $param["name"];
            $remarks = ($param["remarks"] ?? "") ?: "";
            $idata = [];
            $idata = ["uid" => $uid, "adminid" => session("ADMIN_ID"), "name" => $name, "remarks" => $remarks, "create_time" => time()];
            $idata["downame"] = explode("^", $filename)[1] ?? "";
            $idata["url"] = $filename;
            if (empty($idata["url"])) {
                return jsonrule(["status" => 400, "data" => "文件未上传成功，请等待"]);
            }
            if (!is_file(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $filename)) {
                return jsonrule(["status" => 400, "data" => "public/upload/clients/" . $uid . "/" . "目录下不存在此文件，请检查文件名是否一致"]);
            }
            $res = \App\Support\ThinkDbBridge::name("userdownloads")->insertGetId($idata);
            if ($res) {
                active_logs(sprintf($lang["Download_admin_postadduserfile"], $res, $name . "文件名:" . $idata["downame"] . "备注:" . $remarks), $uid);
                active_logs(sprintf($lang["Download_admin_postadduserfile"], $res, $name . "文件名:" . $idata["downame"] . "备注:" . $remarks), $uid, "", 2);
                return jsonrule(["status" => 200, "data" => "添加文件成功"]);
            } else {
                @unlink(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $filename);
            }
        }
    }

    public function getUserFilePage(\think\Request $request)
    {
        $id = $request->param("id");
        $id = intval($id);
        $file_info = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $id)->find();
        if (empty($file_info)) {
            return jsonrule(["status" => 406, "msg" => "文件数据未找到"]);
        }
        return jsonrule(["status" => 200, "data" => $file_info]);
    }

    public function postSaveUserFile(\think\Request $request, $lang)
    {
        if ($request->isPost()) {
            $rule = ["uid" => "require|number", "name" => "require"];
            $msg = ["uid.require" => "用户id不能为空", "name.require" => "附件名不能为空"];
            $param = $request->param();
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $id = $param["id"];
            $down_data = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $id)->find();
            if (empty($down_data)) {
                return jsonrule(["status" => 406, "msg" => "该文件信息不存在"]);
            }
            $desc = "";
            $filename = $param["filename"];
            $uid = $param["uid"];
            $name = $param["name"];
            $remarks = $param["remarks"];
            $idata = [];
            $idata = ["uid" => $uid, "name" => $name, "remarks" => $remarks];
            $downloads = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $id)->find();
            if ($downloads["uid"] != $uid) {
                $d1 = \App\Support\ThinkDbBridge::name("clients")->field("username")->where("id", $uid)->find();
                $d2 = \App\Support\ThinkDbBridge::name("clients")->field("username")->where("id", $downloads["uid"])->find();
                $desc .= "附件用户由“" . $d2["username"] . "”改为“" . $d1["username"] . "”，";
            }
            if ($downloads["remarks"] != $remarks) {
                $desc .= "附件描述由“" . $downloads["remarks"] . "”改为“" . $remarks . "”，";
            }
            if ($downloads["name"] != $name) {
                $desc .= "附件名字由“" . $downloads["name"] . "”改为“" . $name . "”，";
            }
            if (empty($desc)) {
                $desc .= "什么都没改";
            }
            $res = \App\Support\ThinkDbBridge::name("userdownloads")->where("id", $id)->update($idata);
            if ($res) {
                active_logs(sprintf($lang["Download_admin_postsaveuserfile"], $id, $desc), $uid);
                active_logs(sprintf($lang["Download_admin_postsaveuserfile"], $id, $desc), $uid, "", 2);
                return jsonrule(["status" => 200, "data" => "保存成功"]);
            } else {
                @unlink(UPLOAD_PATH_DWN . "clients/" . $uid . "/" . $filename);
                return jsonrule(["status" => 400, "data" => "保存失败"]);
            }
        }
    }
}
