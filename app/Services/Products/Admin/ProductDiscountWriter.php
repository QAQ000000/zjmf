<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductDiscountWriter
{
    public function addDiscountGroup(array $param, string $logFormat): array
    {
        $pids = $param["pids"] ?? [];
        if (!is_array($pids) || $pids === []) {
            return ["status" => 400, "msg" => lang("请选择产品")];
        }
        $param["pids"] = implode(",", $pids);
        $cid = DB::table("user_product_groups")->insertGetId($param);
        foreach ($pids as $item) {
            $data = ["pid" => $item, "gid" => $cid];
            DB::table("user_products")->insertGetId($data);
        }
        if (!$cid) {
            return ["status" => 400, "msg" => lang("ADD FAIL")];
        }
        active_log(sprintf($logFormat, $param["group_name"], $cid));
        return ["status" => 200, "msg" => lang("ADD SUCCESS")];
    }

    public function editDiscountGroup(array $param, string $logFormat): array
    {
        if (empty($param["id"])) {
            return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
        }
        $desc = "";
        $spg = self::row(DB::table("user_product_groups")->where("id", $param["id"]));
        $data["group_name"] = $param["group_name"];
        if ($spg["group_name"] != $param["group_name"]) {
            $desc .= "分组名由“" . $spg["group_name"] . "”改为“" . $param["group_name"] . "”";
        }
        $data["pids"] = implode(",", $param["pids"]);
        DB::beginTransaction();
        try {
            DB::table("user_products")->where("gid", $param["id"])->delete();
            DB::table("user_product_groups")->where("id", $param["id"])->update($data);
            $productNames = [];
            if ($spg["pids"] != $data["pids"]) {
                $desc .= "产品选择:";
                $productNames = DB::table("products")->whereIn("id", $param["pids"])->pluck("name", "id")->all();
            }
            foreach ($param["pids"] as $item) {
                $datas = ["pid" => $item, "gid" => $param["id"]];
                DB::table("user_products")->insertGetId($datas);
                if ($spg["pids"] != $data["pids"]) {
                    $desc .= "“" . ($productNames[$item] ?? "") . "”，";
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
        if (empty($desc)) {
            $desc .= "未做任何修改";
        }
        (new \app\common\logic\Product())->updateListCache($param["pids"]);
        active_log(sprintf($logFormat, $param["id"], $desc));
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
    }

    public function deleteDiscountGroup(int $id, string $logFormat): array
    {
        $res = self::row(DB::table("user_product_groups")->where("id", $id));
        if (!empty($res)) {
            DB::table("user_products")->where("gid", $id)->delete();
            DB::table("user_product_groups")->where("id", $id)->delete();
            DB::table("user_product_bates")->where("products", $id)->delete();
            active_log(sprintf($logFormat, $res["group_name"], $id));
            return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
        } else {
            return ["status" => 400, "msg" => lang("DELETE FAIL")];
        }
    }

    public function editDiscount(array $param, array $lang): array
    {
        if (empty($param["id"])) {
            $data["type"] = $param["type"];
            $data["bates"] = $param["bates"];
            if ($data["type"] < 0 || $data["bates"] <= 0) {
                return ["status" => 400, "msg" => "参数不能小于0"];
            }
            if ($data["type"] == 1 && $data["bates"] > 100) {
                return ["status" => 400, "msg" => "折扣参数不能大于100"];
            }
            $data["products"] = $param["products"];
            $data["user"] = $param["user"];
            DB::beginTransaction();
            try {
                if ($data["type"] != 0) {
                    $res = DB::table("user_product_bates")->insertGetId($data);
                }
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
            active_log(sprintf($lang["Product_admin_UserProductgroup"], $res, $data["user"], $data["products"]));
            return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
        } else {
            $desc = "";
            $spg = self::row(DB::table("user_product_bates")->where("id", $param["id"]));
            $data["type"] = $param["type"];
            if ($data["type"] == 0) {
                DB::beginTransaction();
                try {
                    $desc = "删除配置";
                    DB::table("user_product_bates")->where("id", $param["id"])->delete();
                    DB::commit();
                    active_log(sprintf($lang["Product_admin_UserProductgroupedit"], $param["id"], $desc, $data["user"], $data["products"]));
                    return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            }
            if ($spg["type"] != $param["type"]) {
                $str = "";
                if ($spg["type"] == 1) {
                    $str .= "百分比";
                } elseif ($spg["type"] == 2) {
                    $str .= "固定金额";
                } else {
                    $str .= "优惠";
                }
                if ($param["type"] == 1) {
                    $desc .= "折扣类型由“" . $str . "”改为“百分比”";
                } elseif ($param["type"] == 2) {
                    $desc .= "折扣类型由“" . $str . "”改为“固定金额”";
                } else {
                    $desc .= "折扣类型由“" . $str . "”改为“优惠”";
                }
            }
            $data["bates"] = $param["bates"];
            if ($spg["bates"] != $param["bates"]) {
                if ($spg["type"] == 1) {
                    $desc .= "折扣百分比";
                } elseif ($spg["type"] == 2) {
                    $desc .= "折扣固定金额";
                } else {
                    $desc .= "折扣优惠";
                }
                $desc .= "由“" . $spg["bates"] . "”改为“" . $param["bates"] . "”";
            }
            if ($data["type"] < 0 || $data["bates"] <= 0) {
                return ["status" => 400, "msg" => "参数不能小于0"];
            }
            if ($data["type"] == 1 && $data["bates"] > 100) {
                return ["status" => 400, "msg" => "折扣参数不能大于100"];
            }
            $data["products"] = $param["products"];
            $data["user"] = $param["user"];
            DB::beginTransaction();
            try {
                DB::table("user_product_bates")->where("id", $param["id"])->update($data);
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
            $pids = DB::table("user_products")->where("gid", $param["products"])->pluck("pid")->all();
            (new \app\common\logic\Product())->updateListCache($pids);
            active_log(sprintf($lang["Product_admin_UserProductgroupedit"], $param["id"], $desc, $data["user"], $data["products"]));
            return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
        }
    }

    private static function row(Builder $query): ?array
    {
        $row = $query->first();
        return $row === null ? null : (array) $row;
    }
}
