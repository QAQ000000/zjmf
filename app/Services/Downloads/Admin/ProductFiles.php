<?php

namespace App\Services\Downloads\Admin;

final class ProductFiles
{
    public function postAddFile(\think\Request $request, $lang)
    {
        try {
            if ($request->isPost()) {
                $rule = ["cateid" => "require|number", "type" => "require", "title" => "require", "filetype" => "require|in:manual,upload,remote", "clientsonly" => "in:0,1", "productdownload" => "in:0,1", "hidden" => "in:0,1"];
                $msg = ["cateid.require" => "分类id不能为空", "cateid.number" => "分类id必须为数字", "type.require" => "文件类型不能为空", "title.require" => "标题不能为空", "filetype.require" => "请选择上传还是通过FTP手动上传至downloads 目录", "filetype.in" => "请选择上传还是通过FTP手动上传至downloads 目录"];
                $param = $request->param();
                $validate = new \think\Validate($rule, $msg);
                $result = $validate->check($param);
                if (!$result) {
                    return jsonrule(["status" => 406, "msg" => $validate->getError()]);
                }
                $cateid = $param["cateid"];
                $type = $param["type"];
                $title = $param["title"];
                $description = $param["description"];
                $filetype = $param["filetype"];
                $filename = $param["filename"];
                $uploadfile = $param["uploadfile"];
                $uploadfilename = $param["uploadfilename"];
                $clientsonly = $param["clientsonly"];
                $productdownload = $param["productdownload"];
                $hidden = $param["hidden"];
                $idata = [];
                $idata = ["category" => $cateid, "type" => $type, "title" => $title, "description" => $description, "downloads" => 0, "clientsonly" => $clientsonly, "hidden" => $hidden, "productdownload" => $productdownload, "filetype" => $filetype, "create_time" => time()];
                if ($filetype == "manual") {
                    $idata["location"] = $filename;
                    $idata["locationname"] = $filename;
                    if (!file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
                        return jsonrule(["status" => 400, "data" => "public/upload/support目录下不存在此文件，请检查文件名是否一致"]);
                    }
                } elseif ($filetype == "remote") {
                    $idata["location"] = $filename;
                    $idata["locationname"] = $filename;
                } else {
                    $idata["location"] = $uploadfile;
                    $idata["locationname"] = $uploadfilename;
                }
                if (empty($idata["location"])) {
                    return jsonrule(["status" => 400, "data" => "文件未上传成功，请等待"]);
                }
                if (strpos(config("download_ext")[$type], pathinfo($idata["location"])["extension"]) === false && $filetype != "remote") {
                    return jsonrule(["status" => 400, "data" => "文件类型不匹配"]);
                }
                $res = \App\Support\ThinkDbBridge::name("downloads")->insertGetId($idata);
                $idatas["url"] = $request->domain() . "/download/product_file?id=" . $res;
                \App\Support\ThinkDbBridge::name("downloads")->where("id", $res)->update($idatas);
                if ($res) {
                    active_log(sprintf($lang["Download_admin_postaddfile"], $res, $title));
                    return jsonrule(["status" => 200, "data" => "添加文件成功"]);
                } else {
                    @unlink(UPLOAD_PATH_DWN . "support/" . $uploadfile);
                    return jsonrule(["status" => 400, "data" => "添加文件失败"]);
                }
            }
        } catch (\Throwable $e) {
            return json(["data" => ["msg" => $e->getMessage(), "line" => $e->getLine()]]);
        }
    }

    public function getFilePage(\think\Request $request)
    {
        $id = $request->param("id");
        $data = [];
        $data["type"] = [["id" => 1, "name" => "压缩包"], ["id" => 2, "name" => "图片类"], ["id" => 3, "name" => "文本类"]];
        foreach ($data["type"] as $k => $v) {
            $data["type_info"][] = ["name" => $v["name"], "value" => config("download_ext")[$v["id"]]];
        }
        if (empty($id)) {
            $cat_data = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,name")->select()->toArray();
            $data["cat_data"] = $cat_data;
        } else {
            $id = intval($id);
            $file_info = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
            if (empty($file_info)) {
                return jsonrule(["status" => 406, "msg" => "文件数据未找到"]);
            }
            $cat = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,name")->where("id", $file_info["category"])->find();
            $file_info["category"] = $cat["name"];
            $data["file_info"] = $file_info;
            $cat_data = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,name")->select()->toArray();
            $data["cat_data"] = $cat_data;
        }
        return jsonrule(["status" => 200, "data" => $data]);
    }

