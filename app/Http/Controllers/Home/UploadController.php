<?php

namespace App\Http\Controllers\Home;

use App\Support\AdminSession;
use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;
use Illuminate\Http\UploadedFile;

/**
 * @title 文件上传(前台)
 * @description 接口说明
 */
class UploadController extends \cmf\controller\HomeBaseController
{
	/**
	 * @title 富文本框上传图片
	 * @description 用于富文本框上传图片
	 * @author wyh
	 * @url         /uploads
	 * @method      POST
	 * @time        2020-02-05
	 * @param       .name:image type:file require:1 default:0 other: desc:文件
	 * @return      上传的文件路径
	 */
	public function upload()
	{
		if (!$this->mayUpload()) {
			return jsons(["status" => 405, "msg" => "请登陆后再试"]);
		}
		$file = request()->file("image");
		if (!$file instanceof UploadedFile) {
			return jsons(["status" => 400, "msg" => "参数错误"]);
		}
		$validate = ["size" => 2097152, "ext" => "jpg,jpeg,png,gif"];
		$info = $file->validate($validate)->rule(function () {
			return mt_rand(1000, 9999) . "_" . md5(microtime(true));
		})->move(config("attachment"));
		if ($info) {
			$res["status"] = 200;
			$res["msg"] = "上传成功";
			$res["data"] = request()->domain(true) . request()->rootUrl() . config("attachment_url") . $info->getFilename();
		} else {
			$res["status"] = 406;
			$res["msg"] = "上传失败";
		}
		return jsons($res);
	}
	/**
	 * @title 上传图片
	 * @description 一般图片上传
	 * @author wyh
	 * @url         /upload_image
	 * @method      POST
	 * @time        2020-02-05
	 * @param       .name:image|file type:file require:1 default:0 other: desc:图片
	 * @param       .name:type type:string require:1 default:0 other: desc:类型,如avatar,servers
	 * @return      上传的文件路径
	 */
	public function uploadImage()
	{
		if (!$this->mayUpload()) {
			return jsons(["status" => 405, "msg" => "请登陆后再试"]);
		}
		$image = request()->file("image") ?? request()->file("file") ?? request()->file("app_file");
		if (!$image instanceof UploadedFile) {
			return jsons(["status" => 400, "msg" => "参数错误"]);
		}
		$name = pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);
		if (preg_match("/['!@^&]|\\/|\\\\|\"/", $name)) {
			$re["status"] = 400;
			$re["msg"] = "文件名不允许包含!@^&\"'/\\";
			return json($re);
		}
		$upload = new \app\common\logic\Upload();
		$re = $upload->uploadHandle($image);
		if (!$re) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		if ($re["status"] == 200) {
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "originname" => $re["origin_name"], "savename" => $re["savename"], "tmp" => base64EncodeImage(UPLOAD_DEFAULT . $re["savename"])]);
		} else {
			return jsons(["status" => 400, "msg" => $re["msg"]]);
		}
	}
	/**
	 * 时间 2020/4/27 17:12
	 * @title 上传文件
	 * @desc 上传文件
	 * @url home/upload_file
	 * @method  POST
	 * @param       .name:filename|file type:file require:1 default:0 other: desc:文件
	 * @param       .name:type type:string require:1 default:0 other: desc:类型,如avatar,servers
	 * @return      上传的文件路径
	 * @author liyongjun
	 * @version v1
	 */
	public function uploadFile()
	{
		if (!$this->mayUpload()) {
			return jsons(["status" => 405, "msg" => "请登陆后再试"]);
		}
		$filename = request()->file("file");
		if (!$filename instanceof UploadedFile) {
			return jsons(["status" => 400, "msg" => "参数错误"]);
		}
		$name = pathinfo($filename->getClientOriginalName(), PATHINFO_FILENAME);
		if (preg_match("/['!@^&]|\\/|\\\\|\"/", $name)) {
			$re["status"] = 400;
			$re["msg"] = "文件名不允许包含!@^&\"'/\\";
			return json($re);
		}
		$upload = new \app\common\logic\Upload(UPLOAD_DEFAULT);
		$re = $upload->uploadHandle($filename, true);
		if ($re["status"] == 200) {
			$re["tmp"] = base64EncodeImage(UPLOAD_DEFAULT . $re["savename"]);
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $re]);
		} else {
			return jsons(["status" => 400, "msg" => $re["msg"]]);
		}
	}
	private function mayUpload(): bool
	{
		$uid = (int) $this->request->uid;
		if ($uid > 0 && (int) (ClientRequestRecord::read($uid)["status"] ?? 0) === 1) {
			ContactPermissions::require($this->request->laravelRequest(), 'tickets', 'profile');
			return true;
		}
		$adminId = (int) session("ADMIN_ID");
		return $adminId > 0 && AdminSession::isActive(request(), $adminId);
	}
	private function getUri($type)
	{
		switch ($type) {
			case "avatar":
				$uri = config("client_avatar");
				break;
			case "servers":
				$uri = config("servers");
				break;
			case "email":
				$uri = config("email_attachments");
				break;
			default:
				$uri = UPLOAD_DEFAULT;
				break;
		}
		return $uri;
	}
}
