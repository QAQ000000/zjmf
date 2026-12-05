<?php

namespace App\Http\Controllers\Admin;

class ViewClientsController extends ViewAdminBaseController
{
	public function display($data)
	{
		// display() 的入参可能来自 jsonrule()，其默认返回 JsonResponse 而非数组；
		// 视图层需要原始数据，这里统一解包。
		if ($data instanceof \Symfony\Component\HttpFoundation\JsonResponse) {
			$data = $data->getData(true);
		} elseif ($data instanceof \Symfony\Component\HttpFoundation\Response) {
			$data = json_decode($data->getContent(), true) ?: [];
		}
		$data = is_array($data) ? $data : [];

		// REDIRECT_URL 是 Apache 专有变量，nginx / 内置服务器下不存在；
		// 统一交给 view() 按当前路由兜底推导模板名。
		$arr = preg_split("/\\//", $_SERVER["REDIRECT_URL"] ?? "");
		$data["REDIRECT_URL"] = $arr[2] ?? "";
		return $this->view($arr[2] ?? "", $data);
	}
	/**
	 * 客户列表
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clients(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->clients($request));
    }
	/**
	 * 实名认证
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsauthentication(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->clientsauthentication($request));
    }
	/**
	 * 客户资源池
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsresources(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->clientsresources($request));
    }
	/**
	 * 资源方入驻审核
	 * @param Request $request
	 * @return mixed|string
	 */
	public function resourcepool(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->resourcepool($request));
    }
	/**
	 * 我的业绩
	 * @param Request $request
	 * @return mixed|string
	 */
	public function salesstatistics(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->salesstatistics($request));
    }
	/**
	 * 推介计划
	 * @param Request $request
	 * @return mixed|string
	 */
	public function affiliates(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->affiliates($request));
    }
	/**
	 * 营销推送
	 * @param Request $request
	 * @return mixed|string
	 */
	public function massmailsms(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDirectoryPages::class)->massmailsms($request));
    }
	/**
	 * 客户分组与折扣
	 * @param Request $request
	 * @return mixed|string
	 */
	public function configclientgroups(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientConfigurationPages::class)->configclientgroups($request));
    }
	/**
	 * 实名设置
	 * @param Request $request
	 * @return mixed|string
	 */
	public function configauthentication(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientConfigurationPages::class)->configauthentication($request));
    }
	/**
	 * 自定义客户字段
	 * @param Request $request
	 * @return mixed|string
	 */
	public function configclientscustomfields(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientConfigurationPages::class)->configclientscustomfields($request));
    }
	/**
	 * 推介设置
	 * @param Request $request
	 * @return mixed|string
	 */
	public function configaffiliates(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientConfigurationPages::class)->configaffiliates($request));
    }
	/**
	 * 客户等级
	 * @param Request $request
	 * @return mixed|string
	 */
	public function configclientslevel(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientConfigurationPages::class)->configclientslevel($request));
    }
	/**
	 * 客户摘要
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientssummary(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientssummary($request));
    }
	/**
	 * 个人资料
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsprofile(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsprofile($request));
    }
	/**
	 * 产品与服务
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsservices(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsservices($request));
    }
	/**
	 * 账单
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsinvoices(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsinvoices($request));
    }
	/**
	 * 交易记录
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientstransactions(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientstransactions($request));
    }
	/**
	 * 信用管理
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientscredit(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientscredit($request));
    }
	/**
	 * 工单
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientssupporttickets(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientssupporttickets($request));
    }
	/**
	 * 日志
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientslog(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientslog($request));
    }
	/**
	 * 通知日志
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsnoticelog(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsnoticelog($request));
    }
	/**
	 * 附件
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsattach(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsattach($request));
    }
	/**
	 * 推介计划
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsaffiliate(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsaffiliate($request));
    }
	/**
	 * 跟进状态
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientscrm(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientscrm($request));
    }
	/**
	 * 产品详情
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsviewservices(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsviewservices($request));
    }
	/**
	 * 工单详情
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientssupportticketdetail(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientssupportticketdetail($request));
    }
	/**
	 * 添加账单
	 * @param Request $request
	 * @return mixed|string
	 */
	public function viewinvoices(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->viewinvoices($request));
    }
	/**
	 * 添加订单
	 * @param Request $request
	 * @return mixed|string
	 */
	public function ordersadd(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->ordersadd($request));
    }
	/**
	 * 新建工单
	 * @param Request $request
	 * @return mixed|string
	 */
	public function createsupporttickets(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->createsupporttickets($request));
    }
	/**
	 * 邮件详情
	 * @param Request $request
	 * @return mixed|string
	 */
	public function clientsviewemail(\think\Request $request)
	{
        return $this->display($this->pageData(\App\Services\Admin\Pages\ClientDetailPages::class)->clientsviewemail($request));
    }
    private function pageData(string $class): object
    {
        return new $class(
            fn ($rows, $limit, $page, $total) => $this->ajaxPages($rows, $limit, $page, $total),
            fn ($response) => $this->unwrap($response),
        );
    }
}
