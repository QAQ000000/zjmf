<?php

namespace App\Http\Controllers\Admin;

use App\Services\Dcim\Admin\PhysicalHostOperations;
use App\Services\Dcim\Admin\BandwidthPackages;
use App\Services\Dcim\Admin\ServerConnections;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\AdminClientScope;

/**
 * @title 后台对接DCIM管理
 * @description 接口说明
 */
class DcimController extends AdminBaseController
{
	/**
	 * @title 添加服务器
	 * @url /admin/dcim/server
	 * @method  POST
	 */
	public function addServer()
	{
		return app(ServerConnections::class)->addServer($this->lang);
	}
	/**
	 * @title 修改服务器
	 * @url /admin/dcim/server
	 * @method  PUT
	 */
	public function editServer()
	{
		return app(ServerConnections::class)->editServer($this->lang);
	}
	/**
	 * @title 服务器详情
	 * @url /admin/dcim/server/:id
	 * @method  GET
	 */
	public function serverDetail($id)
	{
		return app(ServerConnections::class)->serverDetail($id);
	}
	/**
	 * @title 删除服务器
	 * @url /admin/dcim/server
	 * @method  DELETE
	 */
	public function delServer()
	{
		return app(ServerConnections::class)->delServer($this->lang);
	}
	/**
	 * @title 服务器列表
	 * @url /admin/dcim/server
	 * @method  GET
	 */
	public function serverList(?array $query = null)
	{
		return app(ServerConnections::class)->serverList($query ?? $this->request->get());
	}
	/**
	 * @title 获取服务器状态
	 * @url /admin/dcim/server/:id/status
	 * @method  GET
	 */
	public function refreshServerStatus($id)
	{
		return app(ServerConnections::class)->refreshServerStatus($id);
	}
	/**
	 * @title 刷新所有服务器状态
	 * @url /admin/dcim/server/status
	 * @method  GET
	 */
	public function refreshAllServerStatus()
	{
		return app(ServerConnections::class)->refreshAllServerStatus();
	}
	/**
	 * @title 流量包/重装下单记录
	 * @url /admin/dcim/buy_record
	 * @method  GET
	 */
	public function listBuyRecord(?array $query = null)
	{
		return app(BandwidthPackages::class)->listBuyRecord(AdminClientScope::restrictedClientIds($this->authenticatedAdmin), $query ?? $this->request->get());
	}
	/**
	 * @title 删除购买记录
	 * @url /admin/dcim/buy_record
	 * @method  DELETE
	 */
	public function delRecord()
	{
		return app(BandwidthPackages::class)->delRecord($this->lang, AdminClientScope::restrictedClientIds($this->authenticatedAdmin));
	}

	/**
	 * @title 流量包列表
	 * @url /admin/dcim/flowpacket
	 * @method  GET
	 */
	public function listFlowPacket(?array $query = null)
	{
		return app(BandwidthPackages::class)->listFlowPacket($query ?? $this->request->get());
	}
	/**
	 * @title 添加流量包页面
	 * @url /admin/dcim/flowpacket_page
	 * @method  GET
	 */
	public function addFlowPacketPage()
	{
		return app(BandwidthPackages::class)->addFlowPacketPage();
	}
	/**
	 * @title 修改流量包页面
	 * @url /admin/dcim/flowpacket_page/:id
	 * @method  GET
	 */
	public function editFlowPacketPage($id)
	{
		return app(BandwidthPackages::class)->editFlowPacketPage($id);
	}
	/**
	 * @title 添加流量包
	 * @url /admin/dcim/flowpacket
	 * @method  POST
	 */
	public function addFlowPacket()
	{
		return app(BandwidthPackages::class)->addFlowPacket($this->lang);
	}
	/**
	 * @title 修改流量包
	 * @url /admin/dcim/flowpacket
	 * @method  PUT
	 */
	public function editFlowPacket()
	{
		return app(BandwidthPackages::class)->editFlowPacket($this->lang);
	}
	/**
	 * @title 删除流量包
	 * @url /admin/dcim/flowpacket
	 * @method  DELETE
	 */
	public function delFlowPacket()
	{
		return app(BandwidthPackages::class)->delFlowPacket($this->lang);
	}
	/**
	 * @title 开机
	 * @url /admin/dcim/on
	 * @method  POST
	 */
	public function on()
	{
		return app(PhysicalHostOperations::class)->on();
	}
	/**
	 * @title 关机
	 * @url /admin/dcim/off
	 * @method  POST
	 */
	public function off()
	{
		return app(PhysicalHostOperations::class)->off();
	}
	/**
	 * @title 重启
	 * @url /admin/dcim/reboot
	 * @method  POST
	 */
	public function reboot()
	{
		return app(PhysicalHostOperations::class)->reboot();
	}
	/**
	 * @title 重置BMC
	 * @url /admin/dcim/bmc
	 * @method  POST
	 */
	public function bmc()
	{
		return app(PhysicalHostOperations::class)->bmc();
	}

