<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\ResourcePool\ResourcePoolAccount;
use App\Services\Admin\ResourcePool\ResourcePoolAfterSales;
use App\Services\Admin\ResourcePool\ResourcePoolFinancialReports;
use App\Services\Admin\ResourcePool\ResourcePoolInspections;
use App\Services\Admin\ResourcePool\ResourcePoolOrders;

/**
 * @title 代理商
 */
class AgentController extends GetUserController
{
	/**
	 * @title 资源池登录信息
	 * @url /admin/agent/resourceinfo
	 * @method GET
	 * @return  username:账号
	 * @return  password:密码
	 */
	public function getResourceInfo()
	{
		return app(ResourcePoolAccount::class)->currentAccount();
	}
	/**
	 * @title 提交资源池登录信息
	 * @url /admin/agent/resourceinfo
	 * @method POST
	 * @param  .name:id type:int require:1 desc:API ID（编辑时才传）
	 * @param  .name:username type:string require:1 desc:账号
	 * @param  .name:password type:string require:1 desc:API密钥
	 */
	public function postResourceInfo()
	{
		return app(ResourcePoolAccount::class)->saveAccount($this->request->param());
	}

	/**
	 * @title 工单传递
	 * @url /admin/agent/resourceticketopen
	 * @method POST
	 * @param  .name:id type:int require:1 desc:API ID（编辑时才传）
	 * @param  .name:ticket_open type:int require:1 desc:是否开启工单传递:1是,0否
	 */
	public function postResourceTicketOpen()
	{
		return app(ResourcePoolAccount::class)->updateTicketPreference($this->request->param());
	}
	/**
	 * @title 测试链接
	 * @url /admin/agent/linktoresource
	 * @method POST
	 */
	public function postLinkToResource()
	{
		return app(ResourcePoolAccount::class)->connect();
	}