    public function postSaveFile(\think\Request $request, $lang)
    {
        if ($request->isPost()) {
            $rule = ["cateid" => "require|number", "id" => "require|number", "type" => "require", "title" => "require", "downloads" => "number", "clientsonly" => "in:0,1", "productdownload" => "in:0,1", "hidden" => "in:0,1"];
            $msg = ["cateid.require" => "分类id不能为空", "cateid.number" => "分类id必须为数字", "type.require" => "文件类型不能为空", "title.require" => "标题不能为空"];
            $param = $request->param();
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $id = $param["id"];
            $down_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
            if (empty($down_data)) {
                return jsonrule(["status" => 406, "msg" => "该文件信息不存在"]);
            }
            $desc = "";
            $cateid = $param["cateid"];
            $type = $param["type"];
            $title = $param["title"];
            $description = $param["description"];
            $downloads = $param["downloads"];
            $clientsonly = $param["clientsonly"];
            $productdownload = $param["productdownload"];
            $hidden = $param["hidden"];
            $filetype = $param["filetype"];
            $filename = $param["filename"];
            $uploadfile = $param["uploadfile"];
            $uploadfilename = $param["uploadfilename"];
            $udata = [];
            $udata = ["category" => $cateid, "type" => $type, "title" => $title, "description" => $description, "downloads" => $downloads, "clientsonly" => $clientsonly, "hidden" => $hidden, "productdownload" => $productdownload, "filetype" => $filetype, "update_time" => time()];
            if ($filetype == "manual") {
                $udata["location"] = $filename;
                $udata["locationname"] = $filename;
                if (!file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
                    return jsonrule(["status" => 400, "data" => "downloads/support目录下不存在此文件，请检查文件名是否一致"]);
                }
            } else {
                $udata["location"] = $uploadfile;
                $udata["locationname"] = $uploadfilename;
            }
            if (empty($udata["location"])) {
                return jsonrule(["status" => 400, "data" => "文件未上传成功，请等待"]);
            }
            if (strpos(config("download_ext")[$type], pathinfo($udata["location"])["extension"]) === false) {
                return jsonrule(["status" => 400, "data" => "文件类型不匹配"]);
            }
            $downloads = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
            if ($downloads["category"] != $cateid) {
                $cat1 = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $downloads["category"])->find();
                $cat2 = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cateid)->find();
                $desc .= "分类由“" . $cat1["name"] . "”改为“" . $cat1["name"] . "”，";
            }
            if ($downloads["title"] != $title) {
                $desc .= "文件标题由“" . $downloads["title"] . "”改为“" . $title . "”，";
            }
            if ($downloads["description"] != $title) {
                $desc .= "文件描述由“" . $downloads["description"] . "”改为“" . $description . "”，";
            }
            if ($downloads["downloads"] != $title) {
                $desc .= "文件下载次数由“" . $downloads["downloads"] . "”改为“" . $downloads . "”，";
            }
            if ($downloads["type"] != $type) {
                $typearr = [[1 => "压缩包"], [2 => "图片类"], [3 => "文本类"]];
                $desc .= "文件类型由“" . $typearr[$downloads["type"]] . "”改为“" . $typearr[$type] . "”，";
            }
            if ($downloads["hidden"] != $hidden) {
                if ($downloads["hidden"] == 1) {
                    $desc .= "文件隐藏由:“关闭”改为“开启”，";
                } else {
                    $desc .= "文件隐藏由:“开启”改为“关闭”，";
                }
            }
            if ($downloads["clientsonly"] != $clientsonly) {
                if ($downloads["clientsonly"] == 1) {
                    $desc .= "客户必须登录才能下载由:“关闭”改为“开启”，";
                } else {
                    $desc .= "客户必须登录才能下载由:“开启”改为“关闭”，";
                }
            }
            if ($downloads["productdownload"] != $productdownload) {
                if ($downloads["productdownload"] == 1) {
                    $desc .= "必须购买产品才能下载由:“关闭”改为“开启”，";
                } else {
                    $desc .= "必须购买产品才能下载由:“开启”改为“关闭”，";
                }
            }
            if (empty($desc)) {
                $desc .= "什么都没改";
            }
            $res = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->update($udata);
            if ($res) {
                active_log(sprintf($lang["Download_admin_postsavefile"], $id, $desc));
                return jsonrule(["status" => 200, "data" => "保存成功"]);
            } else {
                @unlink(UPLOAD_PATH_DWN . "support/" . $uploadfile);
                return jsonrule(["status" => 400, "data" => "保存失败"]);
            }
        }
    }

    public function deleteFile(\think\Request $request, $lang)
    {
        if ($request->isDelete()) {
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
            $file_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", "in", $ids)->select()->toArray();
            if (empty($file_data[0])) {
                return jsonrule(["status" => 406, "msg" => "文件未找到"]);
            }
            $del_file = [];
            foreach ($file_data as $k => $v) {
                $filename = $v["location"];
                $del_file[] = $filename;
                \App\Support\ThinkDbBridge::name("downloads")->where("id", $v["id"])->delete();
                \App\Support\ThinkDbBridge::name("product_downloads")->where("download_id", $v["id"])->delete();
                active_log(sprintf($lang["Download_admin_deletefile"], $v["id"], $v["title"]));
            }
            $logic_download = new \app\common\logic\Download();
            $logic_download->deleteFile($del_file);
            return jsonrule(["status" => 200, "msg" => "删除文件成功"]);
        }
    }

    public function getFile(\think\Request $request, callable $redirect)
    {
        $param = $request->param();
        $id = intval($param["id"] ?? 0);
        $download_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
        if (!$download_data) {
            return jsons(["status" => 406, "msg" => "资源走丢了"]);
        }
        $filename = $download_data["location"];
        if ($download_data["filetype"] == "remote") {
            \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->setInc("downloads");
            \ob_clean();
            return jsonrule(["status" => 200, "data" => $redirect($download_data["locationname"], 302)]);
            exit;
        }
        if (file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
            \ob_clean();
            header("Access-Control-Expose-Headers: Content-disposition");
            return download(UPLOAD_PATH_DWN . "support/" . $filename, explode("^", $filename)[1] ?? "");
        } else {
            return jsons(["status" => 406, "msg" => "资源走丢了"]);
        }
    }
}
