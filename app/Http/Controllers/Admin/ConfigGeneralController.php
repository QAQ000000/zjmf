<?php

namespace App\Http\Controllers\Admin;

use App\Services\Settings as Settings;

/**
 * @title 常规设置
 * @description Legacy routes and permission names; complete endpoint documentation is kept on the settings services.
 */
class ConfigGeneralController extends AdminBaseController
{
    use \app\admin\common\server\ConfigGeneral;

    private const GENERAL_SETTINGS = [
        "company_name", "company_qq", "company_email", "company_profile", "domain", "system_url", "language",
        "language_system", "allow_user_language", "title", "activity_limit", "num_records", "per_page_limit",
        "main_tenance_mode", "main_tenance_mode_message", "main_tenance_mode_url", "home_ip_check", "admin_ip_check",
        "cancellation_time", "credit_limit", "allow_custom_clients_id", "custom_clients_id_start",
        "logo_url", "logo_url_home", "logo_url_home_mini", "logo_url_bill", "invoice_payto", "main_phone",
        "main_address", "record_no", "map", "www_logo", "seo_keywords", "seo_desc", "web_widgets", "header", "footer",
        "login_header_footer", "login_header", "login_footer", "server_clause_url", "privacy_clause_url",
        "cart_product_description", "custom_login_background_char", "custom_login_background_img",
        "custom_login_background_description", "is_themes", "themes_templates", "clientarea_default_themes", "order_page_style",
        "allow_login_register", "allow_register_phone", "allow_register_email", "allow_register_wechat",
        "allow_login_phone", "allow_login_email", "allow_login_wechat", "allow_id", "allow_email_register_code",
        "clients_profoptional", "login_register_custom_require", "allow_new_login_template", "show_cancel",
        "buy_product_must_bind_phone", "certifi_isrealname", "marketing_emails_opt_in",
        "login_error_switch", "login_error_max_num", "is_captcha", "captcha_length", "captcha_combination",
        "captcha_configuration", "allow_register_phone_captcha", "allow_register_email_captcha",
        "allow_login_phone_captcha", "allow_login_email_captcha", "allow_login_code_captcha", "allow_login_id_captcha",
        "allow_phone_forgetpwd_captcha", "allow_email_forgetpwd_captcha", "allow_setpwd_captcha", "allow_resetpwd_captcha",
        "allow_phone_bind_captcha", "allow_email_bind_captcha", "allow_cancel_sms_captcha",
        "allow_cancel_email_captcha", "allow_login_admin_captcha",
        "second_verify_home", "second_verify_action_home_type", "second_verify_action_home",
        "second_verify_admin", "second_verify_action_admin",
    ];

    private $validate;

    public function initialize()
    {
        parent::initialize();
        $this->validate = new \app\admin\validate\ConfigGeneralValidate();
    }

    private function settingsContext(): Settings\SettingsContext
    {
        return new Settings\SettingsContext(
            $this->request,
            $this->lang ?? [],
            $this->validate ?? new \app\admin\validate\ConfigGeneralValidate(),
            self::GENERAL_SETTINGS,
            fn ($adminId, $action) => $this->checkAccess($adminId, $action),
        );
    }

