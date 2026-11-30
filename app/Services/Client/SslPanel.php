<?php

namespace App\Services\Client;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Provision;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

final class SslPanel
{
    public const ACTIONS = ['issue', 'cancelVerify', 'getVerifiedStatus', 'getVerifiedInfo', 'issueBeforeCheckInfo', 'replaceDcvMethod'];

    private const ORDER_FIELDS = ['year', 'dcvMethod', 'domainNames', 'lastname', 'firstname', 'position', 'email', 'telephone',
        'orgName', 'creditCode', 'country', 'province', 'locality', 'address', 'postalCode', 'joiCountry', 'joiProvince', 'joiLocality',
        'registryAddr', 'dateOfIncorporation', 'certID', 'orderNo', 'is_csr', 'issus_time', 'company_phone', 'used_domainNames',
        'certPrepareStatus', 'certStatus', 'dcvStatus', 'isReSignOrder', 'orderStatus', 'ovValidationStatus', 'evValidationStatus', 'due_time'];

    public function host(int $uid, int $id): array
    {
        $host = HostUpstreamBinding::forHost($id);
        if ($host === null || (int) $host['uid'] !== $uid || ($host['type'] ?? '') !== 'ssl') {
            throw new HttpResponseException(response()->json(['status' => 404, 'msg' => 'SSL 服务不存在'], 404));
        }

        return $host;
    }

    public function read(int $uid, int $id): array
    {
        $host = $this->host($uid, $id);
        $payload = $this->certificate($host);
        $this->host($uid, $id);
        $order = array_intersect_key($payload['orderInfo'], array_flip(self::ORDER_FIELDS));
        $order['domainNames_arr'] = array_values(array_filter(preg_split('/[\r\n,]+/', (string) ($order['domainNames'] ?? '')) ?: []));
        $product = DB::table('products')->where('id', $host['productid'])->first(['name']);
        $invoiceId = DB::table('orders')->where('id', $host['orderid'])->where('uid', $uid)->value('invoiceid');

        return ['host' => ['id' => $id, 'name' => (string) ($product->name ?? ''), 'status' => (string) $host['domainstatus'],
            'domain' => (string) ($host['domain'] ?? ''), 'invoice_id' => (int) $invoiceId],
            'order' => $order, 'product' => array_intersect_key($payload['cert_pinfo'], array_flip(['brand_name', 'brand_type', 'cert_type', 'rep_csr', 'algorithm'])),
            'downloadable' => ! empty($payload['downLoad']['certContent']),
            'countries' => Schema::hasTable('sms_country')
                ? DB::table('sms_country')->orderByDesc('sort')->get(['iso', 'name_zh'])->map(static fn ($country) => (array) $country)->all() : []];
    }

    public function action(int $uid, int $id, string $function, Request $request, array $input): array
    {
        $host = $this->host($uid, $id);
        if (! in_array($function, self::ACTIONS, true) || in_array($host['domainstatus'], ['Pending', 'Deleted', 'Cancelled'], true)) {
            return ['status' => 406, 'msg' => '当前 SSL 服务不支持此操作'];
        }
        $result = $this->dispatch($host, $function, $request, $input);
        $this->host($uid, $id);
        if (in_array($result['status'] ?? null, ['success', 200, '200'], true)) {
            $status = $result['data']['host']['domainstatus'] ?? null;
            if (is_string($status) && in_array($status, ['Active', 'Verifiy_Active', 'Issue_Active', 'Overdue_Active'], true)) {
                DB::table('host')->where('id', $id)->where('uid', $uid)->update(['domainstatus' => $status]);
            }

            return ['status' => 200, 'msg' => (string) ($result['msg'] ?? ''), 'data' => $result['data'] ?? []];
        }

        return ['status' => 400, 'msg' => (string) ($result['msg'] ?? 'SSL 模块暂不可用')];
    }

