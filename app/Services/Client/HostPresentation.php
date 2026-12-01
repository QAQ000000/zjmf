<?php

namespace App\Services\Client;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\UpgradeConfigCandidates;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Display facts are request-local; the existing write services remain authoritative. */
final class HostPresentation
{
    private const NATIVE_ACTIONS = ['on', 'off', 'reboot', 'hard_off', 'hard_reboot', 'bmc', 'kvm', 'ikvm', 'vnc', 'rescue', 'reinstall', 'repassword'];

    public function show(Request $request, int $id): array
    {
        if (! ClientHostDetails::canView($request)) {
            $this->missing();
        }
        $uid = (int) $request->attributes->get('uid');
        $query = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->leftJoin('orders as o', static fn (JoinClause $join) => $join->on('o.id', '=', 'h.orderid')->where('o.uid', $uid))
            ->leftJoin('invoices as i', static fn (JoinClause $join) => $join->on('i.id', '=', 'o.invoiceid')->where('i.uid', $uid))
            ->leftJoin('nav_group as g', 'g.id', '=', 'p.groupid')
            ->where('h.id', $id)->where('h.uid', $uid)->select([
                'h.id', 'h.productid as product_id', 'h.uid', 'h.serverid', 'h.dcimid', 'h.initiative_renew',
                'h.regdate', 'h.domain', 'h.payment', 'h.firstpaymentamount', 'h.amount', 'h.billingcycle', 'h.nextduedate',
                'h.dedicatedip', 'h.assignedips', 'h.domainstatus', 'h.username', 'h.password', 'h.suspendreason',
                'h.bwusage', 'h.bwlimit', 'h.os', 'h.remark', 'h.port', 'p.name as product_name', 'p.groupid as group_id',
                'p.cancel_control', 'p.config_options_upgrade', 'p.pay_method as payment_type',
                'g.groupname as group_name', 'i.status as order_status', 'i.id as invoice_id',
            ]);
        $host = HostUpstreamBinding::project($query, 'h', 'p', ['type', 'api_type', 'config_option1', 'server_type', 'zjmf_api_id', 'upper_reaches_id'])->first();
        if ($host === null) {
            $this->missing();
        }
        $host = (array) $host;
        $permissions = $this->permissions($request);
        $kind = $this->kind($host);
        $active = $host['domainstatus'] === 'Active';
        $renewableStatus = in_array($host['domainstatus'], ['Active', 'Suspended'], true);
        $recurring = ! in_array($host['billingcycle'], ['free', 'onetime', 'hour', 'day'], true);
        $prepaid = $host['payment_type'] === 'prepayment';
        $configuration = app(ConfigOptions::class)->projectHostConfiguration((int) $host['product_id'], $id,
            getUserCurrency($uid) ?? [], $host['billingcycle'], false);
        $options = array_values($configuration['options']);
        $upgradeProduct = $permissions['orders'] && $kind !== 'ssl' && $active
            && DB::table('product_upgrade_products')->where('product_id', $host['product_id'])->exists();
        $upgradeConfiguration = false;
        if ($permissions['orders'] && $kind !== 'ssl' && $active && (int) $host['config_options_upgrade'] === 1 && $options !== []) {
            try {
                $upgradeConfiguration = app(UpgradeConfigCandidates::class)->forHost($id, $uid, 0, false)['host'] !== [];
            } catch (\think\Exception) {
                // Eligibility may change while the detail is loading; writes still revalidate it.
                $upgradeConfiguration = false;
            }
        }
        $downloads = DB::table('downloads as d')->join('product_downloads as pd', 'pd.download_id', '=', 'd.id')
            ->where('pd.product_id', $host['product_id'])
            ->when(! $active, static fn (Builder $query) => $query->where('d.productdownload', '<>', 1))->exists();
        $labels = ['general' => '产品详情', 'dedicated' => '服务器', 'cloud' => '云服务器', 'dcimcloud' => '云服务器',
            'dcim' => '物理服务器', 'bms' => '裸金属服务器', 'software' => '软件授权', 'ssl' => 'SSL 证书'];
        // getHeader() treats a sufficiently long first cycle as paid, including cancelled first invoices.
        $paid = $recurring && ((int) $host['nextduedate'] - (int) $host['regdate'] >= 3600 || $host['order_status'] === 'Cancelled');
        $autoRenewVisible = $renewableStatus && $prepaid && $recurring && $paid && $kind !== 'ssl';
        $presentation = [
            'kind' => $kind, 'label' => $labels[$kind], 'module_candidate' => $active && $this->moduleCandidate($host),
            'downloads' => $downloads, 'usage' => $this->usage($host), 'addons' => $this->addons($host), 'nat' => false,
            'auto_renew_visible' => $autoRenewVisible,
            'actions' => [
                'renew' => $permissions['orders'] && $renewableStatus && $prepaid && $recurring && $kind !== 'ssl',
                'upgrade_configuration' => $permissions['orders'] && $upgradeConfiguration && $kind !== 'ssl',
                'upgrade_product' => $permissions['orders'] && $upgradeProduct && $kind !== 'ssl',
                'cancel' => $permissions['orders'] && $active && (! is_profession() || (bool) $host['cancel_control']) && $kind !== 'ssl',
                'auto_renew' => $permissions['manageproducts'] && $autoRenewVisible && $host['billingcycle'] !== 'ontrial',
                'transfer' => $permissions['manageproducts'] && $active && $prepaid
                    && ! in_array($host['billingcycle'], ['ontrial', 'hour', 'day'], true) && $kind !== 'ssl',
            ],
            'main' => [],
        ];
        $host['config_option'] = array_map(static function (array $option): array {
            $option['key'] = $option['name_k'];
            $option['type'] = $option['option_type'];
            $option['value'] = $option['sub_name'];
            unset($option['pid'], $option['name_k'], $option['option_type'], $option['sub_name']);

            return $option;
        }, $options);
        $host['custom_field'] = array_values(array_map(static fn (array $field): array => [
            'id' => $field['id'], 'name' => $field['fieldname'], 'value' => $field['value'],
        ], array_filter(app(ClientHostDetails::class)->customFields((int) $host['product_id'], $id, true),
            static fn (array $field): bool => (int) $field['showdetail'] === 1)));
        $reason = explode('-', (string) $host['suspendreason']);
        $host['suspend_type'] = $reason[0] ?: '';
        $host['suspend_reason'] = ($reason[1] ?? '') ?: '';
        $host['assignedips'] = $host['assignedips'] !== '' ? explode(',', (string) $host['assignedips']) : [];
        $host['ip_num'] = count($host['assignedips']);
        $host['password'] = cmf_decrypt((string) $host['password']);
        $host['bwusage'] = round((float) $host['bwusage'], 2);
        $host['remark'] = html_entity_decode((string) $host['remark']);
        if ($host['username'] === '' && $kind !== 'ssl') {
            $host['username'] = ClientHostDetails::defaultUsername($id, ConfigOptions::osOptionId((int) $host['product_id']), $configuration['selections']);
        }
        if ($kind === 'ssl') {
            $host['username'] = $host['password'] = $host['dedicatedip'] = '';
            $host['assignedips'] = [];
            $host['ip_num'] = 0;
            $host['port'] = 0;
        }
        unset($host['suspendreason'], $host['serverid'], $host['dcimid'], $host['api_type'], $host['config_option1'],
            $host['server_type'], $host['zjmf_api_id'], $host['upper_reaches_id'], $host['cancel_control'], $host['order_status']);
        if (! ClientHostDetails::stillOwned($id, $uid)) {
            $this->missing();
        }

        return ['host' => $host, 'presentation' => $presentation];
    }

