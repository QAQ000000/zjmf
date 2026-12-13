<?php

namespace App\Http\Controllers\Home;

use App\Services\Billing\Home\VoucherProfiles;
use App\Services\Billing\Home\VoucherApplications;

/**
 * @title 发票管理
 * @description 接口说明：发票管理
 */
class VoucherController extends CommonController
{
	/**
	 * @title 区域三级联动
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/arealist
	 * @method GET
	 * @return  area:区域
	 */
	public function getAreaList()
	{
		return (new VoucherApplications($this->request))->getAreaList();
	}
	/**
	 * @title 获取货币
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/currency
	 * @method GET
	 */
	public function getCurrency()
	{
		return (new VoucherApplications($this->request))->getCurrency();
	}
	/**
	 * @title 发票列表
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/voucherlist
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return  total:总数
	 * @return  voucher:发票信息@
	 * @voucher  id:
	 * @voucher  create_time:申请时间
	 * @voucher  title:发票抬头
	 * @voucher  issue_type:发票性质
	 * @voucher  issue_type_zh:发票性质
	 * @voucher  amount:发票总额
	 * @voucher  status:状态
	 * @voucher  province:邮寄地址
	 * @voucher  city:邮寄地址
	 * @voucher  region:邮寄地址
	 * @voucher  detail:详细地址
	 * @voucher  name:快递
	 * @voucher  notes:备注
	 */
	public function getVoucherList()
	{
		return (new VoucherApplications($this->request))->getVoucherList();
	}
	/**
	 * @title 发票详情
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/voucherdetail
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:发票ID
	 * @return  voucher:发票信息@
	 * @voucher  id:
	 * @voucher  create_time:申请时间
	 * @voucher  title:发票抬头
	 * @voucher  issue_type:发票性质
	 * @voucher  issue_type_zh:发票性质
	 * @voucher  amount:发票总额
	 * @voucher  status:状态
	 * @voucher  province:邮寄地址
	 * @voucher  city:邮寄地址
	 * @voucher  region:邮寄地址
	 * @voucher  detail:详细地址
	 * @voucher  name:快递
	 * @voucher  notes:备注
	 * @voucher  price:邮寄快递价格
	 * @return  invoices:账单信息@
	 * @invoices  description:产品名称
	 * @invoices  subtotal:金额
	 * @invoices  taxed:税率
	 * @invoices  taxed_amount:税额
	 * @return  voucher_amount:开发票扣税
	 */
	public function getVoucherDetail()
	{
		return (new VoucherApplications($this->request))->getVoucherDetail();
	}
	/**
	 * @title 发票申请列表
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/voucherrequest
	 * @method GET
	 * @param .name:keywords type:string require:0  other: desc:搜索关键字
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return  total:总数
	 * @return  invoices:账单@
	 * @invoices  id:账单ID
	 * @invoices  subtotal:金额
	 * @invoices  type:类型
	 * @invoices  type_zh:类型中文
	 * @invoices  paid_time:支付时间
	 */
	public function getVoucherRequest()
	{
		return (new VoucherApplications($this->request))->getVoucherRequest();
	}
	/**
	 * @title 开具发票页面
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/issuevoucher
	 * @method GET
	 * @param  .name:invoice_ids type:array require:1  other: desc:数组
	 * @return  type:开具类型：person个人,company公司
	 * @return  express:快递信息@
	 * @express  name:快递名称
	 * @express  price:快递价格
	 * @return  post:邮寄地址@
	 * @post  id:地址ID
	 * @post  province:邮寄地址
	 * @post  city:邮寄地址
	 * @post  region:邮寄地址
	 * @post  default:默认1地址,0否
	 * @return  title:抬头信息@
	 * @title  id:
	 * @title  title:抬头
	 * @title  issue_type:开具类型
	 * @return  invoices:账单信息@
	 * @invoices  description:产品名称
	 * @invoices  subtotal:金额
	 * @invoices  taxed:税率
	 * @invoices  taxed_amount:税额
	 * @return  voucher_amount:开发票扣税
	 */
	public function getIssueVoucher()
	{
		return (new VoucherApplications($this->request))->getIssueVoucher();
	}
	/**
	 * @title 开具发票
	 * @author wyh
	 * @time 2020-12-08
	 * @url voucher/issuevoucher
	 * @method POST
	 * @param  .name:invoice_ids[] type:array require:1  other: desc:数组 账单ID 13131905 13131904
	 * @param  .name:type_id type:int require:1  other: desc:发票类型ID 15
	 * @param  .name:post_id type:int require:1  other: desc:邮寄地址ID 3
	 * @param  .name:express_id type:int require:1  other: desc:快递ID 1
	 */
	public function postIssueVoucher()
	{
		return (new VoucherApplications($this->request))->postIssueVoucher();
	}


	/**
	 * @title 发票信息管理列表
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherinfolist
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return  voucher_type:发票信息@
	 * @voucher_type  title:抬头信息
	 * @voucher_type  issue_type:开具类型person个人，company企业
	 * @voucher_type  issue_type_zh:开具类型person个人，company企业
	 * @voucher_type  voucher_type:发票类型
	 * @voucher_type  voucher_type_zh:发票类型
	 * @voucher_type  tax_id:税务登记号
	 */
	public function getVoucherInfoList()
	{
		return (new VoucherProfiles($this->request))->getVoucherInfoList();
	}