    public function download(int $uid, int $id): BinaryFileResponse
    {
        $host = $this->host($uid, $id);
        if (in_array($host['domainstatus'], ['Pending', 'Deleted', 'Cancelled'], true)) {
            throw new HttpResponseException(response()->json(['status' => 406, 'msg' => '当前 SSL 服务暂不可下载']));
        }
        $certificate = $this->certificate($host);
        $this->host($uid, $id);
        if (empty($certificate['downLoad']['certContent'])) {
            throw new HttpResponseException(response()->json(['status' => 406, 'msg' => '证书尚未签发或暂不可下载']));
        }
        $filename = tempnam(sys_get_temp_dir(), 'zjmf-ssl-');
        if ($filename === false) {
            throw new \RuntimeException('Unable to prepare certificate download');
        }
        $archive = new ZipArchive;
        if ($archive->open($filename, ZipArchive::OVERWRITE) !== true) {
            unlink($filename);
            throw new \RuntimeException('Unable to create certificate archive');
        }
        $archive->addFromString('cert.pem', (string) $certificate['downLoad']['certContent']);
        if (! empty($certificate['downLoad']['midCertContent'])) {
            $archive->addFromString('rootcert.pem', (string) $certificate['downLoad']['midCertContent']);
        }
        if (! empty($certificate['orderInfo']['csr_key'])) {
            $archive->addFromString('privatekey.key', (string) $certificate['orderInfo']['csr_key']);
        }
        $archive->close();

        return response()->download($filename, 'ssl-certificate-'.$id.'.zip', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }

    private function certificate(array $host): array
    {
        if (($host['api_type'] ?? '') === 'zjmf_api') {
            $response = zjmfCurl($host['zjmf_api_id'], '/provision/sslCertFunc', ['id' => $host['dcimid'], 'func' => 'getAllInfo']);
            if ((int) ($response['status'] ?? 0) !== 200) {
                throw new HttpResponseException(response()->json(['status' => 400, 'msg' => (string) ($response['msg'] ?? 'SSL 上游暂不可用')]));
            }
            $data = is_array($response['data'] ?? null) ? $response['data'] : [];

            return ['orderInfo' => is_array($data['orderInfo'] ?? null) ? $data['orderInfo'] : [],
                'downLoad' => is_array($data['downLoad'] ?? null) ? $data['downLoad'] : [],
                'cert_pinfo' => is_array($data['cert_pinfo'] ?? null) ? $data['cert_pinfo'] : []];
        }
        if (! Schema::hasTable('certssl_orderinfo')) {
            return ['orderInfo' => [], 'downLoad' => [], 'cert_pinfo' => []];
        }
        $order = (array) DB::table('certssl_orderinfo')->where('hostid', $host['id'])->latest('id')->first();
        $download = $order && Schema::hasTable('certssl_download')
            ? (array) DB::table('certssl_download')->where('co_id', $order['id'])->latest('id')->first() : [];
        $product = $order && Schema::hasTable('certssl_product') ? (array) DB::table('certssl_product')
            ->where('p_id', $order['cert_pid'])->where('server_name', $order['server_name'])->first() : [];

        return ['orderInfo' => $order, 'downLoad' => $download, 'cert_pinfo' => $product];
    }

    private function dispatch(array $host, string $function, Request $request, array $input): array
    {
        if (($host['api_type'] ?? '') === 'zjmf_api') {
            return zjmfCurl($host['zjmf_api_id'], '/provision/sslCertFunc', $input + ['id' => $host['dcimid'], 'func' => $function]);
        }
        // Existing server SDKs retain the documented Think Request boundary; all SPA input has been validated first.
        $request->replace($input + ['id' => $host['id'], 'func' => $function]);
        $result = app(Provision::class)->sslCertCustomButton($function, app(\think\Request::class), (int) $host['id']);

        return is_array($result) ? $result : ['status' => 400, 'msg' => 'SSL 模块响应无效'];
    }
}
