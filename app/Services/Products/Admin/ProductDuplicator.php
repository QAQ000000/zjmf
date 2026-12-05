<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;

final class ProductDuplicator
{
    public function duplicate(mixed $existingproduct, mixed $newproductname, string $logFormat): array
    {
        if (empty($existingproduct)) {
            return ["status" => 406, "msg" => lang("ORIGINAL_PRODUCT_ID_ERROR")];
        }
        if (empty($newproductname)) {
            return ["status" => 406, "msg" => lang("NEW_PRODUCT_NAME_CANNOT_BE_EMP")];
        }
        $existingproduct = intval($existingproduct);
        $newproductname = strval($newproductname);
        $product_data = self::row(DB::table("products")->where("id", $existingproduct));
        if (empty($product_data)) {
            return ["status" => 406, "msg" => lang("PRODUCT_DATA_TO_COPY_NOT_FOUND")];
        }
        DB::beginTransaction();
        try {
            $time = time();
            $product_data = Arr::except($product_data, ["id", "name", "create_time", "update_time", "order"]);
            $product_data["name"] = $newproductname;
            $maxsort = $this->getOrderId("products");
            $product_data["order"] = $maxsort;
            $product_data["create_time"] = $time;
            unset($product_data["resource_pid"]);
            $newpid = DB::table("products")->insertGetId($product_data);
            $gids = DB::table("product_config_links as a")->leftJoin("product_config_groups as b", "a.gid", "=", "b.id")->where("a.pid", $existingproduct)->where("b.global", 1)->pluck("a.gid")->all();
            $links = [];
            if (!empty($gids)) {
                foreach ($gids as $v) {
                    $link = [];
                    $link["gid"] = $v;
                    $link["pid"] = $newpid;
                    $links[] = $link;
                }
                DB::table("product_config_links")->insert($links);
            }
            $groups = DB::table("product_config_links as a")->select("b.id", "b.name", "b.description", "b.upstream_id")->leftJoin("product_config_groups as b", "a.gid", "=", "b.id")->where("a.pid", $existingproduct)->where("b.global", 0)->orderBy("a.id", "asc")->get()->map(static fn ($row): array => (array) $row)->all();
            foreach ($groups as $group) {
                $new_gid = DB::table("product_config_groups")->insertGetId(["name" => $newproductname . "配置项组", "description" => $group["description"] ?? "配置项组描述", "upstream_id" => $group["upstream_id"] ?? 0]);
                DB::table("product_config_links")->insertGetId(["gid" => $new_gid, "pid" => $newpid]);
                break;
            }
            $options = DB::table("product_config_options")->whereIn("gid", array_column($groups, "id"))->get()->map(static fn ($row): array => (array) $row)->all();
            $optionIds = array_column($options, "id");
            $subOptionsByOption = DB::table("product_config_options_sub")->whereIn("config_id", $optionIds)->get()->groupBy("config_id");
            $pricingBySubOption = DB::table("pricing")->where("type", "configoptions")
                ->whereIn("relid", $subOptionsByOption->flatten(1)->pluck("id"))
                ->get()->groupBy("relid");
            $linksByOption = DB::table("product_config_options_links")->whereIn("config_id", $optionIds)
                ->orderBy("id")->get()->groupBy("config_id");
            $lingAgeArr = [];
            $map_link = [];
            $relations = [];
            foreach ($options as $ov) {
                $oid = $ov["id"];
                unset($ov["id"]);
                $ov["gid"] = $new_gid;
                $ov["copy_id"] = $oid;
                $new_oid = DB::table("product_config_options")->insertGetId($ov);
                $lingAgeArr[] = $new_oid;
                $map = [];
                foreach ($subOptionsByOption->get($oid, []) as $subOption) {
                    $sv = (array) $subOption;
                    $sub_id = $sv["id"];
                    unset($sv["id"]);
                    $sv["config_id"] = $new_oid;
                    $sv["copy_id"] = $sub_id;
                    $new_sub_id = DB::table("product_config_options_sub")->insertGetId($sv);
                    $map[$sub_id] = $new_sub_id;
                    $new_pricings = [];
                    foreach ($pricingBySubOption->get($sub_id, []) as $pricing) {
                        $pv = (array) $pricing;
                        unset($pv["id"]);
                        $pv["relid"] = $new_sub_id;
                        $new_pricings[] = $pv;
                    }
                    DB::table("pricing")->insert($new_pricings);
                }
                foreach ($linksByOption->get($oid, []) as $link) {
                    $advance_link = (array) $link;
                    $advance_sub_ids = json_decode($advance_link["sub_id"] ?? "", true);
                    $advance_sub_ids = is_array($advance_sub_ids) ? $advance_sub_ids : [];
                    $new_advance_sub_ids = [];
                    foreach ($advance_sub_ids as $k => $advance_sub_id) {
                        $new_advance_sub_ids[$map[$k]] = $advance_sub_id;
                    }
                    $link_id = DB::table("product_config_options_links")->insertGetId(["config_id" => $new_oid, "sub_id" => json_encode($new_advance_sub_ids), "relation" => $advance_link["relation"], "type" => $advance_link["type"], "relation_id" => 0, "upstream_id" => 0]);
                    $map_link[$advance_link["id"]] = $link_id;
                    if ($advance_link["type"] === "result") {
                        $relations[$advance_link["id"]] = $advance_link["relation_id"];
                    }
                }
            }
            foreach ($relations as $oldId => $oldRelationId) {
                DB::table("product_config_options_links")->where("id", $map_link[$oldId])->where("type", "result")
                    ->update(["relation_id" => $map_link[$oldRelationId] ?? null]);
            }
            (new \app\common\model\ProductModel())->setLinkAge("copy")->handleLingAge($lingAgeArr);
            $pricing = DB::table("pricing")->where("relid", $existingproduct)->where("type", "product")->get()->map(static fn ($row): array => (array) $row)->all();
            if (!empty($pricing)) {
                foreach ($pricing as $key => $value) {
                    $pricing[$key] = Arr::except($value, ["id", "relid"]);
                    $pricing[$key]["relid"] = $newpid;
                }
                DB::table("pricing")->insert($pricing);
            }
            $customfields = DB::table("customfields")->where("relid", $existingproduct)->where("type", "product")->get()->map(static fn ($row): array => (array) $row)->all();
            if (!empty($customfields)) {
                foreach ($customfields as $key => $value) {
                    $customfields[$key] = Arr::except($value, ["id", "relid", "create_time", "update_time"]);
                    $customfields[$key]["relid"] = $newpid;
                    $customfields[$key]["create_time"] = $time;
                }
                DB::table("customfields")->insert($customfields);
            }
            $upgrade_products = DB::table("product_upgrade_products")->select("product_id", "upgrade_product_id")->where("product_id", $existingproduct)->get()->map(static fn ($row): array => (array) $row)->all();
            if (!empty($upgrade_products)) {
                foreach ($upgrade_products as $key => $value) {
                    $upgrade_products[$key]["product_id"] = $newpid;
                    $upgrade_products[$key]["create_time"] = $time;
                }
                DB::table("product_upgrade_products")->insert($upgrade_products);
            }
            $download = DB::table("product_downloads")->select("product_id", "download_id")->where("product_id", $existingproduct)->get()->map(static fn ($row): array => (array) $row)->all();
            if (!empty($download)) {
                foreach ($download as $key => $value) {
                    $download[$key]["product_id"] = $newpid;
                }
                DB::table("product_downloads")->insert($download);
            }
            active_log(sprintf($logFormat, $existingproduct, $newproductname));
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return ["status" => 406, "msg" => lang("DUPLICATE FAIL") . $e->getMessage()];
        }
        (new \app\common\logic\Product())->updateCache([$newpid]);
        return ["status" => 200, "msg" => lang("DUPLICATE SUCCESS"), "pid" => $newpid];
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
