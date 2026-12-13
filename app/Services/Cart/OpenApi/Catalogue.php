<?php

namespace App\Services\Cart\OpenApi;

use App\Services\Logic\Currencies;
use App\Services\Logic\Product;
use App\Services\Products\Catalogue\ProductCatalogue;

final class Catalogue
{
    public function products($request)
    {
        $param = $request->param();
        $uid = (int) $request->uid;
        $currencies = app(Currencies::class);
        $currency = $currencies->getUserCurrency($uid);
        $lists = $this->productPrices($currency['id'] ?? null, $currencies->getDefaultCurrencyId());
        $pid = null;
        $group_id = null;
        $fgid = null;
        if (isset($param["product_id"])) {
            $pid = intval($param["product_id"]);
            $group_id = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("gid") ?: 0;
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["group_id"])) {
            $group_id = intval($param["group_id"]);
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["first_group_id"])) {
            $fgid = intval($param["first_group_id"]);
        }
        $gid = 0;
        if ($uid) {
            $gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
        }
        $fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($fgid) {
            if (isset($fgid)) {
                $query->where("id", $fgid);
            }
        })->order("order", "asc")->order("id", "asc")->select()->toArray();
        $fgs = $this->groupTree($fgs, $group_id);
        foreach ($fgs as &$fg) {
            $gs = $fg["group"];
            foreach ($gs as &$g) {
                $tmp = array_filter($lists, function ($v) use($g) {
                    if ($v["gid"] != $g["id"]) {
                        return false;
                    }
                    return true;
                });
                $filter = [];
                foreach ($tmp as $v) {
                    if ($v["ontrial"]) {
                        $v["ontrial"] = ["ontrial" => $v["ontrial"], "ontrial_cycle" => $v["ontrial_cycle"], "ontrial_cycle_type" => $v["ontrial_cycle_type"], "ontrial_price" => $v["ontrial_price"], "ontrial_setup_fee" => $v["ontrial_setup_fee"]];
                    } else {
                        $v["ontrial"] = ["ontrial" => 0];
                    }
                    unset($v["ontrial_cycle"]);
                    unset($v["ontrial_cycle_type"]);
                    unset($v["ontrial_price"]);
                    unset($v["ontrial_setup_fee"]);
                    unset($v["billingcycle_zh"]);
                    if ($v["gid"] = $g["id"]) {
                        if ($gid && isset($v["cgs"][$gid])) {
                            $v["sale_price"] = $v["cgs"][$gid]["sale_price"];
                            $v["bates"] = $v["cgs"][$gid]["bates"];
                        }
                        unset($v["cgs"]);
                        unset($v["gid"]);
                        $filter[] = $v;
                    }
                }
                if (isset($pid)) {
                    $filter = array_filter($filter, function ($v) use($pid) {
                        if ($pid != $v["id"]) {
                            return false;
                        }
                        return true;
                    });
                }
                $g["products"] = array_values($filter);
            }
            $fg["group"] = $gs;
        }
        $data = ["first_group" => $fgs, "currency" => $currency];
        return json(["status" => 200, "msg" => "Success message", "data" => $data]);
    }

    public function goods($request)
    {
        $param = $request->param();
        $uid = (int) $request->uid;
        $currencies = app(Currencies::class);
        $default = $currencies->getDefaultCurrencyId();
        $lists = $this->productPrices($currencies->getUserCurrency($uid)['id'] ?? null, $default);
        $gid = 0;
        if ($uid) {
            $gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
        }
        $fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($param) {
            if (isset($param["fgid"])) {
                $query->where("id", $param["fgid"]);
            }
        })->order("order", "asc")->order("id", "asc")->select()->toArray();
        $fgs = $this->groupTree($fgs, $param["gid"] ?? null, true);
        foreach ($fgs as &$fg) {
            $gs = $fg["group"];
            foreach ($gs as &$g) {
                $tmp = array_filter($lists, function ($v) use($g) {
                    if ($v["gid"] != $g["id"]) {
                        return false;
                    }
                    return true;
                });
                $filter = [];
                foreach ($tmp as $v) {
                    if ($v["gid"] = $g["id"]) {
                        if ($gid && isset($v["cgs"][$gid])) {
                            $v["sale_price"] = $v["cgs"][$gid]["sale_price"];
                            $v["bates"] = $v["cgs"][$gid]["bates"];
                        }
                        unset($v["cgs"]);
                        $filter[] = $v;
                    }
                }
                if (isset($param["pid"])) {
                    $filter = array_filter($filter, function ($v) use($param) {
                        if ($param["pid"] != $v["id"]) {
                            return false;
                        }
                        return true;
                    });
                }
                $g["products"] = $filter;
            }
            $fg["group"] = $gs;
        }
        $data = ["fgs" => $fgs];
        return json(["status" => 200, "msg" => "请求成功", "data" => $data]);
    }

    private function productPrices(?int $currencyId, ?int $defaultCurrencyId): array
    {
        if ($currencyId !== null && $currencyId !== $defaultCurrencyId) {
            return (new ProductCatalogue())->getList(currencyid: $currencyId);
        }

        $logic = new Product();
        $lists = $logic->getListCache();
        if (empty($lists)) {
            $logic->updateListCache();
            $lists = $logic->getListCache();
        }

        return is_array($lists) ? $lists : [];
    }

    private function groupTree(array $firstGroups, mixed $groupId, bool $goods = false): array
    {
        if ($firstGroups === []) {
            return [];
        }
        $firstFields = $this->groupFields('product_first_groups_customfields', array_column($firstGroups, 'id'));
        $groups = \App\Support\ThinkDbBridge::name('product_groups')
            ->field($goods ? 'id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type' : 'id,name,headline,tagline,gid')
            ->where('hidden', 0)->where('order_frm_tpl', '<>', 'uuid')
            ->whereIn('gid', array_column($firstGroups, 'id'));
        if ($groupId !== null) {
            $groups->where('id', $groupId);
        }
        $groups = $groups->order('order', 'asc')->select()->toArray();
        $fields = $this->groupFields('product_groups_customfields', array_column($groups, 'id'));
        $byFirstGroup = [];
        foreach ($groups as $group) {
            $parentId = $group['gid'];
            if (! $goods) {
                unset($group['gid']);
            }
            $group['fields'] = $fields[$group['id']] ?? [];
            $byFirstGroup[$parentId][] = $group;
        }
        foreach ($firstGroups as &$firstGroup) {
            $firstGroup['fields'] = $firstFields[$firstGroup['id']] ?? [];
            $firstGroup['group'] = $byFirstGroup[$firstGroup['id']] ?? [];
        }

        return $firstGroups;
    }

    private function groupFields(string $table, array $ids): array
    {
        $fields = [];
        if ($ids !== []) {
            foreach (\App\Support\ThinkDbBridge::name($table)->field('relid,name,value')->whereIn('relid', $ids)->select() as $row) {
                $fields[$row['relid']][] = ['name' => $row['name'], 'value' => $row['value']];
            }
        }

        return $fields;
    }
}
