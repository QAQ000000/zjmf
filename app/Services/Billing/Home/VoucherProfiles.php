<?php

namespace App\Services\Billing\Home;

use App\Support\ContactPermissions;

final class VoucherProfiles
{
    public const ISSUE_TYPES = ["person" => "个人", "company" => "公司"];
    private const VOUCHER_TYPES = ["common" => "增值税普通发票", "dedicated" => "增值税专用发票"];

    public function __construct(
        private readonly \think\Request $request,
    ) {}

    public function getVoucherInfoList()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = $this->request->uid;
        $params = $this->request->param();
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        $voucher_type = \App\Support\ThinkDbBridge::name("voucher_type")->field("id,title,issue_type,issue_type as issue_type_zh,voucher_type,voucher_type as voucher_type_zh,tax_id")->where("uid", $uid)->withAttr("issue_type_zh", function ($value, $data) {
            return self::ISSUE_TYPES[$value] ?? "";
        })->withAttr("voucher_type_zh", function ($value, $data) {
            return self::VOUCHER_TYPES[$value] ?? "";
        })->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        $total = \App\Support\ThinkDbBridge::name("voucher_type")->where("uid", $uid)->count();
        $data = ["voucher_type" => $voucher_type ?: [], "total" => $total];
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function getVoucherInfo()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $param = $this->request->param();
        if (isset($param["id"])) {
            $id = intval($param["id"] ?? 0);
            $tmp = \App\Support\ThinkDbBridge::name("voucher_type")->field("id,title,issue_type,voucher_type,tax_id,bank,account,address,phone")->where("id", $id)->where("uid", $this->request->uid)->find();
            if (empty($tmp)) {
                return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
        }
        $data = ["issue_type" => self::ISSUE_TYPES, "voucher_type" => self::VOUCHER_TYPES, "voucher_info" => $tmp ?? []];
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function postVoucherInfo()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = (int) $this->request->uid;
        $id = 0;
        $param = $this->request->only(["id", "issue_type", "title", "voucher_type", "tax_id", "bank", "account", "address", "phone"]);
        if (isset($param["id"])) {
            $id = intval($param["id"] ?? 0);
            $tmp = \App\Support\ThinkDbBridge::name("voucher_type")->where("id", $id)->where("uid", $uid)->find();
            if (empty($tmp)) {
                return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
        }
        $validate = new \app\home\validate\VoucherValidate();
        $param["issue_type"] = $param["issue_type"] ?? "";
        if ($param["issue_type"] == "person") {
            if (!$validate->scene("voucher_info_person")->check($param)) {
                return jsons(["status" => 400, "msg" => $validate->getError()]);
            }
            $data = ["title" => $param["title"], "issue_type" => $param["issue_type"]];
        } else {
            if (!$validate->scene("voucher_info_company")->check($param)) {
                return jsons(["status" => 400, "msg" => $validate->getError()]);
            }
            $data = ["title" => $param["title"], "issue_type" => $param["issue_type"], "voucher_type" => $param["voucher_type"], "tax_id" => $param["tax_id"], "bank" => $param["bank"], "account" => $param["account"], "address" => $param["address"], "phone" => $param["phone"]];
        }
        if ($id) {
            $data["update_time"] = time();
            $res = \App\Support\ThinkDbBridge::name("voucher_type")->where("id", $id)->where("uid", $uid)->update($data);
        } else {
            $data["uid"] = $uid;
            $data["create_time"] = time();
            $res = \App\Support\ThinkDbBridge::name("voucher_type")->insert($data);
        }
        if ($res) {
            return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        } else {
            return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
        }
    }

    public function deleteVoucherInfo()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = $this->request->uid;
        $param = $this->request->param();
        $id = intval($param["id"] ?? 0);
        $tmp = \App\Support\ThinkDbBridge::name("voucher_type")->where("uid", $uid)->where("id", $id)->find();
        if (empty($tmp)) {
            return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $count = \App\Support\ThinkDbBridge::name("voucher")->where("uid", $uid)->where("type_id", $id)->count();
        if ($count > 0) {
            return jsons(["status" => 400, "msg" => lang("发票信息已被使用,不可删除")]);
        }
        \App\Support\ThinkDbBridge::name("voucher_type")->where("uid", $uid)->where("id", $id)->delete();
        return jsons(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
    }

    public function getVoucherPostList()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = $this->request->uid;
        $params = $this->request->param();
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        $voucher_post = \App\Support\ThinkDbBridge::name("voucher_post")->field("id,username,phone,province,city,region,detail,post,default")->where("uid", $uid)->order("default", "desc")->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        $total = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->count();
        $data = ["voucher_post" => $voucher_post, "total" => $total];
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function getVoucherPost()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = $this->request->uid;
        $param = $this->request->param();
        if (isset($param["id"])) {
            $id = intval($param["id"] ?? 0);
            $tmp = \App\Support\ThinkDbBridge::name("voucher_post")->field("id,username,province,city,region,detail,post,default,phone")->where("uid", $uid)->where("id", $id)->find();
            if (empty($tmp)) {
                return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
        }
        $data = ["voucher_post" => ($tmp ?? []) ?: []];
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function postVoucherPost()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $uid = $this->request->uid;
        $param = $this->request->param();
        $id = 0;
        foreach (["id", "username", "province", "city", "region", "detail", "phone", "post", "default"] as $field) {
            if (isset($param[$field]) && !is_string($param[$field]) && !is_int($param[$field])) {
                return jsons(["status" => 400, "msg" => "收货地址格式错误"]);
            }
        }
        if (isset($param["id"])) {
            $id = intval($param["id"]);
            if (!\App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $id)->find()) {
                return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
        }
        $validate = new \app\home\validate\VoucherValidate();
        if (!$validate->scene("voucher_post")->check($param)) {
            return jsons(["status" => 400, "msg" => $validate->getError()]);
        }
        $data = ["uid" => $uid, "username" => $param["username"], "province" => $param["province"], "city" => $param["city"], "region" => $param["region"], "detail" => $param["detail"], "phone" => $param["phone"] ?? "", "post" => $param["post"] ?? "", "default" => $param["default"]];
        $repeat = serialize(array_diff_key($data, ["uid" => true]));
        if (!$id && $repeat === \Illuminate\Support\Facades\Cache::get("voucher_address_post_" . $uid)) {
            return jsons(["status" => 200, "msg" => "请求成功"]);
        }
        $default = \App\Support\ThinkDbBridge::name("voucher_post")->where(function (\think\db\Query $query) use($id) {
            if ($id) {
                $query->where("id", "<>", $id);
            }
        })->where("default", 1)->where("uid", $uid)->find();
        $data[$id ? "update_time" : "create_time"] = time();
        $res = $id
            ? \App\Support\ThinkDbBridge::name("voucher_post")->where("id", $id)->update($data)
            : \App\Support\ThinkDbBridge::name("voucher_post")->insert($data);
        if ($res) {
            if (!empty($default) && $param["default"] == 1) {
                \App\Support\ThinkDbBridge::name("voucher_post")->where("id", $default["id"])->update(["default" => 0, "update_time" => time()]);
            }
            if (!$id) {
                \think\facade\Cache::set("voucher_address_post_" . $uid, $repeat, 10);
            }
            return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
    }

    public function deleteVoucherPost()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $param = $this->request->param();
        $uid = $this->request->uid;
        $id = intval($param["id"] ?? 0);
        $tmp = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $id)->find();
        if (empty($tmp)) {
            return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $count = \App\Support\ThinkDbBridge::name("voucher")->where("uid", $uid)->where("post_id", $id)->count();
        if ($count > 0) {
            return jsons(["status" => 400, "msg" => lang("收货地址已被使用,不可删除")]);
        }
        \App\Support\ThinkDbBridge::name("voucher_post")->where("id", $id)->where("uid", $uid)->delete();
        $default = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("default", 1)->find();
        if (empty($default)) {
            $new_default = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->order("id", "desc")->find();
            if ($new_default) {
                \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $new_default["id"])->update(["default" => 1, "update_time" => time()]);
            }
        }
        return jsons(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
    }

    public function postVoucherDefaultPost()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'invoices');
        $param = $this->request->param();
        $uid = $this->request->uid;
        $id = intval($param["id"] ?? 0);
        $tmp = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $id)->find();
        if (empty($tmp)) {
            return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        $default = intval($param["default"] ?? 0);
        $exist = \App\Support\ThinkDbBridge::name("voucher_post")->where("id", "<>", $id)->where("default", 1)->where("uid", $uid)->find();
        if ($default == 1) {
            if (!empty($exist)) {
                \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $exist["id"])->update(["default" => 0, "update_time" => time()]);
            }
            \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $id)->update(["default" => 1, "update_time" => time()]);
        } else {
            if (!empty($exist)) {
                \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $id)->update(["default" => 0, "update_time" => time()]);
            } else {
                return jsons(["status" => 400, "msg" => "至少一个默认地址,不可更改"]);
            }
        }
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
