<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ProductCreateRequest;
use App\Http\Requests\Admin\ProductDownloadCategoryRequest;
use App\Http\Requests\Admin\ProductDownloadFileRequest;
use App\Http\Requests\Admin\ProductEditRequest;
use App\Http\Requests\Admin\ProductFirstGroupRequest;
use App\Http\Requests\Admin\ProductGroupRequest;
use App\Http\Requests\Admin\ProductManageDownloadsRequest;
use App\Services\Logic\AdminProductCatalog;
use App\Services\Logic\AdminProductEditor;
use App\Services\Logic\AdminProductWriter;
use App\Services\Logic\ProductEditException;
use Illuminate\Http\Request;

/**
 * @title 后台产品模块
 * @description 接口说明
 */
class ProductController extends AdminBaseController
{
	public function __construct(
		private readonly AdminProductCatalog $catalog,
		private readonly AdminProductWriter $writer,
		private readonly AdminProductEditor $editor,
	) {
		parent::__construct();
	}

	/**
	 * @title 产品服务列表页面
	 * @description 接口说明:产品服务列表页面
	 * @author 萧十一郎
	 * @param  .name:keywords type:int require:0 desc:keywords
	 * @url /admin/product_list_page
	 * @method GET
	 * @return  id:产品组ID
	 * @return  name:产品组名称
	 * @return  headline:产品组标题
	 * @return  tagline:产品组标语
	 * @return  order_frm_tpl:该产品组的购买模板
	 * @return  disabled_gateways:隐藏的网关，以逗号分隔
	 * @return  hidden:是否隐藏
	 * @return  order:排序
	 * @return  create_time:创建时间
	 * @return  update_time:修改时间
	 * @return  products:产品信息@
	 * @products  id:产品ID
	 * @products  gid:产品组ID
	 * @products  type:产品类型
	 * @products  pay_type:产品周期
	 * @products  qty:库存
	 * @products  auto_setup:自动开通：order，下单后；payment：支付后；on：手动审核
	 */
	public function getProuductlistPage(Request $request)
	{
		return jsonrule($this->catalog->listProducts($request->input("keywords")));
	}
	/**
	 * @title 一级分组排序修改
	 * @description 接口说明:一级分组排序修改
	 * @author xj
	 * @url /admin/update_firstgroupsort
	 * @method POST
	 * @param  .name:gid type:int require:0 desc:组ID
	 * @param  .name:pre_gid type:int require:0 desc:移动后前一个gid
	 */
	public function updateFirstGroupsort(Request $request)
	{
		$this->writer->reorder("product_first_groups", $request->input("gid"), $request->input("pre_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品分组排序修改
	 * @description 接口说明:产品分组排序修改
	 * @author xj
	 * @url /admin/update_groupsort
	 * @method POST
	 * @param  .name:pid type:int require:0 desc:产品组ID
	 * @param  .name:gid type:int require:0 desc:一级组ID
	 * @param  .name:pre_pid type:int require:0 desc:移动后前一个产品组ID
	 * @param  .name:current_gid type:int require:0 desc:当前一级组ID
	 */
	public function updateGroupsort(Request $request)
	{
		$this->writer->reorder("product_groups", $request->input("pid"), $request->input("pre_pid"), $request->input("gid"), $request->input("current_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品排序修改
	 * @description 接口说明:产品排序修改
	 * @author wyh
	 * @url /admin/update_productsort
	 * @method POST
	 * @param  .name:pid type:int require:0 desc:产品ID
	 * @param  .name:gid type:int require:0 desc:组ID
	 * @param  .name:pre_pid type:int require:0 desc:移动后前一个产品ID
	 * @param  .name:current_gid type:int require:0 desc:当前产品组ID
	 */
	public function updateProductsort(Request $request)
	{
		$this->writer->reorder("products", $request->input("pid"), $request->input("pre_pid"), $request->input("gid"), $request->input("current_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品分组添加页
	 * @description 接口说明:产品分组添加页，传入id时会获取该组数据
	 * @author 萧十一郎
	 * @url /admin/edit_product_group_page
	 * @method GET
	 * @param  .name:id type:number require:0 desc:传递时会获取该组数据
	 * @param  .name:type type:number require:1 desc:产品组分类1=通用2=裸金属3=魔方云
	 * @return activeGatewayArr:网关数据@
	 * @return allgateways:已选择网关@
	 * @return firstGroups:一级分组数据@
	 * @return default_page:系统默认
	 */
	public function editGroupPage(Request $request)
	{
		return jsonrule($this->catalog->editGroupPage($request->only(["id", "type"])));
	}
	/**
	 * @title 保存产品分组信息
	 * @description 接口说明:保存产品分组信息
	 * @author 萧十一郎
	 * @url /admin/save_product_group
	 * @method POST
	 * @param .name:id type:number require:0 default: other: desc:组ID，存在时修改，不存在时添加
	 * @param .name:name type:string require:1 default: other: desc:组名称
	 * @param .name:headline type:string require:0 default: other: desc:产品组标题
	 * @param .name:tagline  type:string require:0 default: other: desc:产品组标语
	 * @param .name:order_frm_tpl type:string require:1 default: other:  desc:订购表格模板：选默认，传返回的default_page的值
	 * @param .name:gateways type:array require:1 default: other: desc:可用的付款接口（数组）
	 * @param .name:hidden type:string require:1 default:0 other:  desc:隐藏，on
	 * @param .name:type type:int require:1 default:0 other:  desc:产品组分类1=通用产品2=裸金属
	 * @param .name:gid type:int require:1 default:0 other:  desc:一级分组ID
	 * @param .name:tpl_type type:string require:1 default:0 other:  desc:模板类型:default默认，custom自定义
	 * @param .name:is_upstream type:string require:0 default:0 other:  desc:是否上游资源
	 * @param .name:zjfm_api_id type:string require:0 default:0 other:  desc:接口id
	 * @param .name:is_resource type:string require:0 default:0 other:  desc:是否资源池分组
	 * @param .name:customfields type:array require:0 default:0 other:  desc:是否资源池分组(name,value的对象组成的数组)
	 */
	public function saveProductGroup(ProductGroupRequest $request)
	{
		return jsonrule($this->writer->saveProductGroup($request->validated(), $this->lang));
	}
	/**
	 * @title 验证产品分组别名
	 * @description 接口说明:验证产品分组别名
	 * @author xue
	 * @url /admin/ check_product_as
	 * @method post
	 * @param .name:alias type:string require:1 default: other: desc:别名
	 */
	public function checkAlias(Request $request)
	{
		$alias = trim($request->input("alias") ?? "");
		if (!$alias) {
			return json(["status" => 400, "msg" => "别名不能为空"]);
		}

		return json(["status" => 200, "msg" => "success", "data" => $this->catalog->aliasInUse($alias, $request->input("id")) ? 0 : 1]);
	}
	/**
	 * @title 一级分组添加页
	 * @description 接口说明:一级分组添加页，传入id时会获取该组数据
	 * @author xj
	 * @url /admin/edit_product_first_group_page
	 * @method GET
	 * @param  .name:id type:number require:0 desc:传递时会获取该组数据
	 */
	public function editFirstGroupPage(Request $request)
	{
		return jsonrule($this->catalog->editFirstGroupPage($request->input("id")));
	}
	/**
	 * @title 保存一级分组信息
	 * @description 接口说明:保存一级分组信息
	 * @author xj
	 * @url /admin/save_product_first_group
	 * @method POST
	 * @param .name:id type:number require:0 default: other: desc:组ID，存在时修改，不存在时添加
	 * @param .name:name type:string require:1 default: other: desc:组名称
	 * @param .name:hidden type:string require:1 default:0 other:  desc:隐藏，on
	 * @param .name:is_upstream type:string require:0 default:0 other:  desc:是否上游资源
	 * @param .name:zjmf_api_id type:string require:0 default:0 other:  desc:接口id
	 * @param .name:is_resource type:int require:0 default:0 other:  desc:是否资源池分组
	 * @param .name:customfields type:array require:0 default:0 other:  desc:是否资源池分组(name,value的对象组成的数组)
	 */
	public function saveProductFirstGroup(ProductFirstGroupRequest $request)
	{
		return jsonrule($this->writer->saveProductFirstGroup($request->validated()));
	}
	/**
	 * @title 删除产品
	 * @description 接口说明:产品组列表执行删除产品操作
	 * @author 萧十一郎
	 * @url /admin/del_product/:id
	 * @method GET
	 * @param .name:id type:number require:1 default: other: desc:产品ID
	 */
	public function delete(Request $request)
	{
		$id = filter_var($request->input("id"), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if ($id === false) {
			return jsonrule(["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")]);
		}
		$result = $this->writer->delete($id);
		if ($result["status"] !== 200) {
			return jsonrule($result);
		}
		active_log(sprintf($this->lang["Product_admin_delete"], $result["name"], $id));
		hook("product_delete", ["pid" => $id]);
		$logic = app(\App\Services\Logic\Product::class);
		$logic->deleteDetailCache([$id]);
		$logic->updateInfoCache();
		$logic->updateListCache([$id], true);
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
	/**
	 * @title 删除产品组
	 * @description 接口说明:产品组列表执行删除产品组操作
	 * @author 萧十一郎
	 * @url /admin/del_product_group/:id
	 * @method GET
	 * @param .name:id type:number require:1 default: other: desc:产品组ID
	 */
	public function deleteGroup(Request $request)
	{
		return jsonrule($this->writer->deleteGroup($request->input("id"), $this->lang["Product_admin_deleteGroup"]));
	}
	/**
	 * @title 删除一级组
	 * @description 接口说明:产品组列表执行删除一级组操作
	 * @author xj
	 * @url /admin/del_product_first_group
	 * @method GET
	 * @param .name:id type:number require:1 default: other: desc:一级组ID
	 */
	public function deleteFirstGroup(Request $request)
	{
		return jsonrule($this->writer->deleteFirstGroup($request->input("id")));
	}
	/**
	 * @title 复制产品页面
	 * @description 接口说明:复制产品页面
	 * @url /admin/product_duplicate_page
	 * @author 萧十一郎
	 * @method GET
	 * @return 0:存在的产品数据@
	 * @0  id:产品id
	 * @0  name_desc:产品描述名
	 */
	public function duplicatePage()
	{
		return jsonrule(["status" => 200, "data" => []]);
	}
	/**
	 * @title 复制产品
	 * @description 接口说明:复制产品
	 * @url /admin/product_duplicate
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name.existingproduct require:1 default: order: desc:原产品id
	 * @param  .name:newproductname require:1 default: order: desc:新产品名称
	 * @groupdata  id:组ID
	 * @groupdata  name:组名称
	 * @return pid:复制的产品ID
	 */
	public function duplicate(Request $request)
	{
		return jsonrule($this->writer->duplicate($request->input("existingproduct"), $request->input("newproductname"), $this->lang["Product_admin_duplicate"]));
	}
	/**
	 * @title 产品添加页面
	 * @description 接口说明:产品添加页面
	 * @url /admin/add_product_page
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:type type:number require:1 desc:产品组分类1=通用2=裸金属3=魔方云
	 * @return groupdata:产品组数据@
	 * @groupdata  id:组ID
	 * @groupdata  name:组名称
	 * @return type:产品类型
	 */
	public function addPage()
	{
		return jsonrule($this->catalog->addPage());
	}
	/**
	 * @title 创建产品
	 * @description 接口说明:创建产品
	 * @url /admin/create_product
	 * @author 萧十一郎
	 * @method POST
	 * @param .name:type  require:1 desc:产品类型(hostingaccount，reselleraccount，server，other, dcim, dcimcloud)
	 * @param .name:gid  type:number require:1  default: other: desc:组ID
	 * @param .name:productname type:string require:1  default: other: desc:产品名称
	 * @param .name:upstream_price_value type:string require:0  default: other: desc:利润百分比
	 * @param .name:ptype type:string require:0  default: other: desc:导航类型
	 */
	public function create(ProductCreateRequest $request)
	{
		return jsonrule($this->writer->create($request->validated(), $request->getScheme() . "://" . $request->getHost(), $this->lang["Product_admin_create"]));
	}
	/**
	 * @title 获取上游产品
	 * @description 接口说明:获取上游产品
	 * @author wyh
	 * @url /admin/get_upstream_products
	 * @method GET
	 * @param .name:id type:string require:1 default:0 other:desc:接口id
	 * @return  upstream_currency:上游货币 USD
	 * @return  currency:本地货币 CNY
	 * @return  rate:建议汇率
	 */
	public function getUpstreamProducts(Request $request)
	{
		return jsonrule($this->catalog->getUpstreamProducts($request->only(["id"])));
	}
	/**
	 * @title 同步上游产品信息 TODO 基础信息同步,上游产品信息变更 无法 定位具体某个字段改变,所以只要满足同步条件,就会覆盖产品的所有信息(包括之前用户自己修改的)
	 * @description 接口说明:同步上游产品信息
	 * @author wyh
	 * @url /admin/product/sync_product_info
	 * @method POST
	 * @param name:pid type:int  require:1  default: other: desc:产品ID
	 * @param name:upstream_pid type:int  require:1  default: other: desc:上游产品ID
	 * @param name:zjmf_finance_api_id type:int  require:1  default: other: desc:魔方财务api ID
	 * @param name:api_type type:int  require:1  default: other: desc:接口类型::zjmf_api(魔方财务api),manual(手动)，normal(通用),resource(资源池)
	 * @param name:rate type:float  require:0  default: other: desc:汇率
	 * @param name:upstream_price_type type:float  require:0  default: other: desc:价格方案
	 * @param name:upstream_price_value type:float  require:0  default: other: desc:百分比
	 */
	public function syncProductInfo(Request $request)
	{
		return jsonrule($this->writer->syncProductInfo($request->only([
			"pid", "upstream_pid", "zjmf_finance_api_id", "api_type", "rate",
			"upstream_price_type", "upstream_price_value", "timeout", "page_type",
		])));
	}
	/**
	 * @title 产品编辑页面
	 * @description 接口说明:产品编辑页面数据获取
	 * @url /admin/edit_product_page/:id
	 * @author 萧十一郎
	 * @method GET
	 * @param  .name:type type:number require:1 desc:产品组分类1=通用2=裸金属3=魔方云
	 * @return   product:产品数据@
	 * @product  id:产品ID
	 * @product  type:产品类型
	 * @product  gid:产品组ID
	 * @product  name:产品名称
	 * @product  description:产品描述:支持 HTML 代码<br /> 换行<strong>加粗</strong> 加粗<em>斜体</em> 斜体
	 * @product  hidden:产品是否隐藏(0默认,1)
	 * @product  welcome_email:开通邮件模板ID
	 * @product  stock_control:库存控制（0不开启默认，1开启）
	 * @product  qty:库存
	 * @product  tax:是否缴税(0默认不，1是)
	 * @product  pay_method:支付方式（预付费prepayment/后付费postpaid）
	 * @return  welcomeemail:开通邮件列表
	 * @product  order:排序
	 * @product  retired:下架（选中复选框从管理区产品下拉菜单中隐藏（不适用于已用于此产品的服务））
	 * @product  is_featured:特性（在支持的订单上更加突出的显示此产品）
	 *
	 * @return product_paytype:付款类型
	 * @return  pricing:价格数组@
	 * @pricing  currency:货币ID
	 * @pricing  osetupfee:周期一次性初装费
	 * @pricing  hsetupfee:周期小时初装费
	 * @pricing  dsetupfee:周期天初装费
	 * @pricing  ontrialfee:试用初装费
	 * @pricing  msetupfee:月初装费
	 * @pricing  qsetupfee:季初装费
	 * @pricing  ssetupfee:半年初装费
	 * @pricing  asetupfee:年初装费
	 * @pricing  bsetupfee:两年初装费
	 * @pricing  tsetupfee:三年初装费
	 * @pricing  foursetupfee:四年初装费
	 * @pricing  fivesetupfee:五年初装费
	 * @pricing  sixsetupfee:六年初装费
	 * @pricing  sevensetupfee:七年初装费
	 * @pricing  eightsetupfee:八年初装费
	 * @pricing  ninesetupfee:九年初装费
	 * @pricing  tensetupfee:十年初装费
	 * @pricing  onetime:一次性费用
	 * @pricing  hour:每小时费用
	 * @pricing  day:每天费用
	 * @pricing  ontrial:试用费用
	 * @pricing  monthly:每月费用
	 * @pricing  quarterly:每季度费用
	 * @pricing  semiannually:每半年费用
	 * @pricing  annually:每一年费用
	 * @pricing  biennially:每两年费用
	 * @pricing  triennially:每三年费用
	 * @pricing  fourly:每四年费用
	 * @pricing  fively:每五年费用
	 * @pricing  sixly:每六年费用
	 * @pricing  sevenly:每七年费用
	 * @pricing  eightly:每八年费用
	 * @pricing  ninely:每九年费用
	 * @pricing  tenly:每十年费用
	 * @return currencies:当前系统设置的货币@
	 * @currencies  id:货币ID
	 * @currencies  code:货币标识
	 * @return product_pay_type:支持的付款类型方式@
	 * @product_pay_type  pay_type:free,onetime,recurring
	 * @product_pay_type  pay_hour_status:按小时计费
	 * @product_pay_type  pay_hour_cycle:按小时计费的付费周期
	 * @product_pay_type  pay_day_status:按天计费
	 * @product_pay_type  pay_day_cycle:按天计费付费周期
	 * @product_pay_type  pay_ontrial_status:按小时计费
	 * @product_pay_type  pay_ontrial_cycle:按天计费付费周期
	 * @product_pay_type  pay_ontrial_num:试用数量：客户购买此产品周期为试用时的最大购买数量
	 * @product_pay_type  pay_ontrial_condition:试用条件@
	 * @pay_ontrial_condition  realname:是否需要实名认证
	 * @pay_ontrial_condition  wechat:是否需要微信绑定
	 * @pay_ontrial_condition  phone:是否需要手机绑定
	 * @pay_ontrial_condition  email:是否需要邮箱绑定
	 * @product  allow_qty: 允许购买多个(1.选中复选框，如果客户在购买时，订购产品超过 1 个时，则允许客户自行指定（不需要单独配置）),默认0
	 * @return  autoterminateemail:删除邮件列表
	 * @product  auto_terminate_email: 自动终止邮件ID
	 *
	 * @product  server_group:服务器组ID
	 * @return server_group:服务器组数据@
	 * @server_group  id:组id
	 * @server_group  name:组名称
	 * @server_group  type:组模块类型
	 * @product  auto_setup:购买后动作设置(无：手动开通，on：手动审核通过后自动开通，payment：当收到客户首付款时自动开通，order：当客户下单之后（未付款）立即自动开通)
	 *
	 * @return customfields_type:自定义数据类型@（text，link，password，dropdown，tickbox，textarea）
	 * @return customfields:自定义字段数据@
	 * @customfields  id:自定义字段id
	 * @customfields  fieldname:自定义字段标题
	 * @customfields  fieldtype:自定义字段类型
	 * @customfields  description:自定义字段描述
	 * @customfields  fieldoptions:自定义字段选项，为dropdown时使用
	 * @customfields  regexpr:验证数据
	 * @customfields  adminonly:是否管理员可见
	 * @customfields  required:是否必填
	 * @customfields  showorder:是否在订单上显示
	 * @customfields  showinvoice:是否在账单上显示
	 * @customfields  sortorder:排序字段
	 * @customfields  showdetail:是否在产品内页显示
	 *
	 * @return config_links:选中(分配)的选项组@
	 * @config_links  gid:组id
	 * @return config_groups:可配置选项组数据（基础数据）@
	 * @config_groups  id:配置组id
	 * @config_groups  name_desc:展示描述信息
	 *
	 * @return all_product_data:用于可升级选项的基础数据@
	 * @all_product_data  id:产品id
	 * @all_product_data  name_desc:产品展示名称
	 * @return upgrade_product_ids:选中的升级产品id，一维数组
	 * @product  config_options_upgrade:是否升级可配置选项
	 * @return  upgradeemail:升级邮件列表()
	 * @product  upgrade_email:升级邮件ID
	 *
	 * @return custom_brokerage:自定义佣金（percentage：百分比，fixed：固定数额，none：无）默认根据推广设置。为空
	 * @product  config_option1-24: 各配置的值
	 * @product  affiliateonetime:推介计划：1：一次性支付（默认为循环支付）
	 * @product  affiliate_pay_type:自定义佣金设置
	 * @product  affiliate_pay_amount:金额/百分比
	 * @return  download_files:关联的下载数组@
	 * @download_files  id:文件id
	 * @download_files  title:显示文件名
	 * @return  hierarchy_cats:下载文件的分层数据@
	 * @hierarchy_cats  id:分类id
	 * @hierarchy_cats  name:分类名称
	 * @hierarchy_cats  files:存在的可用文件@
	 * @files  id:文件id
	 * @files  title:文件名
	 * @hierarchy_cats  child:子分类@
	 * @child  id:分类id
	 * @child  name:分类名称
	 * @child  files:存在的可用文件
	 * @pgrouplist  pgrouplist:显示分类列表@
	 * @return  api_type:接口类型
	 */
	public function editPage(Request $request)
	{
		return jsonrule($this->catalog->editPage((int) $request->input("id", $request->route("id") ?? 0), (int) ($request->input("type_view") ?? 1), $request->getScheme() . "://" . $request->getHost()));
	}
	/**
	 * @title 保存产品信息
	 * @description 保存产品基础信息数据和购买周期升降级等设置
	 * @url /admin/edit_product
	 * @author 萧十一郎
	 * @method POST
	 * @param .name:id type:int require:1 default: other: desc:产品ID
	 * @param .name:afpid type:int require:1 default: other: desc:产品推荐配置ID
	 * @param .name:type type:string require:1 default:1 other: desc:服务器类型：server,reselleraccount,hostingaccount,other
	 * @param .name:gid type:int require:1 default: other: desc:组ID
	 * @param .name:name type:string require:1 default: other: desc:产品名称
	 * @param .name:groupid type:string require:0 default: other: desc:显示分类
	 * @param .name:description type:string require:0 default: other: desc:产品描述信息
	 * @param .name:welcome_email type:int require:0 default: other: desc:产品开通邮件
	 * @param .name:hidden type:int require:0 default:null other: desc:是否隐藏产品
	 * @param .name:retired type:int require:0 default:null other: desc:是否下架产品
	 * @param .name:is_featured type:int require:0 default:null other: desc:是否突出显示
	 * @param .name:stock_control type:string require:0 default: other: desc:是否控制库存，库存控制(1:启用)默认0
	 * @param .name:qty type:int require:0 default: other: desc:产品库存
	 * @param .name:allow_qty type:string require:0 default: other: desc:选中复选框，如果客户在购买时，订购产品超过1个时，则允许客户自行指定（不需要单独配置）。
	 * @param .name:prorata_billing type:int require:0 default: other  desc:自定义结算日期(1:启用)，字段弃用
	 * @param .name:prorata_date type:int require:0 default: other: desc:结算日期(输入您希望从每月的几号开始结算费用)，字段弃用
	 * @param .name:prorata_charge_next_month  type:int require:0 default: other:  desc:下月结算(输入从每月几号后订购的产品，将安排在下个月的账单中一起收费)，字段弃用
	 * @param .name:clientscount  type:int require:0 default: other:  desc:clientscount单个客户购买此产品的数量
	 * @param .name:pay_type type:string require:0 default: other: desc:免费free，一次onetime，周期recurring（此字段与按小时和按天和试用必须有一个需要选中）
	 * @param .name:pay_hour_status type:string require:0 default: other: desc:是否支持按小时计费，on
	 * @param .name:pay_hour_cycle type:int require:1 default: other: desc:按小时计费的结算周期，小时
	 * @param .name:pay_day_status type:string require:0 default: other: desc:是否支持按天计费，on
	 * @param .name:pay_day_cycle type:int require:0 default: other: desc:按天计费的周期
	 * @param .name:pay_ontrial_status type:string require:0 default: other: desc:是否支持试用，on
	 * @param .name:pay_ontrial_cycle type:int require:0 default: other: desc:试用的时间，按小时为单位
	 * @param .name:pay_ontrial_condition type:array require:0 default: other: desc:试用的条件:
	 * @param .name:pay_ontrial_num type:array require:0 default: other: desc:试用数量
	 * @param .name:pay_ontrial_cycle_type type:array require:0 default: other: desc:试用时长单位 day hour
	 * @param .name:pay_method type:string require:1 default:prepayment other: desc:预付费/后付费  默认prepayment/postpaid
	 * @param .name:server_type type:string require:0 default: other: desc:产品模块名
	 * @param .name:server_group type:int require:0 default: other: desc:产品服务器组ID
	 * @param .name:packageconfigoption[1]-[24] type:array require:0 default: other: desc:产品配置数据
	 * @param .name:auto_setup type:string require:0 default: other: desc:无：手动开通，on：手动审核通过后自动开通，payment：当收到客户首付款时自动开通，order：当客户下单之后（未付款）立即自动开通
	 * @param .name:recurring_cycles type:int require:0 default: other: desc:循环周期限制(弃用)
	 * @param .name:auto_terminate_days type:int require:0 default: other: desc:自动删除/固定周期（弃用）
	 * @param .name:auto_terminate_email type:int require:0 default: other: desc:产品删除邮件配置
	 * @param .name:config_options_upgrade type:int require:0 default: other: desc:产品是否允许升级可配置选项 on
	 * @param .name:upgradeemail type:int require:0 default: other: desc:升级邮件配置
	 * @param .name:addfieldname type:string require:0 default: other: desc:添加的字段名称
	 * @param .name:addfieldtype type:string require:0 default:dropdown other: desc:添加的字段类型
	 * @param .name:addcustomfielddesc type:string require:0 default: other: desc:添加的字段描述
	 * @param .name:addfieldoptions type:string require:0 default: other: desc:添加字段的选项
	 * @param .name:addregexpr type:string require:0 default: other: desc:该字段的正则匹配
	 * @param .name:addadminonly type:string require:0 default: other: desc:选中为仅管理员可见
	 * @param .name:addrequired type:string require:0 default: other: desc:该字段必填，值为on时
	 * @param .name:addshoworder type:string require:0 default: other: desc:在订单上显示，值为on时
	 * @param .name:addshowinvoice type:string require:0 default: other: desc:在账单上显示，值为on时
	 * @param .name:addsortorder type:int require:0 default: other: desc:排序数值
	 * @param .name:addshowdetail type:int require:0 default: other: desc:在产品内页显示，值为on时
	 * @param .name:customfieldname type:array require:0 default: other: desc:修改的字段名称  eg. customfieldname['89'] = "新字段名"
	 * @param .name:customfieldtype type:array require:0 default:dropdown other: desc:修改的字段类型
	 * @param .name:customfielddesc type:array require:0 default: other: desc:修改的字段描述
	 * @param .name:customfieldoptions type:array require:0 default: other: desc:修改的字段的选项
	 * @param .name:customfieldregexpr type:array require:0 default: other: desc:修改的字段的正则匹配
	 * @param .name:customadminonly type:array require:0 default: other: desc:修改选中为仅管理员可见
	 * @param .name:customrequired type:array require:0 default: other: desc:修改该字段必填，值为on时
	 * @param .name:customshoworder type:array require:0 default: other: desc:修改在订单上显示，值为on时
	 * @param .name:customshowinvoice type:array require:0 default: other: desc:修改在账单上显示，值为on时
	 * @param .name:customshowdetail type:array require:0 default: other: desc:修改在产品内页显示，值为on时
	 * @param .name:customsortorder type:array require:0 default: other: desc:修改排序数值
	 * @param .name:configoptionlinks type:array require:0 default: other: desc:关联的可配置选项，一维数组，值为int型
	 * @param .name:upgradepackages type:array require:0 default: other: desc:可升级更改产品的数组，一维数组，值为int型
	 * @param .name:currency type:array require:0 default: other: desc:价格配置currency[货币id][周期/初装],如果用户没有输入需要传递-1.00
	 * @param .name:currency[1][onetime] type:float require:1 default: other: desc:1为货币id，一次性价格
	 * @param .name:currency[1][hour] type:float require:1 default: other: desc:小时价格
	 * @param .name:currency[1][day] type:float require:1 default: other: desc:按天价格
	 * @param .name:currency[1][ontrial] type:float require:1 default: other: desc:试用小时价格
	 * @param .name:currency[1][monthly] type:float require:1 default: other: desc:月付价格
	 * @param .name:currency[1][quarterly] type:float require:1 default: other: desc:季付价格
	 * @param .name:currency[1][semiannually] type:float require:1 default: other: desc:半年付价格
	 * @param .name:currency[1][annually] type:float require:1 default: other: desc:年付价格
	 * @param .name:currency[1][biennially] type:float require:1 default: other: desc:两年
	 * @param .name:currency[1][triennially] type:float require:1 default: other: desc:三年
	 * @param .name:currency[1][fourly] type:float require:1 default: other: desc:四年
	 * @param .name:currency[1][fively] type:float require:1 default: other: desc:五年
	 * @param .name:currency[1][sixly] type:float require:1 default: other: desc:六年
	 * @param .name:currency[1][sevenly] type:float require:1 default: other: desc:七年
	 * @param .name:currency[1][eightly] type:float require:1 default: other: desc:八年
	 * @param .name:currency[1][ninely] type:float require:1 default: other: desc:九年
	 * @param .name:currency[1][tenly] type:float require:1 default: other: desc:十年
	 * @param .name:currency[1][onetime] type:float require:1 default: other: desc:1为货币id，一次性初装价格
	 * @param .name:currency[1][hsetupfee] type:float require:1 default: other: desc:小时初装价格
	 * @param .name:currency[1][dsetupfee] type:float require:1 default: other: desc:天初装价格
	 * @param .name:currency[1][ontrialfee] type:float require:1 default: other: desc:试用小时初装价格
	 * @param .name:currency[1][msetupfee] type:float require:1 default: other: desc:月付初装价格
	 * @param .name:currency[1][qsetupfee] type:float require:1 default: other: desc:季付初装价格
	 * @param .name:currency[1][ssetupfee] type:float require:1 default: other: desc:半年付初装价格
	 * @param .name:currency[1][asetupfee] type:float require:1 default: other: desc:年付初装价格
	 * @param .name:currency[1][bsetupfee] type:float require:1 default: other: desc:两年初装价格
	 * @param .name:currency[1][tsetupfee] type:float require:1 default: other: desc:三年初装价格
	 * @param .name:currency[1][foursetupfee] type:float require:1 default: other: desc:四年初装价格
	 * @param .name:currency[1][fivesetupfee] type:float require:1 default: other: desc:五年初装价格
	 * @param .name:currency[1][sixsetupfee] type:float require:1 default: other: desc:六年初装价格
	 * @param .name:currency[1][sevensetupfee] type:float require:1 default: other: desc:七年初装价格
	 * @param .name:currency[1][eightsetupfee] type:float require:1 default: other: desc:八年初装价格
	 * @param .name:currency[1][ninesetupfee] type:float require:1 default: other: desc:九年初装价格
	 * @param .name:currency[1][tensetupfee] type:float require:1 default: other: desc:十年初装价格
	 *
	 * @param .name:affiliate_pay_type type:string require:1 default:0 other: desc:默认,百分比,percentage,固定数额,fixed,无佣金,none
	 * @param .name:affiliate_pay_amount type:string require:1 default:0.00 other: desc:推介支付金额
	 * @param .name:affiliateonetime type:string require:0 default:0 other: desc:一次性支付（默认为循环支付）,选中为1
	 *
	 * @param .name:host_show type:string require:0 default:0 other: desc:主机名显示 1是，0否默认
	 * @param .name:host_modify type:string require:0 default:0 other: desc:主机名修改 1是，0否默认
	 * @param .name:host_prefix type:string require:0 default:0 other: desc:主机名前缀
	 * @param .name:host_rule_upper type:string require:0 default:0 other: desc:主机名大写 1是，0否默认
	 * @param .name:host_rule_lower type:string require:0 default:0 other: desc:主机名小写 1是，0否默认
	 * @param .name:host_rule_num type:string require:0 default:0 other: desc:主机名数字 1是，0否默认
	 * @param .name:host_rule_len_num type:string require:0 default:0 other: desc:主机名长度 1是，0否默认
	 *
	 * @param .name:password_show type:string require:0 default:0 other: desc:密码显示 1是，0否默认
	 * @param .name:password_modify type:string require:0 default:0 other: desc:密码修改 1是，0否默认
	 * @param .name:password_rule_len_num type:string require:0 default:0 other: desc:密码长度 1是默认，0否
	 * @param .name:password_rule_upper type:string require:0 default:0 other: desc:密码大写 1是默认，0否
	 * @param .name:password_rule_lower type:string require:0 default:0 other: desc:密码小写 1是默认，0否
	 * @param .name:password_rule_num type:string require:0 default:0 other: desc:密码数字 1是默认，0否
	 * @param .name:password_rule_special type:string require:0 default:0 other: desc:密码特殊字符 1是，0否默认
	 * @param .name:is_truename type:int require:0 default:0 other: desc:是否开启实名
	 * @param .name:is_truename type:int require:0 default:0 other: desc:是否开启绑定手机
	 */
	public function edit(ProductEditRequest $request)
	{
		return $this->saveProductEdit($request->validated());
	}

	public function editResProduct(ProductEditRequest $request)
	{
		return $this->saveProductEdit($request->validated(), resource: true);
	}

	private function saveProductEdit(array $data, bool $resource = false)
	{
		try {
			$result = $this->editor->save($data, $this->lang, $resource);
		} catch (ProductEditException $e) {
			return $this->productEditError($e);
		}

		$resource = $result["resource"];
		$this->afterProductEdit($result["id"], $resource ? null : ($result["description"] ?: "什么都没修改"));
		return jsonrule(["status" => 200, "msg" => $resource ? "编辑成功" : lang("EDIT SUCCESS")]);
	}

	private function productEditError(ProductEditException $e)
	{
		$error = ["status" => $e->getCode(), "msg" => $e->getMessage()];
		return $e->navigation ? jsons($error) : jsonrule($error);
	}

	private function afterProductEdit(int $id, ?string $description = null): void
	{
		if ($description !== null) {
			try {
				active_log(sprintf($this->lang["Product_admin_edit"], $id, $description));
			} catch (\Throwable $e) {
				report($e);
			}
			try {
				hook("product_edit", ["pid" => $id]);
			} catch (\Throwable $e) {
				report($e);
			}
		}

		try {
			(new \app\common\logic\Product())->updateCache([$id]);
		} catch (\Throwable $e) {
			report($e);
		}
	}

	/**
	 * @title 保存产品库存
	 * @description 保存产品基础信息数据和购买周期升降级等设置
	 * @url /admin/edit_stock
	 * @author 萧十一郎
	 * @method POST
	 * @param .name:id type:int require:1 default: other: desc:产品ID
	 * @param .name:qty type:int require:1 default: other: desc:产品库存
	 */
	public function editStock(Request $request)
	{
		return jsonrule($this->writer->editStock($request->only(["id", "qty"])));
	}
	/**
	 * @title 获取上游产品成本价
	 * @description 接口说明:获取上游产品成本价
	 * @author wyh
	 * @url /admin/product/get_upstream_price
	 * @method GET
	 * @param name:pid type:int  require:0  default: other: desc:产品ID
	 * @return flag:折扣@
	 * @flag bates:折扣
	 * @flag type:1百分比、2固定金额
	 */
	public function getUpstreamPrice(Request $request)
	{
		return jsonrule($this->catalog->getUpstreamPrice((int) $request->input("pid")));
	}
	/**
	 * @title 选择类型
	 * @description 接口说明:选择类型
	 * @author 萧十一郎
	 * @url /admin/product/select_type
	 * @method POST
	 * @param name:type type:int  require:0  default: other: desc:type
	 */
	public function selectType(Request $request)
	{
		return jsonrule($this->catalog->selectType($request->input("type")));
	}
	/**
	 * @title 删除自定义字段
	 * @description 接口说明:删除自定义字段
	 * @author 萧十一郎
	 * @url /admin/product_del_custom
	 * @method POST
	 * @param name:id type:int  require:0  default: other: desc:自定义字段id
	 */
	public function delCustomField(Request $request)
	{
		return jsonrule($this->writer->delCustomField($request->input("id")));
	}
	/**
	 * @title 关联相关下载
	 * @description 接口说明:产品编辑页面关联相关下载
	 * @author 萧十一郎
	 * @url /admin/product_manage_downloads
	 * @method POST
	 * @param name:id type:int  require:0  default: other: desc:产品ID
	 * @param name:adddl type:int  require:0  default: other: desc:添加关联ID
	 * @param name:remdl type:int  require:0  default: other: desc:删除关联ID
	 */
	public function managedownloads(ProductManageDownloadsRequest $request)
	{
		$result = $this->writer->manageDownloads($request->validated());
		return $result === null ? null : jsonrule($result);
	}
	/**
	 * @title 返回可用文件列表
	 * @description 接口说明:返回可用文件列表
	 * @author lgd
	 * @url /admin/product_selectcates
	 * @method GET
	 * @param .name:productid type:int require:0 default: other: desc:产品id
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
	public function selectcates(Request $request)
	{
		$productid = (int) $request->input("productid");
		$logic_download = new \app\common\logic\Download();
		$cats_data["selectno"] = $logic_download->getCatsProduct($productid);
		$cats_data["select"] = $logic_download->getCatsProductselect($productid);
		return jsonrule(["status" => 200, "data" => $cats_data]);
	}
	/**
	 * @title 返回文件下载列表
	 * @description 接口说明:返回文件下载列表
	 * @author lgd
	 * @url /admin/product_downloadcates
	 * @method GET
	 * @param .name:productid type:int require:0 default: other: desc:产品id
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
	public function downloadcates(Request $request)
	{
		return jsonrule($this->catalog->downloadcates((int) $request->input("productid")));
	}
	/**
	 * @title 添加分类
	 * @description 接口说明:为下载添加分类
	 * @author 萧十一郎
	 * @url /admin/product_downloadcats
	 * @method POST
	 * @param name:catid type:int  require:0  default: other: desc:父ID
	 * @param name:title type:string  require:0  default: other: desc:标题，名称
	 * @param name:description type:int  require:0  default: other: desc:该下载分组的描述
	 */
	public function addDownloadcats(ProductDownloadCategoryRequest $request)
	{
		return jsonrule($this->writer->addDownloadCategory($request->validated()));
	}
	/**
	 * @title 添加文件,同时关联到产品中
	 * @description 接口说明:添加文件,同时关联到产品中
	 * @author 萧十一郎
	 * @url /admin/product_add_downloadflie
	 * @method POST
	 * @param name:uploadfile type:file  require:1  default: other: desc:上传的文件(单个文件)
	 * @param name:id type:int  require:1  default: other: desc:产品ID
	 * @param name:catid type:int  require:1  default: other: desc:分类id，不能为0，不能将文件添加到顶级分类
	 * @param name:title type:int  require:1  default: other: desc:文件标题/名称
	 * @param name:description type:int  require:0  default: other: desc:文件描述信息
	 */
	public function addDownloadFlie(ProductDownloadFileRequest $request)
	{
		return jsonrule($this->writer->addDownloadFile($request->validated()));
	}
	/**
	 * @title 产品分组列表页
	 * @description 接口说明:产品分组列表页(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:group_name type:string require:0 default:1 other: desc:按分组名搜索
	 * @return total:列表总数
	 * @return list:列表表数据@
	 * @list  group_name:分组名
	 * @list  pids:产品组列表
	 * @url /admin/product/productgroup
	 * @method GET
	 */
	public function groupList(Request $request)
	{
		return jsonrule($this->catalog->listDiscountGroups($request->only(["page", "limit", "order", "sort", "group_name"])));
	}
	/**
	 * @title 添加分组页面
	 * @description 接口说明:添加分组页面
	 * @author lgd
	 * @url /admin/product/add_productgrouppage
	 * @method GET
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 */
	public function addProductgroupPage()
	{
		return jsonrule($this->catalog->addProductgroupPage());
	}
	/**
	 * @title 添加分组
	 * @description 接口说明:添加分组
	 * @author 刘国栋
	 * @url /admin/product/add_productgroup
	 * @method POST
	 * @param .name:group_name type:string require:1 default:1 other: desc:分组名称
	 * @param .name:pids type:float require:1 default:1 other: desc:产品集(1,2,3)
	 */
	public function addProductgroup(Request $request)
	{
		return json($this->writer->addDiscountGroup($request->only(["group_name", "pids"]), $this->lang["Product_admin_addProductgroup"]));
	}
	/**
	 * @title 编辑分组页面
	 * @description 接口说明:编辑分组页面
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @throws
	 * @author lgd
	 * @url /admin/product/edit_productgrouppage
	 * @method get
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 * @return spg:分组@
	 * @spg id:组id groupname:组名 pids:产品集(1,2,3)@
	 */
	public function editProductgroupPage(Request $request)
	{
		return jsonrule($this->catalog->editProductgroupPage((int) $request->input("id")));
	}
	/**
	 * @title 编辑分组
	 * @description 接口说明:编辑分组
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @param .name:group_name type:string require:1 default:1 other: desc:分组名称
	 * @param .name:pids type:数组 require:1 default:1 other: desc:产品集(1,2,3)
	 * @throws
	 * @author lgd
	 * @url /admin/product/edit_productgroup
	 * @method post
	 */
	public function editProductgroup(Request $request)
	{
		try {
			return json($this->writer->editDiscountGroup($request->only(["id", "group_name", "pids"]), $this->lang["Product_admin_editProductgroup"]));
		} catch (\Exception $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 删除分组
	 * @description 接口说明:删除分组
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @throws
	 * @author lgd
	 * @url /admin/product/del_productgroup
	 * @method get
	 */
	public function delProductgroup(Request $request)
	{
		return jsonrule($this->writer->deleteDiscountGroup((int) $request->input("id"), $this->lang["Product_admin_delProductgroup"]));
	}
	/**
	 * @title 折扣列表
	 * @description 接口说明:折扣列表
	 * @author lgd
	 * @url /admin/product/zklist_page
	 * @method GET
	 * @return data:产品用户组@
	 * @data  id:用户组ID
	 * @data  group_name:用户分组名称
	 * @return  child:产品组项@
	 * @child  group_name:产品分组名称
	 * @child  type:1折扣2固定金额3优惠
	 * @child  bates:数值
	 */
	public function zklistPage()
	{
		return jsonrule(["status" => 200, "clientsgroup" => $this->catalog->discountGrid(), "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 编辑客户产品分组的金额
	 * @description 接口说明:编辑客户产品分组的金额
	 * @param .name:id type:int require:0  other: desc:分组ID
	 * @param .name:type type:int require:1 default:1 other: desc:类型1折扣2固定金额
	 * @param .name:bates type:float require:1 default:1 other: desc:数值
	 * @param .name:products type:int require:1 default:1 other: desc:产品组id
	 * @param .name:user type:int require:1 default:1 other: desc:客户组id
	 * @throws
	 * @author lgd
	 * @url /admin/product/edit_userproductgroup
	 * @method post
	 */
	public function editUserProductgroup(Request $request)
	{
		try {
			return json($this->writer->editDiscount($request->only(["id", "type", "bates", "products", "user"]), $this->lang));
		} catch (\Exception $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	/**
	 * @title 上游 API 列表
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function getApiList()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（上游 API 列表）"]);
	}

}
