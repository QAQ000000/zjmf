<?php

namespace App\Http\Controllers\Admin;

use App\Services\ProductOptions\Admin\OperatingSystemSync;
use App\Services\ProductOptions\Admin\LinkageMutations;
use App\Services\ProductOptions\Admin\OptionMutations;
use App\Services\ProductOptions\Admin\GroupMutations;
use App\Services\ProductOptions\Admin\GroupCatalogue;
use App\Services\ProductOptions\Admin\LinkageQueries;
use App\Services\ProductOptions\Admin\OptionFormData;

/**
 * @title 可配置选项组
 * @description 接口说明
 */
class ConfigOptionsController extends AdminBaseController
{
	/**
	* @title 可选项配置组列表(本地已测试)
	* @description 接口说明:可选项配置组列表
	* @author wyh
	* @url /admin/options/groups_list
	* @method GET
	* @param .name:page type:int require:1 default:1 other: desc:第几页
	* @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	* @param .name:order type:string require:1 default:10 other: desc:排序字段
	* @param .name:order_method type:int require:1 default:10 other: desc:ASC,DESC
	* @param .name:keyword type:string require:0 default:1 other: desc:按关键字搜索
	@param .name:type type:string require:0 default:1 other: desc:产品类型normal
	@param .name:keywords type:string require:0 default:1 other: desc:按组名搜索
	* @return .total:总数
	* @return .totalPage:总页数
	* @return .list:可配置选项组信息
	* @return .list.id:可配置选项组ID
	* @return .list.name:可配置选项组名称
	* @return .list.description:可配置选项组描述
	*/
	public function groupsList(?\think\Request $request = null)
	{
		return jsonrule(app(GroupCatalogue::class)->groupsList(($request ?? $this->request)->param()));
	}
	public function searchPage()
	{
		return jsonrule(app(GroupCatalogue::class)->searchPage());
	}
	/**
	 * @title 创建可选项配置组页面(本地已测试)
	 * @description 接口说明:创建可选项配置组页面
	 * @author wyh
	 * @url /admin/options/create_groups
	 * @method GET
	 * @param  .name:type type:number require:1 desc:产品组分类1=通用2=裸金属3=魔方云
	 * @return .products:产品信息
	 * @return .products.pg_name:产品组名称
	 * @return .products.p_name:产品名称
	 * @return .products.p_id:
	 * @return .products.link:展示方式
	 */
	public function createGroups()
	{
		return jsonrule(app(GroupCatalogue::class)->createGroups($this->request->param()));
	}
	/**
	 * @title 创建可选项配置组页面提交(本地已测试)
	 * @description 接口说明:创建可选项配置组页面提交
	 * @author wyhcheckSaveLinkAgeLevel
	 * @url /admin/options/create_groups_post
	 * @method POST
	 * @param .name:name type:string require:1 default:1
	 * other: desc:可选项配置组名称
	 * @param .name:description type:string require:1 default:1 other: desc:可选项配置组描述
	 * @param .name:products.p_id type:int require:0 default:1 other: desc:产品ID,多选
	 * @param .name:global type:int require:1 default:1 other: desc:是否全局配置项组,是1,0否,
	 * @return .gid:可选项配置组ID(前端需要根据gid判断是执行添加还是编辑)
	 */
	public function createGroupsPost()
	{
		return app(GroupMutations::class)->createGroupsPost($this->request, $this->lang);
	}
	/**
	 * @title 编辑可配置选项组页面 Configurable Option Groups页面(完成)
	 * @description 接口说明:编辑可配置选项组页面
	 * @author wyh
	 * @url /admin/options/edit_groups/:gid
	 * @method GET
	 * @param .name:gid type:string require:1 default:1 other: desc:可选项配置组ID
	 * @param  .name:type type:number require:1 desc:产品组分类1=通用2=裸金属3=魔方云
	 * @return .group:可选项配置组信息
	 * @return .group.name:可选项配置组名称
	 * @return .group.description:可选项配置组描述
	 * @return .group.global:是否全局配置项组：1是、0否
	 * @return .pids:已经选择的产品组--产品ID
	 * @return .product:产品信息
	 * @return .product.pg_name:产品组名称
	 * @return .product.p_name:产品名称
	 * @return .product.p_id:产品ID
	 * @return .product.link:展示方式
	 * @return .options:可选项配置信息
	 * @return .options.option_name:可选项配置名称
	 * @return .options.option_type:可选项配置类型,1默认Dropdown,2radio,3yes/no,4quantity
	 * @return .options.order:可选项配置排序默认0
	 * @return .options.hidden:可选项配置是否显示：0默认显示，1隐藏
	 * @return .options.upgrade:可选项配置是否可以升降级：1是，0否
	 * @return .options.is_discount:可选项配置是否可以用于折扣：1是，0否
	 * @return edition:0免费版，1专业版
	 */
	public function editGroups()
	{
		return jsonrule(app(GroupCatalogue::class)->editGroups($this->request->param()));
	}
	/**
	* @title 编辑可配置选项组页面提交(完成)
	* @description 接口说明:编辑可配置选项组页面提交
	* @author wyh
	* @url /admin/options/edit_groups_post
	* @method POST
	* @param .name:gid type:string require:1 default:1 other: desc:可选项配置组ID
	* @param .name:name type:string require:0 default:1 other: desc:可选项配置组名称
	* @param .name:description type:string require:0 default:1 other: desc:可选项配置组描述
	* @param .name:productlinks[] type:int require:0 default:1 other: desc:产品ID（多选框）
	* @param .name:order[] type:int require:0 default:1 other: desc:可配置选项排序,如：order[9],order[10]
	* @param .name:hidden[] type:int require:0 default:1 other: desc:
	* @param .name:upgrade[] type:int require:0 default:1 other: desc:是否升级：1默认是，0否
	@param .name:down[] type:int require:0 default:1 other: desc:是否降级：1是，0否默认
	* @param .name:is_discount[] type:int require:0 default:1 other: desc:是否应用优惠：1默认是，0否
	* @param .name:is_rebate[] type:int require:0 default:1 other: desc:是否折扣：1默认是，0否
	*/
	public function editGroupsPost()
	{
		return app(GroupMutations::class)->editGroupsPost($this->request, $this->lang);
	}
	/**
	 * @title 添加可配置选项Configurable Options页面(完成已测)
	 * @description 接口说明:添加可配置选项Configurable Options页面(完成已测)
	 * @author wyh
	 * @url /admin/options/add_options_page
	 * @method GET
	 * @param .name:gid type:int require:1 default:1 other: desc:可选项配置组ID
	 * @param .name:pid type:int require:0 default:1 other: desc:产品ID
	 */
	public function addOptionsPage()
	{
		return jsonrule(app(OptionFormData::class)->addOptionsPage($this->request->param()));
	}
	/**
	 * @title 添加可配置选项Configurable Options页面(完成已测)
	 * @description 接口说明:添加可配置选项
	 * @author wyh
	 * @url /admin/options/add_options
	 * @method POST
	 * @param .name:gid type:int require:1 default:1 other: desc:可选项配置组ID
	 * @param .name:option_name type:string require:1 default:1 other: desc:可选项配置名称
	 * @param .name:option_type type:tinyint require:1 default:1 other: desc:可选项配置类型：1默认Dropdown,2radio,3yes/no,4quantity
	 * @param .name:addoptionname type:string require:1 default:1 other: desc:子项名称
	 * @param .name:addsortorder type:tinyint require:1 default:1 other: desc:排序默认为0
	 * @param .name:addhidden type:tinyint require:1 default:1 other: desc:1隐藏
	 * @param .name:notes type:string require:0 default:1 other: desc:备注
	 * @param .name:qty_stage type:string require:0 default:1 other: desc:数量阶梯
	 * @return cid:可配置项ID（页面跳转至编辑页）
	 */
	public function addOptions()
	{
		return app(OptionMutations::class)->addOptions($this->request, $this->lang);
	}
	/**
	 * @title 删除可配置选项的子选项
	 * @description 接口说明:删除可配置选项的子选项
	 * @author wyh
	 * @url /admin/options/delete_sub_options/:subid
	 * @method GET
	 * @param .name:subid type:string require:1 default:1 other: desc:子配置选项ID
	 */
	public function deleteSubOptions()
	{
		return app(OptionMutations::class)->deleteSubOptions($this->request);
	}
	/**
	 * @title 删除可配置选项
	 * @description 接口说明:删除可配置选项
	 * @author wyh
	 * @url /admin/options/delete_options/:cid
	 * @method GET
	 * @param .name:cid type:string require:1 default:1 other: desc:可配置选项ID
	 */
	public function deleteOptions()
	{
		return app(OptionMutations::class)->deleteOptions($this->request, $this->lang);
	}
	/**
	 * @title 删除可配置选项组
	 * @description 接口说明:删除可配置选项组
	 * @author wyh
	 * @url /admin/options/delete_groups/:gid
	 * @method GET
	 * @param .name:gid type:string require:1 default:1 other: desc:可选项配置组ID
	 */
	public function deleteGroups()
	{
		return app(GroupMutations::class)->deleteGroups($this->request, $this->lang);
	}
	/**
	 * @title 复制可配置选项组页面
	 * @description 接口说明:复制可配置选项组页面
	 * @author wyh
	 * @url /admin/options/duplicate_groups
	 * @method GET
	 * @return .groups:所有可选项配置组的信息
	 */
	public function duplicateGroups()
	{
		return jsonrule(app(GroupCatalogue::class)->duplicateGroups());
	}
	/**
	 * @title 复制可配置选项组页面提交
	 * @description 接口说明:复制可配置选项组页面提交
	 * @author wyh
	 * @url /admin/options/duplicate_groups_post
	 * @method POST
	 * @param .name:gid type:int require:1 default:1 other: desc:可选项配置组ID
	 * @param .name:newname type:string require:1 default:1 other: desc:新的可选项配置组名称
	 */
	public function duplicateGroupsPost()
	{
		return app(GroupMutations::class)->duplicateGroupsPost($this->request, $this->lang);
	}
	/**
	 * @title 输出系统自带接口有操作系统配置选项的产品
	 * @description 接口说明:编辑可配置项页面
	 * @author xiong
	 * @url /admin/options/config_options_check_os
	 * @method GET
	 * @return .pid:产品ID
	 * @return .name:产品名称
	 * @return .type:产品类型
	 */
	public function configOptionsCheckOs()
	{
		return jsonrule(app(GroupCatalogue::class)->configOptionsCheckOs());
	}
	/**
	 * @title 拉取系统自带接口操作系统并同步
	 * @description 接口说明:编辑可配置项页面
	 * @author xiong
	 * @url /admin/options/config_options_check_os/:pid
	 * @method POST
	 * @param .pid:产品ID
	 */
	public function configOptionsOs()
	{
		return app(OperatingSystemSync::class)->configOptionsOs($this->request);
	}

