<?php

namespace App\Http\Controllers\Home;

use App\Services\Products\Home\HostTransfers;
use App\Services\Products\Home\ProductDivertBilling;

/**
 * @title 产品转移前台功能
 * @description 接口说明: 产品转移模块
 */
class ProductDivertController extends ViewBaseController
{
	/**
	 * @title 产品转移根据邮箱或手机号获取用户信息
	 * @description 接口说明:
	 * @author
	 * @url product_divert/postNameToUser
	 * @method POST
	 * @param .name:tranfer_name type:string require:1 default: other: desc:查找到邮箱或者手机号
	 * @return id:用户id(调用转移时需要)
	 * @return username:用户名(展示给客户确认)
	 */
	public function postNameToUser(\think\Request $request)
	{
		return app(HostTransfers::class)->postNameToUser($request);
	}

	/**
	 * @title 检测支付状态
	 * @description 接口说明:
	 * @author
	 * @url /
	 * @method GET
	 * @param .name:pd_id type:int require:1 default: other: desc:转移记录id
	 * @return
	 */
	public function checkPayStatus(\think\Request $request)
	{
		$result = app(ProductDivertBilling::class)->completePaidTransfer((int) $request->uid, $request->param("id/d", 0));
		return json(["status" => 200, "data" => $result]);
	}
}