	/**
	 * @title 商品列表
	 * @url /admin/agent/products
	 * @param  .name:keyword type:mixed require:0 desc:关键字搜索
	 * @method GET
	 * @return products:列表@
	 * @products  id:
	 * @products  name：产品名称
	 * @products  gname:分类名称
	 * @products  qty:本地 库存
	 * @products  upstream_qty:上游 库存
	 * @products  host_count:数量 总
	 * @products  host_active:激活
	 * @products  type_zh：类型
	 * @products  billingcycle_zh:周期
	 * @products  product_price：价格
	 * @products  product_shopping_url：链接 本地
	 * @products  upstream_product_shopping_url：链接 上游
	 * @return  product_count:产品 总数
	 * @return  local_qty:本地 库存 总
	 * @return  upstream_qty:上游 库存 总
	 * @return  host_total:数量 总
	 * @return  host_active:激活 总
	 */
	public function getProducts()
	{
		return app(ResourcePoolOrders::class)->products();
	}
	/**
	 * @title 订单列表搜索页面
	 * @url admin/agent/ordersearchpage
	 * @method get
	 * @param .name:status type:int require:0 other: desc:订单状态
	 * @param .name:order_type type:int require:0 other: desc:订购类型
	 * @param .name:supplier_username type:string require:0  other: desc:卖家
	 */
	public function getOrderSearchPage()
	{
		return app(ResourcePoolOrders::class)->orderFilters($this->request->param());
	}
	/**
	 * @title 订单列表
	 * @description 接口说明:订单列表
	 * @url admin/agent/order
	 * @method GET
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:type type:string require:0  other: desc:订单类型order_type
	 * @param .name:value type:string require:0  other: desc:传返回的type的键
	 * @return  count:总数
	 * @return  rows:订单列表信息@
	 * @rows  id:资源池订单ID
	 * @rows  local_id:本地订单ID(跳转至订单内页以这个为准)
	 * @rows  local_hostid:本地产品ID(跳转至产品内页以这个为准)
	 * @rows  name:商品名称
	 * @rows  domain:主机名
	 * @rows  local_name:本地商品
	 * @rows  local_domain:本地主机
	 * @rows  product_type:产品类型
	 * @rows  dedicatedip:IP
	 * @rows  supplier_username:供应商用户名(卖家)
	 * @rows  agent_username:代理商用户名(买家?用户?)
	 * @rows  local_username:在代理商购买商品的客户 的 用户名(用户?)
	 * @rows  order_status:订单状态
	 * @rows  create_time:订购时间
	 * @rows  invoice_type_zh:订单类型
	 * @rows  billingcycle_zh:周期
	 * @rows  payment:代理商 在资源池处的支付方式
	 * @rows  local_payment: 客户在代理商处的支付方式
	 * @rows  order_notes:代理商 在资源池处的  客户备注
	 * @rows  local_order_notes:客户在代理商处的 客户备注
	 * @rows  i_status:订单支付状态：除了Unpaid外，其他都有退款按钮
	 * @rows  evaluation_id:评论ID,大于0代表已评论
	 * @rows  resource_amount:资源池购买价格
	 * @rows  current_rate:相对资源池货币汇率
	 * @rows  after_sale:售后记录信息(有此值，则显示 撤销申请；否则显示 售后申请)@
	 * @after_sale  id:售后申请记录ID，撤销申请传此值
	 * @rows  hosts:产品信息@
	 * @hosts  hostid:产品ID
	 * @hosts  local_hostid:本地产品ID(跳转以至产品内页以这个为准)
	 * @hosts  name:产品名称
	 * @hosts  domain:主机名
	 * @hosts  dedicatedip:IP
	 * @hosts  billingcycle:周期
	 * @hosts  firstpaymentamount:金额
	 * @hosts  type:产品类型
	 */
	public function getOrder()
	{
		return app(ResourcePoolOrders::class)->orders($this->request->param());
	}
	/**
	 * @title 续费订单列表搜索页面
	 * @url admin/agent/renewsearchpage
	 * @method get
	 * @param .name:status type:int require:0 other: desc:订单状态
	 * @param .name:supplier_username type:string require:0  other: desc:卖家
	 */
	public function getRenewSearchPage()
	{
		return app(ResourcePoolOrders::class)->renewalFilters();
	}
	/**
	 * @title 续费订单列表
	 * @description 接口说明:续费订单列表
	 * @url admin/agent/renew
	 * @method GET
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:type type:string require:0  other: desc:订单类型order_type
	 * @param .name:value type:string require:0  other: desc:传返回的type的键
	 * @return  count:总数
	 * @return  rows:订单列表信息@
	 * @rows  id:资源池账单ID
	 * @rows  name:商品名称
	 * @rows  domain:主机名
	 * @rows  dedicatedip:IP
	 * @rows  paid_time:续费时间
	 * @rows  amount:金额
	 * @rows  supplier_username:供应商用户名(卖家)
	 * @rows  payment:代理商 在资源池处的支付方式	 
	 * @rows  local_hostid:本地产品ID(跳转至产品内页以这个为准)
	 * @rows  local_name:本地商品
	 * @rows  local_domain:本地主机
	 * @rows  local_invoiceid:本地账单ID(跳转至账单内页以这个为准)
	 * @rows  local_username:在代理商购买商品的客户 的 用户名(用户?)
	 * @rows  local_payment: 客户在代理商处的支付方式
	 */
	public function getRenew()
	{
		return app(ResourcePoolOrders::class)->renewals($this->request->param());
	}
	/**
	 * @title 售后详情
	 * @url /admin/agent/afterSaleDetail
	 * @param .name:id type:int require:1 default:1 other: desc:after_sale.id
	 * @method GET
	 */
	public function getAfterSaleDetail()
	{
		return app(ResourcePoolAfterSales::class)->caseDetails($this->request->param());
	}
	/**
	 * @title 退款详情
	 * @url /admin/agent/refundDetail
	 * @param .name:id type:int require:1 default:1 other: desc:账单ID
	 * @method GET
	 */
	public function getRefundDetail()
	{
		return app(ResourcePoolAfterSales::class)->refundDetails($this->request->param());
	}
	/**
	 * @title 产品列表
	 * @url /admin/agent/host
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:keywords type:mix require:0 default: other: desc:关键字搜索
	 * @param .name:status type:mix require:0 default: other: desc:状态搜索
	 * @method GET
	 * @return  status:状态,搜索使用
	 * @return  rows:产品信息@
	 * @rows  id:
	 * @rows  name:商品名称
	 * @rows  domain:主机名
	 * @rows  dedicatedip:IP
	 * @rows  supplier_username:卖家
	 * @rows  agent_username:买家(工单先不要)
	 * @rows  order_status:状态
	 * @rows  create_time:订购时间
	 * @rows  amount:金额
	 * @rows  billingcycle_zh:周期
	 * @rows  local_hostid:本地产品ID(跳转至产品内页需要此参数)
	 * @rows  local_uid:本地客户ID(跳转至产品内页需要此参数)
	 * @rows  shop_name:店铺名称
	 */
	public function getHost()
	{
		return app(ResourcePoolOrders::class)->host($this->request->param());
	}
	/**
	 * @title 协查列表
	 * @description 接口说明:协查列表
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @param .name:keywords type:string require:0 default:1 other: desc:按关键字搜索
	 * @url /admin/agent/inspectionlists
	 * @method GET
	 * @return  lists:商品列表@
	 * @lists  id:
	 * @lists  username:买家
	 * @lists  dedicatedip:独立ip
	 * @lists  assignedips:分配ip
	 * @lists  create_time:提交时间
	 * @lists  status_zh:状态
	 * @lists  reason:驳回原因，当status==Cancelled时，才显示
	 */
	public function getInspectionLists()
	{
		return app(ResourcePoolInspections::class)->list($this->request->param());
	}
	/**
	 * @title 上传图片
	 * @description 一般图片上传
	 * @url         admin/agent/upload
	 * @method      POST
	 * @param       .name:image|file type:file require:1 default:0 other: desc:图片
	 * @return      savename:上传的文件路径
	 */
	public function postUpload()
	{
		return app(ResourcePoolInspections::class)->uploadImage();
	}
	/**
	 * @title 协查申请
	 * @description 接口说明:协查申请
	 * @url /admin/agent/resourceinspection
	 * @method POST
	 * @param .name:police type:int require:1 default:1 other: desc:警官姓名
	 * @param .name:agency type:int require:1 default:1 other: desc:执法机构
	 * @param .name:ip type:int require:1 default:1 other: desc:调取IP
	 * @param .name:orderid type:int require:1 default:1 other: desc:订单ID(这里只能选一个)
	 * @param .name:email type:int require:1 default:1 other: desc:邮件地址
	 * @param .name:phone type:int require:1 default:1 other: desc:联系电话
	 * @param .name:police_card type:int require:1 default:1 other: desc:警官证((调上传文件接口admin/agent/upload取返回值savename))
	 * @param .name:law type:int require:1 default:1 other: desc:法律文书(调上传文件接口admin/agent/upload取返回值savename)
	 */
	public function postResourceInspection()
	{
		return app(ResourcePoolInspections::class)->submit($this->request->param());
	}
	/**
	 * @title 匹配ip订单
	 * @description 接口说明:匹配ip订单
	 * @url /admin/agent/inspectionip
	 * @method GET
	 * @param .name:ip type:int require:1 default:1 other: desc:调取IP
	 * @return orders:订单信息@
	 * @orders id:订单ID
	 * @orders username:客户
	 * @orders companyname:公司名
	 * @orders dedicatedip:ip
	 * @orders assignedips:ip
	 * @orders create_time:订购时间
	 * @orders status_zh:状态，颜色
	 */
	public function getInspectionIp()
	{
		return app(ResourcePoolInspections::class)->matchingOrders($this->request->param());
	}
	/**
	 * @title 协查详情
	 * @description 接口说明:协查详情
	 * @url /admin/agent/inspectiondetail
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:协查ID
	 * @return  inspection:协查信息@
	 * @inspection  police:警官姓名
	 * @inspection  agency:执法机构
	 * @inspection  ip:调取IP
	 * @inspection  email:邮件地址
	 * @inspection  phone:联系电话
	 * @inspection  police_card:警官证
	 * @inspection  law:法律文书
	 * @inspection  status:状态：Pending待审核（默认），Active通过，Cancelled驳回
	 * @inspection  status_zh:状态：Pending待审核（默认），Active通过，Cancelled驳回
	 * @inspection  reason:驳回原因
	 * @return client:基础信息@
	 * @client  username:用户名
	 * @client  create_time:创建时间
	 * @client  lastlogin:最后登录时间
	 * @client  lastloginip:最后登录ip
	 * @client  register:注册天数
	 * @return agent:认证信息@
	 * @agent  name:姓名
	 * @agent  email:邮箱
	 * @agent  phone:电话
	 * @agent  address:地址
	 * @agent  company:公司名称
	 * @agent  company_address:公司地址
	 * @agent  business_license:营业执照
	 * @agent  img_one:身份证1
	 * @agent  img_two:身份证2
	 * @return  order:购买信息@
	 * @order  id:
	 * @order  name:名称
	 * @order  domain:主机名
	 * @order  type_zh:产品类型
	 * @order  dedicatedip:IP
	 * @order  status_zh:订单状态
	 * @order  create_time:订购时间
	 * @order  invoice_type_zh:订单类型
	 * @order  amount:金额
	 * @order  billingcycle_zh:周期
	 * @order  payment:付款方式
	 * @return  login:登录信息@
	 * @login  id:
	 * @login  create_time:
	 * @login  description:
	 * @login  user:
	 * @login  orgin:
	 */
	public function getInspectionDetail()
	{
		return app(ResourcePoolInspections::class)->details($this->request->param());
	}
	/**
	 * @title 退款
	 * @description 接口说明:退款
	 * @url /admin/agent/refund
	 * @method POST
	 * @param .name:invoiceid type:int require:1 default:1 other: desc:账单ID
	 * @param .name:amount type:int require:1 default:1 other: desc:退款金额
	 * @param .name:subtotal type:int require:1 default:1 other: desc:总金额
	 * @param .name:refund_reason type:string require:1 default:1 other: desc:退款原因
	 */
	public function postRefund()
	{
		return app(ResourcePoolAfterSales::class)->requestRefund($this->request->param());
	}
	/**
	 * @title 申请售后
	 * @description 接口说明:申请售后
	 * @url /admin/agent/aftersale
	 * @method POST
	 * @param .name:orderid type:int require:1 default:1 other: desc:订单ID
	 * @param .name:reason type:string require:1 default:1 other: desc:申请原因
	 * @param .name:agent_img[] type:array require:0 default:1 other: desc:申请附件(调上传文件接口admin/agent/upload取返回值savename),拼接成数组
	 */
	public function postAfterSale()
	{
		return app(ResourcePoolAfterSales::class)->openCase($this->request->param());
	}
	/**
	 * @title 撤销申请
	 * @description 接口说明:撤销申请
	 * @url /admin/agent/unaftersale
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:订单ID
	 */
	public function postUnAfterSale()
	{
		return app(ResourcePoolAfterSales::class)->cancelCase($this->request->param());
	}
	/**
	 * @title 基础信息
	 * @description 接口说明:基础信息
	 * @url /admin/agent/baseinfo
	 * @method GET
	 * @return total:总利润
	 * @return month:本月利润
	 * @return host_total:产品总数
	 * @return host_active:激活产品数
	 * @return currency:货币
	 * @return client:@
	 * @client credit:余额
	 * @client credit_limit:信用额
	 * @client credit_limit_balance:信用额余额
	 * @client prefix:货币前缀
	 */
	public function getBaseInfo()
	{
		return app(ResourcePoolFinancialReports::class)->overview();
	}
	/**
	 * @title 代理商日志
	 * @description 接口说明:代理商日志 TODO
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:desc type:int require:0 default:'' other: desc:描述
	 * @param .name:timer type:string require:0 default:'' other: desc:时间
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @url /admin/agent/agentLogs
	 * @method GET
	 * @return count:数量
	 * @return logs:日志@
	 * @logs id:id
	 * @logs create_time:时间
	 * @logs desc:描述
	 * @logs ip:ip
	 * @logs referer:来源
	 * @logs active_name:操作人
	 * @logs user_type_cn:操作人角色
	 */
	public function getAgentLogs()
	{
		return app(ResourcePoolFinancialReports::class)->logs($this->request->param());
	}
	/**
	 * @title 消费数据
	 * @description 接口说明:消费数据
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @param .name:start type:int require:1 default:10 other: desc:开始时间
	 * @param .name:end type:int require:1 default:10 other: desc:结束时间
	 * @param .name:type type:string require:1 default:10 other: desc:消费类型
	 * @param .name:gateway type:string require:1 default:10 other: desc:支付方式,传支付列表的name
	 * @url /admin/agent/consumption
	 * @method GET
	 * @return  rows:商品列表@
	 * @rows  id:账单
	 * @rows  subtotal:金额
	 * @rows  payment:支付方式
	 * @rows  paid_time:支付时间
	 * @rows  type:消费类型
	 * @rows  notes:备注
	 * @return gateways:支付列表@
	 */
	public function getConsumption()
	{
		return app(ResourcePoolFinancialReports::class)->consumption($this->request->param());
	}
	/**
	 * @title 收入概览
	 * @description 接口说明:收入概览
	 * @param .name:type type:string require:1 default:1 other: desc:week近一周,month本月,year全年
	 * @url /admin/agent/income
	 * @method GET
	 * @return  arr:收入数据,需要根据类型,进行相应显示
	 */
	public function getIncome()
	{
		return app(ResourcePoolFinancialReports::class)->income($this->request->param());
	}
	/**
	 * @title 产品信息
	 * @description 接口说明:产品信息
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:ASC,DESC
	 * @url /admin/agent/hostlists
	 * @method GET
	 * @return  rows:商品列表@
	 * @rows  id:
	 * @rows  name:产品名称
	 * @rows  dedicatedip:ip
	 * @rows  paid_time:支付时间
	 * @rows  nextduedate:到期时间
	 * @rows  billingcycle_zh:周期
	 * @rows  amount:售价
	 * @rows  cost:成本
	 * @rows  notes:备注
	 */
	public function getHostLists()
	{
		return app(ResourcePoolOrders::class)->hosts($this->request->param());
	}
	/**
	 * @title 工单列表
	 * @description 工单列表
	 * @param       .name:tid type:string require:0 default: other: desc:tid
	 * @param       .name:email type:string require:0 default: other: desc:邮件地址
	 * @param       .name:content type:string require:0 default: other: desc:主题/内容
	 * @param       .name:priority type:string require:0 default:all other: desc:优先级
	 * @param       .name:dptid type:int require:0 default: other: desc:部门id
	 * @param       .name:uid type:int require:0 default: other: desc:客户id
	 * @param       .name:status type:string require:0 default:all other: desc:状态
	 * @param       .name:limit type:int require:0 default:10 other: desc:条数
	 * @param       .name:page type:int require:0 default:1 other: desc:页数
	 * @return      .limit:每页条数
	 * @return      .page:当前页数
	 * @return      .sum:总条数
	 * @return      .max_page:最大页数
	 * @return      .list.id:工单id
	 * @return      .list.tid:工单tid
	 * @return      .list.uid:发起工单的用户id
	 * @return      .list.title:工单标题
	 * @return      .list.status:工单状态
	 * @return      .list.last_reply_time:最后回复时间戳
	 * @return      .list.flag_admin:标记的管理员名称
	 * @return      .list.department_name:部门名称
	 * @return      .list.user_name:发起工单的用户名
	 * @return      .list.format_time:格式化的最后回复时间
	 * @url         admin/agent/tickets
	 * @method      GET
	 */
	public function getTickets()
	{
		return app(ResourcePoolAfterSales::class)->tickets($this->request->param());
	}
	/**
	 * @title 供应商任务队列列表
	 * @description 接口说明: 供应商任务队列列表(重试调系统的重试接口)
	 * @url admin/agent/runmaplists
	 * @method GET
	 * @param .name:keywords type:string require:0 default: other: desc:搜索关键字
	 * @param .name:user type:string require:0 default: other: desc:用户名关键字
	 * @param .name:from_type type:int require:0 default: other: desc:来源类型 （100定时任务、200手动任务、300异步触发【订单】、400对接上游、500下游发起）
	 * @param .name:status type:int require:0 default: other: desc:状态 （1成功、0失败）
	 * @param .name:active_type type:int require:0 default: other: desc:来源类型 （1开通、2暂停、3解除暂停、4删除、5续费、6升降级）
	 * @param .name:status type:int require:0 default: other: desc:执行状态
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param .name:order type:string  require:0  default:create_time other: desc:排序字段
	 * @param .name:sort type:string  require:0  default:desc other: desc:desc/asc，倒叙/顺序
	 */
	public function getRunMapLists()
	{
		return app(ResourcePoolOrders::class)->supplierTasks($this->request->param());
	}
	/**
	 * @title 订单评价
	 * @description 接口说明:订单评价
	 * @url admin/agent/evaluation
	 * @method POST
	 * @param   .name:content type:string require:1 desc:评论内容
	 * @param   .name:type type:string require:1 desc:类型great好评middle中评bad差评
	 * @param   .name:score type:string require:1 desc:综合评价
	 * @param   .name:netword_score type:string require:1 desc:网络质量
	 * @param   .name:hardware_score type:string require:1 desc:硬件年限
	 * @param   .name:img type:array require:1 desc:图片
	 * @param   .name:id type:int require:1 desc:订单id
	 */
	public function postEvaluation()
	{
		return app(ResourcePoolAfterSales::class)->submitEvaluation($this->request->param());
	}
	/**
	 * @title 生成资源池jwt
	 * @url /admin/agent/token
	 * @method GET
	 * @return jwt:
	 */
	public function getToken()
	{
		return app(ResourcePoolAccount::class)->loginUrl();
	}
}
