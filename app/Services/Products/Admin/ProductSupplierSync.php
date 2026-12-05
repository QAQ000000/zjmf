<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductSupplierSync
{
    public function syncProductInfo(array $param): array
    {
        $id = intval($param["pid"] ?? 0);
        $product = self::row(DB::table("products")->where("id", $id));
        if (empty($product)) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $api_type = isset($param["api_type"]) ? $param["api_type"] : "";
        if (empty($api_type)) {
            return ["status" => 400, "msg" => lang("接口类型非空")];
        }
        if ($api_type != "zjmf_api") {
            return ["status" => 400, "msg" => lang("接口类型错误")];
        }
        $zjmf_finance_api_id = intval($param["zjmf_finance_api_id"] ?? 0);
        $upstream_pid = intval($param["upstream_pid"] ?? 0);
        if (empty($zjmf_finance_api_id) || empty($upstream_pid)) {
            return ["status" => 400, "msg" => lang("缺少接口ID或上游产品ID")];
        }
        $api = self::row(DB::table("zjmf_finance_api")->where("id", $zjmf_finance_api_id));
        if (empty($api)) {
            return ["status" => 400, "msg" => lang("接口不存在")];
        }
        $res = (new \app\common\logic\Product())->syncProduct($param);
        return $res;
    }

    private static function row(Builder $query): ?array
    {
        $row = $query->first();
        return $row === null ? null : (array) $row;
    }
}
