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
        $id = intval($param["id"] ?? 0);
        $catname = $param["name"];
        $hidden = !empty($param["hidden"]) ? 1 : 0;
        $description = (string) ($param["description"] ?? "");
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
            if (empty($cats)) {
                return jsonrule(["status" => 406, "msg" => "未找到该分类"]);
            }
            $description = (string) ($param["description"] ?? "");
            $hidden = !empty($param["hidden"]) ? 1 : 0;
            $parentId = intval($param["parentcategory"] ?? 0);
            if ($parentId === (int) $cat_id) {
                return jsonrule(["status" => 406, "msg" => "父分类不能是当前分类"]);
            }
            if ($cats["name"] != $param["name"]) {
                $desc .= "分类名由:“" . $cats["name"] . "”改为“" . $param["name"] . "”，";
            }
            if ($cats["description"] != $description) {
                $desc .= "分类描述由:“" . $cats["description"] . "”改为“" . $description . "”，";
            }
            if ($cats["hidden"] != $hidden) {
                if ($hidden == 1) {
                    $desc .= "分类隐藏由:“关闭”改为“开启”，";
                } else {
                    $desc .= "分类隐藏由:“开启”改为“关闭”，";
                }
            }
            if ((int) $cats["parentid"] !== $parentId) {
                $desc .= "父分类由:“" . $cats["parentid"] . "”改为“" . $parentId . "”，";
            }
            $udata = ["parentid" => $parentId, "name" => $param["name"], "description" => $description, "hidden" => $hidden, "update_time" => time()];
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
        if (!$request->isPost()) {
            return;
        }

        $param = $request->param();
        $validate = new \think\Validate(['id' => 'require|number', 'type' => 'require|number|in:1,2,3,4'], [
            'id.require' => '当前分类id为空', 'id.number' => '当前分类id必须为数字',
            'type.require' => '请选择分类排序方式', 'type.number' => '分类排序方式无效', 'type.in' => '分类排序方式无效',
        ]);
        if (!$validate->check($param)) {
            return jsonrule(['status' => 406, 'msg' => $validate->getError()]);
        }

        $categoryId = (int) $param['id'];
        $type = (int) $param['type'];
        $neighborId = null;
        $missingNeighbor = $type === 3 ? '上一个分类不存在' : '下一个分类不存在';
        if ($type >= 3) {
            $neighborId = filter_var($param['pre_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($neighborId === false || $neighborId === $categoryId) {
                return jsonrule(['status' => 400, 'msg' => $missingNeighbor]);
            }
        }

        return \App\Support\ThinkDbBridge::transaction(static function () use ($categoryId, $type, $neighborId, $missingNeighbor, $lang) {
            $ids = $neighborId === null ? [$categoryId] : [$categoryId, $neighborId];
            $orders = \App\Support\ThinkDbBridge::name('downloadcats')->whereIn('id', $ids)
                ->order('id', 'asc')->lock()->column('sort', 'id');
            if (!isset($orders[$categoryId])) {
                return jsonrule(['status' => 400, 'msg' => '没有这个分类']);
            }
            if ($neighborId === null) {
                $categories = \App\Support\ThinkDbBridge::name('downloadcats');
                $newOrder = $type === 1 ? $categories->min('sort') - 1 : $categories->max('sort') + 1;
            } else {
                if (!isset($orders[$neighborId])) {
                    return jsonrule(['status' => 400, 'msg' => $missingNeighbor]);
                }
                $currentOrder = (int) $orders[$categoryId];
                $newOrder = (int) $orders[$neighborId];
                if ($currentOrder === 0 && $newOrder === 0) {
                    $currentOrder = $categoryId;
                    $newOrder = $neighborId;
                }
                \App\Support\ThinkDbBridge::name('downloadcats')->where('id', $neighborId)->update(['sort' => $currentOrder]);
            }
            \App\Support\ThinkDbBridge::name('downloadcats')->where('id', $categoryId)->update(['sort' => $newOrder]);
            $action = [1 => '置顶', 2 => '置底', 3 => '上移', 4 => '下移'][$type];
            active_log(sprintf($lang['Download_admin_postupdatesort'], $categoryId, $action));

            return jsonrule(['status' => 200, 'msg' => '重新排序成功']);
        });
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
