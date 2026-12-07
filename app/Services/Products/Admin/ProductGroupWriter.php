<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductGroupWriter
{
    public function reorder(string $table, mixed $id, mixed $previousId, mixed $groupId = null, mixed $destinationId = null): void
    {
        DB::transaction(function () use ($table, $id, $previousId, $groupId, $destinationId): void {
            $destination = DB::table($table);
            if ($table !== "product_first_groups") {
                $destination->where("gid", $destinationId);
            }
            if ($previousId) {
                $order = DB::table($table)->where("id", $previousId)->value("order");
                $destination->where("order", "<=", $order)->decrement("order");
            } else {
                $order = $destination->min("order") - 1;
            }

            $changes = ["order" => $order];
            if ($table !== "product_first_groups" && $groupId != $destinationId) {
                $changes["gid"] = $destinationId;
            }
            DB::table($table)->where("id", $id)->update($changes);
        });
    }

    public function saveProductGroup(array $param, array $lang): array
    {
        app(\App\Services\Catalog\PublicationSettings::class)->validate('group', $param['publication'] ?? []);
        return DB::transaction(fn () => $this->persistProductGroup($param, $lang));
    }

    private function persistProductGroup(array $param, array $lang): array
    {
        $des = "";
        $group_exist = self::row(DB::table("product_first_groups")->where("id", $param["gid"]));
        if (empty($group_exist)) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $gateways = gateway_list();
        $gatewaysArr = array_column($gateways, "name");
        // gateways 参数缺省时为 null，PHP 8 下 array_diff 第二个参数不接受 null
        $allowGateways = is_array($param["gateways"] ?? null) ? $param["gateways"] : [];
        $intersection = array_diff($gatewaysArr, $allowGateways);
        $disabled_gateways = implode(",", $intersection);
        if (!empty($param["id"])) {
            $pg = self::row(DB::table("product_groups")->where("id", $param["id"]));
            $old_customfields = DB::table("product_groups_customfields")->where("relid", $param["id"])->get()->map(static fn ($row): array => (array) $row)->all();
        }
        $data["name"] = $param["name"] ?: "";
        if (!empty($data["name"]) && $data["name"] != ($pg["name"] ?? "")) {
            $des .= "产品组名称由“" . ($pg["name"] ?? "") . "”改为“" . $data["name"] . "”,";
        }
        $data["headline"] = ($param["headline"] ?? "") ?: "";
        if (!empty($data["headline"]) && $data["headline"] != ($pg["headline"] ?? "")) {
            $des .= "产品组标题由“" . ($pg["headline"] ?? "") . "”改为“" . $data["headline"] . "”,";
        }
        $data["tagline"] = ($param["tagline"] ?? "") ?: "";
        if (!empty($data["headline"]) && $data["tagline"] != ($pg["tagline"] ?? "")) {
            $des .= "产品组标语由“" . ($pg["tagline"] ?? "") . "”改为“" . $data["tagline"] . "”,";
        }
        $data["disabled_gateways"] = $disabled_gateways ?: "";
        $data["hidden"] = isset($param["hidden"]) ? intval($param["hidden"]) : 0;
        if ($data["hidden"] != ($pg["hidden"] ?? null)) {
            if ($data["hidden"] == 1) {
                $des .= "是否隐藏由“显示”改为“隐藏”，";
            } else {
                $des .= "是否隐藏由“隐藏”改为“显示”，";
            }
        }
        $data["type"] = $param["type"];
        $data["gid"] = $param["gid"];
        if (!empty($param["alias"])) {
            $alias = str_replace(["/", "\\"], "", $param["alias"]);
            $model = DB::table("product_groups")->where("alias", $alias);
            if (!empty($param["id"])) {
                $model = $model->where("id", "<>", $param["id"]);
            }
            $model = self::row($model);
            if ($model) {
                return ["status" => 400, "msg" => lang("ALIAS_IS_USE_ERROR")];
            }
            $data["alias"] = $alias;
        }
        $data["update_time"] = time();
        $data["tpl_type"] = $param["tpl_type"];
        if ($data["tpl_type"] !== "default") {
            $data["order_frm_tpl"] = $param["order_frm_tpl"] ?: "default";
            if (!empty($data["order_frm_tpl"]) && $data["order_frm_tpl"] != ($pg["order_frm_tpl"] ?? "")) {
                $des .= "订购表格模板由“" . ($pg["tagline"] ?? "") . "”改为“" . $data["order_frm_tpl"] . "”,";
            }
        }
        $data["is_upstream"] = intval($param["is_upstream"] ?? 0);
        if (!empty($param["is_resource"])) {
            $resource = self::row(DB::table("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->orderBy("id", "desc"));
            if (empty($resource)) {
                return ["status" => 400, "msg" => "资源池账户不存在"];
            }
            $data["zjfm_api_id"] = intval($resource["id"]);
        } else {
            $data["zjfm_api_id"] = intval($param["zjfm_api_id"] ?? 0);
        }
        if (!empty($param["customfields"])) {
            if (count(array_filter(array_unique(array_column($param["customfields"], "name")))) != count($param["customfields"])) {
                return ["status" => 400, "msg" => "自定义字段参数错误"];
            }
            $customfields_change = false;
            if (!empty($old_customfields)) {
                $old_customfields = array_column($old_customfields, "value", "name");
                $new_customfields = array_column($param["customfields"], "value", "name");
                if (count($old_customfields) != count($new_customfields)) {
                    $des .= "自定义字段修改，";
                    $customfields_change = true;
                } else {
                    foreach ($old_customfields as $k => $v) {
                        if (!isset($new_customfields[$k]) || $v != $new_customfields[$k]) {
                            $des .= "自定义字段修改，";
                            $customfields_change = true;
                        }
                    }
                }
            } else {
                $des .= "自定义字段添加，";
                $customfields_change = true;
            }
        } else {
            if (!empty($old_customfields)) {
                $des .= "自定义字段移除，";
                $customfields_change = true;
            }
        }
        if (!empty($param["id"])) {
            $id = $param["id"];
            DB::table("product_groups")->where("id", $id)->update($data);
            if (isset($customfields_change) && $customfields_change === true) {
                DB::table("product_groups_customfields")->where("relid", $id)->delete();
                if (!empty($param["customfields"])) {
                    foreach ($param["customfields"] as $k => $v) {
                        DB::table("product_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
                    }
                }
            }
            if (empty($des)) {
                $des .= "未做任何修改";
            }
            active_log(sprintf($lang["Product_admin_saveProductGroup"], $id, $des));
            app(\App\Services\Catalog\PublicationSettings::class)->save('group', (int) $id, $param['publication'] ?? []);
            return ["status" => 200, "msg" => lang("UPDATE SUCCESS")];
        } else {
            $maxorder = $this->getOrderId("product_groups");
            $data["order"] = $maxorder;
            $data["create_time"] = time();
            $id = DB::table("product_groups")->insertGetId($data);
            if (!empty($param["customfields"])) {
                foreach ($param["customfields"] as $k => $v) {
                    DB::table("product_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
                }
            }
            active_log(sprintf($lang["Product_admin_saveProductGroup_add"], $data["name"], $id));
            app(\App\Services\Catalog\PublicationSettings::class)->save('group', (int) $id, $param['publication'] ?? []);
            return ["status" => 200, "msg" => lang("ADD SUCCESS")];
        }
    }

    public function saveProductFirstGroup(array $param): array
    {
        $des = "";
        if (!empty($param["id"])) {
            $pg = self::row(DB::table("product_first_groups")->where("id", $param["id"]));
            $old_customfields = DB::table("product_first_groups_customfields")->where("relid", $param["id"])->get()->map(static fn ($row): array => (array) $row)->all();
        }
        $data["name"] = $param["name"] ?: "";
        if (!empty($data["name"]) && $data["name"] != ($pg["name"] ?? "")) {
            $des .= "一级组名称由“" . ($pg["name"] ?? "") . "”改为“" . $data["name"] . "”,";
        }
        $data["hidden"] = isset($param["hidden"]) ? intval($param["hidden"]) : 0;
        if ($data["hidden"] != ($pg["hidden"] ?? null)) {
            if ($data["hidden"] == 1) {
                $des .= "是否隐藏由“显示”改为“隐藏”，";
            } else {
                $des .= "是否隐藏由“隐藏”改为“显示”，";
            }
        }
        $data["update_time"] = time();
        $data["is_upstream"] = intval($param["is_upstream"] ?? 0);
        if (!empty($param["is_resource"])) {
            $resource = self::row(DB::table("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->orderBy("id", "desc"));
            if (empty($resource)) {
                return ["status" => 400, "msg" => "资源池账户不存在"];
            }
            $data["zjmf_api_id"] = intval($resource["id"]);
        } else {
            $data["zjmf_api_id"] = intval($param["zjmf_api_id"] ?? 0);
        }
        if (!empty($param["customfields"])) {
            if (count(array_filter(array_unique(array_column($param["customfields"], "name")))) != count($param["customfields"])) {
                return ["status" => 400, "msg" => "自定义字段参数错误"];
            }
            $customfields_change = false;
            if (!empty($old_customfields)) {
                $old_customfields = array_column($old_customfields, "value", "name");
                $new_customfields = array_column($param["customfields"], "value", "name");
                if (count($old_customfields) != count($new_customfields)) {
                    $des .= "自定义字段修改，";
                    $customfields_change = true;
                } else {
                    foreach ($old_customfields as $k => $v) {
                        if (!isset($new_customfields[$k]) || $v != $new_customfields[$k]) {
                            $des .= "自定义字段修改，";
                            $customfields_change = true;
                        }
                    }
                }
            } else {
                $des .= "自定义字段添加，";
                $customfields_change = true;
            }
        } else {
            if (!empty($old_customfields)) {
                $des .= "自定义字段移除，";
                $customfields_change = true;
            }
        }
        if (!empty($param["id"])) {
            $id = $param["id"];
            DB::table("product_first_groups")->where("id", $id)->update($data);
            if (isset($customfields_change) && $customfields_change === true) {
                DB::table("product_first_groups_customfields")->where("relid", $id)->delete();
                if (!empty($param["customfields"])) {
                    foreach ($param["customfields"] as $k => $v) {
                        DB::table("product_first_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
                    }
                }
            }
            if (empty($des)) {
                $des .= "未做任何修改";
            }
            active_log(sprintf("保存一级分组#ProductFirstGroup ID:%d，%s", $id, $des));
            return ["status" => 200, "msg" => lang("UPDATE SUCCESS")];
        } else {
            $maxorder = $this->getOrderId("product_first_groups");
            $data["order"] = $maxorder;
            $data["create_time"] = time();
            $id = DB::table("product_first_groups")->insertGetId($data);
            if (!empty($param["customfields"])) {
                foreach ($param["customfields"] as $k => $v) {
                    DB::table("product_first_groups_customfields")->insertGetId(["relid" => $id, "name" => $v["name"], "value" => $v["value"], "create_time" => time()]);
                }
            }
            active_log(sprintf("添加一级分组:%s - ProductFirstGroup ID:%d", $data["name"], $id));
            return ["status" => 200, "msg" => lang("ADD SUCCESS")];
        }
    }

    public function deleteGroup(mixed $id, string $logFormat): array
    {
        if (empty($id) || !is_numeric($id)) {
            return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
        }
        $hosts = DB::table("products")->where("gid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
        if (!empty($hosts)) {
            return ["status" => 400, "msg" => lang("THERE_ARE_PRODUCTS_UNDER_THIS")];
        }
        $groups = self::row(DB::table("product_groups")->where("id", $id));
        DB::table("product_groups")->where("id", $id)->delete();
        DB::table("product_groups_customfields")->where("relid", $id)->delete();
        active_log(sprintf($logFormat, $groups["name"] ?? "", $id));
        return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
    }

    public function deleteFirstGroup(mixed $id): array
    {
        if (empty($id) || !is_numeric($id)) {
            return ["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")];
        }
        if ($id == 1) {
            return ["status" => 400, "msg" => "不能删除id为1的分组"];
        }
        $product_first_groups = self::row(DB::table("product_first_groups")->where("id", $id));
        if (empty($product_first_groups)) {
            return ["status" => 401, "msg" => "未找到一级分组"];
        }
        $groups = DB::table("product_groups")->where("gid", $id)->get()->map(static fn ($row): array => (array) $row)->all();
        if (!empty($groups)) {
            return ["status" => 400, "msg" => "此一级分组下还有产品分组，无法删除"];
        }
        DB::table("product_first_groups")->where("id", $id)->delete();
        DB::table("product_first_groups_customfields")->where("relid", $id)->delete();
        active_log(sprintf("删除一级分组:%s - ProductFirstGroup ID:%d", $product_first_groups["name"], $id));
        return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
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
