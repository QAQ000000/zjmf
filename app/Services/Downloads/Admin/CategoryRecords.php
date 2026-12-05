<?php

namespace App\Services\Downloads\Admin;

final class CategoryRecords
{
    public function getList(\think\Request $request)
    {
        $id = $request->param("id");
        $id = intval($id) ?: 0;
        $logic_download = new \app\common\logic\Download();
        $returndata = [];
        if (empty($id)) {
            $cats_data = $logic_download->getCatesDownload1(0);
            if (!empty($cats_data[0])) {
                $returndata["files"] = \App\Support\ThinkDbBridge::name("downloads")->where("category", $cats_data[0]["id"])->order("create_time", "DESC")->select()->toArray();
            } else {
                $returndata["files"] = [];
            }
        } else {
            $returndata["files"] = \App\Support\ThinkDbBridge::name("downloads")->field("*")->where("category", $id)->order("create_time", "DESC")->select()->toArray();
        }
        foreach ($returndata["files"] as $k => $v) {
            switch ($v["type"]) {
                case 1:
                    $returndata["files"][$k]["type"] = "压缩包";
                    break;
                case 2:
                    $returndata["files"][$k]["type"] = "图片类";
                    break;
                case 3:
                    $returndata["files"][$k]["type"] = "文本类";
                    break;
            }
        }
        $id = 0;
        $returndata["level_data"] = $logic_download->getCatesDownload($id);
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    public function postCreate(\think\Request $request, $lang)
    {
        $rule = ["id" => "require|number", "name" => "require|max:255"];
        $msg = ["id.require" => "父id不能为空", "id.number" => "父id必须为数字", "name.require" => "分类名称不能为空", "name.max" => "名称最多不能超过255个字符"];
        $param = $request->param();
        $validate = new \think\Validate($rule, $msg);
        $result = $validate->check($param);
        if (!$result) {
            return jsonrule(["status" => 406, "msg" => $validate->getError()]);
        }
        $id = empty($param["id"]) ? intval($param["id"]) : 0;
        $catname = $param["name"];
        $hidden = !empty($param["hidden"]) ? 1 : 0;
        $description = $param["description"] ?: "";
        $idata = ["parentid" => $id, "name" => $catname, "description" => $description, "hidden" => $hidden, "create_time" => time()];
        $id = \App\Support\ThinkDbBridge::name("downloadcats")->insertGetId($idata);
        if ($id) {
            \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $id)->update(["sort" => $id]);
        }
        if (!empty($id)) {
            active_log(sprintf($lang["Download_admin_createcates"], $id, $catname));
            return jsonrule(["status" => 200, "msg" => "添加成功"]);
        }
        return jsonrule(["status" => 406, "msg" => "添加失败"]);
    }

    public function getEdit(\think\Request $request)
    {
        $param = $request->param();
        $id = intval($param["id"] ?? 0);
        if ($id <= 0) {
            return jsonrule(["status" => 406, "msg" => "未找到该分类"]);
        }
        $cats_data = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,parentid,name,description,hidden")->where("id", $id)->find();
        if (empty($cats_data)) {
            return jsonrule(["status" => 406, "msg" => "未找到该分类"]);
        }
        $all_cats_data = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,name")->where("id", "<>", $id)->select()->toArray();
        array_unshift($all_cats_data, ["id" => 0, "name" => "顶层分类"]);
        $returndata = [];
        $returndata["cats_data"] = $cats_data;
        $returndata["all_cats_data"] = $all_cats_data;
        return jsonrule(["status" => 200, "data" => $returndata]);
    }

    public function postUpdate(\think\Request $request, $lang)
    {
        if ($request->isPost()) {
            $rule = ["id" => "require|number", "name" => "require|max:255"];
            $msg = ["id.require" => "当前分类id为空", "id.number" => "当前分类id必须为数字", "name.require" => "分类名称不能为空", "name.max" => "名称最多不能超过255个字符"];
            $param = $request->param();
            $validate = new \think\Validate($rule, $msg);
            $result = $validate->check($param);
            if (!$result) {
                return jsonrule(["status" => 406, "msg" => $validate->getError()]);
            }
            $cat_id = $param["id"];
            $desc = "";
            $cats = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->find();
            if ($cats["name"] != $param["name"]) {
                $desc .= "分类名由:“" . $cats["name"] . "”改为“" . $param["name"] . "”，";
            }
            if ($cats["description"] != $param["description"]) {
                $desc .= "分类描述由:“" . $cats["description"] . "”改为“" . $param["description"] . "”，";
            }
            if ($cats["hidden"] != $param["hidden"]) {
                if ($param["hidden"] == 1) {
                    $desc .= "分类隐藏由:“关闭”改为“开启”，";
                } else {
                    $desc .= "分类隐藏由:“开启”改为“关闭”，";
                }
            }
            $param["parentcategory"] = 0;
            $udata = ["parentid" => $param["parentcategory"], "name" => $param["name"], "description" => $param["description"] ?: "", "hidden" => !empty($param["hidden"]) ? 1 : 0, "update_time" => time()];
            if (empty($desc)) {
                $desc .= "什么都没改";
            }
            active_log(sprintf($lang["Download_admin_updatecates"], $cat_id, $desc));
            \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update($udata);
            return jsonrule(["status" => 200, "msg" => "修改成功"]);
        }
    }

