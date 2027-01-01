<?php

namespace App\Services\Clients;

use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;

final class ClientProfile
{
    public function read(\think\Request $request, bool $full = true, bool $withGroup = true, bool $credentials = true)
	{
		$id = $request->uid;
		$auth = $request->laravelRequest();
		$canBill = ContactPermissions::allows($auth, 'invoices');
		if (!ContactPermissions::allows($auth, 'profile')) {
			// Shared templates need the signed-in identity even on pages that do not require profile access.
			$user = ["id" => $id, "username" => (string) $auth->attributes->get('uname')];
			if ($canBill) {
				$user["credit"] = ClientRequestRecord::read((int) $id)["credit"] ?? 0;
			}
			return jsons(["status" => 200, "user" => $user]);
		}
		$userinfo = ClientRequestRecord::project((int) $id, "id,username,usertype,sex,profession,signature,companyname,groupid,email,wechat_id,country,province,city,region,address1,postcode,phonenumber,currency,defaultgateway,credit,billingcid,cardtype,cardlastfour,host,language,emailoptout,marketing_emails_opt_in,overrideautoclose,allow_sso,know_us,is_login_sms_reminder,password,create_time,sale_id,qq,api_password,second_verify,status,email_remind,api_open,send_close");
		if (!$canBill) {
			unset($userinfo["credit"], $userinfo["cardtype"], $userinfo["cardlastfour"], $userinfo["billingcid"]);
		}
		$userinfo["defaultgateway"] = getGateway($id);
		$userinfo["is_password"] = isset($userinfo["password"][1]) ? 1 : 0;
		unset($userinfo["password"]);
		if (isset($userinfo["wechat_id"]) && !empty($userinfo["wechat_id"])) {
			$wechat_info = db("wechat_user")->where("id", $userinfo["wechat_id"])->find();
			if (!$wechat_info) {
				$data = ["status" => 400, "msg" => "获取微信信息失败"];
				return json($data);
			}
			$userinfo["username"] = $wechat_info["nickname"];
			$userinfo["sex"] = $wechat_info["sex"];
			$userinfo["country"] = $wechat_info["country"];
			$userinfo["province"] = $wechat_info["province"];
			$userinfo["city"] = $wechat_info["city"];
		}
		$userinfo["certifi"] = $this->certificate((int) $id);
		$userinfo["api_password"] = $credentials && (int) $request->contactid === 0 && $userinfo["api_password"]
			? htmlspecialchars_decode(aesPasswordDecode($userinfo["api_password"])) : "";
		$client_customs_value = $full ? (new \app\common\model\CustomfieldsModel())->getCustomFieldValue($id) : [];
		$group = $withGroup ? \App\Support\ThinkDbBridge::name("client_groups")->field("group_name,group_colour")->where("id", $userinfo["groupid"])->find() : null;
		$data = ["allow_resource_api" => judgeApi($id), "allow_second_verify" => intval(configuration("second_verify_home")), "user" => $userinfo, "certifi_open" => configuration("certifi_open") ?? 1, "customs" => $client_customs_value, "gateways" => $full ? gateway_list1() : [], "client_group" => $group, "developer" => [], "status" => 200, "msg" => lang("SUCCESS MESSAGE"), "second_verify_action_home" => explode(",", configuration("second_verify_action_home")), "voucher_manager" => configuration("voucher_manager") ?? 0, "buy_product_must_bind_phone" => buyProductMustBindPhone($id) ? 0 : 1, "shd_allow_sms_send" => configuration("shd_allow_sms_send"), "shd_allow_email_send" => configuration("shd_allow_email_send")];
		$allow_resource_api_realname = configuration("allow_resource_api_realname") ?? 0;
		$allow_resource_api_phone = configuration("allow_resource_api_phone") ?? 0;
		$phone_verify = $userinfo["phonenumber"] ? 1 : 0;
		if ($data["allow_resource_api"]) {
			$realname = 1;
			$_phone = 1;
			if ($allow_resource_api_realname) {
				$realname = $userinfo["certifi"]["status"] == 1 ? 1 : 0;
			}
			if ($allow_resource_api_phone) {
				$_phone = $phone_verify;
			}
			$data["allow_resource_api"] = $realname && $_phone ? $data["allow_resource_api"] : 0;
		}
		return jsons($data);
	}

    public function certificate(int $uid): array
    {
        foreach (['company', 'person'] as $kind) {
            $row = $this->certificates($uid, $kind)[0] ?? null;
            if ($row && $row['status'] == 1) {
                return ['name' => $row['auth_real_name'] ?? '', 'status' => $row['status'],
                    'auth_fail' => $row['auth_fail'] ?? '', 'type' => 'certifi_'.$kind];
            }
        }
        return ['name' => '', 'status' => 2, 'auth_fail' => '', 'type' => 'certifi_person'];
    }

    public function approved(int $uid): bool
    {
        foreach (['person', 'company'] as $kind) {
            foreach ($this->certificates($uid, $kind) as $row) {
                if ($row['status'] == 1) {
                    return true;
                }
            }
        }
        return false;
    }

    private function certificates(int $uid, string $kind): array
    {
        return app(\App\Support\SiteDataCache::class)->remember('certification:'.$kind.':'.$uid,
            static fn (): array => \App\Support\ThinkDbBridge::name('certifi_'.$kind)
                ->where('auth_user_id', $uid)->select()->toArray());
    }
}