	/**
	 * @title 获取kvm
	 * @url /admin/dcim/kvm
	 * @method  POST
	 */
	public function kvm()
	{
		return app(PhysicalHostOperations::class)->kvm();
	}
	/**
	 * @title 获取ikvm
	 * @url /admin/dcim/ikvm
	 * @method  POST
	 */
	public function ikvm()
	{
		return app(PhysicalHostOperations::class)->ikvm();
	}
	/**
	 * @title 下载java文件
	 * @url /admin/dcim/download
	 * @method  POST
	 */
	public function download()
	{
		return app(PhysicalHostOperations::class)->download();
	}
	/**
	 * @title 重装系统
	 * @url /admin/dcim/reinstall
	 * @method  POST
	 */
	public function reinstall()
	{
		return app(PhysicalHostOperations::class)->reinstall($this->authenticatedAdmin);
	}
	/**
	 * @title 获取重装,救援系统,重置密码进度
	 * @url /admin/dcim/resintall_status
	 * @method  GET
	 */
	public function getReinstallStatus()
	{
		return app(PhysicalHostOperations::class)->getReinstallStatus($this->authenticatedAdmin);
	}
	/**
	 * @title 救援系统
	 * @url /admin/dcim/rescue
	 * @method  POST
	 */
	public function rescue()
	{
		return app(PhysicalHostOperations::class)->rescue();
	}
	/**
	 * @title 重置密码
	 * @url /admin/dcim/crack_pass
	 * @method  POST
	 */
	public function crackPass()
	{
		return app(PhysicalHostOperations::class)->crackPass();
	}
	/**
	 * @title 获取用量信息
	 * @url /admin/dcim/traffic_usage
	 * @method  GET
	 */
	public function getTrafficUsage()
	{
		return app(PhysicalHostOperations::class)->getTrafficUsage($this->authenticatedAdmin);
	}
	/**
	 * @title 取消重装,救援,重置密码
	 * @url /admin/dcim/cancel_task
	 * @method  POST
	 */
	public function cancelReinstall()
	{
		return app(PhysicalHostOperations::class)->cancelReinstall();
	}
	/**
	 * @title 重装解除暂停
	 * @url /admin/dcim/unsuspend_reinstall
	 * @method  POST
	 */
	public function unsuspendReload()
	{
		return app(PhysicalHostOperations::class)->unsuspendReload();
	}
	/**
	 * @title 获取流量图信息
	 * @url /admin/dcim/trafiic
	 * @method  POST
	 */
	public function traffic()
	{
		return app(PhysicalHostOperations::class)->traffic($this->authenticatedAdmin);
	}
	/**
	 * @title 获取novnc
	 * @url /admin/dcim/novnc
	 * @method  POST
	 */
	public function novnc()
	{
		return app(PhysicalHostOperations::class)->novnc($this->authenticatedAdmin);
	}
	/**
	 * @title novnc页面
	 * @url /admin/dcim/novnc
	 * @method  GET
	 */
	public function novncPage()
	{
		return app(PhysicalHostOperations::class)->novncPage();
	}
	/**
	 * @title 获取DCIM产品详情
	 * @url /admin/dcim/detail
	 * @method  GET/POST
	 */
	public function detail()
	{
		return app(PhysicalHostOperations::class)->detail($this->authenticatedAdmin);
	}

