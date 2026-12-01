<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

final class ClientHostDetails
{
    public const DETAILS = 'details';
    public const HEADER = 'header';
    public const DEDICATED = 'dedicated';
    public const MODULE = 'module';
    public const OPENAPI_HOST = 'openapi_host';
    public const OPENAPI_PRODUCT = 'openapi_product';

    private const HOST_FIELDS = 'h.orderid,h.productid,h.serverid,h.regdate,h.domain,h.payment,'
        .'h.firstpaymentamount,h.amount,h.billingcycle,h.nextduedate,h.nextinvoicedate,'
        .'h.dedicatedip,h.assignedips,h.domainstatus,h.username,h.password,h.suspendreason,'
        .'h.auto_terminate_end_cycle,h.auto_terminate_reason,h.bwusage,h.bwlimit,h.os,h.remark,'
        .'h.dcim_area,h.dcim_os,h.port,p.name as productname,p.pay_method as payment_type,'
        .'p.config_options_upgrade,g.name as groupname,o.ordernum';

    private const MODULE_FIELDS = 'h.initiative_renew,p.groupid,h.promoid,p.id as pid,h.dcimid,'
        .'p.upstream_price_type,p.upstream_price_value';

    public static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public static function canView(Request $request): bool
    {
        $uid = (int) $request->attributes->get('uid');
        $contactId = (int) $request->attributes->get('contactid');
        if ($uid <= 0) {
            return false;
        }
        if ($contactId === 0) {
            return true;
        }

        $permissions = ThinkDbBridge::name('contacts')->where('id', $contactId)->where('uid', $uid)
            ->where('status', 1)->value('permissions');

        return is_string($permissions) && in_array('products', array_map('trim', explode(',', $permissions)), true);
    }

    public static function stillOwned(int $hostId, int $uid): bool
    {
        return $hostId > 0 && $uid > 0
            && ThinkDbBridge::name('host')->where('id', $hostId)->where('uid', $uid)->value('id') !== null;
    }

    public static function operationHost(Request $request, int $hostId): ?array
    {
        if ($hostId <= 0 || !self::canView($request)) {
            return null;
        }
        $host = HostUpstreamBinding::forHost($hostId);
        if (!$host || (int) $host['uid'] !== (int) $request->attributes->get('uid')) {
            return null;
        }

        return $host;
    }

    public static function moduleHost(Request $request): ?array
    {
        $id = self::positiveId($request->input('host_id', $request->route('host_id')));
        if ($id <= 0 || !self::canView($request)) {
            return null;
        }

        $query = ThinkDbBridge::name('host')->alias('h')
            ->field('h.id,h.productid,h.serverid,h.dcimid,h.domainstatus,h.bwlimit,h.bwusage,h.dcim_os,h.dcim_area,'
                .'p.upstream_price_type,p.upstream_price_value')
            ->join('products p', 'p.id=h.productid')->where('h.id', $id)->where('h.uid', (int) $request->attributes->get('uid'));

        return HostUpstreamBinding::project($query, 'h', 'p', ['api_type', 'type', 'zjmf_api_id', 'config_option1'])->find();
    }

    public static function renewalHost(int $hostId, int $uid): ?array
    {
        return ThinkDbBridge::name('host')->alias('a')
            ->field('a.initiative_renew,a.productid,a.uid,a.firstpaymentamount,a.amount,a.create_time,a.nextduedate,'
                .'a.billingcycle,c.status,c.id,a.domainstatus,a.regdate,a.flag,a.promoid')
            ->leftJoin('orders b', 'b.id=a.orderid')->leftJoin('invoices c', 'b.invoiceid=c.id')
            ->where('a.id', $hostId)->where('a.uid', $uid)->find();
    }

    public function find(Request $request, int $hostId, string $view): ?array
    {
        if ($hostId <= 0 || !self::canView($request)) {
            return null;
        }
        $uid = (int) $request->attributes->get('uid');
        if ($view === self::MODULE) {
            $query = ThinkDbBridge::name('host')->alias('h')
                ->field('h.id,h.productid,h.serverid,h.dcimid,h.domainstatus,h.dedicatedip,h.bwlimit')
                ->leftJoin('products p', 'p.id=h.productid')->where('h.id', $hostId)->where('h.uid', $uid);

            return HostUpstreamBinding::project($query, 'h', 'p', ['type', 'api_type', 'config_option1', 'zjmf_api_id', 'upper_reaches_id'])->find();
        }
        [$fields, $routingFields] = match ($view) {
            self::OPENAPI_HOST => [
                'h.id,h.uid,h.initiative_renew,h.regdate,h.domain,h.payment,p.groupid group_id,'
                    .'h.firstpaymentamount,h.amount,h.billingcycle,h.nextduedate,'
                    .'h.dedicatedip,h.assignedips,h.domainstatus,h.username,h.password,h.suspendreason,p.id as product_id,'
                    .'h.bwusage,h.bwlimit,h.os,h.remark,h.dcimid,h.port,p.name as product_name,p.config_options_upgrade',
                ['type'],
            ],
            self::OPENAPI_PRODUCT => [
                'h.orderid,h.id as host_id,h.uid,h.initiative_renew,h.productid,h.serverid,h.regdate,h.domain,h.payment,p.groupid,h.promoid,'
                    .'h.firstpaymentamount,h.amount,h.billingcycle,h.nextduedate,h.nextinvoicedate,'
                    .'h.dedicatedip,h.assignedips,h.domainstatus,h.username,h.password,h.suspendreason,p.id as pid,'
                    .'h.bwusage,h.bwlimit,h.os,h.remark,h.dcimid,h.dcim_area,h.dcim_os,h.port,p.name as productname,p.pay_method as payment_type,'
                    .'p.config_options_upgrade,p.upstream_price_type,p.upstream_price_value,g.name as groupname,o.ordernum',
                ['type', 'api_type', 'zjmf_api_id', 'upper_reaches_id'],
            ],
            default => [
                self::HOST_FIELDS
                    .($view !== self::DETAILS ? ','.self::MODULE_FIELDS : '')
                    .($view === self::HEADER ? ',h.id,p.cancel_control,p.password as password_rule,o.create_time as ocreate_time,o.amount as order_amount' : ''),
                array_merge(
                    ['type', 'api_type', 'config_option1'],
                    $view !== self::DETAILS ? ['zjmf_api_id', 'upper_reaches_id'] : [],
                ),
            ],
        };

        $query = ThinkDbBridge::name('host')->alias('h')->field($fields)
            ->leftJoin('products p', 'p.id=h.productid')
            ->leftJoin('product_groups g', 'g.id=p.gid')
            ->leftJoin('orders o', 'o.id=h.orderid')
            ->where('h.id', $hostId)->where('h.uid', $uid);

        return HostUpstreamBinding::project($query, 'h', 'p', $routingFields)->find();
    }