    public function postUpdateSort(\think\Request $request, $lang)
    {
        if ($request->isPost()) {
            try {
                $rule = ["id" => "require|number"];
                $msg = ["id.require" => "当前分类id为空", "id.number" => "当前分类id必须为数字"];
                $param = $request->param();
                $validate = new \think\Validate($rule, $msg);
                $result = $validate->check($param);
                if (!$result) {
                    return jsonrule(["status" => 406, "msg" => $validate->getError()]);
                }
                $cat_id = $param["id"];
                $type = $param["type"];
                $pre_id = $param["pre_id"];
                $desc = "";
                $sort = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->find();
                if (empty($sort)) {
                    return jsonrule(["status" => 400, "msg" => "没有这个分类"]);
                }
                if ($type == 1) {
                    $min_order = \App\Support\ThinkDbBridge::name("downloadcats")->min("sort");
                    $udata = ["sort" => $min_order - 1];
                    \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update($udata);
                    $desc .= "置顶";
                } elseif ($type == 2) {
                    $max_order = \App\Support\ThinkDbBridge::name("downloadcats")->max("sort");
                    $udata = ["sort" => $max_order + 1];
                    \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update($udata);
                    $desc .= "置底";
                } elseif ($type == 3) {
                    $pre_order = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->column("sort");
                    $cat_order = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->column("sort");
                    if ($pre_order[0] == $cat_order[0] && \intval($pre_order[0]) === 0 && \intval($cat_order[0]) === 0) {
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->update(["sort" => $pre_id]);
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update(["sort" => $cat_id]);
                        $pre_order[0] = $pre_id;
                        $cat_order[0] = $cat_id;
                    }
                    if (strlen($pre_order[0]) > 0) {
                        $udata1 = ["sort" => $cat_order[0]];
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->update($udata1);
                        $udata = ["sort" => $pre_order[0]];
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update($udata);
                        $desc .= "上移";
                    } else {
                        return jsonrule(["status" => 400, "msg" => "上一个分类不存在"]);
                    }
                } else {
                    $pre_order = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->column("sort");
                    $cat_order = \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->column("sort");
                    if ($pre_order[0] == $cat_order[0] && \intval($pre_order[0]) === 0 && \intval($cat_order[0]) === 0) {
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->update(["sort" => $pre_id]);
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update(["sort" => $cat_id]);
                        $pre_order[0] = $pre_id;
                        $cat_order[0] = $cat_id;
                    }
                    if (strlen($pre_order[0]) > 0) {
                        $udata1 = ["sort" => $cat_order[0]];
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $pre_id)->update($udata1);
                        $udata = ["sort" => $pre_order[0]];
                        \App\Support\ThinkDbBridge::name("downloadcats")->where("id", $cat_id)->update($udata);
                        $desc .= "下移";
                    } else {
                        return jsonrule(["status" => 400, "msg" => "下一个分类不存在"]);
                    }
                }
                active_log(sprintf($lang["Download_admin_postupdatesort"], $cat_id, $desc));
            } catch (\think\Exception $e) {
                var_dump($e->getMessage());
            }
            return jsonrule(["status" => 200, "msg" => "重新排序成功"]);
        }
    }

    public function deleteCat(\think\Request $request, $lang)
    {
        if ($request->isDelete()) {
            $id = $request->id;
            $id = intval($id);
            if (empty($id)) {
                return jsonrule(["status" => 406, "msg" => "未传入要删除的分类id"]);
            }
            $cats_data = \App\Support\ThinkDbBridge::name("downloadcats")->field("id,parentid,name,description,hidden")->select()->toArray();
            $logic_download = new \app\common\logic\Download();
            $child_data = $logic_download->getChildTwoDimensional($cats_data, $id);
            $delete_ids = array_column($child_data, "id");
            array_unshift($delete_ids, $id);
            $cats_data1 = \App\Support\ThinkDbBridge::name("downloadcats")->field("name")->whereIn("id", $delete_ids)->find();
            \App\Support\ThinkDbBridge::startTrans();
            try {
                active_log(sprintf($lang["Download_admin_delcates"], $id, $cats_data1["name"]));
                \App\Support\ThinkDbBridge::name("downloadcats")->whereIn("id", $delete_ids)->delete();
                $delete_down = \App\Support\ThinkDbBridge::name("downloads")->field("id,type,location")->whereIn("category", $delete_ids)->select()->toArray();
                \App\Support\ThinkDbBridge::name("downloads")->whereIn("category", $delete_ids)->delete();
                $download_ids = array_column($delete_down, "id");
                \App\Support\ThinkDbBridge::name("product_downloads")->whereIn("download_id", $download_ids)->delete();
                $fileArr = array_column($delete_down, "location");
                $logic_download->deleteFile($fileArr);
                \App\Support\ThinkDbBridge::commit();
            } catch (\Exception $e) {
                \App\Support\ThinkDbBridge::rollback();
                return jsonrule(["status" => 406, "msg" => "删除失败"]);
            }
            return jsonrule(["status" => 200, "msg" => "删除成功"]);
        }
    }
}