	/**
	 * @time 2020-05-27
	 * @title 获取销售服务器
	 * @description 获取销售服务器
	 * @url /admin/dcim/sales
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:100
	 * @param   .name:group type:int require:0 desc:分组
	 * @param   .name:status type:int require:0 desc:状态(1空闲3正常) 
	 * @param   .name:search type:string require:0 desc:搜索IP 
	 * @return  list:列表数据@
	 * @list  id:DCIM服务器ID
	 * @list  wltag:标签
	 * @list  typename:型号
	 * @list  group_name:分组
	 * @list  mainip:主IP
	 * @list  ip_num:IP数量
	 * @list  in_bw:进带宽
	 * @list  out_bw:出带宽
	 * @list  remarks:备注
	 * @list  status:状态(1空闲3正常)
	 * @list  email:客户信息
	 * @list  hostid:产品ID
	 * @list  uid:用户ID
	 * @list  self:是否属于该系统
	 * @list  dcim_url:DCIM服务器详情链接地址
	 * @list  token:财务系统唯一标识
	 * @list  type:服务器类型(rent租用trust托管)
	 * @list  cpu:显示的cpu
	 * @list  ram:显示的内存
	 * @list  disk:显示的磁盘
	 * @list  cpu_detail:CPU详情@
	 * @cpu_detail assign:采购信息
	 * @cpu_detail real:实际信息
	 * @list  ram_detail:内存详情@
	 * @ram_detail assign:采购信息
	 * @ram_detail real:实际信息
	 * @list  disk_detail:磁盘详情@
	 * @disk_detail assign:采购信息
	 * @disk_detail real:实际信息
	 * @return  count:总条数
	 * @return  limit:每页条数
	 * @return  page:当前页数
	 * @return  max_page:最大页数
	 * @return  server_group:分组列表@
	 * @server_group  id:分组ID
	 * @server_group  name:分组名称
	 */
	public function getSalesServer()
	{
		$id = input("get.id");
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 100, "intval");
		$group = input("get.group", 0, "intval");
		$status = input("get.status", 0);
		$search = input("get.search", "");
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 100;
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$dcim->setUrlByHost($id);
		$result = $dcim->sales($page, $limit, $group, $status, $search);
		return json($result);
	}
	/**
	 * @time 2020-05-27
	 * @title 分配设置
	 * @description 分配设置
	 * @url /admin/dcim/assign
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostID
	 * @param   .name:dcimid type:int require:1 desc:Dcim服务器ID
	 */
	public function assignServer()
	{
		$id = input("post.id");
		$dcimid = input("post.dcimid");
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcim") {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		if (!empty($host["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "已有服务器ID不用分配";
			return json($result);
		}
		if ($host["api_type"] !== "normal") {
			$result["status"] = 400;
			$result["msg"] = "代理产品不能使用分配";
			return json($result);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->assignServer($id, $dcimid);
		return json($result);
	}
	/**
	 * @time 2020-05-28
	 * @title 删除设备ID
	 * @description 删除设备ID
	 * @url /admin/dcim/delete
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostID
	 */
	public function delete()
	{
		$id = input("post.id", 0, "intval");
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->free($id);
		return json($result);
	}
	/**
	 * @title 获取电源状态
	 * @url /admin/dcim/refresh_power_status
	 * @method  POST
	 */
	public function refreshPowerStatus()
	{
		return app(PhysicalHostOperations::class)->refreshPowerStatus($this->authenticatedAdmin);
	}
}
