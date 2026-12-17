<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\Cache;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class MailSettings
{

    private array $charset = ["utf-8", "8bit", "7bit", "binary", "base64", "quoted-printable"];
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 邮件设置页面
     * @description 接口说明:邮件设置页面
     * @author wyh
     * @url /admin/config_general/email_indexemail_index_post
     * @method GET
     * @return .shd_allow_email_send:邮件设置,1开启,0关闭
     * @return .type:邮件类型
     * @return .charset:设置发送的邮件的编码
     * @return .port:设置ssl连接smtp服务器的远程服务器端口号
     * @return .host:链接qq域名邮箱的服务器地址
     * @return .username:smtp登录的账号 QQ邮箱即可
     * @return .password:smtp登录的密码 使用生成的授权码
     * @return .smtpsecure:设置使用ssl加密方式登录鉴权
     * @return .fromname: 系统邮件名
     * @return .systememail:系统邮箱名
     * @return .subject:邮件的主题
     * @return .body:邮件内容
     */
    public function emailIndex()
    {
        $res = [];
        $res["status"] = 200;
        $res["charsets"] = $this->charset;
        $res["msg"] = lang("SUCCESS MESSAGE");
        $res["shd_allow_email_send"] = configuration("shd_allow_email_send");
        $res["type"] = configuration("email_type");
        $res["charset"] = configuration("email_charset");
        $res["port"] = configuration("email_port");
        $res["host"] = configuration("email_host");
        $res["username"] = configuration("email_username");
        $res["password"] = aesPasswordDecode(configuration("email_password"));
        $res["smtpsecure"] = configuration("email_smtpsecure");
        $res["fromname"] = configuration("email_fromname");
        $res["systememail"] = configuration("email_systememail");
        $res["subject"] = configuration("email_subject");
        $res["body"] = configuration("email_body");
        return jsonrule($res);
    }

    /**
     * @title 邮件设置页面提交
     * @description 接口说明:邮件设置页面提交
     * @author wyh
     * @url /admin/config_general/email_index_post
     * @method POST
     * @param .name:shd_allow_email_send type:int require:1 default:1 other: desc:邮件设置
     * @param .name:type type:string require:1 default:1 other: desc:邮件类型
     * @param .name:charset type:string require:1 default:1 other: desc:设置发送的邮件的编码
     * @param .name:port type:string require:1 default:1 other: desc:设置ssl连接smtp服务器的远程服务器端口号
     * @param .name:host type:string require:1 default:1 other: desc:链接qq域名邮箱的服务器地址
     * @param .name:username type:string require:1 default:1 other: desc:smtp登录的账号 QQ邮箱即可
     * @param .name:password type:string require:1 default:1 other: desc:smtp登录的密码 使用生成的授权码
     * @param .name:smtpsecure type:string require:1 default:1 other: desc:设置使用ssl加密方式登录鉴权
     * @param .name:fromname type:string require:1 default:1 other: desc:系统邮件名
     * @param .name:systememail type:string require:1 default:1 other: desc:统邮箱名
     * @param .name:subject type:string require:1 default:1 other: desc:邮件的主题
     * @param .name:body type:string require:1 default:1 other: desc:邮件内容
     */
    public function emailIndexPost()
    {
        if ($this->context->request->isPost()) {
            $param = $this->context->request->param();
            $inputPassword = $param["password"] ?? '';
            if (!is_string($inputPassword) && !is_int($inputPassword) && !is_float($inputPassword)) {
                return jsonrule(["status" => 400, "msg" => "SMTP 密码格式错误"]);
            }
            $password = (string) configuration("email_password");
            $keepPassword = $password !== '' && is_string($inputPassword) && trim($inputPassword) === '';
            $validation = $this->context->validation->scene("email");
            if ($keepPassword) {
                $validation->remove("password", "require");
            }
            if (!$validation->check($param)) {
                return jsonrule(["status" => 400, "msg" => $this->context->validation->getError()]);
            }
            updateConfiguration("shd_allow_email_send", intval($param["shd_allow_email_send"]));
            $dec = "";
            $trim = array_map("trim", $param);
            $param = array_map("htmlspecialchars", $trim);
            $company_name = configuration("email_type");
            if ($company_name != $param["type"]) {
                $dec .= "邮件类型" . $company_name . "改为" . $param["type"];
            }
            updateConfiguration("email_type", $param["type"]);
            $company_name = configuration("email_charset");
            if ($company_name != $param["charset"]) {
                $dec .= "邮件编码" . $company_name . "改为" . $param["charset"];
            }
            updateConfiguration("email_charset", $param["charset"]);
            $company_name = configuration("email_port");
            if ($company_name != $param["port"]) {
                $dec .= "SMTP 端口" . $company_name . "改为" . $param["port"];
            }
            updateConfiguration("email_port", $param["port"]);
            $company_name = configuration("email_host");
            if ($company_name != $param["host"]) {
                $dec .= "SMTP 主机名" . $company_name . "改为" . $param["host"];
            }
            updateConfiguration("email_host", $param["host"]);
            $company_name = configuration("email_username");
            if ($company_name != $param["username"]) {
                $dec .= "SMTP 用户名" . $company_name . "改为" . $param["username"];
            }
            updateConfiguration("email_username", $param["username"]);
            if (!$keepPassword && aesPasswordDecode($password) !== $param["password"]) {
                $dec .= "SMTP 密码已修改";
                $password = aesPasswordEncode($param["password"]);
                updateConfiguration("email_password", $password);
            }
            $company_name = configuration("email_smtpsecure");
            if ($company_name != $param["smtpsecure"]) {
                $dec .= "SMTP SSL类型" . $company_name . "改为" . $param["smtpsecure"];
            }
            updateConfiguration("email_smtpsecure", isset($param["smtpsecure"]) ? strtolower($param["smtpsecure"]) : "ssl");
            $company_name = configuration("email_fromname");
            if ($company_name != $param["fromname"]) {
                $dec .= "系统邮件名" . $company_name . "改为" . $param["fromname"];
            }
            updateConfiguration("email_fromname", $param["fromname"]);
            $company_name = configuration("email_systememail");
            if ($company_name != $param["systememail"]) {
                $dec .= "系统邮箱名" . $company_name . "改为" . $param["systememail"];
            }
            updateConfiguration("email_systememail", $param["systememail"]);
            $company_name = configuration("email_subject");
            if ($company_name != $param["subject"]) {
                $dec .= "邮件主题" . $company_name . "改为" . $param["subject"];
            }
            updateConfiguration("email_subject", isset($param["subject"]) ? $param["subject"] : "");
            $company_name = configuration("email_body");
            if ($company_name != $param["body"]) {
                $dec .= "邮件内容" . $company_name . "改为" . $param["body"];
            }
            updateConfiguration("email_body", isset($param["body"]) ? $param["body"] : "");
            Cache::forever("email_type", $param["type"]);
            Cache::forever("email_charset", $param["charset"]);
            Cache::forever("email_port", $param["port"]);
            Cache::forever("email_host", $param["host"]);
            Cache::forever("email_username", $param["username"]);
            Cache::forever("email_password", $password);
            Cache::forever("email_smtpsecure", isset($param["smtpsecure"]) ? $param["smtpsecure"] : "ssl");
            Cache::forever("email_fromname", $param["fromname"]);
            Cache::forever("email_systememail", $param["systememail"]);
            Cache::forever("email_subject", isset($param["subject"]) ? $param["subject"] : "");
            Cache::forever("email_body", isset($param["body"]) ? $param["body"] : "");
            active_log_final(sprintf($this->context->language["ConfigGen_admin_emailIndexPost"], $dec));
            unset($dec);
            unset($company_name);
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
        return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    /**
     * @title 测试邮件发送
     * @description 测试邮件发送
     * @author wyh
     * @time 2020-07-20
     * @url /admin/config_general/send_email
     * @method POST
     * @param .name:email type:string require:1 default:1 other: desc:邮件
     */
    public function sendEmailTest()
    {
        $params = $this->context->request->param();
        $email = $params["email"] ?? "";
        if (!configuration("shd_allow_email_send")) {
            return jsonrule(["status" => 400, "msg" => "未开启邮件发送功能"]);
        }
        $email_logic = new \app\common\logic\Email();
        if (empty($email)) {
            return jsonrule(["status" => 400, "msg" => "目标邮箱不能为空"]);
        }
        $res = $email_logic->sendEmailCode($email, "123456");
        if ($res) {
            return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
        } else {
            $out = iconv("GBK", "UTF-8", $email_logic->mail->ErrorInfo);
            $out = str_replace(["请登录", "修改密码"], ["smtp.", ""], $out);
            return jsonrule(["status" => 400, "msg" => "发送失败,原因:" . $out]);
        }
    }
}
