<?php

namespace App\Services\Downloads\Home;

use App\Services\Downloads\DownloadAccess;

final class ProductDownloads
{

	public function productFile(\think\Request $request)
	{
		$uid = DownloadAccess::clientId();
		$type = $request->type;
		$id = \intval($request->id);
		if (empty($id)) {
			return jsons(["status" => 406, "msg" => "下载id错误"]);
		}
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
		if (empty($download_data)) {
			return jsons(["status" => 406, "msg" => "未找到下载文件"]);
		}
		$clientsonly = $download_data["clientsonly"];
		$productdownload = $download_data["productdownload"];
		if ($clientsonly && empty($uid)) {
			return jsons(["status" => 406, "msg" => "请先登录再下载", "type" => 1]);
		}
		if ($productdownload) {
			$products = DownloadAccess::products($id);
			if (!$products) {
				return jsons(["status" => 406, "msg" => "你所下载的文件还未绑定相关产品，暂时无法下载", "data" => ["type" => 3]]);
			}
			if (!DownloadAccess::ownsActiveProduct($uid, $products)) {
				return jsons(["status" => 406] + DownloadAccess::purchaseHint($uid, $products));
			}
		}
		if ($type == 1) {
			return jsons(["status" => 200, "msg" => "成功"]);
		}
		$filename = $download_data["location"];
		if ($download_data["filetype"] == "remote") {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->setInc("downloads");
			throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($download_data["locationname"], 302));
		}
		if (file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->setInc("downloads");
			return download(UPLOAD_PATH_DWN . "support/" . $filename, $download_data["locationname"]);
		} else {
			return jsons(["status" => 406, "msg" => "资源走丢了"]);
		}
	}

	public function cates(\think\Request $request)
	{
		$param = $request->param();
		$cate_id = intval($param["cate_id"] ?? 0);
		$uid = DownloadAccess::clientId();
		$returndata = ["downloads" => []];
		$download_logic = new \app\common\logic\Download();
		if ($cate_id == 0) {
			$cats_data = $download_logic->getCatesDownload1(0);
			$cate_id = $cats_data[0]["id"] ?? 0;
		}
		if ($cate_id) {
			$returndata["downloads"] = \app\common\model\DownloadsModel::getAllowDownListHome($cate_id, $uid);
		}
		$cate_data = $download_logic->getClassifiedDownloadRecords($cate_id, $uid);
		$returndata["cate_data"] = $cate_data;
		return jsonrule(["status" => 200, "data" => $returndata]);
	}
}
