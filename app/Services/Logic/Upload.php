<?php

namespace App\Services\Logic;

use App\Support\UploadFilename;
use App\Support\UploadInput;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

/**
 * @title 文件上传公共类
 * @description 接口说明:文件上传公共类,
 */
class Upload
{
	private const IMAGE_EXTENSIONS = "png,jpg,jpeg,gif";
	private const IMAGE_MIMES = "image/jpeg,image/png,image/gif";
	private const DOCUMENT_EXTENSIONS = self::IMAGE_EXTENSIONS . ",doc,docx,key,numbers,pages,pdf,ppt,pptx,txt,rtf,vcf,xls,xlsx";
	private const ATTACHMENT_MIMES = self::IMAGE_MIMES
		. ",image/bmp,application/vnd.ms-word,application/vnd.ms-excel,application/vnd.ms-powerpoint,application/pdf"
		. ",application/xml,application/vnd.oasis.opendocument.text,application/x-shockwave-flash,application/x-gzip"
		. ",application/x-bzip2,application/zip,application/x-rar,text/plain,text/html,text/rtf,text/rtfd"
		. ",application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/msword"
		. ",application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/x-markdown";
	private const DOWNLOAD_EXTENSIONS = "rar,zip,png,jpg,jpeg,gif,doc,docx,key,number,pages,pdf,ppt,pptx,txt,rtf,vcf,xls,xlsx";

