<?php

namespace App\Http\Controllers\Admin;

use App\Services\Clients\Admin as ClientActions;
use App\Http\Requests\Admin\ClientCertificationRequest;
use App\Http\Requests\Admin\ClientProfileRequest;
use App\Services\Logic\AdminClientService;
use Illuminate\Http\Request;

/**
 * @title 后台用户管理
 * @description 接口说明
 */
class UserManageController extends GetUserController
{
	private $saveImage;
	private $getImage;
	private $cardType;
	private $getAvatar;
	private $saveAvatar;

    public function __construct(private readonly AdminClientService $clients)
    {
        parent::__construct();
    }

    public function initialize()
    {
        parent::initialize();
        $this->saveImage = config("certificate");
        $this->getImage = request()->getHttpHost() . config("certificate_url");
        $this->saveAvatar = config("client_avatar");
        $this->getAvatar = config("client_avatar");
        $this->cardType = [0, 1];
    }

    private function clientContext(): ClientActions\ClientManagementContext
    {
        $callbacks = [
            "authorCompanySubmit" => $this->authorCompanySubmit(...),
            "authorPersonSubmit" => $this->authorPersonSubmit(...),
            "check1" => $this->check1(...),
            "checkOtherUsed" => $this->checkOtherUsed(...),
            "clientCustomError" => $this->clientCustomError(...),
            "clientHookDetails" => $this->clientHookDetails(...),
            "formatClientInvoices" => $this->formatClientInvoices(...),
            "getCerifyPackData" => $this->getCerifyPackData(...),
            "getConfInfo" => $this->getConfInfo(...),
            "getHost1" => $this->getHost1(...),
            "getInvoice2" => $this->getInvoice2(...),
            "getPluginsInfo" => $this->getPluginsInfo(...),
            "hasInvalidClientFields" => $this->hasInvalidClientFields(...),
            "mayAccessClient" => $this->mayAccessClient(...),
            "mayAccessClientId" => $this->mayAccessClientId(...),
            "moveClientAvatar" => $this->moveClientAvatar(...),
            "passSendSms" => $this->passSendSms(...),
            "pluginCustomField" => $this->pluginCustomField(...),
            "pluginIdcsmartauthor" => $this->pluginIdcsmartauthor(...),
            "restrictsClientScope" => $this->restrictsClientScope(...),
            "save_log" => $this->save_log(...),
        ];

        return new ClientActions\ClientManagementContext(
            $this->clients ?? app(AdminClientService::class), $this->lang, $this->str,
            $this->getImage, $this->getAvatar, $this->saveImage, $this->cardType,
            $callbacks,
        );
    }

    /** @see ClientActions\ClientDirectory::getUser() */
    public function getUser(Request $request)
    {
        return (new ClientActions\ClientDirectory($this->clientContext()))->getUser($request);
    }

    /** @see ClientActions\ClientDirectory::clientList() */
    public function clientList(Request $request)
    {
        return (new ClientActions\ClientDirectory($this->clientContext()))->clientList($request);
    }

