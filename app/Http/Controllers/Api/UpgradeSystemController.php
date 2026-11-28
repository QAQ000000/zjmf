<?php

namespace App\Http\Controllers\Api;

class UpgradeSystemController extends \think\Controller
{
	private function onlineUpgradeDisabledResponse()
	{
		return json([
			"status" => 501,
			"msg" => "当前为 Laravel 13 重构版本，已禁用官方在线覆盖升级，请使用 Git 发布代码并执行 php artisan migrate 升级",
		]);
	}
	/**
	 * @title 获取版本号
	 * @description 接口说明: 获取当前系统版本号
	 * @url  api/upgrade/version
	 * @method GET
	 */
	public function sysVersion()
	{
		return jsons([
			"status" => 200,
			"data" => [
				"version" => getZjmfVersion(),
				"is_download" => 0,
				"online_upgrade_disabled" => true,
			],
		]);
	}
	/**
	 * @title 更新系统（已禁用在线覆盖）
	 * @url  api/upgrade/autoupdate
	 * @method GET
	 */
	public function getAutoUpdate()
	{
		return $this->onlineUpgradeDisabledResponse();
	}
	/**
	 * @title 检测系统更新进度（已禁用在线覆盖）
	 * @url    api/upgrade/checkautoupdate
	 * @method GET
	 */
	public function getCheckAutoUpdate()
	{
		return $this->onlineUpgradeDisabledResponse();
	}
	/**
	 * @title 解压文件（已禁用在线覆盖）
	 * @url    api/upgrade/checkupdateunzip
	 * @method POST
	 */
	public function getCheckUpdateUnzip()
	{
		return $this->onlineUpgradeDisabledResponse();
	}
	/**
	 * @title 文件升级替换（已禁用在线覆盖）
	 * @url    api/upgrade/checkupdatecopy
	 * @method POST
	 */
	public function getCheckUpdateCopy()
	{
		return $this->onlineUpgradeDisabledResponse();
	}
	/**
	 * @title 更新数据库（已禁用旧升级SQL脚本）
	 * @url    api/upgrade/sqlupdate
	 * @method GET
	 */
	public function getSqlUpdate()
	{
		return $this->onlineUpgradeDisabledResponse();
	}
}