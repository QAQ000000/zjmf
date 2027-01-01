<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\ProfileLocations;
use App\Services\Clients\Home\ProfileUpdates;
use App\Services\Clients\Home\WeChatBinding;
use App\Services\Clients\Home\PasswordChanges;
use App\Services\Clients\Home\AccountActivity;
use App\Services\Clients\Home\SecondaryVerification;
use App\Services\Clients\Home\PhoneBinding;
use App\Services\Clients\Home\EmailBinding;
use App\Services\Clients\Home\LoginNotifications;
use App\Support\ContactPermissions;

/**
 * @title 前台用户
 * @description 接口说明
 */
class UserController extends CommonController
{
	/**
	* @title 基本信息
	* @description 接口说明
	* @return .username:用户名
	* @return .usertype:用户类型
	* @return .sex:性别
	* @return .avatar:头像
	* @return .profession:职业
	* @return .signature:个性签名
	* @return .companyname:所在公司
	* @return .email:邮件   邮箱有则绑定
	* @return .wechat_id:微信id   大于0有则绑定
	* @return .country:国家
	* @return .province:省份
	* @return .city:城市
	* @return .region:区
	* @return .address1:具体地址1
	* @return .postcode:邮编
	* @return .phonenumber:电话 有则绑定手机
	* @return .tax_id:税号ID
	* @return .authmodule:授权模块
	* @return .authdata:授权数据
	* @return .currency:使用货币ID
	* @return .defaultgateway:选择默认支付接口
	* @return .credit:信用卡
	* @return .taxexempt:免税（1：是:0：否）
	* @return .latefeeoveride:滞纳金覆盖（1：是；0：否）
	* @return .overideduenotices:覆盖过期notices（是，否）
	* @return .separateinvoices:单独发票（1：是；0：否）
	* @return .disableautocc:禁用自动CC处理（是，否）
	* @return .datecreated:创建日期
	* @return .notes:备注
	* @return .billingcid:付款联系人（子账户）ID
	* @return .groupid:用户组ID
	* @return .cardlastfour:信用卡后四位
	* @return .cardnum:信用卡号
	* @return .lastlogin:最后登录时间
	* @return .host:主机
	* @return .status:状态（1激活，0未激活，2关闭）
	* @return .language:语言
	* @return .marketing_emails_opt_in:发送客户营销邮件（1：是；0：否）
	* @return .create_time:创建时间
	* @return .update_time:更新时间
	* @return .pwresetexpiry:密码重置过期时间
	* @return .know_us:了解途径
	* @return .initiative_renew:是否使用余额自动续费(1使用,0不使用)
	* @return .is_login_sms_reminder:是否开启登录短信提醒(1开启,0不开启)
	* @return .email_remind:是否开启登录邮件提醒(1开启默认,0不开启)
	* @return .certifi.status 个人认证信息状态和失败原因(1已认证，2未通过，3待审核，4已提交资料)0=为认证
	* @return .certifi.type 认证类型certifi_pseson个人认证，certifi_company企业认证
	* @return .certifi.auth_fail 失败原因
	* @return .is_password 是否设置密码1=设置 0=未设置
	* @return .second_verify: 是否开启二次验证：0否默认，1是
	* @return allow_resource_api:是否开启api设置菜单
	* @return allow_second_verify:是否开启二次验证设置菜单
	* @return second_verify_action_home:需要二次验证的动作,数组(['name'=>'on','name_zh'=>'开机'],
	* @return cart_product_description:购物车页面 应用说明
	* @return shd_allow_sms_send:短信设置
	* @return shd_allow_email_send:邮件设置
	    ['name'=>'off','name_zh'=>'关机'],
	    ['name'=>'reboot','name_zh'=>'重启'],
	    ['name'=>'hardOff','name_zh'=>'硬关机'],
	    ['name'=>'hardReboot','name_zh'=>'硬重启'],
	    ['name'=>'crackPass','name_zh'=>'重置密码'],
	    ['name'=>'rescue','name_zh'=>'救援系统'],
	    ['name'=>'vnc','name_zh'=>'控制台'],
	    ['name'=>'login','name_zh'=>'登录'],
	    ['name'=>'modify_password','name_zh'=>'修改密码'],
	    ['name'=>'closed','name_zh'=>'关闭二次验证'],)
	* @throws
	* @author 上官🔪
	* @url /user_info
	* @method GET
	*/
	public function index(?\think\Request $request = null)
	{
		$request ??= $this->request ?? new \think\Request();
		ContactPermissions::require($request->laravelRequest(), 'profile');
		return app(\App\Services\Clients\ClientProfile::class)->read($request);
	}
	/**
	 * @title 二次验证切换开关
	 * @description 接口说明:二次验证切换开关,单独处理二次验证
	 * @author wyh
	 * @url /toggle_second_verify
	 * @method POST
	 * @param .name:second_verify type:tinyint require:0 default:0 other:0关闭，1开启
	 * @param .name:code type:string require:0 default:0 other:验证码
	 * @param .name:type type:string require:0 default:0 other:发送验证方式,email,phone
	 */
	public function toggleSecondVerify()
	{
		return (new SecondaryVerification($this->request))->toggleSecondVerify();
	}
	/**
	 * @title 二次验证页面
	 * @description 接口说明:二次验证页面
	 * @author wyh
	 * @url /second_verify_page
	 * @method GET
	 */
	public function getSecondVerifyPage()
	{
		return (new SecondaryVerification($this->request))->getSecondVerifyPage();
	}
	/**
	 * @title 二次验证发送验证码
	 * @description 接口说明:二次验证发送验证码,所有二次验证都调用此方法
	 * @author wyh
	 * @url /second_verify_send
	 * @method POST
	 * @param .name:type type:string require:1 default:0 other:发送方式email,phone
	 * @param .name:action type:string require:1 default:0 other:发送动作(closed关闭二次验证)
	 */
	public function secondVerifySend()
	{
		return (new SecondaryVerification($this->request))->secondVerifySend();
	}
	/**
	 * @title 修改api秘钥页面
	 * @description 接口说明:修改api秘钥页面
	 * @author wyh
	 * @url /get_api_pwd
	 * @method GET
	 */
	public function getApiPwd()
	{
		return (new SecondaryVerification($this->request))->getApiPwd();
	}
	/**
	 * @title 修改api秘钥
	 * @description 接口说明:修改api秘钥
	 * @author wyh
	 * @url /modify_api_pwd
	 * @method POST
	 * @param .name:api_password type:string require:0 default:0 other:api秘钥
	 */
	public function modifyApiPwd()
	{
		return (new SecondaryVerification($this->request))->modifyApiPwd();
	}
	/**
	 * @title 随机生成api秘钥
	 * @description 接口说明:随机生成api秘钥
	 * @author wyh
	 * @url /auto_api_pwd
	 * @method GET
	 */
	public function autoApiPwd()
	{
		return (new SecondaryVerification($this->request))->autoApiPwd();
	}
	/**
	 * @title 修改用户资料
	 * @description 接口说明:至少一个参数
	 * @param .name:username type:string require:1 default:1 other: desc:用户名
	 * @param .name:sex type:int require:1 default:1 other: desc:性别（0未知，1男，2女）
	 * @param .name:avatar type:string require:0 default:1 other: desc:头像
	 * @param .name:profession type:string require:0 default:1 other: desc:职业
	 * @param .name:signature type:string require:0 default:1 other: desc:个性签名
	 * @param .name:companyname type:string require:0 default:1 other: desc:所在公司
	 * @param .name:email type:string require:0 default:0 other: desc:邮件
	 * @param .name:country type:string require:0 default:0 other: desc:国家
	 * @param .name:province type:string require:0 default:0 other: desc:省份
	 * @param .name:city type:string require:0 default:0 other: desc:城市
	 * @param .name:region type:string require:0 default:0 other: desc:区
	 * @param .name:address1 type:string require:0 default:1 other: desc:具体地址1
	 * @param .name:postcode type:string require:0 default:1 other: desc:邮编
	 * @param .name:phone_code type:int require:0 default:1 other: desc:电话区号
	 * @param .name:phonenumber type:string require:0 default:1 other: desc:电话
	 * @param .name:currency type:int require:1 default:1 other: desc:使用货币ID
	 * @param .name:defaultgateway type:string require:1 default:1 other: desc:选择默认支付接口
	 * @param .name:notes type:string require:0 default:0 other: desc:管理员备注
	 * @param .name:groupid type:int require:0 default:0 other: desc:用户组ID
	 * @param .name:status type:int require:0 default:0 other: desc:状态（0未激活，1激活，2关闭）
	 * @param .name:language type:string require:1 default:0 other: desc:语言(传zh_cn/zh_xg/en_us等)
	 * @param .name:know_us type:string require:0 default:0 other: desc:了解途径
	 * @param .name:custom[id] type:string require:1 default:0 other: desc:自定义字段值.形式：custom[id] = value;此参数必传，没有值传custom[];
	 * @return .username:用户名
	 * @return .usertype:用户类型
	 * @return .sex:性别
	 * @return .avatar:头像
	 * @return .profession:职业
	 * @return .signature:个性签名
	 * @return .companyname:所在公司
	 * @return .email:邮件
	 * @return .country:国家
	 * @return .province:省份
	 * @return .city:城市
	 * @return .region:区
	 * @return .address1:具体地址1
	 * @return .postcode:邮编
	 * @return .phonenumber:电话
	 * @return .tax_id:税号ID
	 * @return .authmodule:授权模块
	 * @return .authdata:授权数据
	 * @return .currency:使用货币ID
	 * @return .defaultgateway:选择默认支付接口
	 * @return .credit:信用卡
	 * @return .taxexempt:免税（1：是:0：否）
	 * @return .latefeeoveride:滞纳金覆盖（1：是；0：否）
	 * @return .overideduenotices:覆盖过期notices（是，否）
	 * @return .separateinvoices:单独发票（1：是；0：否）
	 * @return .disableautocc:禁用自动CC处理（是，否）
	 * @return .datecreated:创建日期
	 * @return .notes:备注
	 * @return .billingcid:付款联系人（子账户）ID
	 * @return .groupid:用户组ID
	 * @return .cardlastfour:信用卡后四位
	 * @return .cardnum:信用卡号
	 * @return .lastlogin:最后登录时间
	 * @return .host:主机
	 * @return .status:状态（1激活，0未激活，2关闭）
	 * @return .language:语言
	 * @return .marketing_emails_opt_in:发送客户营销邮件（1：是；0：否）
	 * @return .create_time:创建时间
	 * @return .update_time:更新时间
	 * @return .pwresetexpiry:密码重置过期时间
	 * @return .know_us:了解途径
	 * @throws
	 * @author 上官🔪
	 * @url /user_info
	 * @method PUT
	 */
	public function update(\think\Request $request)
	{
		return (new ProfileUpdates($this->request, $this->lang))->update($request);
	}
	/**
	 * @title 绑定手机:发送验证码 --页面
	 * @description 接口说明: 绑定手机:发送验证码 --页面
	 * @author wyh
	 * @url check_origin_phone
	 * @method GET
	 */
	public function checkOriginPhone()
	{
		return (new PhoneBinding($this->request, $this->lang))->checkOriginPhone();
	}
	/**
	 * @title 绑定手机:发送验证码
	 * @description 接口说明: 绑定手机:发送验证码
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 * @author wyh
	 * @url /bind_phone
	 * @method POST
	 */
	public function bind_phone_send()
	{
		return (new PhoneBinding($this->request, $this->lang))->bind_phone_send();
	}
	/**
	 * @title 绑定手机
	 * @description 接口说明: 绑定手机
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:code type:int require:1  other: desc:验证码
	 * @author wyh
	 * @url bind_phone_handle
	 * @method POST
	 */
	public function bind_phone_handle()
	{
		return (new PhoneBinding($this->request, $this->lang))->bind_phone_handle();
	}
	/**
	 * @title 更绑手机：发送手机验证码
	 * @description 接口说明
	 * @param .name:phone_code type:int require:1  other: desc:区号
	 * @param .name:tel type:int require:1  other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 * @param .name:type type:int require:0 default: 1 other: desc:1为原手机验证，2为新手机验证
	 * @author 上官🔪
	 * @url /bind_phone_code
	 * @method POST
	 */
	public function bind_phone_code(\think\Request $request)
	{
		return (new PhoneBinding($this->request, $this->lang))->bind_phone_code($request);
	}
	/**
	 * @title 更绑手机
	 * @description 接口说明
	 * @param .name:tel type:int require:1  other: desc:手机号
	 * @param .name:code type:int require:1  other: desc:验证码
	 * @param .name:type type:int require:0  default: 1 other: desc:1为原手机验证，2为新手机验证
	 * @author 上官🔪
	 * @url bind_phone_change
	 * @method post
	 */
	public function bind_phone_change(\think\Request $request)
	{
		return (new PhoneBinding($this->request, $this->lang))->bind_phone_change($request);
	}
	/**
	 * @title 展示 绑定微信二维码
	 * @description 接口说明: 返回状态码
	 * @author 上官🔪
	 * @url /bind_wechat
	 * @return data 微信二维码地址
	 * @method get
	 **/
	public function bind_wechat()
	{
		return (new WeChatBinding($this->request, $this->lang, $this->wechat_regist_bind(...)))->bind_wechat();
	}
	/**
	 * @title 微信绑定处理
	 * @description 接口说明: 微信绑定处理
	 * @param .name:code type:int require:1  other: desc:用户授权
	 * @param .name:state type:int require:1  other: desc:微信state
	 * @param .name:id type:int require:0  other: desc:
	 * @method get
	 **@author 上官🔪
	 * @url bind_wechat_handle/:id/
	 */
	public function bind_wechat_handle(\think\Request $request)
	{
		return (new WeChatBinding($this->request, $this->lang, $this->wechat_regist_bind(...)))->bind_wechat_handle($request);
	}
	/**
	 * 注册微信资料并绑定
	 * @param $res :用户信息
	 * @param $appid
	 * @return \think\response\Json
	 */
	protected function wechat_regist_bind($res, $appid, $id)
	{
		return (new WeChatBinding($this->request, $this->lang, $this->wechat_regist_bind(...)))->wechat_regist_bind($res, $appid, $id);
	}
	/**
	 * @title 邮箱绑定:获取验证码
	 * @description 接口说明: 返回状态码
	 * @param .name:email type:str require:1  other: desc:邮箱
	 **@author 上官🔪
	 * @url /bind_email
	 * @method post
	 */
	public function bind_email(\think\Request $request)
	{
		return (new EmailBinding($this->request, $this->lang))->bind_email($request);
	}
	/**
	 * @title 邮箱绑定:执行
	 * @description 接口说明:
	 * @param .name:email type:str require:1  other: desc:邮箱
	 * @param .name:code type:int require:1  other: desc:验证码
	 **@author 上官🔪
	 * @url /bind_email_handle
	 * @method post
	 */
	public function bind_email_handle(\think\Request $request)
	{
		return (new EmailBinding($this->request, $this->lang))->bind_email_handle($request);
	}
	/**
	 * @title 邮箱更绑:获取验证码
	 * @description 接口说明:
	 * @param .name:email type:str require:1  other: desc:邮箱
	 * @param .name:type type:int require:0 default:1 other: desc:1：原邮箱获取，2：新邮箱获取
	 * @author 上官🔪
	 * @url /change_email
	 * @method post
	 */
	public function change_email(\think\Request $request)
	{
		return (new EmailBinding($this->request, $this->lang))->change_email($request);
	}
	/**
	 * @title 邮箱更绑:执行验证
	 * @description 接口说明:
	 * @param .name:email type:str require:1  other: desc:邮箱
	 * @param .name:code type:str require:1  other: desc:验证码
	 * @param .name:type type:int require:0 default:1 other: desc:1：原邮箱验证，2：新邮箱验证
	 * @author 上官🔪
	 * @url /change_email_handle
	 * @method post
	 */
	public function change_email_handle(\think\Request $request)
	{
		return (new EmailBinding($this->request, $this->lang))->change_email_handle($request);
	}
	/**
	 * @title 用户日志
	 * @description 接口说明
	 * @param .name:page type:int require:0 default:1 other: desc:分页
	 * @param .name:page_size type:int require:0 default:10 other: desc:页数据
	 * @param .name:action type:int require:0 default:空字符传 other: desc:login=登录日志
	 * @param name:keywords type:int  require:0  default: other: desc:关键字
	 * @return .id:
	 * @return .username:用户名
	 * @return .url:拜访资源
	 * @return .ip:ip
	 * @return .create_time:时间戳
	 * @throws
	 * @author 上官🔪
	 * @url /user_action_log/:page/
	 * @method GET
	 */
	public function user_action_log(\think\Request $request)
	{
		return app(AccountActivity::class)->user_action_log($request);
	}
	/**
	 * @title 地区列表
	 * @description 接口说明
	 * @param .name:pid type:int require:0 default:1 other: 父级区域id
	 * @return .area_id: 地区id
	 * @return .name:名称
	 * @return .pid:父级id
	 * @throws
	 * @author 上官🔪
	 * @url /areas/:pid/
	 * @method GET
	 */
	public function areas()
	{
		return app(ProfileLocations::class)->areas();
	}
	/**
	 * @title 获取国家列表
	 * @description 接口说明
	 * @return .id: 国家id
	 * @return .name:名称
	 * @author 上官🔪
	 * @url /country
	 * @method GET
	 */
	public function country()
	{
		return app(ProfileLocations::class)->country();
	}
	/**
	 * @title 用户修改密码
	 * @description 接口说明
	 * @param .name:old_password type:string require:0 default:1 other: 旧密码
	 * @param .name:password type:string require:1 default:1 other: desc:新密码
	 * @param .name:re_password type:string require:1 default:1 other: desc:重复新密码
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 * @param .name:flag type:string require:0 other: desc:兼容旧客户端，设密流程由服务端判定
	 * @author wyh
	 * @url modify_password
	 * @method POST
	 */
	public function modifyPassword()
	{
		return (new PasswordChanges($this->request, $this->lang))->modifyPassword();
	}
	/**
	 * 时间 2020/4/30 16:40
	 * @title 登录短信提醒
	 * @desc 登录短信提醒
	 * @url login_sms_reminder
	 * @method  POST
	 * @param .name:status type:int require:1 default:0 other: desc:开启1=开启0=关闭
	 * @param .name:code type:int require:0 default:0 other: desc:关闭的时候需要短信验证
	 * @author liyongjun
	 * @version v1
	 */
	public function loginSmsReminder()
	{
		return (new LoginNotifications($this->request, $this->lang))->loginSmsReminder();
	}
	/**
	 * @title 登录提醒关闭验证短信发送
	 * @description 接口说明:登录提醒关闭验证短信发送(phone)
	 * @author lyj
	 * @param .name:captcha type:int require:0 default:0 other: desc:
	 * @url /remind_send
	 * @method POST
	 */
	public function remindSend()
	{
		return (new LoginNotifications($this->request, $this->lang))->remindSend();
	}
	/**
	 * @title 登录提醒关闭验证邮件发送
	 * @description 接口说明:登录提醒关闭验证邮件发送(email)
	 * @author wyh
	 * @param .name:captcha type:int require:0 default:0 other: desc:
	 * @url /remind_email_send
	 * @method POST
	 */
	public function remindEmailSend()
	{
		return (new LoginNotifications($this->request, $this->lang))->remindEmailSend();
	}
	/**
	 * 时间 2020/12/11 16:40
	 * @title 登录邮件提醒
	 * @desc 登录邮件提醒
	 * @url login_email_reminder
	 * @method  POST
	 * @param .name:status type:int require:1 default:0 other: desc:开启1=开启0=关闭
	 * @param .name:code type:int require:0 default:0 other: desc:关闭的时候需要短信验证
	 * @author wyh
	 * @version v1
	 */
	public function loginEmailReminder()
	{
		return (new LoginNotifications($this->request, $this->lang))->loginEmailReminder();
	}
	/**
	 * 时间 2020/5/9 17:25
	 * @title 获取地址信息
	 * @desc 获取地址信息
	 * @url get_areas
	 * @method  GET
	 * @return areas  - 地址信息(数组)
	 * @return country  - 国家信息(数组)
	 * @author liyongjun
	 * @version v1
	 */
	public function getAreas()
	{
		return app(ProfileLocations::class)->getAreas();
	}
	/**
	 * 时间 2020/6/24 11:25
	 * @title 获取销售员
	 * @desc 获取销售员
	 * @url get_saler
	 * @method  GET
	 * @return list:销售员数据@
	 * @list  id:销售员id
	 * @list  user_nickname:销售员昵称
	 * @list  user_email:销售员邮箱
	 * @return saleset:是否显示销售@
	 * @author lgd
	 * @version v1
	 */
	public function getSaler()
	{
		ContactPermissions::require(request(), 'profile');
		$uid = $this->request->uid;
		$client = db("clients")->field("sale_id")->where("id", $uid)->find();
		if (empty($client["sale_id"]) || $client["sale_id"] == 0) {
			$data = db("user")->field("id,user_nickname")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
		} else {
			$data = db("user")->field("id,user_nickname")->where("id", $client["sale_id"])->select()->toArray();
		}
		return jsons(["status" => 200, "msg" => "", "data" => $data, "saleset" => configuration("sale_setting")]);
	}
	/**
	 * 时间 2020/6/24 11:25
	 * @title 设定销售员
	 * @desc 设定销售员
	 * @param name:uid type:int  require:0  default:1 other: desc:用户id
	 * @param name:sale_id type:int  require:0  default:1 other: desc:销售员id
	 * @param name:type type:int  require:0  default:1 other: desc:1下单2注册
	 * @url set_saler
	 * @method  POST
	 * @author lgd
	 * @version v1
	 */
	public function setSaler()
	{
		return (new ProfileUpdates($this->request, $this->lang))->setSaler();
	}
	/**
	 * @title 注销
	 * @description 接口说明:
	 **@author 上官🔪
	 * @url /logOut
	 * @method get
	 */
	public function logOut()
	{
		$token = request()->attributes->get("authenticated_client_token");
		if (is_string($token) && $token !== "") {
			\think\facade\Cache::delete("client_user_login_token_" . $token);
		}
		active_logs(sprintf($this->lang["User_home_loginout"], $this->request->uid), $this->request->uid, 1);
		active_logs(sprintf($this->lang["User_home_loginout"], $this->request->uid), $this->request->uid, 1, 2);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
}
