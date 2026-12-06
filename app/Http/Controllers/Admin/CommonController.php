<?php

namespace App\Http\Controllers\Admin;

/**
 * @title 后台全局数据
 * @description 后台全局数据
 */
class CommonController extends AdminBaseController
{
	protected function isAdminBootstrapRequest(): bool
	{
		return request()->route()?->getActionMethod() === "common";
	}

	/**
	 * @title 后台全局接口
	 * @description 接口说明:
	 * @throws
	 * @author wyh
	 * @url /admin/common
	 * @return company_name:公司名称
	 * @return system_url:系统链接
	 * @return system_title:系统标题
	 * @return domain:网站域名
	 * @return gateway:支付方式@
	 * @gateway name:名称
	 * @gateway title:标题
	 * @gateway status:状态
	 * @gateway module:模块
	 * @gateway url:地址
	 * @return admin:管理员名称
	 * @return system_language:系统语言
	 * @return config: 配置信息@
	 * @config  client_certifi_status:客户认证状态@
	 * @config  client_status:认证状态@
	 * @config  invoice_payment_status:账单支付状态@
	 * @config  order_status:订单状态@
	 * @config  domainstatus:产品状态@
	 * @config  user_is_sale:是否销售状态@
	 * @config  user_sale_is_use:销售是否启用@
	 * @config  rule:菜单列表@
	 * @config  auth:权限集@
	 * @config  sale:销售列表@
	 * @return  second_verify_admin:是否开启后台二次验证
	 * @return  second_verify_action_admin:开启的二次验证动作
	 * @method get
	 */
	public function common()
	{
		// 授权检查已禁用：不再解析授权串
		$data = [];
		$data["company_name"] = configuration("company_name") ?? "顺戴网络";
		$data["domain"] = configuration("domain");
		$data["system_url"] = configuration("system_url");
		$data["gateway"] = gateway_list1();
		$data["admin"] = $this->authenticatedAdmin["user_login"] ?? null;
		$data["system_language"] = configuration("language");
		$data["system_title"] = configuration("title");
		$tmp = config();
		$data["config"] = $tmp["public"];
		$data["sale"] = \App\Support\ThinkDbBridge::name("user")->where([["is_sale", "=", 1], ["sale_is_use", "=", 1]])->field("id,user_nickname")->select()->toArray();
		$sessionAdminId = session("ADMIN_ID");
		$auth_id = session("AUTH_IDS_" . $sessionAdminId);
		$data["rule"] = json_decode((string) $auth_id, true) ?? [];
		$data["is_aff"] = configuration("affiliate_enabled");
		$data["per_page_limit"] = configuration("per_page_limit") ?? 50;
		$data["second_verify_admin"] = configuration("second_verify_admin") ?? 0;
		$data["second_verify_action_admin"] = array_values(array_filter(explode(",", (string) configuration("second_verify_action_admin"))));
		// 授权检查已禁用：专业版功能全部可见
		$data["seniorConfig"] = true;
		$data["pro_support_features"] = getProSupportApps();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 系统后台消息通知
	 * @description 接口说明: 后台首页,前端定时调用此接口,info非空时,浏览器声音提醒
	 * @throws
	 * @author wyh
	 * @url /admin/common/info_notice
	 * @return info:系统消息通知内容
	 * @method get
	 */
	public function infoNotice()
	{
		$info = \App\Support\ThinkDbBridge::name("info_notice")->field("info")->where("info", "<>", "")->where("admin", 1)->select()->toArray();
		$dec = "";
		foreach ($info as $v) {
			$dec .= $v["info"] . "\n";
		}
		$data = ["info" => $dec];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 系统后台支付方式
	 * @description 接口说明: 系统后台支付方式
	 * @throws
	 * @author lgd
	 * @url /admin/common/get_getways
	 * @return gateway:系统后台支付方式
	 * @method get
	 */
	public function getGetways()
	{
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "gateway" => gateway_list1()]);
	}
	/**
	 * @title 系统邮件模板列表
	 * @description 接口说明: 系统邮件模板列表
	 * @param  .name:type type:string require:1 desc:'product'
	 * @throws
	 * @author lgd
	 * @url /admin/common/get_email_tem
	 * @return email:系统邮件模板列表
	 * @method get
	 */
	public function getEmailTem()
	{
		$param = $this->request->param();
		$emailTemplateModel = new \app\admin\model\EmailTemplatesModel();
		$emailTemplategroupData = $emailTemplateModel->getEmailTemplates($param["type"] ?? "");
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "email" => $emailTemplategroupData]);
	}
	/**
	 * @title 系统用户分组
	 * @description 接口说明: 系统用户分组
	 * @throws
	 * @author lgd
	 * @url /admin/common/get_client_groups
	 * @return client_groups:系统用户分组
	 * @method get
	 */
	public function getClientGroups()
	{
		$clientGroups = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name,group_colour")->select()->toArray();
		$clientGroupsFilter = [];
		foreach ($clientGroups as $key => $clientGroup) {
			$clientGroupsFilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $clientGroup);
		}
		array_unshift($clientGroupsFilter, ["id" => 0, "group_name" => lang("NULL")]);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "client_groups" => $clientGroupsFilter]);
	}
	/**
	 * @title 商品列表
	 * @description 接口说明: 商品列表
	 * @throws
	 * @param  .name:id type:int require:1 desc:商品id
	 * @param  .name:type type:string require:1 desc:0
	 * @author lgd
	 * @url /admin/common/get_product_list
	 * @return client_groups:商品列表
	 * @method get
	 */
	public function getProductList()
	{
		$param = $this->request->param();
		$type = $param["type"] ?? 0;
		$id = $param["id"] ?? 0;
		$product_list = getProductList($type, $id);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "client_groups" => $product_list]);
	}
	/**
	 * @title 优惠码
	 * @description 接口说明: 优惠码
	 * @throws
	 * @param  .name:type type:string require:1 desc:0
	 * @author lgd
	 * @url /admin/common/get_promo_code
	 * @return promo_code:优惠码
	 * @method get
	 */
	public function getPromoCode()
	{
		$param = $this->request->param();
		$type = $param["type"] ?? true;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "promo_code" => getAllPromoData($type)]);
	}
	/**
	 * @title 客户产品列表
	 * @description 接口说明: 客户产品列表
	 * @throws
	 * @param  .name:uid type:id require:1 desc:用户id
	 * @author lgd
	 * @url /admin/common/host_list
	 * @return host_list:客户产品列表
	 * @method get
	 */
	public function getHostList()
	{
		$param = $this->request->param();
		$uid = $param["uid"] ?? 0;
		if (in_array($param["selector"] ?? null, [1, "1"], true)) {
            return $this->getHostSelector($param);
        }
		$host_list = $this->getHostLists($uid);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "host_list" => $host_list]);
	}
    private function getHostLists($uid)
    {
        return $this->hostListQuery($uid)->order("h.id", "desc")->select()->toArray();
    }

    private function hostListQuery($uid): \App\Support\ThinkQueryBuilder
    {
        return \App\Support\ThinkDbBridge::name("host")->field("h.id,p.name,h.domainstatus,h.dedicatedip,p.type")->alias("h")->leftJoin("products p", "p.id=h.productid")->withAttr("domainstatus", function ($value) {
			$domainstatus = [];
			$domainstatus["color"] = config("public.domainstatus")[$value]["color"];
			$domainstatus["name"] = $value;
			$domainstatus["name_zh"] = config("public.domainstatus")[$value]["name"];
			return $domainstatus;
		})->withAttr("type", function ($value) {
			return config("product_type")[$value];
		})->where("h.uid", $uid);
    }

    /** Bounded opt-in contract; other callers keep their complete legacy list. */
    private function getHostSelector(array $param)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($param, [
            'uid' => ['required', 'integer', 'min:1'],
            'hid' => ['sometimes', 'integer', 'min:1'],
            'keywords' => ['sometimes', 'string', 'max:200'],
            'before_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return json(['status' => 400, 'msg' => $validator->errors()->first()]);
        }
        $uid = (int) $param['uid'];
        $client = \App\Support\ThinkDbBridge::name('clients')->field('id,sale_id')->where('id', $uid)->find();
        // check1() in the detail page allows ownerless clients, including sales staff.
        if (!$client || (!empty($client['sale_id']) && !\App\Support\AdminClientScope::allows($this->authenticatedAdmin, $client))) {
            return json(['status' => 400, 'msg' => lang('NOT_USER_ID')]);
        }
        $query = $this->hostListQuery($uid);
        $keyword = trim($param['keywords'] ?? '');
        if (preg_match('/^#?([0-9]+)$/D', $keyword, $id)) {
            $query->where('h.id', $id[1]);
        } elseif ($keyword !== '') {
            $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("(`h`.`dedicatedip` LIKE ? ESCAPE '!' OR `p`.`name` LIKE ? ESCAPE '!')", [$pattern, $pattern]);
        }
        if (isset($param['before_id'])) {
            $query->where('h.id', '<', $param['before_id']);
        }
        $rows = $query->order('h.id', 'desc')->limit(51)->select()->toArray();
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $selected = isset($param['hid']) ? $this->hostListQuery($uid)->where('h.id', $param['hid'])->find() : null;

        return json(['status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'host_list' => $rows,
            'selected_host' => $selected, 'page_size' => 50, 'has_more' => $more,
            'next_before_id' => $more ? end($rows)['id'] : null]);
    }

	/**
	 * @title 国家列表
	 * @description 接口说明: 国家列表
	 * @throws
	 * @author lgd
	 * @url /admin/common/get_sms_country
	 * @return promo_code:国家列表
	 * @method get
	 */
	public function getSmsCountry()
	{
		$smsCountry = \App\Support\ThinkDbBridge::name("sms_country")->field("id,nicename,name_zh,phone_code")->select();
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "sms_country" => $smsCountry]);
	}
	/**
	 * @title 可配置项
	 * @description 接口说明: 可配置项
	 * @throws
	 * @author lgd
	 * @url /admin/common/product_config_options
	 * @return config_options:可配置项
	 * @method get
	 */
	public function getProductConfigOptions()
	{
		$groups = \App\Support\ThinkDbBridge::name("product_config_groups")->field("id,name")->select()->toArray();
		foreach ($groups as &$group) {
			$group["options"] = \App\Support\ThinkDbBridge::name("product_config_options")->field("id,option_name")->where("gid", $group["id"])->select()->toArray();
		}
		$data = ["groups" => $groups];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 销售列表
	 * @description 接口说明:销售列表
	 * @author lgd
	 * @url /admin/common/sale_list
	 * @method get
	 */
	public function saleList()
	{
		$list = \App\Support\ThinkDbBridge::name("user")->field("id as value,user_nickname as label")->where("is_sale", 1)->select()->toArray();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $list]);
	}
	/**
	 * @title 上游部门列表
	 * @description 接口说明: 上游部门列表
	 * @throws
	 * @param  .name:id type:array require:1 desc:上游id
	 * @author xj
	 * @url /admin/common/get_upstream_ticket_department_list
	 * @return upstream_ticket_departments:部门列表
	 * @method get
	 */
	public function getUpstreamTicketDepartmentList()
	{
		$param = $this->request->param();
		$zjmf_api_id = $param["id"] ?? [];
		$token = [];
		// 参数缺省时 $param["id"] 为 null，PHP 8 下 foreach(null) 会致命错误
		foreach ((array) $zjmf_api_id as $v) {
			$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("hostname,username,password")->where("id", $v)->find();
			$url = rtrim($api["hostname"], "/");
			$login_url = $url . "/zjmf_api_login";
			$login_data = ["username" => $api["username"], "password" => aesPasswordDecode($api["password"])];
			$jwt = zjmfApiLogin($v, $login_url, $login_data);
			if ($jwt["status"] == 200) {
				$token[$v] = ["url" => $url, "jwt" => $jwt["jwt"]];
			}
		}
		$data = [];
		foreach ($token as $k => $v) {
			$data[$k] = ["url" => $v["url"] . "/ticket/department", "header" => ["Authorization: Bearer " . $v["jwt"]]];
		}
		$res = batch_curl($data, "GET", 30);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "upstream_ticket_departments" => $res]);
	}
}
