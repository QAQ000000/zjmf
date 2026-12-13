<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\OAuthProviders;

/**
 * @title 绑定、解绑三方登录
 * @description 三方登录绑定账户、解绑账户
 */
class OauthBindController extends CommonController
{
	private $domain;
	private \app\home\model\OauthModel $OauthModel;

	public function __construct()
	{
		$this->domain = configuration("domain");
		$this->OauthModel = new \app\home\model\OauthModel();
	}
	/**
	 * @title 所有三方登录
	 * @description 接口说明:所有三方登录
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /oauthBind
	 * @method GET
	 * @return .dirName:'模块目录名称',
	 * @return .img:'三方logo图片',
	 * @return .name:'模块名称',
	 * @return .oauth:'bind已经绑定，unbind未绑定',
	 * @return .username:'已绑定用户的昵称',
	 * @return .url:'绑定授权地址',
	 */
	public function listing(\think\Request $request)
	{
		return json(["data" => app(OAuthProviders::class)->bindings($this->domain, (int) $request->uid), "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 解绑三方账号
	 * @description 接口说明:解绑三方账号,登录状态才能操作
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url oauthBind/untie/[:dirName]
	 * @method POST
	 */
	public function untie(\think\Request $request)
	{
		$params = ["type" => $request->dirName, "uid" => $request->uid];
		$arr = $this->OauthModel->untie($params);
		return json($arr);
	}
}