	/**
	 * @title 编辑可配置项页面
	 * @description 接口说明:编辑可配置项页面
	 * @author wyh
	 * @url /admin/options/edit_config/:cid
	 * @method GET
	 * @param .name:cid type:int require:1 default:1 other: desc:可选项配置ID
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:option_type type:int require:1 default:5 other: desc:配置项类型操作系统
	 * @return .option:可配置选项信息 unit 单位
	 * @return .suboptions:所有子项信息
	 * @return .pricingsall:所有子项价格信息
	 */
	public function editConfig()
	{
		return jsonrule(app(OptionFormData::class)->editConfig($this->request, fn ($cid) => $this->getLinkAgeList($cid)));
	}
	/**
	 * @title 获取下一级列表
	 * @description 接口说明:获取下一级列表
	 * @author xue
	 * @url /admin/options/getNextLinkAgeList
	 * @method get
	 * @param .name:id type:int require:1 default:0 other: desc:子项id
	 */
	public function getNextLinkAgeList()
	{
		return jsonrule(app(LinkageQueries::class)->getNextLinkAgeList($this->request->param()));
	}
	protected function getLinkAgeList($cid)
	{
		return app(LinkageQueries::class)->getLinkAgeList($cid, $this->request);
	}
	/**
	 * @title 编辑可配置项页面提交
	 * @description 接口说明:编辑可配置项页面提交
	 * @author wyh
	 * @url /admin/options/edit_config_post
	 * @method POST
	 * @param .name:cid type:int require:1 default:1 other: desc:可选项配置ID
	 * @param .name:configoptionname type:int require:1 default:1 other: desc:可配置项名称
	 * @param .name:configoptiontype type:int require:1 default:1 other: desc:类型
	 * @param .name:notes type:string require:0 default:1 other: desc:备注
	 * @param .name:configqtyminimum type:int require:0 default:1 other: desc:当类型为4时，最小值
	 * @param .name:configqtymaximum type:int require:0 default:1 other: desc:当类型为4时，最大值
	 * @param .name:optionname[子项ID] type:int require:0 default:1 other: desc:子项名称
	 * @param .name:sortorder[子项ID] type:int require:0 default:1 other: desc:子项排序
	 * @param .name:qtyminimum[子项ID] type:int require:0 default:1 other: desc:子项最小值
	 * @param .name:qtymaximum[子项ID] type:int require:0 default:1 other: desc:子项最大值
	 * @param .name:price[货币ID][子项ID][osetupfee-tenly] type:int require:0 default:1 other: desc:价格数据
	 * @param .name:addoptionname type:int require:0 default:1 other: desc:添加的子项名称
	 * @param .name:addsortorder type:int require:0 default:1 other: desc:添加的子项排序
	 * @param .name:addhidden type:int require:0 default:1 other: desc:添加的子项:1隐藏，0否
	 * @param .name:is_discount type:int require:0 default:1 other: desc:可配置项折扣:1开启，0否
	 * @param .name:qty_stage type:int require:0 default:1 other: desc:当配置项为数量类型时，需要填写此字段
	 * @param .name:unit type:int require:0 default:1 other: desc:单位:配置项类型为1 2 3 5 12时不需要单位
	 */
	public function editConfigPost()
	{
		return app(OptionMutations::class)->editConfigPost($this->request, $this->lang);
	}

