<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class ProductEditWriter
{
    public function saveProduct(int $id, array $fields): void
    {
        foreach ($fields as $field => $value) {
            if ($value === null) {
                $fields[$field] = '';
            }
        }

        ThinkDbBridge::name('products')->where('id', $id)->update($fields);
    }

    public function savePrices(int $id, array $prices): void
    {
        if (!$prices) {
            return;
        }

        $existing = ThinkDbBridge::name('pricing')->where('type', 'product')->where('relid', $id)->select()->toArray();
        $existing = array_column($existing, null, 'currency');
        $defaults = [];
        foreach (config('price_type') as [$cycle, $setup]) {
            $defaults[$cycle] = -1;
            $defaults[$setup] = 0;
        }
        foreach ($prices as $currency => $row) {
            $prices[$currency] = $row + ($existing[$currency] ?? []) + $defaults;
        }

        (new Pricing())->save($id, 'product', $prices);
    }

    public function saveUpgradePackages(int $id, ?array $upgradePackages): void
    {
        if ($upgradePackages === null) {
            return;
        }

        $upgrades = [];
        foreach ($upgradePackages as $upgradeId) {
            $upgrades[] = ['product_id' => $id, 'upgrade_product_id' => $upgradeId];
        }

        ThinkDbBridge::name('product_upgrade_products')->where('product_id', $id)->delete();
        ThinkDbBridge::name('product_upgrade_products')->insertAll($upgrades);
    }

    public function saveWhmcsHostId(int $id): void
    {
        $fields = ThinkDbBridge::name('customfields');
        if ($fields->where('type', 'product')->where('relid', $id)->where('fieldname', 'hostid')->find()) {
            return;
        }

        ThinkDbBridge::name('customfields')->insert([
            'type' => 'product', 'relid' => $id, 'fieldname' => 'hostid', 'fieldtype' => 'text',
            'description' => '产品ID', 'fieldoptions' => '', 'regexpr' => '', 'adminonly' => 1,
            'required' => 0, 'showorder' => 0, 'sortorder' => 0, 'create_time' => time(), 'showdetail' => 0,
        ]);
    }

    public function saveLocalConfiguration(int $id, array $param, string $firstModuleOption, int $autoCreateOptions): string
    {
        $param['customfieldname'] ??= [];
        $customfields = new Customfields();
        $added = $customfields->add($id, 'product', $param);
        if ($added['status'] === 'error') {
            throw new ProductEditException($added['msg'], 406);
        }
        $edited = $customfields->edit($id, 'product', $param);
        if ($edited['status'] === 'error') {
            throw new ProductEditException($edited['msg'], 406);
        }

        if (array_key_exists('configoptionlinks', $param)) {
            $links = [];
            foreach ($param['configoptionlinks'] as $groupId) {
                $links[] = ['gid' => $groupId, 'pid' => $id];
            }
            ThinkDbBridge::name('product_config_links')->where('pid', $id)->delete();
            ThinkDbBridge::name('product_config_links')->insertAll($links);
        }

        $this->createAutomaticConfiguration($id, $param, $firstModuleOption, $autoCreateOptions);

        return $added['dec'].$edited['dec'];
    }

    public function saveAffiliateSettings(int $id, array $param, string $productName, string $createdLogFormat): string
    {
        $query = ThinkDbBridge::name('affiliates_products_setting')->where('pid', $id);
        $affiliateId = (int) ($param['afpid'] ?? 0);
        $existing = $affiliateId > 0 ? $query->where('id', $affiliateId)->find() : $query->order('id')->find();
        if (!$existing && $affiliateId > 0) {
            throw new ProductEditException('商品分销设置不存在或不属于该商品', 406);
        }
        if ($existing && !array_key_exists('affiliate_enabled', $param)) {
            return '';
        }

        $fields = ['affiliate_enabled' => (int) ($param['affiliate_enabled'] ?? 0)];
        if (!$existing || $fields['affiliate_enabled'] === 1) {
            $fields += [
                'affiliate_bates' => round((float) ($param['affiliate_bates'] ?? 0), 2),
                'affiliate_type' => (int) ($param['affiliate_type'] ?? 0),
                'affiliate_is_reorder' => (int) ($param['affiliate_is_reorder'] ?? 0),
                'affiliate_reorder' => round((float) ($param['affiliate_reorder'] ?? 0), 2),
                'affiliate_reorder_type' => (int) ($param['affiliate_reorder_type'] ?? 0),
                'affiliate_is_renew' => (int) ($param['affiliate_is_renew'] ?? 0),
                'affiliate_renew' => round((float) ($param['affiliate_renew'] ?? 0), 2),
                'affiliate_renew_type' => (int) ($param['affiliate_renew_type'] ?? 0),
            ];
        }

        if (!$existing) {
            $recordId = ThinkDbBridge::name('affiliates_products_setting')->insertGetId($fields + [
                'pid' => $id,
                'create_time' => time(),
            ]);
            active_log(sprintf($createdLogFormat, $productName, $recordId));

            return '';
        }

        ThinkDbBridge::name('affiliates_products_setting')->where('id', $existing['id'])->where('pid', $id)->update($fields);

        return $this->affiliateDescription($existing, $fields);
    }

    private function affiliateDescription(array $existing, array $fields): string
    {
        $labels = [
            'affiliate_enabled' => '产品推介计划',
            'affiliate_bates' => '产品推介计划比例',
            'affiliate_type' => '产品比例类型',
            'affiliate_is_reorder' => '产品二次订购',
            'affiliate_reorder' => '二次订购比例',
            'affiliate_reorder_type' => '二次订购比例类型',
            'affiliate_is_renew' => '产品续费',
            'affiliate_renew' => '续费比例',
            'affiliate_renew_type' => '续费比例类型',
        ];
        $types = [1 => '金额', 2 => '百分比'];
        $switches = [0 => '关闭', 1 => '开启'];
        $values = [
            'affiliate_enabled' => [0 => '跟随系统', 1 => '自定义', 2 => '关闭'],
            'affiliate_type' => $types,
            'affiliate_reorder_type' => $types,
            'affiliate_renew_type' => $types,
            'affiliate_is_reorder' => $switches,
            'affiliate_is_renew' => $switches,
        ];

        $description = '';
        foreach ($fields as $field => $value) {
            $previous = $existing[$field];
            if ($previous != $value) {
                $oldLabel = $values[$field][(int) $previous] ?? $previous;
                $newLabel = $values[$field][(int) $value] ?? $value;
                $description .= "$labels[$field]由“{$oldLabel}”改为“{$newLabel}”，";
            }
        }

        return $description;
    }

    private function createAutomaticConfiguration(int $id, array $param, string $firstModuleOption, int $autoCreateOptions): void
    {
        if ($autoCreateOptions === 1 && $param['type'] === 'dcim') {
            $this->createDcimConfiguration($id, $param, $firstModuleOption);
        } elseif ($autoCreateOptions === 1 && $param['type'] === 'dcimcloud') {
            $this->createDcimCloudConfiguration($id, $param);
        } elseif ($autoCreateOptions === 2) {
            $groupId = $this->createConfigurationGroup($id, 'nokvm-'.$param['name']);
            $this->writeAutomaticOptions($id, $groupId, $this->nokvmOptions());
        }
    }

    private function createDcimConfiguration(int $id, array $param, string $firstModuleOption): void
    {
        $server = ThinkDbBridge::name('servers')->field('id,hostname,username,password,secure,port,accesshash')
            ->where('gid', $param['server_group'] ?? 0)->where('server_type', 'dcim')->find();

        $dcim = new Dcim();
        $dcim->init($server);

        if (!in_array($firstModuleOption, ['rent', 'bms'], true)) {
            return;
        }

        $groupId = $this->createConfigurationGroup($id, '裸金属-'.$param['name']);
        if ($firstModuleOption === 'bms') {
            $options = $this->bareMetalOptions($dcim);
        } else {
            $options = $this->rentalOptions($dcim);
        }
        $this->writeAutomaticOptions($id, $groupId, $options);
    }

    private function rentalOptions(Dcim $dcim): array
    {
        $options = [
            ['name' => 'area|区域', 'option_type' => 12, 'upgrade' => 0, 'option' => []],
            ['name' => 'os|操作系统', 'option_type' => 5, 'upgrade' => 0, 'option' => []],
            ['name' => 'server_group|硬件配置', 'option_type' => 1, 'upgrade' => 0, 'option' => []],
            ['name' => 'ip_num|IP数量', 'option_type' => 1, 'upgrade' => 1, 'option' => [
                ['name' => '1|1个', 'monthly' => 10],
                ['name' => '3|3个', 'monthly' => 30],
                ['name' => '5|5个', 'monthly' => 50],
                ['name' => 'NO_CHANGE|不变更', 'monthly' => 0],
            ]],
            ['name' => 'bw|带宽', 'option_type' => 1, 'upgrade' => 1, 'option' => [
                ['name' => '10,10|10Mbps', 'monthly' => 100],
                ['name' => '20,20|20Mbps', 'monthly' => 200],
                ['name' => '50,50|50Mbps', 'monthly' => 500],
                ['name' => 'NO_CHANGE|不变更', 'monthly' => 0],
            ]],
        ];
        foreach ($dcim->getArea() as $area) {
            $options[0]['option'][] = ['name' => $area['id'].'|'.$area['area'].'^'.$area['area']];
        }
        foreach ($dcim->getFormatOs() as $name) {
            $options[1]['option'][] = ['name' => $name];
        }
        foreach ($dcim->getSaleGroup() as $group) {
            $options[2]['option'][] = ['name' => $group['id'].'|'.$group['name']];
        }

        return $options;
    }

    private function bareMetalOptions(Dcim $dcim): array
    {
        $options = [
            ['name' => 'group_id|计算节点分组', 'option_type' => 1, 'upgrade' => 0, 'option' => []],
            ['name' => 'os|操作系统', 'option_type' => 5, 'upgrade' => 0, 'option' => []],
            ['name' => 'ip_num|IP数量', 'option_type' => 4, 'qty_minimum' => 1, 'qty_maximum' => 20, 'upgrade' => 1, 'option' => [
                ['name' => 'IP数量', 'qty_minimum' => 1, 'qty_maximum' => 20],
            ]],
            ['name' => 'system_disk_size|系统盘', 'option_type' => 13, 'hidden' => 1, 'upgrade' => 0, 'option' => [['name' => '50|50G']]],
            ['name' => 'data_disk_size|数据盘', 'option_type' => 14, 'hidden' => 1, 'qty_minimum' => 0, 'qty_maximum' => 1000, 'upgrade' => 1, 'option' => [
                ['name' => '数据盘', 'qty_minimum' => 0, 'qty_maximum' => 1000, 'monthly' => 1],
            ]],
            ['name' => 'snap_num|快照数量', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 1, 'option' => [['name' => '2|2个']]],
            ['name' => 'backup_num|备份数量', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 1, 'option' => [['name' => '2|2个']]],
        ];
        $options[0]['option'] = $dcim->bmsLcGroup();
        $options[1]['option'] = $dcim->bmsOs();

        return $options;
    }

    private function createDcimCloudConfiguration(int $id, array $param): void
    {
        $groupId = $this->createConfigurationGroup($id, '魔方云-'.$param['name']);
        $options = [
            ['name' => 'area|区域', 'option_type' => 12, 'option' => [], 'upgrade' => 0],
            ['name' => 'os|操作系统', 'option_type' => 5, 'option' => [], 'upgrade' => 0],
            ['name' => 'cpu|CPU', 'option_type' => 6, 'upgrade' => 1, 'option' => [
                ['name' => '1|1核'],
                ['name' => '2|2核'],
                ['name' => '4|4核'],
                ['name' => '8|8核'],
                ['name' => '12|12核'],
                ['name' => '16|16核'],
                ['name' => '24|24核'],
                ['name' => '32|32核'],
            ]],
            ['name' => 'memory|内存', 'option_type' => 8, 'upgrade' => 1, 'option' => [
                ['name' => '1024|1G', 'monthly' => 1],
                ['name' => '2048|2G', 'monthly' => 2],
                ['name' => '4096|4G', 'monthly' => 4],
                ['name' => '6144|6G', 'monthly' => 6],
                ['name' => '8192|8G', 'monthly' => 8],
                ['name' => '12288|12G', 'monthly' => 12],
                ['name' => '24576|24G', 'monthly' => 24],
                ['name' => '32768|32G', 'monthly' => 32],
                ['name' => '65536|64G', 'monthly' => 64],
                ['name' => '131072|128G', 'monthly' => 128],
            ]],
            ['name' => 'system_disk_size|系统盘', 'option_type' => 13, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => 'lin:30,win:50|Lin30G,Win50G'],
            ]],
            ['name' => 'network_type|网络类型', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => 'vpc|VPC网络'],
                ['name' => 'normal|经典网络'],
            ]],
            ['name' => 'bw|带宽', 'option_type' => 11, 'qty_minimum' => 1, 'qty_maximum' => 100, 'upgrade' => 1, 'option' => [
                ['name' => '带宽', 'qty_minimum' => 1, 'qty_maximum' => 100, 'monthly' => 1],
            ]],
            ['name' => 'in_bw|流入带宽', 'option_type' => 10, 'hidden' => 1, 'upgrade' => 1, 'option' => [['name' => '100|100Mbps']]],
            ['name' => 'ip_num|IP数量', 'option_type' => 4, 'qty_minimum' => 1, 'qty_maximum' => 20, 'upgrade' => 1, 'option' => [
                ['name' => 'IP数量', 'qty_minimum' => 1, 'qty_maximum' => 20],
            ]],
            ['name' => 'data_disk_size|数据盘', 'option_type' => 14, 'qty_minimum' => 0, 'qty_maximum' => 1000, 'upgrade' => 0, 'option' => [
                ['name' => '数据盘', 'qty_minimum' => 0, 'qty_maximum' => 1000, 'monthly' => 1],
            ]],
            ['name' => 'snap_num|快照数量', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 1, 'option' => [['name' => '2|2个']]],
            ['name' => 'backup_num|备份数量', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 1, 'option' => [['name' => '2|2个']]],
            ['name' => 'nat_acl_limit|NAT转发', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '-1|不支持'],
                ['name' => '0|不限制'],
                ['name' => '10|10个'],
            ]],
            ['name' => 'nat_web_limit|共享建站', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '-1|不支持'],
                ['name' => '0|不限制'],
                ['name' => '10|10个'],
            ]],
            ['name' => 'system_disk_io_limit|系统盘性能', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '0,0,0,0|不限制性能'],
                ['name' => '500,500,2000,2000|500持续2000IOPS'],
            ]],
            ['name' => 'data_disk_io_limit|数据盘性能', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '0,0,0,0|不限制性能'],
                ['name' => '500,500,2000,2000|500持续2000IOPS'],
            ]],
            ['name' => 'traffic_bill_type|流量计费方式', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => 'month|自然月'],
                ['name' => 'last_30days|订购日至下月'],
            ]],
        ];

        $serverId = ThinkDbBridge::name('servers')->where('gid', $param['server_group'] ?? 0)
            ->where('server_type', 'dcimcloud')->value('id');
        $dcimCloud = new DcimCloud();
        $dcimCloud->setUrl($serverId);
        $options[0]['option'] = $dcimCloud->getArea();
        $options[1]['option'] = $dcimCloud->getOs();
        $this->writeAutomaticOptions($id, $groupId, $options);
    }

    private function nokvmOptions(): array
    {
        return [
            ['name' => 'os|操作系统', 'option_type' => 5, 'upgrade' => 0, 'option' => [['name' => '1|centos^CentOS 7.6 64位']]],
            ['name' => 'Location|数据中心', 'option_type' => 12, 'upgrade' => 0, 'option' => [['name' => '1|CN^香港']]],
            ['name' => 'CPU|处理器核心', 'option_type' => 6, 'upgrade' => 1, 'option' => [['name' => '4|4核']]],
            ['name' => 'Memory|内存', 'option_type' => 8, 'upgrade' => 1, 'option' => [['name' => '2048|2G']]],
            ['name' => 'Disk Space|数据盘', 'option_type' => 13, 'upgrade' => 0, 'option' => [['name' => '40|40G']]],
            ['name' => 'Network Speed|带宽', 'option_type' => 10, 'upgrade' => 1, 'option' => [['name' => '1280|10M']]],
            ['name' => 'Snapshot|快照数量', 'option_type' => 1, 'upgrade' => 1, 'option' => [['name' => '10|10份']]],
            ['name' => 'Backups|备份数量', 'option_type' => 1, 'upgrade' => 1, 'option' => [['name' => '10|10份']]],
            ['name' => 'Extra IP Address|额外IP数量', 'option_type' => 1, 'upgrade' => 1, 'option' => [['name' => '1|1 IP']]],
            ['name' => 'nat_acl_limit|NAT转发', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '0|不支持'],
                ['name' => '10|10个'],
            ]],
            ['name' => 'nat_web_limit|共享建站', 'option_type' => 1, 'hidden' => 1, 'upgrade' => 0, 'option' => [
                ['name' => '0|不支持'],
                ['name' => '10|10个'],
            ]],
        ];
    }

    private function createConfigurationGroup(int $id, string $name): int
    {
        $groupId = ThinkDbBridge::name('product_config_groups')->insertGetId(['name' => $name, 'description' => $name]);
        ThinkDbBridge::name('product_config_links')->insert(['gid' => $groupId, 'pid' => $id]);

        return $groupId;
    }

    private function writeAutomaticOptions(int $id, int $groupId, array $options): void
    {
        $prices = [];
        foreach ($options as $position => $option) {
            $row = [
                'gid' => $groupId, 'option_name' => $option['name'], 'option_type' => $option['option_type'],
                'hidden' => $option['hidden'] ?? 0, 'order' => $position + 1, 'upgrade' => $option['upgrade'],
            ];
            if (judgeQuantity($option['option_type'])) {
                $row['qty_minimum'] = $option['qty_minimum'];
                $row['qty_maximum'] = $option['qty_maximum'];
            }

            $optionId = ThinkDbBridge::name('product_config_options')->insertGetId($row);
            foreach ($option['option'] ?: [] as $subOption) {
                $subId = ThinkDbBridge::name('product_config_options_sub')->insertGetId([
                    'config_id' => $optionId, 'option_name' => $subOption['name'],
                    'qty_minimum' => ($subOption['qty_minimum'] ?? 0) ?: 0,
                    'qty_maximum' => ($subOption['qty_maximum'] ?? 0) ?: 0,
                ]);
                $prices[] = [
                    'type' => 'configoptions',
                    'relid' => $subId,
                    'monthly' => ($subOption['monthly'] ?? 0) > 0 ? $subOption['monthly'] : 0,
                ];
            }
        }

        if ($prices) {
            $currencies = ThinkDbBridge::name('currencies')->column('id');
            foreach ($currencies as $currency) {
                foreach (array_keys($prices) as $index) {
                    $prices[$index]['currency'] = $currency;
                }
                ThinkDbBridge::name('pricing')->insertAll($prices);
            }
        }
        ThinkDbBridge::name('products')->where('id', $id)->update(['auto_create_config_options' => 1]);
    }
}
