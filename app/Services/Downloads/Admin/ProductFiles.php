<?php

namespace App\Services\Downloads\Admin;

use Illuminate\Support\Facades\DB;

final class ProductFiles
{
    private const TYPES = [1 => '压缩包', 2 => '图片类', 3 => '文本类'];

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
        foreach (self::TYPES as $key => $name) {
            $data['type'][] = ['id' => $key, 'name' => $name];
        }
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
        if (!$request->isPost()) {
            return;
        }
        $param = $request->param();
        $validate = new \think\Validate([
            'cateid' => 'require|number', 'id' => 'require|number', 'type' => 'require|in:1,2,3',
            'title' => 'require|string', 'description' => 'string', 'filename' => 'string', 'uploadfile' => 'string',
            'uploadfilename' => 'string', 'filetype' => 'require|in:manual,upload,remote', 'downloads' => 'number',
            'clientsonly' => 'in:0,1', 'productdownload' => 'in:0,1', 'hidden' => 'in:0,1',
        ], ['cateid.require' => '分类id不能为空', 'cateid.number' => '分类id必须为数字',
            'type.require' => '文件类型不能为空', 'type.in' => '文件类型不匹配', 'title.require' => '标题不能为空']);
        if (!$validate->check($param)) {
            return jsonrule(['status' => 406, 'msg' => $validate->getError()]);
        }
        $id = (int) $param['id'];
        $old = (array) DB::table('downloads')->find($id);
        if (!$old) {
            return jsonrule(['status' => 406, 'msg' => '该文件信息不存在']);
        }
        $data = ['category' => (int) $param['cateid']] + array_intersect_key($param, array_flip([
            'title', 'description', 'type', 'filetype', 'downloads', 'hidden', 'clientsonly', 'productdownload',
        ]));
        $mode = $data['filetype'];
        $location = trim((string) ($mode === 'manual' ? ($param['filename'] ?? '') : ($param['uploadfile'] ?? '')));
        if ($mode === 'remote' && $location === '') {
            $location = trim((string) ($param['filename'] ?? ''));
        }
        if ($location === '' && $mode === $old['filetype']) {
            $location = $old['location'];
        }
        if ($mode === 'remote') {
            if (!filter_var($location, FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($location, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                return jsonrule(['status' => 400, 'data' => '远程文件地址无效']);
            }
        } else {
            if ($location === '' || strpbrk($location, "/\\\0") !== false || !is_file(UPLOAD_PATH_DWN.'support/'.$location)) {
                return jsonrule(['status' => 400, 'data' => '文件不存在，请检查文件名或重新上传']);
            }
            $allowed = explode(',', config('download_ext')[$data['type']] ?? '');
            if (!isset(self::TYPES[$data['type']]) || !in_array(strtolower(pathinfo($location, PATHINFO_EXTENSION)), $allowed, true)) {
                return jsonrule(['status' => 400, 'data' => '文件类型不匹配']);
            }
        }
        $data['location'] = $location;
        $data['locationname'] = $mode === 'upload'
            ? ($param['uploadfilename'] ?? ($location === $old['location'] ? $old['locationname'] : $location)) : $location;
        $changes = array_diff_assoc($data, $old);
        if ($changes) {
            DB::table('downloads')->where('id', $id)->update($changes + ['update_time' => time()]);
            active_log(sprintf($lang['Download_admin_postsavefile'], $id, $this->describeChanges($old, $changes)));
        }
        return jsonrule(['status' => 200, 'data' => '保存成功']);
    }

    private function describeChanges(array $old, array $changes): string
    {
        $labels = ['category' => '分类', 'type' => '文件类型', 'title' => '文件标题', 'description' => '文件描述',
            'downloads' => '文件下载次数', 'hidden' => '文件隐藏', 'clientsonly' => '客户必须登录才能下载',
            'productdownload' => '必须购买产品才能下载', 'filetype' => '文件来源'];
        $switch = ['关闭', '开启'];
        $options = ['type' => self::TYPES, 'hidden' => $switch, 'clientsonly' => $switch, 'productdownload' => $switch];
        if (isset($changes['category'])) {
            $options['category'] = DB::table('downloadcats')->whereIn('id', [$old['category'], $changes['category']])->pluck('name', 'id')->all();
        }
        $log = [];
        foreach (array_intersect_key($labels, $changes) as $key => $label) {
            $from = $options[$key][$old[$key]] ?? $old[$key];
            $to = $options[$key][$changes[$key]] ?? $changes[$key];
            $log[] = "{$label}由“{$from}”改为“{$to}”";
        }
        if (isset($changes['location']) || isset($changes['locationname'])) {
            $log[] = '文件地址或名称已更新';
        }
        return implode('，', $log);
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