    public function panel(array $host, array $sections, ?array $dedicatedAuth): array
    {
        $result = ['controls' => [], 'console' => [], 'areas' => [], 'charts' => [], 'chart_available' => false,
            'power' => false, 'main' => [], 'nat' => false, 'usage' => false, 'addons' => false];
        if ($host['domainstatus'] !== 'Active' || $host['type'] === 'ssl') {
            return $result;
        }
        if ($dedicatedAuth !== null) {
            $mapping = ['on' => ['on', '开机'], 'off' => ['off', '关机'], 'reboot' => ['reboot', '重启'],
                'bmc' => ['bmc', '重置 BMC'], 'kvm' => ['kvm', 'KVM'], 'ikvm' => ['ikvm', 'IKVM'],
                'novnc' => ['vnc', 'VNC'], 'crack_pass' => ['repassword', '重置密码'],
                'reinstall' => ['reinstall', '重装系统'], 'rescue' => ['rescue', '救援系统']];
            foreach ($mapping as $flag => [$function, $name]) {
                if (($dedicatedAuth[$flag] ?? null) === 'on') {
                    $group = in_array($function, ['vnc', 'kvm', 'ikvm'], true) ? 'console' : 'controls';
                    $result[$group][] = ['type' => 'default', 'function' => $function, 'name' => $name, 'supported' => true];
                }
            }
            $result['chart_available'] = ($dedicatedAuth['traffic'] ?? null) === 'on';
        } else {
            foreach (['control' => 'controls', 'console' => 'console'] as $source => $target) {
                foreach ($sections['module_button'][$source] as $button) {
                    if (! is_array($button) || ! is_string($button['func'] ?? null) || $button['func'] === '') {
                        continue;
                    }
                    $function = $button['func'] === 'crack_pass' ? 'repassword' : $button['func'];
                    $supported = ($button['type'] ?? 'default') !== 'custom' && in_array($function, self::NATIVE_ACTIONS, true);
                    $result[$target][] = ['type' => $button['type'] ?? 'default', 'function' => $function,
                        'name' => $this->text($button['name'] ?? $function), 'desc' => $this->text($button['desc'] ?? ''),
                        'supported' => $supported, 'notice' => $supported ? '' : '此模块操作尚未提供原生接口适配'];
                }
            }
            foreach ($sections['module_client_area'] as $area) {
                if (! is_array($area) || ! is_string($area['key'] ?? null)
                    || preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $area['key']) !== 1 || ! is_string($area['name'] ?? null)) {
                    continue;
                }
                $native = $host['type'] === 'dcimcloud' && in_array($area['key'], ['snapshot', 'security_groups', 'setting', 'nat_acl', 'nat_web'], true);
                $result['areas'][] = ['key' => $area['key'], 'name' => $this->text($area['name']), 'renderer' => $native ? 'cloud' : 'readonly'];
            }
            foreach (is_array($sections['module_chart']) ? $sections['module_chart'] : [] as $chart) {
                if (! is_array($chart) || ! is_string($chart['type'] ?? null) || $chart['type'] === '') {
                    continue;
                }
                $definition = ['type' => $chart['type'], 'title' => $this->text($chart['title'] ?? $chart['type'])];
                if (is_array($chart['select'] ?? null)) {
                    $definition['select'] = [];
                    foreach ($chart['select'] as $selection) {
                        if (is_array($selection) && is_scalar($selection['value'] ?? null) && is_string($selection['name'] ?? null)) {
                            $definition['select'][] = ['value' => $selection['value'], 'name' => $this->text($selection['name'])];
                        }
                    }
                }
                $result['charts'][] = $definition;
            }
            $result['chart_available'] = $result['charts'] !== [];
        }
        $result['power'] = (bool) $sections['module_power_status'];
        $result['main'] = $this->main($sections['module_client_main_area']);
        $result['nat'] = $host['type'] === 'dcimcloud' && array_intersect(array_column($result['areas'], 'key'), ['nat_acl', 'nat_web']) !== [];
        $result['usage'] = (bool) ($sections['show_traffic_usage'] ?? false);
        $result['addons'] = (bool) ($sections['addons'] ?? false);

