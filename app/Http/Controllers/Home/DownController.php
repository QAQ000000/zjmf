<?php

namespace App\Http\Controllers\Home;

use App\Services\Downloads\Home\ProductDownloads;

/**
 * @title 支持选项资源下载
 * @description 接口描述
 */
class DownController extends CommonController
{
	/**
	 * @title 下载支持文件
	 * @description 接口说明:使用异步下载文件
	 * @author 萧十一郎
	 * @url download/product_file
	 * @method GET
	 * @param .name:id type:int require:1 default: other: desc:下载id
	 * @return info:存在该信息则为用户需要购买相应产品才可下载该文件
	 */
	public function productFile(\think\Request $request)
	{
		return app(ProductDownloads::class)->productFile($request);
	}
	/**
	 * @title 返回分类数据
	 * @description 接口说明:返回分类数据
	 * @author 萧十一郎
	 * @url download/cates
	 * @method GET
	 * @param .name:cate_id type:int require:0 default: other: desc:不传时为顶级分类，将存在热门下载栏目
	 * @return cate_data:分类数据@
	 * @cate_data id:分类id
	 * @cate_data name:分类名称
	 * @cate_data description:分类描述
	 * @cate_data file_count:该分类下共有多少个可下载文件
	 * @return downloads:downloads下载@
	 * @downloads  id:文件id
	 * @downloads  title:文件id
	 * @downloads  description:文件描述
	 * @downloads  downloads:下载数
	 * @downloads  down_link:下载链接
	 */
	public function cates(\think\Request $request)
	{
		return app(ProductDownloads::class)->cates($request);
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
			$search = strval($param["search"] ?? "");
			if (empty($search)) {
				return json(["status" => 200, "data" => []]);
			}
			$returndata["downloads"] = \app\common\model\DownloadsModel::seachFileHome($search, $uid);
			return jsonrule(["status" => 200, "data" => $returndata]);
		}
	}
}