    /** @see Settings\ClientSettings::getNewLoginPage() */
    public function getNewLoginPage()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->getNewLoginPage();
    }

    /** @see Settings\ClientSettings::postNewLoginPage() */
    public function postNewLoginPage()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->postNewLoginPage();
    }

    /** @see Settings\MailSettings::emailIndex() */
    public function emailIndex()
    {
        return (new Settings\MailSettings($this->settingsContext()))->emailIndex();
    }

    /** @see Settings\MailSettings::emailIndexPost() */
    public function emailIndexPost()
    {
        return (new Settings\MailSettings($this->settingsContext()))->emailIndexPost();
    }

    /** @see Settings\MailSettings::sendEmailTest() */
    public function sendEmailTest()
    {
        return (new Settings\MailSettings($this->settingsContext()))->sendEmailTest();
    }

    /** @see Settings\LocalSupportSettings::supportIndex() */
    public function supportIndex()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->supportIndex();
    }

    /** @see Settings\LocalSupportSettings::langList() */
    public function langList()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->langList();
    }

    /** @see Settings\LocalSupportSettings::setAdminLang() */
    public function setAdminLang()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->setAdminLang();
    }

    protected function percentEncode($str)
    {
        $res = urlencode($str);
        $res = preg_replace("/\\+/", "%20", $res);
        $res = preg_replace("/\\*/", "%2A", $res);
        $res = preg_replace("/%7E/", "~", $res);
        return $res;
    }

    private function getUuid()
    {
        $data = openssl_random_pseudo_bytes(16);
        $data[6] = chr(ord($data[6]) & 15 | 64);
        $data[8] = chr(ord($data[8]) & 63 | 128);
        $uuid = vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($data), 4));
        return $uuid;
    }

    /** @see Settings\GeneralSettingsReader::getHeader() */
    public function getHeader()
    {
        return (new Settings\GeneralSettingsReader($this->settingsContext()))->getHeader();
    }

    /** @see Settings\GeneralSettingsReader::getGeneral() */
    public function getGeneral()
    {
        return (new Settings\GeneralSettingsReader($this->settingsContext()))->getGeneral();
    }

    /** @see Settings\GeneralSettingsWriter::postNewGeneral() */
    public function postNewGeneral()
    {
        return (new Settings\GeneralSettingsWriter($this->settingsContext()))->postNewGeneral();
    }

    /** @see Settings\GeneralSettingsReader::postGetConfig() */
    public function postGetConfig()
    {
        return (new Settings\GeneralSettingsReader($this->settingsContext()))->postGetConfig();
    }

    /** @see Settings\GeneralSettingsReader::postGetConfigOption() */
    public function postGetConfigOption()
    {
        return (new Settings\GeneralSettingsReader($this->settingsContext()))->postGetConfigOption();
    }

    /** @see Settings\LegacyGeneralSettingsWriter::postGeneral() */
    public function postGeneral()
    {
        return (new Settings\LegacyGeneralSettingsWriter($this->settingsContext()))->postGeneral();
    }

    /** @see Settings\LocalSupportSettings::getLocal() */
    public function getLocal()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->getLocal();
    }

    /** @see Settings\LocalSupportSettings::postLocal() */
    public function postLocal()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->postLocal();
    }

    /** @see Settings\LocalSupportSettings::getSupport() */
    public function getSupport()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->getSupport();
    }

    /** @see Settings\LocalSupportSettings::postSupport() */
    public function postSupport()
    {
        return (new Settings\LocalSupportSettings($this->settingsContext()))->postSupport();
    }

    /** @see Settings\AffiliateSettings::getAffiliate() */
    public function getAffiliate()
    {
        return (new Settings\AffiliateSettings($this->settingsContext()))->getAffiliate();
    }

    /** @see Settings\AffiliateSettings::postAffiliate() */
    public function postAffiliate()
    {
        return (new Settings\AffiliateSettings($this->settingsContext()))->postAffiliate();
    }

    /** @see Settings\AffiliateLadderSettings::ladderList() */
    public function ladderList()
    {
        return (new Settings\AffiliateLadderSettings($this->settingsContext()))->ladderList();
    }

    /** @see Settings\AffiliateLadderSettings::addAffLadder() */
    public function addAffLadder()
    {
        return (new Settings\AffiliateLadderSettings($this->settingsContext()))->addAffLadder();
    }

    /** @see Settings\AffiliateLadderSettings::editAffLadderPage() */
    public function editAffLadderPage()
    {
        return (new Settings\AffiliateLadderSettings($this->settingsContext()))->editAffLadderPage();
    }

    /** @see Settings\AffiliateLadderSettings::editAffLadder() */
    public function editAffLadder()
    {
        return (new Settings\AffiliateLadderSettings($this->settingsContext()))->editAffLadder();
    }

    /** @see Settings\AffiliateLadderSettings::delAffLadder() */
    public function delAffLadder()
    {
        return (new Settings\AffiliateLadderSettings($this->settingsContext()))->delAffLadder();
    }

    /** @see Settings\SecuritySettings::getSafe() */
    public function getSafe()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->getSafe();
    }

    /** @see Settings\SecuritySettings::postSafe() */
    public function postSafe()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->postSafe();
    }

    /** @see Settings\ClientSettings::getOther() */
    public function getOther()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->getOther();
    }

    /** @see Settings\ClientSettings::postOther() */
    public function postOther()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->postOther();
    }

    /** @see Settings\BillingSettings::getRecharge() */
    public function getRecharge()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->getRecharge();
    }

    /** @see Settings\BillingSettings::postRecharge() */
    public function postRecharge()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->postRecharge();
    }

    /** @see Settings\BillingSettings::getInvoice() */
    public function getInvoice()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->getInvoice();
    }

    /** @see Settings\BillingSettings::postInvoice() */
    public function postInvoice()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->postInvoice();
    }

    /** @see Settings\RegistrationSettings::registerLoginPage() */
    public function registerLoginPage()
    {
        return (new Settings\RegistrationSettings($this->settingsContext()))->registerLoginPage();
    }

    /** @see Settings\RegistrationSettings::registerLogin() */
    public function registerLogin()
    {
        return (new Settings\RegistrationSettings($this->settingsContext()))->registerLogin();
    }

    /** @see Settings\RegistrationSettings::postLoginErrorMax() */
    public function postLoginErrorMax()
    {
        return (new Settings\RegistrationSettings($this->settingsContext()))->postLoginErrorMax();
    }

    /** @see Settings\RegistrationSettings::getcaptcha_page() */
    public function getcaptcha_page()
    {
        return (new Settings\RegistrationSettings($this->settingsContext()))->getcaptcha_page();
    }

    /** @see Settings\RegistrationSettings::postregister_login_captcha() */
    public function postregister_login_captcha()
    {
        return (new Settings\RegistrationSettings($this->settingsContext()))->postregister_login_captcha();
    }

    /** @see Settings\BillingSettings::invoicePage() */
    public function invoicePage()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->invoicePage();
    }

    /** @see Settings\BillingSettings::invoicePost() */
    public function invoicePost()
    {
        return (new Settings\BillingSettings($this->settingsContext()))->invoicePost();
    }

    /** @see Settings\NavigationSettings::productgroupPage() */
    public function productgroupPage()
    {
        return (new Settings\NavigationSettings($this->settingsContext()))->productgroupPage();
    }

    /** @see Settings\NavigationSettings::navGroupOrder() */
    public function navGroupOrder()
    {
        return (new Settings\NavigationSettings($this->settingsContext()))->navGroupOrder();
    }

    /** @see Settings\NavigationSettings::productgroupList() */
    public function productgroupList()
    {
        return (new Settings\NavigationSettings($this->settingsContext()))->productgroupList();
    }

    /** @see Settings\NavigationSettings::productGroupPost() */
    public function productGroupPost()
    {
        return (new Settings\NavigationSettings($this->settingsContext()))->productGroupPost();
    }

    /** @see Settings\ClientSettings::getApiConfig() */
    public function getApiConfig()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->getApiConfig();
    }

    /** @see Settings\ClientSettings::postApiConfig() */
    public function postApiConfig()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->postApiConfig();
    }

    /** @see Settings\SecuritySettings::getSecondVerify() */
    public function getSecondVerify()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->getSecondVerify();
    }

    /** @see Settings\SecuritySettings::postSecondVerify() */
    public function postSecondVerify()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->postSecondVerify();
    }

    /** @see Settings\ClientSettings::getBuyProductPage() */
    public function getBuyProductPage()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->getBuyProductPage();
    }

    /** @see Settings\ClientSettings::postBuyProduct() */
    public function postBuyProduct()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->postBuyProduct();
    }

    /** @see Settings\SecuritySettings::getDebugModel() */
    public function getDebugModel()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->getDebugModel();
    }

    /** @see Settings\SecuritySettings::postDebugModel() */
    public function postDebugModel()
    {
        return (new Settings\SecuritySettings($this->settingsContext()))->postDebugModel();
    }

    /** @see Settings\ClientSettings::certifiIndex() */
    public function certifiIndex()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->certifiIndex();
    }

    /** @see Settings\ClientSettings::certifiIndexPost() */
    public function certifiIndexPost()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->certifiIndexPost();
    }

    /** @see Settings\ClientSettings::mobileIndex() */
    public function mobileIndex()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->mobileIndex();
    }

    /** @see Settings\ClientSettings::mobileIndexPost() */
    public function mobileIndexPost()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->mobileIndexPost();
    }

    /** @see Settings\ClientSettings::batchSendEmail() */
    public function batchSendEmail()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->batchSendEmail();
    }

    /** @see Settings\ClientSettings::SubmailSendMessage() */
    public function SubmailSendMessage()
    {
        return (new Settings\ClientSettings($this->settingsContext()))->SubmailSendMessage();
    }
}