	/**
	 * @title 发票信息管理页面
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherinfo
	 * @method GET
	 * @param  .name:id type:int require:1  other: desc:发票管理信息ID(编辑才传此值)
	 * @return  issue_type:开具类型
	 * @return  voucher_type:发票类型
	 * @return  voucher_info:发票信息@
	 * @voucher_info  title:抬头信息
	 * @voucher_info  issue_type:开具类型person个人，company企业
	 * @voucher_info  voucher_type:发票类型：common普通，dedicated专用
	 * @voucher_info  tax_id:税务登记号
	 * @voucher_info  bank:开户行名称
	 * @voucher_info  account:开户银行账号
	 * @voucher_info  address:公司地址
	 * @voucher_info  phone:联系电话
	 */
	public function getVoucherInfo()
	{
		return (new VoucherProfiles($this->request))->getVoucherInfo();
	}

	/**
	 * @title 发票信息管理添加、编辑
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherinfo
	 * @method POST
	 * @param  .name:id type:int require:1  other: desc:发票管理信息ID(编辑才传此值)
	 * @param  .name:issue_type type:string require:1  other: desc:开具类型person个人,company企业
	 * @param  .name:title type:string require:1  other: desc:发票抬头
	 * @param  .name:voucher_type type:string require:1  other: desc:发票类型：common普通，dedicated专用
	 * @param  .name:tax_id type:string require:1  other: desc:税务登记号
	 * @param  .name:bank type:string require:1  other: desc:开户行名称
	 * @param  .name:account type:string require:1  other: desc:开户银行账号
	 * @param  .name:address type:string require:1  other: desc:公司地址
	 * @param  .name:phone type:string require:1  other: desc:联系电话
	 */
	public function postVoucherInfo()
	{
		return (new VoucherProfiles($this->request))->postVoucherInfo();
	}

	/**
	 * @title 发票信息管理删除
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherinfo
	 * @method DELETE
	 * @param  .name:id type:int require:1  other: desc:发票管理信息ID(编辑才传此值)
	 */
	public function deleteVoucherInfo()
	{
		return (new VoucherProfiles($this->request))->deleteVoucherInfo();
	}

	/**
	 * @title 收货地址列表
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherpostlist
	 * @method GET
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return  total:总数
	 * @return  voucher_post:地址信息@
	 * @voucher_post  username:
	 * @voucher_post  phone:
	 * @voucher_post  province:省
	 * @voucher_post  city:市
	 * @voucher_post  region:区
	 * @voucher_post  detail:详细地址
	 * @voucher_post  post:邮编
	 * @voucher_post  default:1默认
	 */
	public function getVoucherPostList()
	{
		return (new VoucherProfiles($this->request))->getVoucherPostList();
	}

	/**
	 * @title 收货地址详情
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherpost
	 * @method GET
	 * @param  .name:id type:int require:1  other: desc:收货地址ID(编辑才传此值)
	 * @return  voucher_post:收货地址详情@
	 * @voucher_post  username:
	 * @voucher_post  phone:
	 * @voucher_post  province:省
	 * @voucher_post  city:市
	 * @voucher_post  region:区
	 * @voucher_post  detail:详细地址
	 * @voucher_post  post:邮编
	 * @voucher_post  default:1默认
	 */
	public function getVoucherPost()
	{
		return (new VoucherProfiles($this->request))->getVoucherPost();
	}

	/**
	 * @title 收货地址添加、编辑
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherpost
	 * @method POST
	 * @param  .name:id type:int require:1  other: desc:收货地址ID(编辑才传此值)
	 * @param  .name:username type:int require:1  other: desc:收件人
	 * @param  .name:province type:int require:1  other: desc:省
	 * @param  .name:city type:int require:1  other: desc:市
	 * @param  .name:region type:int require:1  other: desc:区
	 * @param  .name:detail type:int require:1  other: desc:详细地址
	 * @param  .name:phone type:int require:1  other: desc:
	 * @param  .name:post type:int require:1  other: desc:邮编
	 * @param  .name:default type:int require:1  other: desc:是否默认:1默认,0否
	 */
	public function postVoucherPost()
	{
		return (new VoucherProfiles($this->request))->postVoucherPost();
	}

	/**
	 * @title 收货地址删除
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherpost
	 * @method DELETE
	 * @param  .name:id type:int require:1  other: desc:收货地址ID
	 */
	public function deleteVoucherPost()
	{
		return (new VoucherProfiles($this->request))->deleteVoucherPost();
	}

	/**
	 * @title 设置默认收货地址
	 * @author wyh
	 * @time 2020-12-09
	 * @url voucher/voucherdefaultpost
	 * @method POST
	 * @param  .name:id type:int require:1  other: desc:收货地址ID
	 * @param  .name:default type:int require:1  other: desc:1默认，0否
	 */
	public function postVoucherDefaultPost()
	{
		return (new VoucherProfiles($this->request))->postVoucherDefaultPost();
	}

}