	/**
	 * @title 可配置项（层级联动）
	 * @description 接口说明:可配置项（层级联动）
	 * @author xue
	 * @url /admin/options/saveLinkAgeLevel
	 * @method POST
	 * @param .name:gid type:int require:1 default:1 other: desc:gid
	 * @param .name:option_name type:string require:1 default:1 other: desc:可选项配置名称
	 * @param .name:option_type type:tinyint require:1 default:1 other: desc:可选项配置类型：1默认Dropdown,2radio,3yes/no,4quantity
	 * @param .name:linkage_pid type:int require:1 default:0 other: desc:配置组pid
	 * @param .name:is_discount type:int require:0 default:1 other: desc:可配置项折扣:1开启，0否
	 * @param .name:option_id type:tinyint require:1 default:0 other: desc:可选项配置组ID(没有就不传)
	 * @param .name:notes type:string require:0 default:1 other: desc:备注
	 * @param .name:qty_stage type:int require:0 default:1 other: desc:当配置项为数量类型时，需要填写此字段
	 * @param .name:unit type:int require:0 default:1 other: desc:单位:配置项类型为1 2 3 5 12时不需要单位
	 * @param .name:option_sub_name type:string require:1 default:1 other: desc:子项名称
	 * @param .name:sort_order type:tinyint require:0 default:0 other: desc:排序
	 * @param .name:sub_linkage_pid type:int require:1 default:0 other: desc:子项对应pid
	 * @param .name:hidden type:int require:0 default:0 other: desc:是否隐藏 默认0 不隐藏
	 * @param .name:sub_option_id type:tinyint require:1 default:0 other: desc:子项ID(没有就不传)
	 */
	public function saveLinkAgeLevel()
	{
		return app(LinkageMutations::class)->saveLinkAgeLevel($this->request);
	}
	/**
	 * @title 修改单个配置项
	 * @description 接口说明:修改单个配置项
	 * @author xue
	 * @url /admin/options/saveConfigOptionInfo
	 * @method POST
	 * @param .name:gid type:int require:1 default:1 other: desc:gid
	 * @param .name:option_name type:string require:1 default:1 other: desc:可选项配置名称
	 * @param .name:option_type type:tinyint require:1 default:1 other: desc:可选项配置类型：1默认Dropdown,2radio,3yes/no,4quantity
	 * @param .name:linkage_pid type:int require:1 default:0 other: desc:配置组pid
	 * @param .name:is_discount type:int require:0 default:1 other: desc:可配置项折扣:1开启，0否
	 * @param .name:option_id type:tinyint require:1 default:0 other: desc:可选项配置组ID(没有就不传)
	 * @param .name:notes type:string require:0 default:1 other: desc:备注
	 * @param .name:qty_stage type:int require:0 default:1 other: desc:当配置项为数量类型时，需要填写此字段
	 * @param .name:unit type:int require:0 default:1 other: desc:单位:配置项类型为1 2 3 5 12时不需要单位
	 * @param .name:senior type:int require:0 default:0 other: desc:高级
	 *
	 */
	public function saveConfigOptionInfo()
	{
		return app(LinkageMutations::class)->saveConfigOptionInfo($this->request);
	}

	/**
	 * @title 层级联动排序
	 * @description 接口说明:层级联动排序
	 * @author xue
	 * @url /admin/options/saveLinkAgeOrder
	 * @method POST
	 * @param .name:sub_ids type:string|array require:1 default:'' other: desc:排好序的id（1,2,3,4）
	 */
	public function saveLinkAgeOrder()
	{
		return app(LinkageMutations::class)->saveLinkAgeOrder($this->request);
	}
	/**
	 * @title 层级联动删除
	 * @description 接口说明:层级联动删除
	 * @author xue
	 * @url /admin/options/delLinkAgeSub
	 * @method POST
	 * @param .name:sub_id type:int require:1 default:0 other: desc:要删除的id
	 */
	public function delLinkAgeSub()
	{
		return app(LinkageMutations::class)->delLinkAgeSub($this->request);
	}

}
