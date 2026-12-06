<?php

/**
 * 输入文件夹名
 * 获取文件夹里文件名
 * 输出
 * EN01.jpg#EN02.jpg#EN03.jpg#EN04.jpg#EN05.jpg#EN06.jpg#EN07.jpg#EN08.jpg#EN09.jpg#EN10.jpg#EN11.jpg#EN12.jpg#EN13.jpg#EN14.jpg
 */
function get_file_list($path, $name)
{
	$arr = [];
	$handler = opendir($path);
	while (($filename = readdir($handler)) !== false) {
		if ($filename != "." && $filename != "..") {
			array_push($arr, $filename);
		}
	}
	closedir($handler);
	foreach ($arr as &$value) {
		$value = explode("^", $value)[1] ?? null;
		if ($value == $name) {
			return false;
			break;
		}
	}
	return true;
}

function get_files($path)
{
	$arr = [];
	// A missing or unreadable directory used to raise a PHP warning that the
	// admin error handler turned into a 500. Empty list keeps the legacy contract.
	if (!is_dir($path) || !is_readable($path)) {
		return $arr;
	}
	$handler = opendir($path);
	if ($handler === false) {
		return $arr;
	}
	while (($filename = readdir($handler)) !== false) {
		if ($filename != "." && $filename != ".." && strpos($filename, ".") === false) {
			array_push($arr, $filename);
		}
	}
	closedir($handler);
	return $arr;
}

function curl_download($url, $file_name)
{
	$ch = curl_init($url);
	$dir = CMF_ROOT . $file_name;
	$fp = fopen($dir, "wb");
	curl_setopt($ch, CURLOPT_FILE, $fp);
	curl_setopt($ch, CURLOPT_HEADER, 0);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
	$res = curl_exec($ch);
	curl_close($ch);
	fclose($fp);
	return $res;
}

function unzip($filepath, $path)
{
	$zip = new ZipArchive();
	$res = $zip->open($filepath);
	if ($res === true) {
		if (!file_exists($path)) {
			mkdir($path, 511, true);
		}
		$zip->extractTo($path);
		$zip->close();
		return ["status" => 200, "msg" => "成功"];
	} else {
		return ["status" => 400, "msg" => $res];
	}
}

function base64EncodeImage($image_file)
{
	// Upload configuration contains web paths; filesystem reads need public/.
	if (is_string($image_file) && str_starts_with($image_file, "/upload/")) {
		$image_file = public_path(ltrim($image_file, "/"));
	}
	if (empty($image_file) || !is_file($image_file)) {
		return "";
	}
	if (strtolower(pathinfo($image_file, PATHINFO_EXTENSION)) === "svg") {
		return svgBase64EncodeImage($image_file);
	}
	$image_data = file_get_contents($image_file);
	if ($image_data === false || $image_data === "") {
		return "";
	}
	$image_info = @getimagesizefromstring($image_data);
	if ($image_info === false) {
		return "";
	}
	return "data:" . $image_info["mime"] . ";base64," . chunk_split(base64_encode($image_data));
}

function svgBase64EncodeImage($image_file)
{
	if (is_string($image_file) && str_starts_with($image_file, "/upload/")) {
		$image_file = public_path(ltrim($image_file, "/"));
	}
	if (empty($image_file) || !is_file($image_file)) {
		return "";
	}
	$svg = file_get_contents($image_file);
	if ($svg === false || !preg_match('/<svg\b/i', $svg)) {
		return "";
	}
	return "data:image/svg+xml;base64," . base64_encode($svg);
}

function base64DecodeImage($base64_image_content, $path)
{
	if (preg_match("/^(data:\\s*image\\/(\\w+);base64,)/", $base64_image_content, $result)) {
		$type = $result[2];
		$new_file = $path;
		if (!file_exists($new_file)) {
			mkdir($new_file, 448);
		}
		$image = md5(uniqid()) . time() . ".{$type}";
		$new_file = $new_file . $image;
		if (file_put_contents($new_file, base64_decode(str_replace($result[1], "", $base64_image_content)))) {
			return $image;
		} else {
			return false;
		}
	} else {
		return false;
	}
}

function recurse_copy($src, $dst, $out = [])
{
	$dir = @opendir($src);
	if ($dir === false) {
		return ["status" => 400, "data" => $src];
	}
	try {
		if (!is_dir($dst) && !@mkdir($dst, 511, true) && !is_dir($dst)) {
			return ["status" => 400, "data" => $dst];
		}
		while (false !== ($file = readdir($dir))) {
			if ($file != "." && $file != "..") {
				if (is_dir($src . "/" . $file)) {
					if (empty($out) || !in_array($file, $out)) {
						$res = recurse_copy($src . "/" . $file, $dst . "/" . $file);
						if ($res["status"] != 200) {
							return $res;
						}
					}
				} elseif (!@copy($src . "/" . $file, $dst . "/" . $file)) {
					return ["status" => 400, "data" => $file];
				}
			}
		}
	} finally {
		closedir($dir);
	}
	return ["status" => 200];
}

