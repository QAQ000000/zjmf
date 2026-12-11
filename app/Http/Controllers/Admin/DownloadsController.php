<?php

namespace App\Http\Controllers\Admin;

use App\Services\Downloads\Admin\CategoryRecords;
use App\Services\Downloads\Admin\ProductFiles;
use App\Services\Downloads\Admin\ClientFiles;
use App\Services\Downloads\Admin\FileUploads;

/**
 * @title 文档下载
 * @description 接口说明
 */
class DownloadsController extends AdminBaseController
{
	/**
	 * @title 文档下载分类页数据
	 * @description 接口说明:文档下载首页数据
	 * @url admin/downloads/list
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:id require:0 type:number default: other: desc:分类id，不传递时为顶级分类数据
	 * @return   files:[],空数组，顶级菜单没有文件
	 * @return  level_data:分类数据@
	 * @level_data  id:产品类型
	 * @level_data  parentid:父id,0
	 * @level_data  name:分类名
	 * @level_data  description:分类描述
	 * @level_data  hidden:0：显示,1：隐藏
	 * @level_data  number_of_files:产品组ID
	 */
	public function getList(\think\Request $request)
	{
		return app(CategoryRecords::class)->getList($request);
	}
	/**
	 * @title 文档下载添加分类
	 * @description 接口说明:文档下载添加分类
	 * @url admin/downloads/create
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:id require:1 type:number default: other: desc:父ID，当前页面分类id，为0时为顶级分类
	 * @param  .name:name require:1 type:string default: other: desc:分类名称
	 * @param  .name:description require: type:string default: other: desc:分类描述
	 * @param  .name:hidden require: type:number default: other: desc:是否隐藏,1:隐藏
	 */
	public function postCreate(\think\Request $request)
	{
		return app(CategoryRecords::class)->postCreate($request, $this->lang);
	}
	/**
	 * @title 文档下载编辑分类页面
	 * @description 接口说明:文档下载编辑分类页面
	 * @url admin/downloadss/edit/:id
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:id require:1 type:number default: other: desc:分类id
	 * @return cats_data:当前分类数据@
	 * @cats_data  id:分类id
	 * @cats_data  parentid:父类id(与分类列表关联显示)
	 * @cats_data  name:分类名称
	 * @cats_data  description:分类描述
	 * @cats_data  hidden:是否隐藏，1(隐藏)
	 * @return all_cats_data:可选上级分类@
	 * @all_cats_data  id:分类id
	 * @all_cats_data  name:分类名
	 */
	public function getEdit()
	{
		return app(CategoryRecords::class)->getEdit($this->request);
	}
	/**
	 * @title 编辑分类保存数据
	 * @description 接口说明:编辑分类保存数据
	 * @url admin/downloads/update
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:id require:1 type:number default: other: desc:分类id
	 * @param  .name:parentcategory require:1 type:number default: other: desc:父id
	 * @param  .name:name require:1 type:string default: other: desc:分类名称
	 * @param  .name:description require: type:string default: other: desc:分类描述
	 * @param  .name:hidden require: type:number default: other: desc:分类是否隐藏
	 */
	public function postUpdate(\think\Request $request)
	{
		return app(CategoryRecords::class)->postUpdate($request, $this->lang);
	}
	/**
	 * @title 分类排序
	 * @description 接口说明:分类排序
	 * @url admin/downloads/updatesort
	 * @author lgd
	 * @method POST
	 * @param  .name:id require:1 type:number default: other: desc:分类id
	 * @param  .name:type require:1 type:number default: other: desc:分类排序方式1置顶2置底3上移4下移
	 * @param  .name:pre_id require:0 type:number default: other: desc:上移或下移时必填的相邻分类id
	 */
	public function postUpdateSort(\think\Request $request)
	{
		return app(CategoryRecords::class)->postUpdateSort($request, $this->lang);
	}
	/**
	 * @title 删除分类数据
	 * @description 接口说明:删除分类数据（将会删除该分类下的所有文件。）
	 * @url admin/downloads/cat/:id
	 * @author 萧十一郎
	 * @method DELETE
	 * @param  .name:id require:1 type:number default: other: desc:要删除的分类id
	 */
	public function deleteCat(\think\Request $request)
	{
		return app(CategoryRecords::class)->deleteCat($request, $this->lang);
	}
	/**
	 * @title 添加文件
	 * @description 接口说明:添加文件，上传或ftp上传后填写到这里
	 * @url admin/downloads/addfile
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:cateid require:1 type:number default: other: desc:分类id,不能为0，不能在顶级分类下添加文件
	 * @param  .name:type require:1 type:string default:zip other: desc:zip,zip 格式的文件,exe,可执行文件,pdf,PDF 文件
	 * @param  .name:title require:1 type:string default: other: desc:标题
	 * @param  .name:description require: type:string default: other: desc:描述
	 * @param  .name:filetype require:1 type:string default: other: desc:上传文件的方式：manual,upload
	 * @param  .name:filename require:1 type:string default: other: desc:当上传方式为(manual时)，该字段必填
	 * @param  .name:uploadfile require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:uploadfilename require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:clientsonly require: type:number default:0 other: desc:1,选中复选框，用户登录之后才能下载该文件。
	 * @param  .name:productdownload require: type:number default:0 other: desc:1,选中复选框，需要购买相应的产品/服务后才可下载该文件。
	 * @param  .name:hidden require: type:number default:0 other: desc:1,选中复选框从用户中心隐藏
	 */
	public function postAddFile(\think\Request $request)
	{
		return app(ProductFiles::class)->postAddFile($request, $this->lang);
	}
	/**
	 * @title 编辑添加文件页面
	 * @description 接口说明:编辑文件页面
	 * @url admin/downloads/filepage
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:id require:1 type:number default: other: desc:文件id
	 * @return file_info:文件信息@
	 * @file_info  category:父id
	 * @file_info  type:文件类型
	 * @file_info  title:标题
	 * @file_info  description:描述
	 * @file_info  downloads:下载数量
	 * @file_info  location:文件名
	 * @file_info  clientsonly:需要登录
	 * @file_info  productdownload:产品附件
	 * @file_info  hidden:隐藏
	 * @return cat_data:分组数据@
	 * @cat_data  id:分类id
	 * @cat_data  name:分类名称
	 */
	public function getFilePage()
	{
		return app(ProductFiles::class)->getFilePage($this->request);
	}
	/**
	 * @title 保存文件信息
	 * @description 接口说明:保存文件信息
	 * @url admin/downloads/savefile
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:cateid require:1 type:number default: other: desc:分类id
	 * @param  .name:id require:1 type:number default: other: desc:文件id
	 * @param  .name:type require:1 type:string default: other: desc:文件类型zip,exe,pdf
	 * @param  .name:title require:1 type:string default: other: desc:标题
	 * @param  .name:description require:1 type:string default: other: desc:描述
	 * @param  .name:filetype require:1 type:string default: other: desc:上传文件的方式：manual,upload
	 * @param  .name:filename require:1 type:string default: other: desc:当上传方式为(manual时)，该字段必填
	 * @param  .name:uploadfile require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:uploadfilename require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:location require:1 type:string default: other: desc:文件名
	 * @param  .name:downloads require:1 type:number default: other: desc:下载数量
	 * @param  .name:clientsonly require:0 type:number default: other: desc:1.需要登录
	 * @param  .name:productdownload require:0 type:number default: other: desc:1.产品附件
	 * @param  .name:hidden require:0 type:number default: other: desc:1.隐藏
	 */
	public function postSaveFile(\think\Request $request)
	{
		return app(ProductFiles::class)->postSaveFile($request, $this->lang);
	}
	/**
	 * @title 添加文件
	 * @description 接口说明:添加文件，上传或ftp上传后填写到这里
	 * @url admin/downloads/uploadfile
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:uploadfile require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:type require:1 type:int default: other: desc:文件类型
	 */
	public function postUploadFile(\think\Request $request)
	{
		return app(FileUploads::class)->postUploadFile($request);
	}
	/**
	 * @title 删除文件
	 * @description 接口说明:删除文件
	 * @url admin/downloads/file
	 * @author 萧十一郎
	 * @method get
	 * @param  .name:id require:1 type:array default: other: desc:文件id
	 */
	public function deleteFile(\think\Request $request)
	{
		return app(ProductFiles::class)->deleteFile($request, $this->lang);
	}
	/**
	 * @title 下载文件
	 * @description 接口说明:下载文件
	 * @url admin/downloads/file/id/:id
	 * @author 萧十一郎
	 * @method GET
	 */
	public function getFile(\think\Request $request)
	{
		return app(ProductFiles::class)->getFile($request, fn ($url, $status) => $this->redirect($url, $status));
	}
	/**
	 * @title 附件列表
	 * @description 接口说明:附件列表
	 * @url admin/downloads/userdownlist
	 * @author lgd
	 * @method GET
	 * @param  .name:uid require:0 type:number default: other: desc:用户id
	 * @return  list:附件数据@
	 * @level_data  uid:用户id
	 * @level_data  downname:文件名
	 * @level_data  name:附件名
	 * @level_data  remarks:描述
	 */
	public function getUserDownList(\think\Request $request)
	{
		return app(ClientFiles::class)->getUserDownList($request, $this->request);
	}
	/**
	 * @title 下载附件
	 * @description 接口说明:下载文件
	 * @param  .name:uid require:0 type:number default: other: desc:用户id
	 * @param  .name:id require:0 type:number default: other: desc:文件id
	 * @url admin/downloads/getuserfile
	 * @author lgd
	 * @method GET
	 */
	public function getUserFile(\think\Request $request)
	{
		return app(ClientFiles::class)->getUserFile($request);
	}
	/**
	 * @title 添加文件
	 * @description 接口说明:添加文件，上传或ftp上传后填写到这里
	 * @url admin/downloads/uploaduserfile
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:uploadfile require:1 type:file default: other: desc:当上传方式为(upload)，该字段必填
	 * @param  .name:uid require:1 type:int default: other: desc:用户id
	 */
	public function postUploadUserFile(\think\Request $request)
	{
		return app(FileUploads::class)->postUploadUserFile($request);
	}
	/**
	 * @title 删除文件
	 * @description 接口说明:删除文件
	 * @url admin/downloads/userfile
	 * @author 萧十一郎
	 * @method get
	 * @param  .name:id require:1 type:array default: other: desc:文件id
	 */
	public function deleteUserFile(\think\Request $request)
	{
		return app(ClientFiles::class)->deleteUserFile($request, $this->lang);
	}
	/**
	 * @title 添加用户附件
	 * @description 接口说明:添加用户附件，上传或ftp上传后填写到这里
	 * @url admin/downloads/adduserfile
	 * @author uid
	 * @method POST
	 * @param  .name:uid require:1 type:number default: other: desc:用户id,
	 * @param  .name:name require:1 type:string default: other: desc:标题
	 * @param  .name:remarks require: type:string default: other: desc:备注
	 * @param  .name:filename require: type:string default: other: desc:文件名
	 */
	public function postAddUserFile(\think\Request $request)
	{
		return app(ClientFiles::class)->postAddUserFile($request, $this->lang);
	}
	/**
	 * @title 编辑添加附件页面
	 * @description 接口说明:编辑附件页面
	 * @url admin/downloads/userfilepage
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:id require:1 type:number default: other: desc:文件id
	 * @return data:文件信息@
	 * @data  uid:用户id
	 * @data  name:附件名
	 * @data  remarks:备注
	 * @data  downname:文件名
	 */
	public function getUserFilePage()
	{
		return app(ClientFiles::class)->getUserFilePage($this->request);
	}
	/**
	 * @title 保存附件信息
	 * @description 接口说明:保存附件信息
	 * @url admin/downloads/saveuserfile
	 * @author 萧十一郎
	 * @method POST
	 * @param  .name:uid require:1 type:number default: other: desc:用户id,
	 * @param  .name:name require:1 type:string default: other: desc:标题
	 * @param  .name:remarks require: type:string default: other: desc:备注
	 * @param  .name:filename require: type:string default: other: desc:文件名
	 */
	public function postSaveUserFile(\think\Request $request)
	{
		return app(ClientFiles::class)->postSaveUserFile($request, $this->lang);
	}
	/**
	 * @title 文件下载设置
	 * @description 文件下载设置
	 * @author xujin
	 * @url         /admin/setting
	 * @method      POST
	 * @time        2020-01-13
	 * @param       .name:enable_file_download type:int require:0 default: other: desc:是否启用文件下载功能,0禁用1启用
	 */
	public function downloadsConfig()
	{
		$params = input("post.");
		$rule = [];
		$msg = [];
		$validate = new \think\Validate($rule, $msg);
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		$downloads_config = config("downloads_config");
		$data = getConfig(array_keys($downloads_config));
		$data = array_merge($downloads_config, $data);
		$dec = "";
		foreach ($data as $k => $v) {
			if (isset($params[$k]) && $v != $params[$k]) {
				$company_name = configuration($k);
				updateConfiguration($k, $params[$k]);
				if ($k == "enable_file_download") {
					if ($params[$k] == 1) {
						$dec .= " -  启用文件下载功能";
					} else {
						$dec .= " -  禁用文件下载功能";
					}
				} else {
					$dec .= " - " . $k . ":" . $company_name . "改为" . $params[$k];
				}
			}
		}
		active_log(sprintf($this->lang["Downloads_admin_editCron"], $dec));
		unset($dec);
		unset($company_name);
		$result["status"] = 200;
		$result["msg"] = lang("UPDATE SUCCESS");
		return jsonrule($result);
	}
}
