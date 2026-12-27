<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Downloads\DownloadAccess;

/**
 * @title 资源下载
 * @description 接口描述
 */
class DownloadsController extends \cmf\controller\HomeBaseController
{
	public function downloads(\think\Request $request)
	{
		$uid = DownloadAccess::clientId();
		$type = $request->type;
		$id = \intval($request->id);
		if (empty($id)) {
			return json(["status" => 400, "msg" => "ID error"]);
		}
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->find();
		if (empty($download_data)) {
			return json(["status" => 400, "msg" => "Download file not found"]);
		}
		$clientsonly = $download_data["clientsonly"];
		$productdownload = $download_data["productdownload"];
		if ($clientsonly && empty($uid)) {
			return json(["status" => 400, "msg" => "Please login before downloading", "type" => 1]);
		}
		if ($productdownload) {
			$products = DownloadAccess::products($id);
			if (!$products) {
				return json(["status" => 400, "msg" => "The file you downloaded has not been bound with related products, so it can't be downloaded for the time being", "data" => ["type" => 3]]);
			}
			if (!DownloadAccess::ownsActiveProduct($uid, $products)) {
				return json(["status" => 400] + DownloadAccess::purchaseHint($uid, $products));
			}
		}
		if ($type == 1) {
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		$filename = $download_data["location"];
		if ($download_data["filetype"] == "remote") {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->setInc("downloads");
			$this->redirect($download_data["locationname"], 302);
		}
		if (file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $id)->setInc("downloads");
			return download(UPLOAD_PATH_DWN . "support/" . $filename, $download_data["locationname"]);
		} else {
			return json(["status" => 400, "msg" => "Resources lost"]);
		}
	}
	public function getDownloads(\think\Request $request)
	{
		$param = $request->param();
		$cate_id = intval($param["cate_id"] ?? 0);
		$uid = DownloadAccess::clientId();
		$data = [];
		$download_logic = new \app\common\logic\Download();
		if ($cate_id == 0) {
			$cats_data = $download_logic->getCatesDownload1(0);
			$cate_id = $cats_data[0]["id"] ?? 0;
		}
		$cate_data = $download_logic->getClassifiedDownloadRecords($cate_id, $uid);
		foreach ($cate_data as $k => $v) {
			$cate_data[$k]["count"] = $v["file_count"];
			unset($cate_data[$k]["file_count"]);
			unset($cate_data[$k]["parentid"]);
		}
		$data["cate"] = $cate_data;
		if ($cate_id) {
			$data["downloads"] = \app\common\model\DownloadsModel::getAllowDownListHome($cate_id, $uid);
		} else {
			$data["downloads"] = [];
		}
		foreach ($data["downloads"] as $k => $v) {
			$data["downloads"][$k]["description"] = $v["description"] ?? "";
			$data["downloads"][$k]["update_time"] = strtotime($data["downloads"][$k]["update_time"]);
			$data["downloads"][$k]["link"] = request()->domain() . "/" . $data["downloads"][$k]["down_link"];
			unset($data["downloads"][$k]["down_link"]);
			unset($data["downloads"][$k]["clientsonly"]);
		}
		return json(["status" => 200, "data" => $data]);
	}
	/**
	 * @title 返回搜索数据
	 * @description 接口说明:返回分类数据
	 * @author 萧十一郎
	 * @url download/search
	 * @method POST
	 * @param .name:search type:string require:1 default: other: desc:搜索关键字
	 * @return downloads:下载数据@
	 * @downloads  id:文件id
	 * @downloads  title:文件id
	 * @downloads  description:文件描述
	 * @downloads  downloads:下载数
	 * @downloads  down_link:下载链接
	 */
	public function search(\think\Request $request)
	{
		if ($request->isPost()) {
			$param = $request->param();
			$uid = cmf_get_current_user_id();
			$search = strval($param["search"]);
			if (empty($search)) {
				return json(["status" => 200, "data" => []]);
			}
			$returndata["downloads"] = \app\common\model\DownloadsModel::seachFileHome($search, $uid);
			return json(["status" => 200, "data" => $returndata]);
		}
	}
}