<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductLifecycle
{
    public function create(array $param, string $domain, string $logFormat): array
    {
        if (!$param["ptype"]) {
            return ["status" => 406, "msg" => "请选择前台导航页面"];
        }
        $data["type"] = $param["type"];
        $group_exist = self::row(DB::table("product_groups")->where("id", $param["gid"]));
        if (empty($group_exist)) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $data["gid"] = $param["gid"];
        $data["name"] = $param["productname"];
        $maxsort = $this->getOrderId("products");
        $data["order"] = $maxsort;
        $data["create_time"] = time();
        $data["affiliate_pay_type"] = "default";
        $pay_type = ["pay_type" => "free", "pay_hour_cycle" => 0, "pay_day_cycle" => 0, "pay_ontrial_status" => 0, "pay_ontrial_cycle" => 0, "pay_ontrial_condition" => [], "pay_ontrial_cycle_type" => "day", "pay_ontrial_num" => 1, "pay_ontrial_num_rule" => 0, "clientscount_rule" => 0];
        $data["pay_type"] = json_encode($pay_type);
        DB::beginTransaction();
        try {
            $id = DB::table("products")->insertGetId($data);
            $data1["product_shopping_url"] = $domain . "/cart?action=configureproduct&pid=" . $id;
            $first_gid = DB::table("product_groups")->where("id", $data["gid"])->value("gid");
            $data1["product_group_url"] = $domain . "/cart?gid=" . $data["gid"] . "&fid=" . $first_gid;
            $data1["groupid"] = 0;
            $this->setProToNav($param, $id);
            DB::table("products")->where("id", $id)->update($data1);
            \app\common\logic\Pricing::add($id, "product");
            if (isset($param["upstream_price_value"])) {
                DB::table("products")->where("id", $id)->update(["upstream_price_value" => $param["upstream_price_value"]]);
            }
            DB::commit();
            active_log(sprintf($logFormat, $data["name"], $id));
        } catch (\Exception $e) {
            DB::rollBack();
            return ["status" => 400, "msg" => lang("ADD FAIL")];
        }
        (new \app\common\logic\Product())->updateCache([$id]);
        return ["status" => 200, "msg" => lang("ADD SUCCESS"), "id" => $id];
    }

    public function editStock(array $param): array
    {
        $id = intval($param["id"] ?? 0);
        $product = self::row(DB::table("products")->select("api_type", "upstream_pid")->where("id", $id));
        if (empty($product)) {
            return ["status" => 400, "msg" => "产品不存在"];
        }
        if ($product["api_type"] == "zjmf_api" && $product["upstream_pid"] > 0) {
            return ["status" => 400, "msg" => "不可修改库存"];
        }
        $re = DB::table("products")->where("id", $id)->update(["qty" => $param["qty"] ?? null]);
        (new \app\common\logic\Product())->updateCache([$id]);
        return ["status" => 200, "msg" => "修改库存成功"];
    }

    public function delCustomField(mixed $id): array
    {
        $id = intval($id);
        if (empty($id)) {
            return ["status" => 406, "msg" => lang("ID_ERROR")];
        }
        $pid = DB::table("customfields")->where("type", "product")->where("id", $id)->value("relid");
        DB::table("customfields")->where("type", "product")->where("id", $id)->delete();
        DB::table("products")->where("id", $pid)->increment("location_version");
        (new \app\common\logic\Product())->updateCache([$pid]);
        return ["status" => 200, "msg" => lang("DELETE_CUSTOM_FIELD_SUCCEEDED")];
    }

    public function setProToNav(array $param, int $id): mixed
    {
        $menu = new \app\common\logic\Menu();
        $menu_list = $menu->getOneNavs("client", null);
        if (empty($param["ptype"]) || ($menu_list[$param["ptype"]]["nav_type"] ?? null) != 2) {
            throw new \Exception("前台导航页面不存在！");
        }
        foreach ($menu_list as $key => $val) {
            if ($val["nav_type"] == 2) {
                $relid = explode(",", $val["relid"]);
                $is_exits = array_search($id, $relid);
                if ($is_exits !== false) {
                    unset($relid[$is_exits]);
                    $menu_list[$key]["relid"] = implode(",", $relid);
                }
            }
        }
        $p_relid = explode(",", $menu_list[$param["ptype"]]["relid"]);
        $menu_list[$param["ptype"]]["relid"] = implode(",", array_merge($p_relid, [$id]));
        return $menu->editDefaultNav($menu_list);
    }

    public function delete(int $id): array
    {
        try {
            return DB::transaction(function () use ($id) {
                $product = self::row(DB::table("products")->where("id", $id)->lockForUpdate());
                if (!$product) {
                    return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
                }
                if (DB::table("host")->where("productid", $id)->value("id")) {
                    return ["status" => 400, "msg" => lang("YOU_CANNOT_DELETE_A_PRODUCT_TH")];
                }

                $groupIds = DB::table("product_config_links")->where("pid", $id)->pluck("gid")->all();
                $privateGroups = DB::table("product_config_groups")->whereIn("id", $groupIds)
                    ->where("global", 0)->orderBy("id")->lockForUpdate()->get()->map(static fn ($row): array => (array) $row)->all();
                DB::table("product_config_links")->where("pid", $id)->delete();
                foreach ($privateGroups as $group) {
                    $gid = $group["id"];
                    if (DB::table("product_config_links")->where("gid", $gid)->lockForUpdate()->first()) {
                        continue;
                    }
                    $cids = DB::table("product_config_options")->where("gid", $gid)->pluck("id")->all();
                    $subids = DB::table("product_config_options_sub")->whereIn("config_id", $cids)->pluck("id")->all();
                    DB::table("pricing")->where("type", "configoptions")->whereIn("relid", $subids)->delete();
                    DB::table("product_config_options_sub")->whereIn("config_id", $cids)->delete();
                    DB::table("product_config_options")->where("gid", $gid)->delete();
                    DB::table("product_config_groups")->where("id", $gid)->delete();
                }
                $evaluationIds = DB::table("evaluation")->where("rid", $id)->where("type", "products")->pluck("id")->all();
                DB::table("evaluation_like")->whereIn("eid", $evaluationIds)->delete();
                DB::table("evaluation")->whereIn("id", $evaluationIds)->delete();
                DB::table("pricing")->where("type", "product")->where("relid", $id)->delete();
                DB::table("app_version")->where("pid", $id)->delete();
                DB::table("app_favorite")->where("pid", $id)->delete();
                DB::table("products")->where("id", $id)->delete();

                return ["status" => 200, "name" => $product["name"]];
            });
        } catch (\Throwable $e) {
            report($e);
            return ["status" => 400, "msg" => lang("DELETE FAIL")];
        }
    }

    private function getOrderId(string $table): int
    {
        $ordermax = DB::table(\strval($table))->max("order");
        if ($ordermax) {
            return $ordermax + 1;
        }
        return 1;
    }

    private static function row(Builder $query): ?array
    {
        $row = $query->first();
        return $row === null ? null : (array) $row;
    }
}