    /** @see ClientActions\ClientSummary::summary() */
    public function summary(Request $request)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->summary($request);
    }

    /** @see ClientActions\ClientDirectory::clientListRe() */
    public function clientListRe(Request $request)
    {
        return (new ClientActions\ClientDirectory($this->clientContext()))->clientListRe($request);
    }

    /** @see ClientActions\ClientDirectory::hostBindSale() */
    public function hostBindSale(Request $request)
    {
        return (new ClientActions\ClientDirectory($this->clientContext()))->hostBindSale($request);
    }

    /** @see ClientActions\ClientProfileReader::hostByUid() */
    public function hostByUid(Request $request)
    {
        return (new ClientActions\ClientProfileReader($this->clientContext()))->hostByUid($request);
    }

    /** @see ClientActions\ClientSummary::getHost() */
    private function getHost($clientId, $type)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->getHost($clientId, $type);
    }

    /** @see ClientActions\ClientSummary::getHost1() */
    private function getHost1($clientId)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->getHost1($clientId);
    }

    /** @see ClientActions\ClientSummary::getInvoice2() */
    private function getInvoice2($clientId, $status, $currency)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->getInvoice2($clientId, $status, $currency);
    }

    /** @see ClientActions\ClientSummary::getInvoice1() */
    private function getInvoice1($clientId, $currency)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->getInvoice1($clientId, $currency);
    }

    /** @see ClientActions\ClientSummary::getInvoices() */
    private function getInvoices($clientId, $status, $currencyId)
    {
        return (new ClientActions\ClientSummary($this->clientContext()))->getInvoices($clientId, $status, $currencyId);
    }

    /** @see ClientActions\ClientProfileReader::profile() */
    public function profile(Request $request)
    {
        return (new ClientActions\ClientProfileReader($this->clientContext()))->profile($request);
    }

    /** @see ClientActions\ClientProfileReader::getClients() */
    public function getClients(Request $request)
    {
        return (new ClientActions\ClientProfileReader($this->clientContext()))->getClients($request);
    }

    /** @see ClientActions\ClientProfileWriter::profilePost() */
    public function profilePost(ClientProfileRequest $request)
    {
        return (new ClientActions\ClientProfileWriter($this->clientContext()))->profilePost($request);
    }

    /** @see ClientActions\ClientProfileReader::createClient() */
    public function createClient()
    {
        return (new ClientActions\ClientProfileReader($this->clientContext()))->createClient();
    }

    /** @see ClientActions\ClientCreation::createClientPost() */
    public function createClientPost(ClientProfileRequest $request)
    {
        return (new ClientActions\ClientCreation($this->clientContext()))->createClientPost($request);
    }

    /** @see ClientActions\ClientCreation::hasInvalidClientFields() */
    private function hasInvalidClientFields(array $params): bool
    {
        return (new ClientActions\ClientCreation($this->clientContext()))->hasInvalidClientFields($params);
    }

    /** @see ClientActions\ClientCreation::clientHookDetails() */
    private function clientHookDetails(array $params): array
    {
        return (new ClientActions\ClientCreation($this->clientContext()))->clientHookDetails($params);
    }

    /** @see ClientActions\ClientCreation::clientCustomError() */
    private function clientCustomError(mixed $values): ?string
    {
        return (new ClientActions\ClientCreation($this->clientContext()))->clientCustomError($values);
    }

    /** @see ClientActions\ClientCreation::moveClientAvatar() */
    private function moveClientAvatar(string $filename): void
    {
        (new ClientActions\ClientCreation($this->clientContext()))->moveClientAvatar($filename);
    }

    /** @see ClientActions\ClientLifecycle::closeClient() */
    public function closeClient(Request $request)
    {
        return (new ClientActions\ClientLifecycle($this->clientContext()))->closeClient($request);
    }

    /** @see ClientActions\ClientLifecycle::deleteClient() */
    public function deleteClient(Request $request)
    {
        return (new ClientActions\ClientLifecycle($this->clientContext()))->deleteClient($request);
    }

    /** @see ClientActions\ClientCrm::logRecord() */
    public function logRecord(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->logRecord($request);
    }

    /** @see ClientActions\CertificationHistory::cerify_list() */
    public function cerify_list(Request $request)
    {
        return (new ClientActions\CertificationHistory($this->clientContext()))->cerify_list($request);
    }

    /** @see ClientActions\CertificationHistory::cerifyLogList22() */
    public function cerifyLogList22(Request $request)
    {
        return (new ClientActions\CertificationHistory($this->clientContext()))->cerifyLogList22($request);
    }

    /** @see ClientActions\CertificationHistory::cerifyLogList() */
    public function cerifyLogList(Request $request)
    {
        return (new ClientActions\CertificationHistory($this->clientContext()))->cerifyLogList($request);
    }

    /** @see ClientActions\CertificationHistory::getCerifyHistoryLog() */
    public function getCerifyHistoryLog(Request $request)
    {
        return (new ClientActions\CertificationHistory($this->clientContext()))->getCerifyHistoryLog($request);
    }

    /** @see ClientActions\CertificationHistory::getCerifyPackData() */
    protected function getCerifyPackData($model)
    {
        return (new ClientActions\CertificationHistory($this->clientContext()))->getCerifyPackData($model);
    }

    /** @see ClientActions\PersonalCertification::certifiPersonDetail() */
    public function certifiPersonDetail(Request $request)
    {
        return (new ClientActions\PersonalCertification($this->clientContext()))->certifiPersonDetail($request);
    }

    /** @see ClientActions\PersonalCertification::certifiPersonModify() */
    public function certifiPersonModify(ClientCertificationRequest $request)
    {
        return (new ClientActions\PersonalCertification($this->clientContext()))->certifiPersonModify($request);
    }

    /** @see ClientActions\CompanyCertification::certifiCompanyDetail() */
    public function certifiCompanyDetail(Request $request)
    {
        return (new ClientActions\CompanyCertification($this->clientContext()))->certifiCompanyDetail($request);
    }

    /** @see ClientActions\CompanyCertification::certifiCompanyModify() */
    public function certifiCompanyModify(ClientCertificationRequest $request)
    {
        return (new ClientActions\CompanyCertification($this->clientContext()))->certifiCompanyModify($request);
    }

    /** @see ClientActions\PersonalCertification::certifiPersonDownload() */
    public function certifiPersonDownload(Request $request)
    {
        return (new ClientActions\PersonalCertification($this->clientContext()))->certifiPersonDownload($request);
    }

    /** @see ClientActions\CertificationReview::certifiDownload() */
    public function certifiDownload(Request $request)
    {
        return (new ClientActions\CertificationReview($this->clientContext()))->certifiDownload($request);
    }

    /** @see ClientActions\CertificationReview::certifiStatus() */
    public function certifiStatus(Request $request)
    {
        return (new ClientActions\CertificationReview($this->clientContext()))->certifiStatus($request);
    }

    /** @see ClientActions\ClientBillingReader::userInvoice() */
    public function userInvoice(Request $request)
    {
        return (new ClientActions\ClientBillingReader($this->clientContext()))->userInvoice($request);
    }

    /** @see ClientActions\ClientBillingReader::userProductaccounts() */
    public function userProductaccounts(Request $request)
    {
        return (new ClientActions\ClientBillingReader($this->clientContext()))->userProductaccounts($request);
    }

    /** @see ClientActions\ClientBillingReader::userProductInvoice() */
    public function userProductInvoice(Request $request)
    {
        return (new ClientActions\ClientBillingReader($this->clientContext()))->userProductInvoice($request);
    }

    /** @see ClientActions\ClientBillingReader::get_search() */
    public function get_search($param)
    {
        return (new ClientActions\ClientBillingReader($this->clientContext()))->get_search($param);
    }

    /** @see ClientActions\ClientBillingReader::formatClientInvoices() */
    private function formatClientInvoices(array $invoices, array $types, array $gateways): array
    {
        return (new ClientActions\ClientBillingReader($this->clientContext()))->formatClientInvoices($invoices, $types, $gateways);
    }

    /** @see ClientActions\ClientInvoiceCreation::addUserInvoice() */
    public function addUserInvoice(Request $request)
    {
        return (new ClientActions\ClientInvoiceCreation($this->clientContext()))->addUserInvoice($request);
    }

    /** @see ClientActions\ClientLifecycle::loginByUser() */
    public function loginByUser(Request $request)
    {
        return (new ClientActions\ClientLifecycle($this->clientContext()))->loginByUser($request);
    }

    /** @see ClientActions\ClientLifecycle::download() */
    protected function download($file_dir)
    {
        return (new ClientActions\ClientLifecycle($this->clientContext()))->download($file_dir);
    }

    /** @see ClientActions\ClientProfileReader::relationUserList() */
    public function relationUserList()
    {
        return (new ClientActions\ClientProfileReader($this->clientContext()))->relationUserList();
    }

    /** @see ClientActions\ClientInvoiceCreation::addRechargeInvoice() */
    public function addRechargeInvoice(Request $request)
    {
        return (new ClientActions\ClientInvoiceCreation($this->clientContext()))->addRechargeInvoice($request);
    }

    /** @see ClientActions\ClientCancellation::requestCancelList() */
    public function requestCancelList(Request $request)
    {
        return (new ClientActions\ClientCancellation($this->clientContext()))->requestCancelList($request);
    }

    /** @see ClientActions\ClientCancellation::requestCancelReason() */
    public function requestCancelReason()
    {
        return (new ClientActions\ClientCancellation($this->clientContext()))->requestCancelReason();
    }

    /** @see ClientActions\ClientCancellation::requestCancelReasonPost() */
    public function requestCancelReasonPost(Request $request)
    {
        return (new ClientActions\ClientCancellation($this->clientContext()))->requestCancelReasonPost($request);
    }

    /** @see ClientActions\ClientCancellation::DelReason() */
    public function DelReason(Request $request)
    {
        return (new ClientActions\ClientCancellation($this->clientContext()))->DelReason($request);
    }

    /** @see ClientActions\ClientCancellation::deleteCancelRequest() */
    public function deleteCancelRequest(Request $request)
    {
        return (new ClientActions\ClientCancellation($this->clientContext()))->deleteCancelRequest($request);
    }

    /** @see ClientActions\ClientCrm::addRecordLog() */
    public function addRecordLog(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->addRecordLog($request);
    }

    /** @see ClientActions\ClientCrm::addRemarkLog() */
    public function addRemarkLog(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->addRemarkLog($request);
    }

    /** @see ClientActions\ClientCrm::getTrackRecord() */
    public function getTrackRecord(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->getTrackRecord($request);
    }

    /** @see ClientActions\ClientCrm::clientTrackStatus() */
    public function clientTrackStatus(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->clientTrackStatus($request);
    }

    /** @see ClientActions\ClientCrm::getClientNotes() */
    public function getClientNotes(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->getClientNotes($request);
    }

    /** @see ClientActions\ClientCrm::postClientNotes() */
    public function postClientNotes(Request $request)
    {
        return (new ClientActions\ClientCrm($this->clientContext()))->postClientNotes($request);
    }

    /** @see ClientActions\CertificationPlugins::authorInfo() */
    public function authorInfo(Request $request)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->authorInfo($request);
    }

    /** @see ClientActions\CertificationReview::passSendSms() */
    protected function passSendSms($param)
    {
        return (new ClientActions\CertificationReview($this->clientContext()))->passSendSms($param);
    }

    /** @see ClientActions\CertificationPlugins::authorSubmit() */
    public function authorSubmit(Request $request)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->authorSubmit($request);
    }

    /** @see ClientActions\CertificationPlugins::authorPersonSubmit() */
    protected function authorPersonSubmit($param)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->authorPersonSubmit($param);
    }

    /** @see ClientActions\CertificationPlugins::authorCompanySubmit() */
    protected function authorCompanySubmit($param)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->authorCompanySubmit($param);
    }

    /** @see ClientActions\CertificationPlugins::pluginCustomField() */
    protected function pluginCustomField($param)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->pluginCustomField($param);
    }

    /** @see ClientActions\CertificationPlugins::save_log() */
    private function save_log($arr, $type, $certifi_type, $status, $custom_fields_log = [])
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->save_log($arr, $type, $certifi_type, $status, $custom_fields_log);
    }

    /** @see ClientActions\CertificationPlugins::checkOtherUsed() */
    protected function checkOtherUsed($idcard, $clientid)
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->checkOtherUsed($idcard, $clientid);
    }

    /** @see ClientActions\CertificationPlugins::pluginIdcsmartauthor() */
    protected function pluginIdcsmartauthor($pluginName, $type = "personal")
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->pluginIdcsmartauthor($pluginName, $type);
    }

    /** @see ClientActions\CertificationPlugins::getPluginsInfo() */
    protected function getPluginsInfo($type = "personal")
    {
        return (new ClientActions\CertificationPlugins($this->clientContext()))->getPluginsInfo($type);
    }

    /** @see ClientActions\CertificationReview::getConfInfo() */
    protected function getConfInfo()
    {
        return (new ClientActions\CertificationReview($this->clientContext()))->getConfInfo();
    }
}