    public function display(array $host, ?array $currency, array $statuses): array
    {
        $reason = explode('-', (string) ($host['suspendreason'] ?? ''));
        $host['suspendreason_type'] = ($reason[0] ?? '') ?: '';
        $host['suspendreason'] = ($reason[1] ?? '') ?: '';
        $host['assignedips'] = empty($host['assignedips']) ? [] : explode(',', $host['assignedips']);
        $host['domainstatus_desc'] = $statuses[$host['domainstatus']] ?? null;
        $host['password'] = cmf_decrypt((string) ($host['password'] ?? ''));
        $prefix = $currency['prefix'] ?? '';
        $suffix = $currency['suffix'] ?? '';
        $host['firstpaymentamount_desc'] = $prefix.$host['firstpaymentamount'].$suffix;
        $host['amount_desc'] = $prefix.$host['amount'].$suffix;
        $host['billingcycle_desc'] = config('billing_cycle')[$host['billingcycle']] ?? null;
        $host['ip_num'] = count($host['assignedips']);
        $host['bwusage'] = round((float) ($host['bwusage'] ?? 0), 2);
        $host['remark'] = html_entity_decode((string) ($host['remark'] ?? ''));

        return $host;
    }

    public function configuration(array $host, int $hostId, ?array $currency): array
    {
        $configuration = (new ConfigOptions())->projectHostConfiguration(
            $host['productid'], $hostId, $currency ?? [], $host['billingcycle'], false
        );
        $configuration['options'] = array_values($configuration['options']);

        return $configuration;
    }

    public static function defaultUsername(int $hostId, ?int $configId, array $selections): string
    {
        $name = $selections[$configId]['name'] ?? null;
        if ($name === null && $configId !== null) {
            $name = ThinkDbBridge::name('host_config_options')->alias('a')
                ->leftJoin('product_config_options_sub b', 'a.optionid=b.id')
                ->where('a.relid', $hostId)->where('a.configid', $configId)->value('b.option_name');
        }

        return stripos((string) $name, 'win') !== false ? 'administrator' : 'root';
    }

    public function optionValues(int $hostId, array $selections): array
    {
        $stored = ThinkDbBridge::name('host_config_options')->where('relid', $hostId)->select()->toArray();
        $values = [];
        foreach ($stored as $option) {
            $values[$option['configid']] = $option['qty'] ?: $option['optionid'];
        }

        return array_replace($values, array_map(static fn (array $selection) => $selection['value'], $selections));
    }

    public function customFields(int $productId, int $hostId, bool $showDetail = false): array
    {
        $fields = ThinkDbBridge::name('customfields')->field($showDetail ? 'id,fieldname,showdetail' : 'id,fieldname')
            ->where('type', 'product')->where('relid', $productId)->where('adminonly', 0)->select()->toArray();
        if ($fields === []) {
            return [];
        }

        $values = [];
        $rows = ThinkDbBridge::name('customfieldsvalues')->field('fieldid,value')->where('relid', $hostId)
            ->whereIn('fieldid', array_column($fields, 'id'))->order('id')->select();
        foreach ($rows as $row) {
            $values[$row['fieldid']] ??= $row['value'] ?? '';
        }
        foreach ($fields as &$field) {
            $field['value'] = $values[$field['id']] ?? '';
        }

        return $fields;
    }

    public function downloads(int $productId, string $domainStatus, bool $includeMetadata): array
    {
        $downloads = ThinkDbBridge::name('downloads')->alias('d')
            ->field($includeMetadata ? 'd.*' : 'd.id,d.location,d.title,d.clientsonly,d.hidden,d.productdownload')
            ->leftJoin('product_downloads p', 'p.download_id=d.id')->where('p.product_id', $productId)->select()->toArray();
        foreach ($downloads as $key => $download) {
            if ($download['productdownload'] == 1 && $domainStatus !== 'Active') {
                unset($downloads[$key]);
            } else {
                $downloads[$key]['down_link'] = 'download/product_file?id='.$download['id'];
            }
        }

        return $downloads;
    }
}