function recurse_chmod($src, $dirmod = 493, $filemod = 420)
{
	$dir = opendir($src);
	while (false !== ($file = readdir($dir))) {
		if ($file != "." && $file != "..") {
			if (is_dir($src . "/" . $file)) {
				chmod($src . "/" . $file, $dirmod);
				recurse_chmod($src . "/" . $file);
			} else {
				chmod($src . "/" . $file, $filemod);
			}
		}
	}
	closedir($dir);
	return "success";
}

function deleteDir($path, $out = [])
{
	if (is_dir($path)) {
		$dirs = scandir($path);
		foreach ($dirs as $dir) {
			if (!in_array($dir, $out)) {
				if ($dir != "." && $dir != "..") {
					$sonDir = $path . "/" . $dir;
					if (is_dir($sonDir)) {
						deleteDir($sonDir);
						@rmdir($sonDir);
					} else {
						@unlink($sonDir);
					}
				}
			}
		}
		@rmdir($path);
	}
}

function get_zip_originalsize($filename)
{
	$size = 0;
	$resource = zip_open($filename);
	while ($dir_resource = zip_read($resource)) {
		$size += zip_entry_filesize($dir_resource);
	}
	zip_close($resource);
	return $size;
}

function shd_new_is_writeable($file)
{
	if (is_dir($file)) {
		$dir = $file;
		if ($fp = @fopen("{$dir}/test.txt", "w")) {
			@fclose($fp);
			@unlink("{$dir}/test.txt");
			$writeable = true;
		} else {
			$writeable = false;
		}
	} else {
		if ($fp = @fopen($file, "a+")) {
			@fclose($fp);
			$writeable = true;
		} else {
			$writeable = false;
		}
	}
	return $writeable;
}

function deleteLog($path, $delDir = false)
{
	if (is_array($path)) {
		foreach ($path as $subPath) {
			delDirAndFile($subPath, $delDir);
		}
	}
	if (is_dir($path)) {
		$handle = opendir($path);
		if ($handle) {
			while (false !== ($item = readdir($handle))) {
				if ($item != "." && $item != "..") {
					is_dir("{$path}/{$item}") ? deleteLog("{$path}/{$item}", $delDir) : unlink("{$path}/{$item}");
				}
			}
			closedir($handle);
			if ($delDir) {
				return rmdir($path);
			}
		}
	} else {
		if (file_exists($path)) {
			return unlink($path);
		} else {
			return false;
		}
	}
}

function deleteUnusedFile()
{
	updateconfiguration("web_authcode", config("database.authcode"));
	if (strpos($_SERVER["HTTP_HOST"], "idcsmart.com") !== false) {
		return false;
	}

	if (file_exists(plugin_root() . "addons/client_care")) {
		deletedir(plugin_root() . "addons/client_care");
	}
	if (file_exists(plugin_root() . "servers/dcimapp")) {
		deletedir(plugin_root() . "servers/dcimapp");
	}
	if (file_exists(plugin_root() . "servers/dcimauth")) {
		deletedir(plugin_root() . "servers/dcimauth");
	}
	if (file_exists(plugin_root() . "servers/zjmfapp")) {
		deletedir(plugin_root() . "servers/zjmfapp");
	}
	if (file_exists(plugin_root() . "servers/zjmfauth")) {
		deletedir(plugin_root() . "servers/zjmfauth");
	}
	if (file_exists(CMF_ROOT . "app/admin/controller/DcimAuthController.php")) {
		@unlink(CMF_ROOT . "app/admin/controller/DcimAuthController.php");
	}
	if (file_exists(CMF_ROOT . "public/tools.php")) {
		@unlink(CMF_ROOT . "public/tools.php");
	}
	if (file_exists(CMF_ROOT . "public/move.php")) {
		@unlink(CMF_ROOT . "public/move.php");
	}
	if (file_exists(CMF_ROOT . "public/config.global.php")) {
		@unlink(CMF_ROOT . "public/config.global.php");
	}
	return true;
}

function addFileToZip($path, $zip)
{
	$handler = opendir($path);
	while (($filename = readdir($handler)) !== false) {
		if ($filename != "." && $filename != "..") {
			if (is_dir($path . "/" . $filename)) {
				\think\addFileToZip($path . "/" . $filename, $zip);
			} else {
				$zip->addFile($path . "/" . $filename);
			}
		}
	}
	@closedir($path);
}
