<?php

namespace App\Services\Products\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductDownloads
{
    public function manageDownloads(array $param): ?array
    {
        $id = $param["id"];
        $remdl = $param["remdl"] ?? null;
        $adddl = $param["adddl"] ?? null;
        $data = [];
        if ($adddl) {
            $data["product_id"] = $id;
            $data["download_id"] = $adddl;
            $data["create_time"] = time();
            $file_exists = self::row(DB::table("product_downloads")->where("product_id", $id)->where("download_id", $adddl));
            if (empty($file_exists)) {
                DB::table("product_downloads")->insert($data);
            }
            return ["status" => 200, "msg" => lang("ADD SUCCESS")];
        }
        if ($remdl) {
            $data["product_id"] = $id;
            $data["download_id"] = $remdl;
            DB::table("product_downloads")->where($data)->delete();
            return ["status" => 200, "msg" => lang("DELETE SUCCESS")];
        }
        return null;
    }

    public function addDownloadCategory(array $param): array
    {
        $data = [];
        $data["parentid"] = $param["catid"] ?? null;
        $data["name"] = $param["title"];
        $data["description"] = $param["description"] ?? "";
        $data["create_time"] = time();
        DB::table("downloadcats")->insert($data);
        return ["status" => 200, "msg" => lang("ADD SUCCESS")];
    }

    public function addDownloadFile(array $param): array
    {
        $catid = $param["catid"];
        if (empty($catid)) {
            return ["status" => 406, "msg" => "不能将文件添加到顶级分类，请先添加分类"];
        }
        $logic_download = new \app\common\logic\Download();
        $res = $logic_download->upload();
        if ($res["status"] != 200) {
            return $res;
        }
        $filename = $res["data"]["filename"];
        DB::beginTransaction();
        try {
            $pid = $param["id"];
            $idata = ["category" => $param["catid"], "type" => "zip", "title" => $param["title"], "description" => ($param["description"] ?? "") ?: "", "location" => $filename ?: "", "clientsonly" => 1, "hidden" => 0, "productdownload" => 1, "create_time" => time()];
            $did = DB::table("downloads")->insertGetId($idata);
            $pdata = [];
            $pdata["product_id"] = $pid;
            $pdata["download_id"] = $did;
            $pdata["create_time"] = time();
            DB::table("product_downloads")->insert($pdata);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            $file_arr[] = $filename;
            $logic_download->deleteFile($file_arr);
            return ["status" => 406, "msg" => lang("UPLOAD FAIL")];
        }
        return ["status" => 200, "msg" => lang("UPLOAD SUCCESS")];
    }

    private static function row(Builder $query): ?array
    {
        $row = $query->first();
        return $row === null ? null : (array) $row;
    }
}
