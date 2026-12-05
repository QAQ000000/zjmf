<?php

namespace App\Services\Tickets\Admin;

use App\Http\Requests\Admin\TicketStoreRequest;

/** Admin ticket use cases behind the existing controller and department checks. */
final class TicketCreation
{
    public function __construct(private readonly TicketContext $context) {}

    /**
     * @title 新建工单页面
     * @param  .name:tid type:int require:1 default: other: desc:工单id
     * @description 新建工单页面
     * @return      .client.id:用户id
     * @return      .client.username:用户名
     * @return      .client.email:邮箱
     * @return      .client.companyname:公司名
     * @return      .department.id:部门id
     * @return      .department.name:部门名称
     * @return      .custom_arr 自定义参数列表
     * @author huanghao
     * @url         admin/add_ticket_page
     * @method      GET
     * @time        2019-11-27
     */
    public function createPage()
    {
        $id = intval(request()->query("tid"));
        $ticket = \App\Support\ThinkDbBridge::name("ticket")->field("uid,id")->where("tid", $id)->find();
        $data["client"] = \App\Support\ThinkDbBridge::name("clients")->field("id,username,email,companyname")->where("id", $ticket["uid"])->find();
        $allow = model("TicketDepartmentAdmin")->getAllow();
        $data["department"] = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("hidden", 0)->whereIn("id", $allow)->select()->toArray();
        $custom_arr = \App\Support\ThinkDbBridge::name("customfieldsvalues")->field("A.value,B.fieldname")->alias("A")->join("customfields B", "A.fieldid = B.id")->where("A.relid", $ticket["id"])->select()->toArray();
        $data["custom_arr"] = $custom_arr;
        $data["user"] = \App\Support\ThinkDbBridge::name("user")->find(cmf_get_current_admin_id());
        $result["status"] = 200;
        $result["msg"] = lang("SUCCESS MESSAGE");
        $result["data"] = $data;
        return jsonrule($result);
    }

    /**
     * @title 新建工单
     * @description 新建工单
     * @param       .name:uid type:int require:0 default: other: desc:用户id
     * @param       .name:name type:string require:0 default: other: desc:用户名称
     * @param       .name:email type:string require:0 default: other: desc:邮箱地址
     * @param       .name:send type:int require:0 default:0 other: desc:是否发送邮件
     * @param       .name:cc type:string require:0 default: other: desc:抄送收件人
     * @param       .name:title type:string require:1 default: other: desc:主题
     * @param       .name:dptid type:int require:1 default: other: desc:部门id
     * @param       .name:priority type:string require:0 default:medium other: desc:优先级high高,medium中,low低
     * @param       .name:content type:string require:1 default: other: desc:内容
     * @param       .name:attachment type:file&array require:0 default: other: desc:附件
     * @author huanghao
     * @url         admin/add_ticket
     * @method      POST
     * @time        2019-11-27
     */
    public function add(TicketStoreRequest $request)
    {
        $params = $request->validated();
        $params["dptid"] = intval($params["dptid"]);
        $data = [];
        if (!empty($params["uid"])) {
            $r = \App\Support\ThinkDbBridge::name("clients")->where("id", $params["uid"])->where("status", 1)->find();
            if (empty($r)) {
                $result["status"] = 406;
                $result["msg"] = lang("ID_ERROR");
                return jsonrule($result);
            }
            $params["name"] = $r["username"];
            $params["email"] = $r["email"];
            $data["uid"] = $params["uid"];
            $data["name"] = "";
            $data["email"] = "";
        } else {
            if (empty($params["name"]) || empty($params["email"])) {
                $result["status"] = 406;
                $result["msg"] = lang("TICKET_MUST_HAVE_USER");
                return jsonrule($result);
            }
            $data["name"] = $params["name"];
            $data["email"] = $params["email"];
        }
        if (!model("TicketDepartmentAdmin")->check($params["dptid"])) {
            $result["status"] = 406;
            $result["msg"] = lang("您没有此部门权限");
            return jsonrule($result);
        }
        $upload = app(\App\Services\Logic\Upload::class);
        $attachments = $upload->moveToList($params["attachment"] ?? [], config("ticket_attachments"));
        if (isset($attachments["error"])) {
            return jsonrule(["status" => 400, "msg" => $attachments["error"]]);
        }
        $params["attachment"] = $attachments;
        $admin = $request->attributes->getInt("admin_id");
        $admin_info = \App\Support\ThinkDbBridge::name("user")->field("id,user_login")->where("id", $admin)->find();
        $data["dptid"] = $params["dptid"];
        $data["attachment"] = implode(",", $attachments);
        $data["create_time"] = time();
        $data["title"] = $params["title"];
        $data["content"] = model("Ticket")->parse($params["content"], ["name" => $params["name"], "email" => $params["email"]]);
        $data["status"] = 1;
        $data["admin_id"] = $admin;
        $data["priority"] = !empty($params["priority"]) ? $params["priority"] : "medium";
        $data["admin"] = $admin_info["user_login"] ?: "";
        $data["client_unread"] = 1;
        $data["tid"] = model("Ticket")->getTid();
        $data["c"] = cmf_random_str(8, "lower_upper_number");
        $data["cc"] = ($params["cc"] ?? "") ?: "";
        $data["last_reply_time"] = time();
        $r = \App\Support\ThinkDbBridge::name("ticket")->insertGetId($data);
        if ($r) {
            if (!empty($params["send"])) {
                $email = new \app\common\logic\Email();
                $email->is_admin = true;
                $email->sendEmailBase($r, "工单创建成功", "support");
            }
            $message_template_type = array_column(config("message_template_type"), "id", "name");
            $sms = new \app\common\logic\Sms();
            $uid = $data["uid"] ?? 0;
            $client = $this->context->smsPolicy($message_template_type[strtolower("Support_Ticket_Opened")], $uid, $sms);
            if ($client) {
                $params = ["ticket_createtime" => date("Y-m-d H:i:s", time()), "ticketnumber_tickettitle" => $data["title"]];
                $sms->sendSms($message_template_type[strtolower("Support_Ticket_Opened")], $client["phone_code"] . $client["phonenumber"], $params, false, $uid);
            }
            model("SystemLog")->log(lang("TICKET_ADD_SUCCESS_ADMIN", [$data["tid"]]), "ticket", $r);
            $data["attachment"] = array_filter(explode(",", $data["attachment"]));
            foreach ($data["attachment"] as $k => $v) {
                $data["attachment"][$k] = config("ticket_attachments") . $v;
            }
            $hook_data = ["ticketid" => $r, "tid" => $data["tid"], "uid" => \intval($uid), "dptid" => $data["dptid"], "dptname" => \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $data["dptid"])->value("name"), "title" => html_entity_decode($data["title"], ENT_QUOTES), "content" => html_entity_decode($data["content"], ENT_QUOTES), "priority" => $data["priority"], "attachment" => $data["attachment"] ?: []];
            $this->context->hook("ticket_open_admin", $hook_data);
        }
        $result["status"] = 200;
        $result["msg"] = lang("ADD SUCCESS");
        $result["data"] = $r;
        if (!empty($params["uid"])) {
            $this->context->activeLog(sprintf($this->context->language["Ticket_admin_add"], $params["uid"], $r, $data["title"]), $params["uid"]);
        } else {
            $this->context->activeLog(sprintf($this->context->language["Ticket_admin_add1"], $r, $data["title"]));
        }
        return jsonrule($result);
    }
}
