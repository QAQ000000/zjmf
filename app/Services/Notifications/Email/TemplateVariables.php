<?php

namespace App\Services\Notifications\Email;

final class TemplateVariables
{
    public function base()
    {
        return [["name" => lang("EMAIL_TEMPLATE_COMPANY_NAME"), "arg" => "{SYSTEM_COMPANYNAME}"], ["name" => lang("EMAIL_TEMPLATE_CODE"), "arg" => "{CODE}"], ["name" => lang("EMAIL_TEMPLATE_SEND_TIME"), "arg" => "{SEND_TIME}"], ["name" => lang("EMAIL_TEMPLATE_SYSTEM_URL"), "arg" => "{SYSTEM_URL}"], ["name" => lang("EMAIL_TEMPLATE_SYSTEM_WEB_URL"), "arg" => "{SYSTEM_WEB_URL}"], ["name" => lang("EMAIL_TEMPLATE_COMPANY_LOGO_URL"), "arg" => "{SYSTEM_EMAIL_LOGO_URL}"]];
    }

    public function forType($type)
    {
        switch ($type) {
            case "general":
                $args = [["name" => lang("EMAIL_TEMPLATE_CLIENT_NAME"), "arg" => "{USERNAME}"], ["name" => lang("EMAIL_TEMPLATE_CLIENT_COMPANY_NAME"), "arg" => "{USER_COMPANY}"], ["name" => lang("EMAIL_TEMPLATE_CLIENT_EMAIL"), "arg" => "{ACCOUNT_EMAIL}"], ["name" => lang("EMAIL_TEMPLATE_CLIENT_LOGIN_DATA_TIME"), "arg" => "{LOGIN_DATA_TIME}"], ["name" => lang("EMAIL_TEMPLATE_CLIENT_ACTION_IP"), "arg" => "{ACTION_IP}"]];
                break;
            case "product":
                $args = [["name" => lang("EMAIL_TEMPLATE_PRODUCT_NAME"), "arg" => "{PRODUCT_NAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_HOSTNAME"), "arg" => "{HOSTNAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_USER"), "arg" => "{PRODUCT_USER}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PRODUCT_MAINIP"), "arg" => "{PRODUCT_MAINIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PASSWD"), "arg" => "{PRODUCT_PASSWD}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_DCIMBMS_OS"), "arg" => "{PRODUCT_DCIMBMS_OS}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_ADDONIP"), "arg" => "{PRODUCT_ADDONIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_FIRST_TIME"), "arg" => "{PRODUCT_FIRST_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_END_TIME"), "arg" => "{PRODUCT_END_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_BINLLY_CYCLE"), "arg" => "{PRODUCT_BINLLY_CYCLE}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_CREATE_TIME"), "arg" => "{ORDER_CREATE_TIME}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_ID"), "arg" => "{ORDER_ID}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_TOTAL_FEE"), "arg" => "{ORDER_TOTAL_FEE}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_PAID_TIME"), "arg" => "{INVOICE_PAID_TIME}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_ID"), "arg" => "{INVOICE_ID}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_TOTAL_FEE"), "arg" => "{INVOICE_TOTAL_FEE}"]];
                break;
            case "invoice":
                $args = [["name" => lang("EMAIL_TEMPLATE_PRODUCT_NAME"), "arg" => "{PRODUCT_NAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_HOSTNAME"), "arg" => "{HOSTNAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_USER"), "arg" => "{PRODUCT_USER}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PRODUCT_MAINIP"), "arg" => "{PRODUCT_MAINIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PASSWD"), "arg" => "{PRODUCT_PASSWD}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_DCIMBMS_OS"), "arg" => "{PRODUCT_DCIMBMS_OS}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_ADDONIP"), "arg" => "{PRODUCT_ADDONIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_FIRST_TIME"), "arg" => "{PRODUCT_FIRST_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_END_TIME"), "arg" => "{PRODUCT_END_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_BINLLY_CYCLE"), "arg" => "{PRODUCT_BINLLY_CYCLE}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_CREATE_TIME"), "arg" => "{ORDER_CREATE_TIME}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_ID"), "arg" => "{ORDER_ID}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_TOTAL_FEE"), "arg" => "{ORDER_TOTAL_FEE}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_PAID_TIME"), "arg" => "{INVOICE_PAID_TIME}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_ID"), "arg" => "{INVOICE_ID}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_TOTAL_FEE"), "arg" => "{INVOICE_TOTAL_FEE}"]];
                break;
            case "support":
                $args = [["name" => lang("管理员名称"), "arg" => "{ADMIN_ACCOUNT_NAME}"], ["name" => lang("EMAIL_TEMPLATE_CLIENT_NAME"), "arg" => "{USERNAME}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_REPLY_TIME"), "arg" => "{TICKET_REPLY_TIME}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_DEPARTMENT"), "arg" => "{TICKET_DEPARTMENT}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_ATUO_CLOSE_TIME"), "arg" => "{AUTO_TICKET_CLOSE_TIME}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_TITLE"), "arg" => "{TICKETNUMBER_TICKETTITLE}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_CREATETIME"), "arg" => "{TICKET_CREATETIME}"], ["name" => lang("EMAIL_TEMPLATE_TICKET_PRIORITY"), "arg" => "{TICKET_LEVEL}"], ["name" => lang("工单内容"), "arg" => "{TICKET_CONTNET}"], ["name" => lang("工单回复"), "arg" => "{TICKET_REPLY}"]];
                break;
            case "notification":
                $args = [["name" => "到期机器数量", "arg" => "{PRODUCT_COUNT}"], ["name" => "到期机器列表", "arg" => "{PRODUCT_LIST}"]];
                break;
            case "admin":
                $args = [["name" => lang("管理员名称"), "arg" => "{ADMIN_ACCOUNT_NAME}"], ["name" => lang("登录时间"), "arg" => "{ADMIN_LOGIN_DATA_TIME}"], ["name" => lang("登录IP"), "arg" => "{ADMIN_ACTION_IP}"]];
                break;
            case "credit_limit":
                $args = [["name" => lang("EMAIL_TEMPLATE_PRODUCT_NAME"), "arg" => "{PRODUCT_NAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_HOSTNAME"), "arg" => "{HOSTNAME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_USER"), "arg" => "{PRODUCT_USER}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PRODUCT_MAINIP"), "arg" => "{PRODUCT_MAINIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_PASSWD"), "arg" => "{PRODUCT_PASSWD}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_DCIMBMS_OS"), "arg" => "{PRODUCT_DCIMBMS_OS}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_ADDONIP"), "arg" => "{PRODUCT_ADDONIP}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_FIRST_TIME"), "arg" => "{PRODUCT_FIRST_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_END_TIME"), "arg" => "{PRODUCT_END_TIME}"], ["name" => lang("EMAIL_TEMPLATE_PRODUCT_BINLLY_CYCLE"), "arg" => "{PRODUCT_BINLLY_CYCLE}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_CREATE_TIME"), "arg" => "{ORDER_CREATE_TIME}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_ID"), "arg" => "{ORDER_ID}"], ["name" => lang("EMAIL_TEMPLATE_ORDER_TOTAL_FEE"), "arg" => "{ORDER_TOTAL_FEE}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_PAID_TIME"), "arg" => "{INVOICE_PAID_TIME}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_ID"), "arg" => "{INVOICE_ID}"], ["name" => lang("EMAIL_TEMPLATE_INVOICE_TOTAL_FEE"), "arg" => "{INVOICE_TOTAL_FEE}"]];
                break;
        }
        return $args ?? [];
    }
}
