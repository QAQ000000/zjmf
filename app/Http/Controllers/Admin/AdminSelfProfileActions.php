<?php

namespace App\Http\Controllers\Admin;

use App\Services\Upstream\AdminAlertContact;
use InvalidArgumentException;

trait AdminSelfProfileActions
{
	/**
	 * @title 管理员修改自己信息(页面)
	 * @description 接口说明:管理员修改自己信息
	 * @author wyh
	 * @url admin/user/edit_self_info_page
	 * @method GET
	 * @throws
	 * @return user:用户信息@
	 * @user user_login:用户名
	 * @user user_nickname:真实姓名
	 * @user user_email:邮箱
	 * @user language:语言
	 * @return lang:语言列表@
	 */
	public function editSelfInfoPage()
	{
		$id = cmf_get_current_admin_id();
		$user = \App\Support\ThinkDbBridge::name("user")
			->field("id,user_login,user_nickname,user_email,language,mobile")
			->where("id", $id)->find();
		$lang = get_language_list();
		$data = ["user" => $user, "lang" => $lang];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	* @title 管理员修改自己信息
	* @description 接口说明:管理员修改自己信息
	* @author wyh
	* @url admin/user/edit_self_info
	* @method POST
	* @throws
	* @param  .name:id type:string require:1 default:1 other: desc:管理员ID
	* @param  .name:user_login type:string require:1 default:1 other: desc:用户名
	  @param  .name:user_nickname type:string require:1 default:1 other: desc:真实姓名
	* @param  .name:user_email type:string require:1 default:1 other: desc:邮箱
	* @param  .name:language type:string require:1 default:1 other: desc:语言
	* @param  .name:original_pass type:string require:0 default:1 other: desc:原密码(不修改，此参数不传)
	* @param  .name:user_pass type:string require:0 default:1 other: desc:新密码(不修改，此参数不传)
	* @param  .name:re_user_pass type:string require:0 default:1 other: desc:确认密码(不修改，此参数不传)
	*/
	public function editSelfInfo()
	{
		if ($this->request->isPost()) {
			$params = $this->request->param();
			$uid = cmf_get_current_admin_id();
			if ($uid != ($params["id"] ?? null)) {
				return jsonrule(["status" => 400, "msg" => "非法操作"]);
			}
			$exist = \App\Support\ThinkDbBridge::name("user")->where("id", "=", $uid)->find();
			if (!$exist) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$params += array_intersect_key($exist, array_flip(["user_login", "user_email", "language"]));
			$rule = ["user_login" => "max:15", "user_nickname" => "max:15", "user_email" => "require|email", "language" => "require", "user_pass" => "max:20"];
			if (($params["user_pass"] ?? "") !== "") {
				$rule["re_user_pass"] = "require|max:20|confirm:user_pass";
			}
			$msg = ["user_email.require" => "邮箱不能为空", "language.require" => "语言不能为空", "re_user_pass.confirm" => "两次密码不一致"];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			if (preg_match("/[^0-9a-zA-z]/i", $params["user_login"])) {
				return jsonrule(["status" => 400, "msg" => lang("用户名只能由字母和数字组成")]);
			}
			$exist1 = \App\Support\ThinkDbBridge::name("user")->where("id", "<>", $uid)->where("user_login", $params["user_login"])->find();
			if (!empty($exist1)) {
				return jsonrule(["status" => 400, "msg" => "用户名已存在"]);
			}
			try {
				$insert = app(AdminAlertContact::class)->changes($params);
			} catch (InvalidArgumentException $error) {
				return jsonrule(["status" => 400, "msg" => $error->getMessage()]);
			}
			$dec = $insert === [] ? "" : "更新通知联系方式";

			$insert += ["user_login" => $params["user_login"], "user_email" => $params["user_email"], "language" => $params["language"]];
			if (isset($params["user_pass"][0])) {
				if (empty($params["original_pass"][0])) {
					return jsonrule(["status" => 400, "msg" => "请输入原密码"]);
				}
				if (!cmf_compare_password($params["original_pass"], $exist["user_pass"])) {
					return jsonrule(["status" => 400, "msg" => "原密码错误"]);
				}
				$insert["user_pass"] = cmf_password($params["user_pass"]);
			}
			if (!empty($params["user_email"]) && $params["user_email"] != $exist["user_email"]) {
				$dec .= "邮箱" . $exist["user_email"] . "改为" . $params["user_email"];
			}
			if (!empty($params["user_login"]) && $params["user_login"] != $exist["user_login"]) {
				$dec .= " - 用户名" . $exist["user_login"] . "改为" . $params["user_login"];
			}
			if (!empty($params["language"]) && $params["language"] != $exist["language"]) {
				$dec .= " - 语言" . $exist["language"] . "改为" . $params["language"];
			}
			$res = secondVerifyResultAdmin("modify_password");
			if ($res["status"] != 200) {
				return jsonrule($res);
			}
			\App\Support\ThinkDbBridge::startTrans();
			try {
				\App\Support\ThinkDbBridge::name("user")->where("id", $uid)->update($insert);
				if (isset($params["user_pass"][0])) {
					if (!cmf_compare_password($params["user_pass"], $exist["user_pass"])) {
						$dec .= " - 修改了密码";
						$token = md5(uniqid()) . md5(uniqid());
						\App\Support\ThinkDbBridge::name("user_token")->where("user_id", $uid)->update(["token" => $token]);
					}
				}
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
			if (!empty($dec)) {
				active_log_final(sprintf($this->lang["User_admin_edit_page_success"], $uid, $dec), $uid);
			}
			unset($dec);
			return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
}
