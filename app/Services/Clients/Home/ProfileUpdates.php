<?php

namespace App\Services\Clients\Home;

use App\Support\ContactPermissions;

final class ProfileUpdates
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function update(\think\Request $request)
    {
        ContactPermissions::require($request->laravelRequest(), 'profile');
        $id = $request->uid;
        $data = $params = $this->request->only(["username", "sex", "avatar", "profession", "signature", "companyname", "country", "province", "city", "region", "address1", "postcode", "currency", "defaultgateway", "notes", "language", "know_us", "custom", "qq", "marketing_emails_opt_in", "send_close"]);
        foreach (['marketing_emails_opt_in', 'send_close'] as $flag) {
            if (array_key_exists($flag, $data) && empty($data[$flag])) {
                $data[$flag] = 0;
            }
        }
        $resultuid = db("clients")->where("id", $id)->find();
        $dec = array_key_exists('defaultgateway', $this->request->param())
            ? $this->gatewayChange($resultuid['defaultgateway'] ?? '', $data['defaultgateway'] ?? null)
            : '';
        if ($dec === null) {
            return json(['status' => 400, 'msg' => lang('无效支付方式')]);
        }
        $validate = new \app\home\validate\UserValidate();
        if (true !== $validate->remove("country", "require")->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        unset($data["__token__"]);
        unset($data["_method"]);
        $customs = $data['custom'] ?? null;
        unset($data['custom']);
        if (array_key_exists('custom', $this->request->param())) {
            if (!is_array($customs)) {
                return json(['status' => 400, 'msg' => '参数错误']);
            }
            $fields = \App\Support\ThinkDbBridge::name('customfields')->field('id,fieldname,fieldtype,fieldoptions,required,regexpr')
                ->where('type', 'client')->where('adminonly', 0)->select()->toArray();
            $fields = array_column($fields, null, 'id');
            foreach ($customs as $fieldId => $value) {
                if (!isset($fields[$fieldId]) || !is_scalar($value)) {
                    return json(['status' => 400, 'msg' => '参数错误']);
                }
            }
            $customModel = new \app\common\model\CustomfieldsModel();
            $submittedOrRequired = array_filter($fields, static fn ($field) => $field['required'] || isset($customs[$field['id']]));
            $res = $customModel->check($submittedOrRequired, $customs);
            if ($res['status'] === 'error') {
                return json(['status' => 400, 'msg' => $res['msg']]);
            }
        }
        if (isset($data["avatar"][0])) {
            $upload = new \app\common\logic\Upload();
            $avatar = $upload->moveTo($data["avatar"], config("client_avatar"));
            if (isset($avatar["error"])) {
                return json(["status" => 400, "msg" => $avatar["error"]]);
            }
        }
        $data["update_time"] = time();
        if (empty($data['currency'])) {
            unset($data['currency']);
        }
        if (!empty($params["username"]) && $params["username"] != $resultuid["username"]) {
            $dec .= "  客户名: " . $resultuid["username"] . "改为" . $params["username"] . " - ";
        }
        if (!empty($params["password"]) && $params["password"] != $resultuid["password"]) {
            $dec .= "  密码: " . $resultuid["password"] . "改为" . $params["password"] . " - ";
        }
        if (!empty($params["sex"]) && $params["sex"] != $resultuid["sex"]) {
            $dec .= "  性别: " . $resultuid["sex"] . "改为" . $params["sex"] . " - ";
        }
        if (!empty($params["qq"]) && $params["qq"] != $resultuid["qq"]) {
            $dec .= "  qq: " . $resultuid["qq"] . "改为" . $params["qq"] . " - ";
        }
        if (!empty($params["avatar"]) && $params["avatar"] != $resultuid["avatar"]) {
            $dec .= "  头像: " . $resultuid["avatar"] . "改为" . $params["avatar"] . " - ";
        }
        if (!empty($params["profession"]) && $params["profession"] != $resultuid["profession"]) {
            $dec .= "  职业: " . $resultuid["profession"] . "改为" . $params["profession"] . " - ";
        }
        if (!empty($params["signature"]) && $params["signature"] != $resultuid["signature"]) {
            $dec .= "  个性签名: " . $resultuid["signature"] . "改为" . $params["signature"] . " - ";
        }
        if (!empty($params["companyname"]) && $params["companyname"] != $resultuid["companyname"]) {
            $dec .= "  所在公司: " . $resultuid["companyname"] . "改为" . $params["companyname"] . " - ";
        }
        if (!empty($params["email"]) && $params["email"] != $resultuid["email"]) {
            $dec .= "  邮件: " . $resultuid["email"] . "改为" . $params["email"] . " - ";
        }
        if (!empty($params["country"]) && $params["country"] != $resultuid["country"]) {
            $dec .= "  国家: " . $resultuid["country"] . "改为" . $params["country"] . " - ";
        }
        if (!empty($params["province"]) && $params["province"] != $resultuid["province"]) {
            $dec .= "  省份: " . $resultuid["province"] . "改为" . $params["province"] . " - ";
        }
        if (!empty($params["city"]) && $params["city"] != $resultuid["city"]) {
            $dec .= "  城市: " . $resultuid["city"] . "改为" . $params["city"] . " - ";
        }
        if (!empty($params["region"]) && $params["region"] != $resultuid["region"]) {
            $dec .= "  区: " . $resultuid["region"] . "改为" . $params["region"] . " - ";
        }
        if (!empty($params["address1"]) && $params["address1"] != $resultuid["address1"]) {
            $dec .= "  具体地址1: " . $resultuid["address1"] . "改为" . $params["address1"] . " - ";
        }
        if (!empty($params["address2"]) && $params["address2"] != $resultuid["address2"]) {
            $dec .= "  具体地址2: " . $resultuid["address2"] . "改为" . $params["address2"] . " - ";
        }
        if (!empty($params["postcode"]) && $params["postcode"] != $resultuid["postcode"]) {
            $dec .= "  邮编: " . $resultuid["postcode"] . "改为" . $params["postcode"] . " - ";
        }
        if (!empty($params["phone_code"]) && $params["phone_code"] != $resultuid["phone_code"]) {
            $dec .= "  国际电话区号: " . $resultuid["phone_code"] . "改为" . $params["phone_code"] . " - ";
        }
        if (!empty($params["phonenumber"]) && $params["phonenumber"] != $resultuid["phonenumber"]) {
            $dec .= "  电话: " . $resultuid["phonenumber"] . "改为" . $params["phonenumber"] . " - ";
        }
        if (!empty($params["notes"]) && $params["notes"] != $resultuid["notes"]) {
            $dec .= "  备注: " . $resultuid["notes"] . "改为" . $params["notes"] . " - ";
        }
        if (!empty($params["groupid"]) && $params["groupid"] != $resultuid["groupid"]) {
            $dec .= "  客户分组Group ID:" . $resultuid["groupid"] . "改为" . $params["groupid"] . " - ";
        }
        if (!empty($params["status"]) && $params["status"] != $resultuid["status"]) {
            $dec .= "  状态: " . $resultuid["status"] . "改为" . $params["status"] . " - ";
        }
        if (!empty($params["language"]) && $params["language"] != $resultuid["language"]) {
            $dec .= "  语言: " . $resultuid["language"] . "改为" . $params["language"] . " - ";
        }
        if (!empty($params["know_us"]) && $params["know_us"] != $resultuid["know_us"]) {
            $dec .= "  了解途径: " . $resultuid["know_us"] . "改为" . $params["know_us"] . " - ";
        }
        $flag = true;
        \App\Support\ThinkDbBridge::startTrans();
        try {
            db("clients")->where("id", $id)->update($data);
            if ($customs) {
                $customModel->updateCustomValue(0, $id, $customs, 'client');
            }
            \App\Support\ThinkDbBridge::commit();
        } catch (\Exception $e) {
            \App\Support\ThinkDbBridge::rollback();
            $flag = false;
        }
        if ($flag) {
            active_logs(sprintf($this->lang["User_home_update_userinfo_success"], $id, $dec), $id);
            active_logs(sprintf($this->lang["User_home_update_userinfo_success_home"], $id), $id, "", 2);
            unset($dec);
            return jsons(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
        }
        return jsons(["status" => 400, "msg" => lang("UPDATE FAIL")]);
    }

    private function gatewayChange(string $previous, mixed $requested): ?string
    {
        if ($requested === '' || $requested === $previous) {
            return '';
        }
        if (!is_string($requested)) {
            return null;
        }
        $titles = array_column(gateway_list1(), 'title', 'name');
        if (!isset($titles[$requested])) {
            return null;
        }
        $from = $titles[$previous] ?? ($previous === '' ? '未设置' : $previous);

        return "  选择默认支付接口: {$from}改为{$titles[$requested]} - ";
    }

    public function setSaler()
    {
        ContactPermissions::require($this->request->laravelRequest(), 'profile');
        $param = $this->request->param();
        $sale_id = isset($param["sale_id"]) ? intval($param["sale_id"]) : 0;
        $uid = (int) $this->request->uid;
        if ($uid <= 0) {
            return jsons(["status" => 405, "msg" => "请登陆后再试"]);
        }
        if (!\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("sale_id")) {
            return jsons(["status" => 200, "msg" => "设定成功"]);
        }
        if (!$sale_id) {
            $sale_setting = configuration("sale_setting");
            if ($sale_setting == 0) {
                return jsons(["status" => 200, "msg" => "设定成功"]);
            } elseif ($sale_setting == 1) {
                $sale_auto_setting = configuration("sale_auto_setting");
                if ($sale_auto_setting == 1) {
                    $data = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
                    $num = rand(0, count($data));
                    if (count($data) == 1) {
                        $num = 0;
                    }
                    $sale_id = $data[$num]["id"];
                } else {
                    $setsalerinc = configuration("setsalerinc") ?? 0;
                    $data = db("user")->field("id")->where("is_sale", 1)->where("id", ">", $setsalerinc)->order("id", "asc")->where("sale_is_use", 1)->find();
                    if (empty($data)) {
                        $data = db("user")->field("id")->where("is_sale", 1)->where("sale_is_use", 1)->order("id", "asc")->find();
                    }
                    $sale_id = $data["id"];
                    updateConfiguration("setsalerinc", $sale_id);
                }
            }
        }
        $data = db("user")->field("id,user_nickname,user_email")->where("id", $sale_id)->where("is_sale", 1)->where("sale_is_use", 1)->find();
        if ($sale_id != 0 && empty($data)) {
            return jsons(["status" => 400, "msg" => "失败"]);
        }
        if ($sale_id) {
            $res = Db("clients")->where("id", $uid)->update(["sale_id" => $sale_id]);
        }
        return jsons(["status" => 200, "msg" => "设定成功"]);
    }
}