        return $result;
    }

    private function permissions(Request $request): array
    {
        $contact = (int) $request->attributes->get('contactid');
        if ($contact === 0) {
            return ['orders' => true, 'manageproducts' => true];
        }
        $permissions = DB::table('contacts')->where('id', $contact)->where('uid', $request->attributes->get('uid'))
            ->where('status', 1)->value('permissions');
        $permissions = is_string($permissions) ? array_map('trim', explode(',', $permissions)) : [];

        return ['orders' => in_array('orders', $permissions, true), 'manageproducts' => in_array('manageproducts', $permissions, true)];
    }

    private function kind(array $host): string
    {
        return match ($host['type']) {
            'server' => 'dedicated',
            'cloud', 'dcimcloud', 'software', 'ssl' => $host['type'],
            'dcim' => $host['config_option1'] === 'bms' ? 'bms' : 'dcim',
            default => 'general',
        };
    }

    private function moduleCandidate(array $host): bool
    {
        if ($host['type'] === 'ssl') {
            return false;
        }

        return match ($host['api_type']) {
            'zjmf_api' => (int) $host['zjmf_api_id'] > 0 && (int) $host['dcimid'] > 0,
            'resource' => (int) $host['dcimid'] > 0,
            'manual' => (int) $host['upper_reaches_id'] > 0,
            'whmcs' => (int) $host['serverid'] > 0 && (int) $host['dcimid'] > 0,
            default => in_array($host['type'], ['dcim', 'dcimcloud'], true)
                ? (int) $host['dcimid'] > 0 && (int) $host['serverid'] > 0 : $host['server_type'] !== '',
        };
    }

    private function usage(array $host): bool
    {
        return (float) $host['bwlimit'] > 0 && ! in_array($host['api_type'], ['manual', 'whmcs'], true)
            && ($host['type'] === 'dcimcloud' || ($host['type'] === 'dcim' && $host['config_option1'] !== 'bms'));
    }

    private function addons(array $host): bool
    {
        if (! in_array($host['domainstatus'], ['Active', 'Suspended'], true) || $host['type'] === 'ssl' || $host['api_type'] !== 'normal') {
            return false;
        }
        if (in_array($host['type'], ['dcim', 'dcimcloud'], true) && ((int) $host['serverid'] <= 0 || (int) $host['dcimid'] <= 0)) {
            return false;
        }
        $product = (string) $host['product_id'];
        if ((float) $host['bwlimit'] > 0 && DB::table('dcim_flow_packet')->where('status', 1)->where('capacity', '>', 0)->where('price', '>', 0)
            ->where(static fn (Builder $query) => $query->where('stock', '<=', 0)->orWhereColumn('sale_times', '<', 'stock'))
            ->where(static fn (Builder $query) => $query->where('allow_products', $product)->orWhere('allow_products', 'like', $product.',%')
                ->orWhere('allow_products', 'like', '%,'.$product)->orWhere('allow_products', 'like', '%,'.$product.',%'))->exists()) {
            return true;
        }
        if ($host['domainstatus'] !== 'Active' || ! in_array($host['type'], ['dcim', 'dcimcloud'], true)) {
            return false;
        }
        $settings = DB::table('dcim_servers')->where('serverid', $host['serverid'])->first(['buy_times', 'reinstall_price', 'auth']);
        if ($settings === null || (int) $settings->buy_times !== 1 || (float) $settings->reinstall_price <= 0) {
            return false;
        }

        return $host['type'] !== 'dcim' || (json_decode((string) $settings->auth, true)['reinstall'] ?? null) === 'on';
    }

    private function main(mixed $rows): array
    {
        $result = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || ! is_scalar($row['value'] ?? null)
                || preg_match('/password|passwd|secret|token|jwt|密码|密钥/i', $row['name']) === 1) {
                continue;
            }
            $result[] = ['name' => $this->text($row['name']), 'value' => $this->text($row['value'])];
        }

        return $result;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
    }

    private function missing(): never
    {
        throw new HttpResponseException(response()->json(['status' => 404, 'msg' => '服务不存在或不可访问'], 404));
    }
}
