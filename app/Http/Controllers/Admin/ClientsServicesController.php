<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Hosts\HostBilling;
use App\Services\Admin\Hosts\HostDetails;
use App\Services\Admin\Hosts\HostUpdate;
use App\Support\ThinkDbBridge;

/**
 * @title 后台产品页面
 * @description 接口说明
 */
class ClientsServicesController extends GetUserController
{
	/**
	 * @title 后台用户产品服务内页
	 * @description 接口说明:后台用户产品服务内页
	 * @author 萧十一郎
	 * @url /admin/clients_services
	 * @method GET
	 * @param  .name:uid type:number  require:0 default: other: desc:用户id
	 * @param  .name:hostselect type:number  require:0 default: other: desc:产品id
	 * @param  .name:productid type:number  require:0 default: other: desc:产品/服务id(此参数可不传)
	 * @return uid:用户id
	 * @return host_data:主机数据
	 * @host_data  id:主机id
	 * @host_data  id:主机id
	 * @host_data  orderid:订单id
	 * @host_data  productid:产品id
	 * @host_data  serverid:服务器id
	 * @host_data  regdate:开通时间
	 * @host_data  domain:主机名
	 * @host_data  payment:支付方式
	 * @host_data  firstpaymentamount:首付金额
	 * @host_data  amount:续费金额
	 * @host_data  billingcycle:周期
	 * @host_data  nextduedate:到期时间
	 * @host_data  nextinvoicedate:下次生成账单时间
	 * @host_data  termination_date:终止时间
	 * @host_data  completed_date:完成时间
	 * @host_data  domainstatus:主机状态
	 * @host_data  username:用户名
	 * @host_data  password:密码
	 * @host_data  notes:管理员备注
	 * @host_data  promoid:优惠码id
	 * @host_data  suspendreason:暂停原因
	 * @host_data  overideautosuspend:不要暂停直至
	 * @host_data  overidesuspenduntil:
	 * @host_data  dedicatedip:独立ip地址
	 * @host_data  assignedips:分配的ip地址
	 * @host_data  auto_terminate_end_cycle:到期后自动删除
	 * @host_data  auto_terminate_reason:自动删除原因
	 * @host_data  product_type:产品类型(hostingaccount:虚拟主机账户,reselleraccount:代理商账户,server:独服/VPS,other:其他服务,dcim:裸金属,dcimcloud云)
	 * @host_data  dcimid:DCIMID
	 * @host_data  os:当前操作系统
	 * @return hostid:主机id
	 * @return host_list:用户购买主机列表@
	 * @host_list  id:主机id
	 * @host_list  name:主机名
	 * @return product_list:可切换的产品/服务@
	 * @product_list  id:产品组id
	 * @product_list  groupname:组名称
	 * @product_list  list:产品组下产品列表@
	 * @list  id:产品id
	 * @list  gid:产品组id
	 * @list  name:产品名称
	 * @return server_list:服务器列表@
	 * @server_list id:服务器id
	 * @server_list id:服务器id
	 * @return products:产品信息@
	 * @products  id:产品ID
	 * @products  gid:产品组ID
	 * @products  type:产品类型
	 * @products  pay_type:产品周期
	 * @products  qty:库存
	 * @products  auto_setup:自动开通：order，下单后；payment：支付后；on：手动审核
	 * @return promo_data:可选优惠码@
	 * promo_data  id:优惠码id
	 * promo_data  code:优惠码code
	 * promo_data  type:优惠码类型
	 * promo_data  recurring:优惠码是否循环
	 * promo_data  value:优惠码值
	 * promo_data  promo_desc:优惠码显示描述
	 * @return  module_button:模块按钮输出@
	 * @module_button  type:默认(default),自定义(custom)
	 * @module_button  func:方法名
	 * @module_button  name:方法名
	 * @return module_admin_area:后台模块输出标签@
	 * @module_admin_area  name:标签名
	 * @module_admin_area  content:展示内容
	 * @return  custom_field:产品自定义字段数组@
	 * @custom_field  id:字段id
	 * @custom_field  fieldname:字段名
	 * @custom_field  fieldtype:字段类型
	 * @custom_field  fieldoptions:字段可选项
	 * @custom_field  dropdown_option:字段下拉项(当type为dropdown时生效)
	 * @custom_field  regexpr:正则判定（存在需要判定用户输入）
	 * @return custom_field_value:字段的值(字段id=>字段值)
	 * @return domain_status_list:状态列表
	 * @return gateways_list:可用支付网关列表@
	 * @gateways_list  name:网关名
	 * @gateways_list  title:标题
	 * @return dcim.group:服务器分组信息@
	 * @dcim.group  id:分组ID
	 * @dcim.group  name:分组名称
	 * @dcim.group  svg:分组svg
	 * @return  dcim.os:操作系统@
	 * @dcim.os  id:操作系统ID
	 * @dcim.os  name:操作系统名称
	 * @dcim.os  os_name:操作系统文件名称
	 * @dcim.os  ostype:操作系统类型(1windows0linux)
	 * @dcim.os  port:默认重装端口号
	 * @return dcim.auth.create:开通(on显示off不显示)
	 * @return dcim.auth.suspend:暂停(on显示off不显示)
	 * @return dcim.auth.unsuspend:解除暂停(on显示off不显示)
	 * @return dcim.auth.terminate:删除(on显示off不显示)
	 * @return dcim.auth.on:开机(on显示off不显示)
	 * @return dcim.auth.off:关机(on显示off不显示)
	 * @return dcim.auth.reboot:重启(on显示off不显示)
	 * @return dcim.auth.bmc:重置bmc(on显示off不显示)
	 * @return dcim.auth.kvm:kvm(on显示off不显示)
	 * @return dcim.auth.ikvm:ikvm(on显示off不显示)
	 * @return dcim.auth.vnc:vnc(on显示off不显示)
	 * @return dcim.auth.reinstall:重装系统(on显示off不显示)
	 * @return dcim.auth.rescue:救援系统(on显示off不显示)
	 * @return dcim.auth.crack_pass:重置密码(on显示off不显示)
	 * @return dcim.url:DCIM详情链接
	 * @return dcim.server_group:服务器分组ID
	 * @return module_upgrade:是否输出升降级
	 * @return zjmf_api.id:接口ID
	 * @return zjmf_api.name:接口名称
	 * @return module_power_status:是否请求电源状态
	 */
	public function index(\think\Request $request)
	{
		return jsonrule(app(HostDetails::class)->details($request->param(), $this->check1(...)));
	}
	/**
	 * @title 产品内页层级联动
	 * @description 接口说明: 产品内页层级联动
	 * @author xue
	 * @time 2020-07-23
	 * @url /admin/adminGetLinkAgeList
	 * @param  .name:uid type:int require:1 other: desc:客户id
	 * @param  .name:pid type:int require:1 other: desc:产品id
	 * @param  .name:cid type:int require:1 other: desc:层级联动最顶级配置项id
	 * @param  .name:sub_id type:int require:0 other: desc:当前选项id
	 * @method get
	 */
	public function adminGetLinkAgeList()
	{
		try {
			return jsons(["status" => 200, "msg" => "success", "data" => app(HostDetails::class)->linkedOptions($this->request, $this->user ?? [])]);
		} catch (\DomainException $error) {
			return jsons(["status" => 400, "msg" => $error->getMessage()]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => "请求失败"]);
		}
	}
	/**
	 * @title 获取产品列表
	 * @description 接口说明: 获取产品列表
	 * @author wyh
	 * @time 2020-07-23
	 * @url /admin/clients_services/get_product_list
	 * @method get
	 */
	public function getProductList()
	{
		$data = ["product_list" => getProductList()];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 保存用户产品
	 * @description 接口说明:保存用户产品
	 * @author 萧十一郎
	 * @url /admin/clients_services/info
	 * @method POST
	 * @param  .name:hostid type:number require:1 other: desc:主机id
	 * @param  .name:productid type:number require:1 other: desc:产品id(不更改产品时和之前产品一样)
	 * @param  .name:regdate type:number require:1 other: desc:时间戳，开通时间
	 * @param  .name:firstpaymentamount type:float require:0 default:0.00 other: desc:首付金额
	 * @param  .name:serverid type:number require:0 other: desc:服务器--传id
	 * @param  .name:domain type:number require:0 other: desc:主机名
	 * @param  .name:amount type:float require:0 other: default:0.00 desc:续费金额
	 * @param  .name:nextduedate type:int require:1 other: desc:下次到期时间(不修改时两字段相同)
	 * @param  .name:termination_date type:int require:0 other: desc:终止时间
	 * @param  .name:username type:string require:0 other: desc:用户名
	 * @param  .name:password type:string require:0 other: desc:密码
	 * @param  .name:billingcycle type:string require:1 other: desc:周期
	 * @param  .name:payment type:string require:1 other: desc:支付方式
	 * @param  .name:domainstatus type:string require:1 other: desc:主机状态(Pending,Active,Completed,Suspended,Terminated,Cancelled,Fraud)
	 * @param  .name:promoid type:number require:0 other: desc:优惠码id
	 * @param  .name:dedicatedip type:string require:0 other: desc:独立ip地址
	 * @param  .name:assignedips type:string require:0 other: desc:分配的ip地址
	 * @param  .name:overideautosuspend type:int require:0 other: desc:修改暂停时间(1,0)
	 * @param  .name:overidesuspenduntil type:int require:0 other: desc:暂停时间戳
	 * @param  .name:auto_terminate_end_cycle type:int require:0 other: desc:到期后自动删除 1,0（会将产品处理为存在取消请求）
	 * @param  .name:auto_terminate_reason type:string require:0 other: desc:到期自动删除原因
	 * @param  .name:notes type:string require:0 other: desc:管理员备注
	 * @param  .name:configoption type:array require:0 other: desc:可配置选项数组eg.configoption[12]
	 * @param  .name:custom type:array require:0 other: desc:自定义字段eg.custom[16]
	 * @param  .name:auto_recalcre_curring_price type: require:0 other: desc:重新计算价格选项框，1|0
	 * @param  .name:other type: require:0 other: desc:其他模块标签输出的input框数据
	 * @param  .name:dcimid type:int require:0 other: desc:关联ID(产品为魔方云,dcim,代理产品可修改)
	 * @param  .name:initiative_renew type:int require:0 other: desc:是否自动续费
	 */
	public function postInfo(\think\Request $request)
	{
		return jsonrule(app(HostUpdate::class)->save($request->param(), $this->check1(...), $this->lang));
	}
	/**
	 * @title 转移产品和服务
	 * @description 接口说明:转移产品和服务
	 * @author wyh
	 * @url /admin/clients_services/transfer
	 * @method POST
	 * @param  .name:transfer_uid type:number require:1 other: desc:接收用户id
	 * @param  .name:hostid type:number require:1 other: desc:产品id
	 */
	public function postTransfer(\think\Request $request)
	{
		$param = $request->param();
		$transfer_uid = intval($param["transfer_uid"] ?? 0);
		$hostid = intval($param["hostid"] ?? 0);
		if (empty($transfer_uid)) {
			return jsonrule(["status" => 400, "msg" => "接收用户不能为空"]);
		}
		if (empty($hostid)) {
			return jsonrule(["status" => 400, "msg" => "产品不能为空"]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,uid,productid")->find($hostid);
		if (empty($host_data)) {
			return jsonrule(["status" => 400, "msg" => "产品未找到"]);
		}
		$uid = $host_data["uid"];
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
		}
		$trans_client_data = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->find($transfer_uid);
		if (empty($trans_client_data)) {
			active_log(sprintf(($this->lang["ClientsServices_admin_postTransfer_fail2"] ?? "转移产品#%d失败，原客户#%d，接收客户#%d不存在"), $hostid, $uid, $transfer_uid), $uid);
			return jsonrule(["status" => 400, "msg" => "接收用户不存在"]);
		}
		if ($uid == $transfer_uid) {
			active_log(sprintf(($this->lang["ClientsServices_admin_postTransfer_fail"] ?? "转移产品#%d失败，原客户#%d与接收客户#%d相同"), $hostid, $uid, $transfer_uid), $uid);
			return jsonrule(["status" => 400, "msg" => "用户相同，不能转移"]);
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$renew_logic = new \app\common\logic\Renew();
			$renew_logic->deleteRenewInvoice($hostid);
			$upgrade_logic = new \app\common\logic\Upgrade();
			$upgrade_logic->deleteUpgradeInvoices($hostid);
			$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("c.id as invoice_id")->leftJoin("orders b", "a.orderid = b.id")->leftJoin("invoices c", "b.invoiceid = c.id")->where("a.id", $hostid)->where("c.status", "Unpaid")->where("c.type", "<>", "credit_limit")->select()->toArray();
			$invoice_ids = array_column($hosts, "invoice_id");
			\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->update(["delete_time" => time()]);
			\App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->update(["uid" => $transfer_uid]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => "转移产品失败"]);
		}
		active_log(sprintf(($this->lang["ClientsServices_admin_postTransfer"] ?? "转移产品#%d，从客户#%d至客户#%d"), $hostid, $uid, $transfer_uid), $uid);
		active_log(sprintf(($this->lang["ClientsServices_admin_postTransfer_suffer"] ?? "接收产品#%d，从客户#%d至客户#%d"), $hostid, $uid, $transfer_uid), $transfer_uid);
		return jsonrule(["status" => 200, "msg" => "转移产品成功"]);
	}
	/**
	 * @title 删除产品和服务
	 * @description 接口说明:删除产品和服务
	 * @author 萧十一郎
	 * @url /admin/clients_services/host
	 * @method DELETE
	 * @param  .name:hostid[] type:number|array require:1 other: desc:主机id
	 */
	public function deleteHost(\think\Request $request)
	{
		$param = $request->param();
		$hids = $param["hostid"] ?? [];
		if (empty($hids)) {
			return jsonrule(["status" => 400, "msg" => "主机id不能为空"]);
		}
		if (!is_array($hids)) {
			$hostids = [$hids];
		} else {
			$hostids = $hids;
		}
		foreach ($hostids as $hostid) {
			$host_data = \App\Support\ThinkDbBridge::name("host")->find($hostid);
			if (empty($host_data)) {
				return jsonrule(["status" => 406, "msg" => "未找到该主机"]);
			}
			$productid = $host_data["productid"];
			$uid = $host_data["uid"];
			if (!$this->check1($uid)) {
				return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
			}
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$host_datas = [];
			foreach ($hostids as $hostid) {
				$host_data = \App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->find();
				$host_datas[] = $host_data;
				\App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->delete();
				\App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->delete();
				$custom_data = \App\Support\ThinkDbBridge::name("customfields")->field("id")->where("type", "product")->where("relid", $productid)->select()->toArray();
				$custom_data_ids = array_column($custom_data, "id");
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $custom_data_ids)->where("relid", $hostid)->delete();
				$invoice_logic = new \app\common\logic\Invoices();
				$invoice_logic->cancelInvoices($hostid);
				\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("hid", $hostid)->update(["hid" => 0]);
			}
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			foreach ($hostids as $hostid) {
				$host_data = \App\Support\ThinkDbBridge::name("host")->find($hostid);
				$productid = $host_data["productid"];
				$uid = $host_data["uid"];
				active_log_final(sprintf($this->lang["ClientsServices_admin_deleteHost_success"], $hostid, $uid, $productid), $uid, 2, $hostid);
			}
			return jsonrule(["status" => 406, "msg" => "删除产品失败"]);
		}
		foreach ($host_datas as $host_data) {
			$productid = $host_data["productid"];
			$uid = $host_data["uid"];
			active_log_final(sprintf($this->lang["ClientsServices_admin_deleteHost_success"], $hostid, $uid, $productid), $uid, 2, $hostid);
		}
		return jsonrule(["status" => 200, "msg" => "删除成功"]);
	}
	/**
	 * @title 产品续费
	 * @description 接口说明: 产品续费
	 * @author wyh
	 * @url /admin/clients_services/host_renew
	 * @method get
	 * @param  .name:hostid type:number require:1 other: desc:主机id,可传单个值hostid
	 * @param  .name:billingcycles type:number require:0 other: desc:周期，可选参数
	 */
	public function hostRenew()
	{
		return jsonrule(app(HostBilling::class)->renew($this->request->param(), fn ($hid) => $this->check1(0, $hid)));
	}
	/**
	 * @title 结算批量续费（页面）
	 * @description 接口说明:返回状态码200,没有data.invoiceid:不需要跳转支付，跳转回产品列表页。存在data.invoiceid:跳转支付页面（获取网关支付页面数据 /start_pay）
	 * @author wyh
	 * @time 2020-12-01
	 * @url /admin/clients_services/host_batch_renew_page
	 * @method POST
	 * @param .name:uid type:array require:1 default: other: desc:客户ID
	 * @param .name:host_ids type:array require:1 default: other: desc:批量续费的产品数组
	 * @param .name:cycles[产品ID] type:array require:0 default: other: desc:(可选参数,第一次不传,在续费页面修改周期时传递此值)批量续费的产品周期:cycles[38] = 'monthly'
	 * @param .name:amount[产品ID] type:array require:1 default: other: desc:产品金额（管理员可自定义）
	 * @return currency:货币信息
	 * @return hosts:产品信息@
	 * @hosts id:产品ID
	 * @hosts name:名称
	 * @hosts nextduedate
	 * @hosts billingcycle
	 * @hosts amount
	 * @hosts nextduedate_renew
	 * @hosts allow_billingcycle:产品所有可用周期@
	 * @allow_billingcycle billingcycle:周期
	 * @allow_billingcycle billingcycle_zh:
	 * @return total:总价
	 * @return credit:余额
	 */
	public function postBatchRenewPage()
	{
		return jsonrule(app(HostBilling::class)->batchRenewalQuote($this->request->param(), $this->user ?? []));
	}

	/**
	* @title 结算批量续费
	* @description 接口说明:结算批量续费
	* @author wyh
	* @time 2020-12-01
	* @url /admin/clients_services/host_batch_renew
	* @method POST
	* @param .name:uid type:int require:1 default: other: desc:客户ID
	@param .name:type type:string require:1 default: other: desc:credit使用余额,mark标记支付,only仅创建账单
	* @param .name:host_ids type:array require:1 default: other: desc:批量续费的产品数组
	* @param .name:cycles[产品ID] type:array require:1 default: other: desc:相应周期数组 change_cycle[38] = 'monthly'
	* @param .name:amount[产品ID] type:array require:1 default: other: desc:产品金额（管理员可自定义）
	* @return invoiceid:(调用标记已支付admin/invoice/paid)
	*/
	public function postBatchRenew()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		return jsonrule(app(HostBilling::class)->batchRenew($this->request->param(), $this->user ?? []));
	}
	/**
	 * @title 向账单使用余额 页面
	 * @description 接口说明:向账单使用余额 页面
	 * @author wyh
	 * @time 2020-12-01
	 * @url /admin/clients_services/apply_credit_page
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:uid type:float require:1 default: other: desc:客户ID
	 */
	public function getApplyCreditPage()
	{
		return jsonrule(app(HostBilling::class)->creditSummary($this->request->param(), $this->user ?? []));
	}
	/**
	 * @title 向账单使用余额
	 * @description 接口说明:添加后需要重刷账单
	 * @author wyh
	 * @time 2020-12-01
	 * @url /admin/clients_services/apply_credit
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:uid type:float require:1 default: other: desc:客户ID
	 */
	public function applyCredit(\think\Request $request)
	{
		return jsons(app(HostBilling::class)->applyCredit($request->param(), $this->user ?? []));
	}
	/**
	 * @title 暂停产品页面
	 * @description 接口说明: 暂停产品页面
	 * @author wyh
	 * @url /admin/clients_services/host_suspend
	 * @method get
	 * @param  .name:hostid type:number require:1 other: desc:主机id,可传单个值hostid
	 */
	public function suspendPage()
	{
		$params = $this->request->param();
		$hostid = isset($params["hostid"]) ? intval($params["hostid"]) : "";
		if (!$hostid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->check1(0, $hostid)) {
			return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("suspendreason")->where("id", $hostid)->find();
		$parts = explode("-", (string) ($host_data["suspendreason"] ?? ""));
		$host_data["suspendreason_type"] = $parts[0] ?: "";
		$host_data["suspendreason"] = ($parts[1] ?? "") ?: "";
		$data = [];
		$data["host"] = $host_data;
		$data["reason"] = config("host_suspend");
		$data["hostid"] = $hostid;
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 暂停产品(仅改变数据库数据,不做模块动作20211213改)
	 * @description 接口说明: 暂停产品(仅改变数据库数据,不做模块动作20211213改)
	 * @author wyh
	 * @url /admin/clients_services/host_suspend
	 * @method post
	 * @param  .name:id type:number require:1 other: desc:主机id
	 * @param  .name:reason type:string require:1 other: desc:原因
	 * @param  .name:reason_type type:string require:1 other: desc:类型
	 */
	public function suspend()
	{
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		$reason = $param["reason"] ?? "";
		$reason_type = $param["reason_type"] ?? "";
		if ($reason_type == "other" && empty($reason)) {
			return jsonrule(["status" => 400, "msg" => "请填写暂停原因!"]);
		}
		$arr = ["flow" => "用量超额", "due" => "到期", "uncertifi" => "未实名认证", "other" => "其他"];
		if (!is_string($reason_type) || !isset($arr[$reason_type]) || !is_string($reason)) {
			return jsonrule(["status" => 400, "msg" => "暂停原因无效"]);
		}
		if ($reason_type != "other") {
			$reason = $arr[$reason_type];
		}
		$result = ThinkDbBridge::transaction(function () use ($id, $reason_type, $reason): array {
			$host = ThinkDbBridge::name("host")->where("id", $id)->lock()->find();
			if (!$host) {
				return ["status" => 400, "msg" => "产品不存在"];
			}
			if (!$this->mayAccessClientId((int) $host["uid"], lock: true)) {
				return ["status" => 400, "msg" => lang("NOT_USER_ID")];
			}
			ThinkDbBridge::name("host")->where("id", $id)->where("uid", $host["uid"])->update([
				"domainstatus" => "Suspended", "suspendreason" => $reason_type . "-" . $reason, "suspend_time" => time(),
			]);
			return ["status" => 200, "msg" => "请求成功"];
		});
		return jsonrule($result);
	}
	/**
	 * @title 搜索用户
	 * @description 接口说明:搜索用户
	 * @author 萧十一郎
	 * @url /admin/clients_services/searchclient
	 * @method POST
	 * @param  .name:client_id type:string require:0 other: desc:搜索关键字(id，email，username)
	 * @return client_list:客户列表@
	 * @client_list  id:
	 * @client_list  email:邮箱
	 * @client_list  username:用户名
	 */
	public function postSearchClient(\think\Request $request)
	{
		$param = $request->param();
		$client_id = !empty($param["client_id"]) ? intval($param["client_id"]) : "";
		if (!$this->check($client_id)) {
			return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
		}
		$client_list = \App\Support\ThinkDbBridge::name("clients")->field("email,username,id")->where(function ($query) use($client_id) {
			if ($client_id) {
				$query->where("email", "LIKE", $client_id)->whereOr("id", $client_id)->whereOr("username", $client_id);
			}
		})->select()->toArray();
		$returndata = [];
		$returndata["client_list"] = $client_list;
		active_log(sprintf($this->lang["ClientsServices_admin_postSearchClient"], $client_id));
		return jsonrule(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 升降级可配置项
	 * @description 接口说明: 升降级可配置项
	 * @author wyh
	 * @time 2020-07-23
	 * @url /admin/clients_services/upgrade_config
	 * @method post
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:configoption[配置项ID] type:string require:1 default:1 other: desc:所选择的子项ID,拉条传数量(当所有配置项都无变化时,不请求接口)
	 */
	public function upgradeConfig()
	{
		return jsonrule(app(HostUpdate::class)->upgradeConfig($this->request, fn ($hid) => $this->check1(0, $hid)));
	}
	/**
	 * @title 退款页面
	 * @description 接口说明: 退款页面
	 * @author wyh
	 * @time 2020-12-10
	 * @url /admin/clients_services/refund_page
	 * @method GET
	 * @param  .name:hid type:int require:1 other: desc:主机id(产品ID)
	 * @return  invoices:账单@
	 * @invoices  id:
	 * @invoices  subtotal:金额
	 * @invoices  type:类型
	 * @invoices  type_zh:类型
	 * @return  currency:货币
	 * @return  refund_method:退款方案
	 * @return  refund_type:退款类型
	 * @return  refund_amount:可退款金额
	 */
	public function getRefundPage()
	{
		return jsonrule(app(HostBilling::class)->refundSummary($this->request->param(), $this->user ?? []));
	}
	/**
	 * @title 退款
	 * @description 接口说明: 退款
	 * @author wyh
	 * @time 2020-12-10
	 * @url /admin/clients_services/refund
	 * @method POST
	 * @param  .name:hid type:int require:1 other: desc:主机id(产品ID)
	 * @param  .name:refund_method type:string require:1 other: desc:退款方案:'day'=>'按天计算','full'=>'全额退款','custom'=>'自定义'
	 * @param  .name:refund_type type:string require:1 other: desc:退款类型:'addascredit'=>'退款至余额','only'=>'仅标记退款'
	 * @param  .name:amount type:string require:0 other: desc:退款金额(仅自定义传此参数)
	 */
	public function refund()
	{
		return jsonrule(app(HostBilling::class)->refund($this->request->param(), $this->user ?? []));
	}


	/**
	 * @title 客户产品升级
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function upgradeProduct()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（客户产品升级）"]);
	}

}
