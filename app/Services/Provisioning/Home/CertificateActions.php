<?php

namespace App\Services\Provisioning\Home;

use App\Services\Logic\HostUpstreamBinding;
use App\Support\ContactPermissions;
use Closure;

final class CertificateActions
{
    public function __construct(
        private readonly mixed $request,
        private readonly Closure $upstream,
        private readonly Closure $assembleDownload,
    ) {}

	public function sslCertCustomButton()
	{
		ContactPermissions::require(request(), 'manageproducts');
		try {
			$func = input("post.func", "");
			$id = input("post.id", 0);
			$req = $this->request;
			if (empty($id)) {
				$result["status"] = 406;
				$result["msg"] = "ID错误";
				return json($result);
			}
			if (empty($func)) {
				$result["status"] = 406;
				$result["msg"] = "方法不能为空";
				return json($result);
			}
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.regdate,a.uid,a.dcimid,b.server_type,b.type,b.api_type,b.zjmf_api_id,c.email")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $id)->find();
			$host = $host === null ? null : HostUpstreamBinding::apply($host);
			if (empty($host)) {
				$result["status"] = 406;
				$result["msg"] = "ID错误";
				return json($result);
			}
			if ($host["domainstatus"] == "Pending" || request()->uid != $host["uid"]) {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return json($result);
			}
			$provision = new \app\common\logic\Provision();
			if ($host["api_type"] == "zjmf_api") {
				$post_data = $req->param();
				$post_data["id"] = $host["dcimid"];
				$post_data["func"] = $func;
				$res = ($this->upstream)($host["zjmf_api_id"], "/provision/sslCertFunc", $post_data);
			} else {
				if ($host["type"] == "ssl") {
					$res = $provision->sslCertCustomButton($func, $req, $id);
				} else {
					$res = $provision->moduleCustomButton($func, $req, $id);
				}
			}
			$result = $res;
			if ($res["status"] == "success" || $res["status"] == 200) {
				if ($host["api_type"] == "zjmf_api") {
					if ($result["data"]["host"]) {
						\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["domainstatus" => $result["data"]["host"]["domainstatus"]]);
					}
				}
				$result["status"] = 200;
				$result["msg"] = $res["msg"] ?: "";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"] ?: "";
			}
			return json($result);
		} catch (\Throwable $e) {
			throw $e;
		}
	}
	public function sslCertDown($orderNo)
	{
		ContactPermissions::require(request(), 'products');
		if (empty($orderNo)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.regdate,a.uid,a.dcimid,b.server_type,b.type,b.api_type,b.zjmf_api_id,c.email")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $orderNo)->find();
		$host = $host === null ? null : HostUpstreamBinding::apply($host);
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		if ($host["domainstatus"] == "Pending" || request()->uid != $host["uid"]) {
			$result["status"] = 406;
			$result["msg"] = "不能执行该操作";
			return json($result);
		}
		$result = ["orderInfo" => "", "downLoad" => ""];
		if ($host["api_type"] == "zjmf_api") {
			$res = ($this->upstream)($host["zjmf_api_id"], "/provision/sslCertFunc", ["id" => $host["dcimid"], "func" => "getAllInfo"]);
			if ($res["status"] == 200) {
				$result = ["orderInfo" => $res["data"]["orderInfo"], "downLoad" => $res["data"]["downLoad"]];
			} else {
				return json($res);
			}
		} else {
			$result["orderInfo"] = \App\Support\ThinkDbBridge::name("certssl_orderinfo")->where("hostid", $orderNo)->find();
			if ($result["orderInfo"]) {
				$result["orderInfo"]["domainNames_arr"] = explode(PHP_EOL, $result["orderInfo"]["domainNames"]);
				$result["orderInfo"]["domainNames_arr"] = array_filter($result["orderInfo"]["domainNames_arr"]);
				$result["downLoad"] = \App\Support\ThinkDbBridge::name("certssl_download")->where("co_id", $result["orderInfo"]["id"])->find();
			}
		}
		$path = ($this->assembleDownload)($result);
		if (!$path) {
			throw new \think\Exception("资源不存在");
		}
		if (!file_exists(CMF_ROOT . "public/" . $path)) {
			throw new \think\Exception("证书文件不存在，请联系管理员！");
		}
		return download(CMF_ROOT . "public/" . $path, "cert" . time() . ".zip");
	}
	public function assembleDownloadInfo($model)
	{
		$dir = "sslcert/sslcert_" . $model["orderInfo"]["orderNo"];
		$this->mkdirs($dir);
		file_put_contents($dir . "/cert.pem", $model["downLoad"]["certContent"]);
		file_put_contents($dir . "/rootcert.pem", $model["downLoad"]["midCertContent"]);
		file_put_contents($dir . "/privatekey.key", $model["orderInfo"]["csr_key"]);
		$file_name = $dir . "/ceshi.zip";
		$zip = new \ZipArchive();
		$zip->open($file_name, \ZipArchive::CREATE);
		$zip->addFile($dir . "/cert.pem", basename($dir . "/cert.pem"));
		$zip->addFile($dir . "/rootcert.pem", basename($dir . "/rootcert.pem"));
		$zip->addFile($dir . "/privatekey.key", basename($dir . "/privatekey.key"));
		$zip->close();
		unlink($dir . "/cert.pem");
		unlink($dir . "/rootcert.pem");
		unlink($dir . "/privatekey.key");
		return $file_name;
	}
	public function mkdirs($dir, $mode = 493)
	{
		if (is_dir($dir) || @mkdir($dir, $mode)) {
			return true;
		}
		if (!$this->mkdirs(dirname($dir), $mode)) {
			return false;
		}
		return @mkdir($dir, $mode);
	}
}
