<?php

namespace App\Services\Clients\Admin;

use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Legacy customer-management use cases; HTTP identity remains on UserManageController. */
final class ClientLifecycle
{
    public function __construct(private readonly ClientManagementContext $context) {}

    /**
     * @title 关闭(或者开启)客户
     * @description 接口说明:关闭(或者开启)客户
     * @param .name:uid type:int require:1 default:0 other: desc:客户ID
     * @author wyh
     * @url /admin/close_client/:uid
     * @param .name:type type:string require:1 default:1 other: desc:类型：close关闭客户，open开启
     * @method GET
     */
    public function closeClient(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = isset($params["uid"]) ? intval($params["uid"]) : "";
        if (!$uid) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $type = isset($params["type"]) ? $params["type"] : "close";
        if ($type == "close") {
            try {
                $clients = $this->context->clients->closeClient($uid);
                active_log(sprintf($this->context->lang["UserManage_user_closeClient_success"], $clients["username"], $uid), $uid);
                hook("client_close", ["userid" => $uid]);
            } catch (\Exception $e) {
                return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
            return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
        } elseif ($type == "open") {
            \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["status" => 1]);
            $clients = \App\Support\ThinkDbBridge::name("clients")->field("status,username")->where("id", $uid)->find();
            active_log(sprintf($this->context->lang["UserManage_user_openClient_success"], $clients["username"], $uid), $uid);
            return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => "错误操作"]);
        }
    }

    /**
     * @title 删除客户
     * @description 接口说明:删除客户
     * @param .name:uid type:int require:1 default:0 other: desc:客户ID
     * @author wyh
     * @url /admin/delete_client/:uid
     * @method GET
     */
    public function deleteClient(Request $request)
    {
        $params = AdminRequestInput::all($request);
        $uid = filter_var($params["uid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($uid === false) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
        }
        try {
            $result = $this->context->clients->deleteClient($uid);
        } catch (\Throwable $e) {
            report($e);
            return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
        }
        if ($result["status"] !== 200) {
            return jsonrule($result);
        }
        $client = $result["client"];
        $avatar = $client["avatar"];
        $avatarDirectory = (string) $this->context->getAvatar;
        if ($avatarDirectory !== "" && $avatar && basename($avatar) === $avatar && !str_starts_with($avatar, "用户头像")
            && !ThinkDbBridge::name("clients")->where("avatar", $avatar)->value("id")) {
            @unlink(rtrim($avatarDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $avatar);
        }
        active_log(sprintf($this->context->lang["UserManage_user_deleteClient_success"], $client["username"], $uid), $uid);
        active_log(sprintf($this->context->lang["UserManage_user_deleteClient_success"], $client["username"], $uid), $uid, "", 2);
        hook("client_delete", ["userid" => $uid]);
        return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
    }

    /**
     * @title  以该客户登录
     * @description 接口说明: 以该客户登录
     * @param .name:uid type:int require:0  other: desc:用户ID
     * @return  data:账单列表@
     * @data id:账单ID
     * @throws
     * @author wyh
     * @url admin/login_by_user/:uid
     * @method get
     */
    public function loginByUser(Request $request)
    {
        $param = AdminRequestInput::all($request);
        $uid = intval($param["uid"]);
        if (!($this->context->callbacks["check1"])($uid)) {
            return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
        }
        $result = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("id", $uid)->find();
        if ($result) {
            $userinfo["id"] = $result["id"];
            $userinfo["username"] = $result["username"];
            $userinfo["credential_type"] = "impersonation";
            active_log(sprintf($this->context->lang["UserManage_user_loginByUser_success"], $uid), $uid);
            $jwt = createJwt($userinfo);
            userSetCookie($jwt);
            return jsonrule(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
        }
        active_log(sprintf($this->context->lang["UserManage_user_loginByUser_fail"], $uid, lang("登录失败")), $uid);
        return jsonrule(["status" => 400, "msg" => lang("登录失败")]);
    }

    public function download($file_dir)
    {
        return is_file($file_dir) ? download($file_dir) : ["status" => 400, "msg" => "文件不存在"];
    }
}