	private $fileSave;
	public function __construct($fileSave = "")
	{
		$this->fileSave = $fileSave && is_string($fileSave) ? $fileSave : UPLOAD_DEFAULT;
		if (!is_dir($this->fileSave)) {
			mkdir($this->fileSave, 0755, true);
		}
		if (!is_writable($this->fileSave)) {
			chmod($this->fileSave, 493);
		}
	}
	/**
	 * 单文件上传
	 * @param $file :文件
	 * @param $type :文件验证类型
	 * @param $is_file :是否是文件
	 * @param $origin :是否使用源文件名
	 * @param $split :文件名分隔符
	 * @return
	 * @author wyh
	 * @time 2020/04/03
	 */
	public function uploadHandle($file, $is_file = false, $origin = true, $split = "^")
	{
		$uploaded = $this->uploadedFile($file);
		if ($uploaded === null) {
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		if (UploadFilename::isDangerous($uploaded->getClientOriginalName())) {
			return ["status" => 400, "msg" => "不支持的附件格式"];
		}

		$error = $this->validationError($uploaded, $is_file ? "attachment" : "image");
		if ($error !== null) {
			return ["status" => 400, "msg" => $error];
		}
		return $this->store($uploaded, $origin, $split, $file instanceof UploadInput ? $file : null);
	}
	/**
	 * 单文件上传
	 * @param $file :文件
	 * @param $type :文件验证类型
	 * @param $is_file :是否是文件
	 * @param $origin :是否使用源文件名
	 * @param $split :文件名分隔符
	 * @return
	 * @author wyh
	 * @time 2020/04/03
	 */
	public function uploadHandles1($file, $is_file = false, $origin = true, $split = "^")
	{
		return $this->storeDownload($file, $is_file, $origin, $split, false);
	}
	/**
	 * 单文件上传
	 * @param $file :文件
	 * @param $type :文件验证类型
	 * @param $is_file :是否是文件
	 * @param $origin :是否使用源文件名
	 * @param $split :文件名分隔符
	 * @return
	 * @author wyh
	 * @time 2020/04/03
	 */
	public function uploadHandles($file, $is_file = false, $origin = true, $split = "^")
	{
		return $this->storeDownload($file, $is_file, $origin, $split, true);
	}
	/**
	 * 多文件上传
	 * @param $file :文件
	 * @param $type :文件验证类型
	 * @param $origin :是否使用源文件名
	 * @param $split :文件名分隔符
	 * @return
	 * @author wyh
	 * @time 2020/04/03
	 */
	public function uploadMultiHandle($files, $origin = true, $split = "^")
	{
		if (!is_array($files)) {
			return false;
		}
		$names = [];
		foreach ($files as $file) {
			$uploaded = $this->uploadedFile($file);
			$error = $this->validationError($uploaded, "file");
			$result = $error === null
				? $this->store($uploaded, $origin, $split, $file instanceof UploadInput ? $file : null)
				: ["status" => 400, "msg" => $error];

			if ($result["status"] !== 200) {
				foreach ($names as $name) {
					$path = rtrim($this->fileSave, "/\\") . DIRECTORY_SEPARATOR . $name;
					if (is_file($path)) {
						@unlink($path);
					}
				}
				return $result;
			}
			$names[] = $result["savename"];
		}
		return $names === [] ? [] : ["status" => 200, "savename" => implode(",", $names)];
	}

	private function uploadedFile(mixed $file): ?UploadedFile
	{
		if ($file instanceof UploadInput) {
			return $file->getUploadedFile();
		}
		return $file instanceof UploadedFile ? $file : null;
	}

	private function validationError(?UploadedFile $file, string $type): ?string
	{
		$field = $type === "image" ? "image" : "file";
		$rules = match ($type) {
			"image" => ["required", "image", "extensions:" . self::IMAGE_EXTENSIONS, "mimetypes:" . self::IMAGE_MIMES, "max:65536"],
			"attachment" => ["extensions:" . self::DOCUMENT_EXTENSIONS . ",zip,md", "mimetypes:" . self::ATTACHMENT_MIMES, "max:65536"],
			"file" => ["required", "extensions:" . self::DOCUMENT_EXTENSIONS, "mimetypes:" . self::IMAGE_MIMES, "max:65536"],
		};
		$messages = match ($type) {
			"image" => ["image.max" => "上传文件大小不符"],
			"attachment" => [
				"file.mimetypes" => lang("EMAIL_TEMPLATE_FILE_MIME_ERROR"),
				"file.max" => lang("EMAIL_TEMPLATE_FILE_MAX"),
			],
			"file" => [
				"file.mimetypes" => lang("FILE_MIME_ERROR"),
				"file.max" => lang("FILE_MAX_64"),
			],
		};
		$validator = Validator::make([$field => $file], [$field => $rules], $messages);
		$error = $validator->fails() ? $validator->errors()->first() : null;
		return $error === "image不是有效的图像文件" ? "不支持的附件格式" : $error;
	}

	private function storeDownload(mixed $file, bool $isFile, bool $origin, string $split, bool $restrictExtension): array|false
	{
		if (is_array($file)) {
			return false;
		}
		$uploaded = $this->uploadedFile($file);
		if ($uploaded === null) {
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		if (!$isFile) {
			$error = $this->validationError($uploaded, "image");
			if ($error !== null) {
				return ["status" => 400, "msg" => $error];
			}
			return $this->store($uploaded, $origin, $split, $file instanceof UploadInput ? $file : null);
		}

		if (!$uploaded->isValid()) {
			return ["status" => 400, "msg" => $uploaded->getErrorMessage()];
		}
		if (UploadFilename::isDangerous($uploaded->getClientOriginalName())
			|| ($restrictExtension && !in_array($this->extension($uploaded), explode(",", self::DOWNLOAD_EXTENSIONS), true))) {
			return ["status" => 400, "msg" => "上传文件后缀不允许"];
		}
		$validator = Validator::make(["file" => $uploaded], ["file" => ["max:51200"]], ["file.max" => "上传文件大小不符"]);
		if ($validator->fails()) {
			return ["status" => 400, "msg" => $validator->errors()->first()];
		}
		return $this->store($uploaded, $origin, $split);
	}

	private function extension(UploadedFile $file): string
	{
		return strtolower($file->getClientOriginalExtension()) ?: ($file->guessExtension() ?? "");
	}

	private function store(UploadedFile $file, bool $origin, string $split, ?UploadInput $input = null): array
	{
		if (!$file->isValid()) {
			return ["status" => 400, "msg" => $file->getErrorMessage()];
		}
		$originalName = $file->getClientOriginalName();
		$extension = $this->extension($file);
		$name = md5(uniqid()) . time() . ($origin ? $split . $originalName : "");
		if ($extension !== "" && !str_contains($name, ".")) {
			$name .= "." . $extension;
		}
		if (UploadFilename::isDangerous($originalName) || UploadFilename::isDangerous($name)) {
			return ["status" => 400, "msg" => "上传文件后缀不允许"];
		}
		$error = $input?->getUploadValidationError(strtolower($file->getClientOriginalExtension()), $extension);
		if ($error !== null) {
			return ["status" => 400, "msg" => $error];
		}

		try {
			$stored = $file->move($this->fileSave, $name);
		} catch (FileException) {
			return ["status" => 400, "msg" => lang("UPLOAD FAIL")];
		}
		return ["status" => 200, "savename" => $stored->getFilename(), "origin_name" => $originalName];
	}
	/**
	 * 工单等多附件入口统一使用列表，保留 moveTo 的单文件返回契约。
	 * @return array 成功返回文件名列表，失败返回 error。
	 */
	public function moveToList($files, $path): array
	{
		if ($files === null || $files === "") {
			return [];
		}
		if (is_string($files)) {
			$files = [$files];
		}
		if (!is_array($files)) {
			return ["error" => "移动失败"];
		}
		$list = [];
		foreach ($files as $file) {
			if (!is_string($file)) {
				return ["error" => "移动失败"];
			}
			if ($file !== "") {
				$list[] = $file;
			}
		}
		return $this->moveTo($list, $path);
	}
	/**
	 * 时间 2020/4/27 15:42
	 * @param string $file - 要移动的文件
	 * @param string $path - 移动地址
	 * @return  array $res- 成功返回提交完整地址， 失败返回erorr地址
	 * @author liyongjun
	 */
	public function moveTo($file, $path)
	{
		if (is_array($file)) {
			$ret = [];
			foreach ($file as $v) {
				$tmp = $this->moveTo($v, $path);
				if (isset($tmp["error"])) {
					return $tmp;
				}
				$ret[] = $tmp;
			}
			return $ret;
		}
		$file = htmlspecialchars_decode($file);
		if (stripos($file, ".php") !== false || stripos($file, "/") !== false || stripos($file, "\\") !== false) {
			return ["error" => "移动失败"];
		}
		$filepath = UPLOAD_DEFAULT . $file;
		$newfile = $path . $file;
		if (file_exists($newfile)) {
			return $file;
		}
		if (!file_exists($filepath)) {
			return ["error" => "文件不存在"];
		}
		if (!file_exists($path)) {
			mkdir($path, 511, true);
		}
		try {
			if (copy($filepath, $newfile)) {
				unlink($filepath);
				return $file;
			}
		} catch (\Exception $e) {
			return ["error" => $e->getMessage()];
		}
		return ["error" => "移动失败"];
	}
}
