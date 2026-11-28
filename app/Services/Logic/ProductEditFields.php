<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge as Db;
use app\admin\validate\ProductsValidate;

final class ProductEditFields
{
    public static function validate(array $input, bool $legacyForm = false): array
    {
        if ($legacyForm) {
            $input += ['upgradepackages' => [], 'configoptionlinks' => []];
        }
        if (empty($input['pay_type'])) {
            throw new ProductEditException(lang('THERE_MUST_BE_A_VALID_PERIOD'), 406);
        }
        if (empty($input['password_show']) && isset($input['password_rule_len_num'])) {
            unset($input['password_rule_len_num']);
        }
        if (empty($input['host_show']) && isset($input['host_rule_len_num'])) {
            unset($input['host_rule_len_num']);
        }

        $validate = new ProductsValidate();
        if (!$validate->check($input) || !$validate->checkEditFields($input)) {
            throw new ProductEditException($validate->getError(), 406);
        }

        return $input;
    }

    public static function prepare(array $input, array $product, bool $checkLocalServer): array
    {
        $autoConfiguration = self::configurationMode($input, $product, $checkLocalServer);
        $firstGroup = Db::name('product_groups')->where('id', $input['gid'])->value('gid');
        $domain = request()->domain();
        $shopUrl = $domain.'/cart?action=configureproduct&pid='.$input['id'];
        $groupUrl = $domain.'/cart?gid='.$input['gid'].'&fid='.$firstGroup;
        $payType = self::payType($input);
        $fields = [
            'type' => $input['type'] ?: 'other',
            'gid' => $input['gid'],
            'name' => $input['name'],
            'description' => $input['description'] ?? '',
            'welcome_email' => $input['welcome_email'] ?? 0,
            'clientscount' => $input['clientscount'] ?? 0,
            'product_shopping_url' => ($input['product_shopping_url'] ?? $product['product_shopping_url']) ?: $shopUrl,
            'product_group_url' => ($input['product_group_url'] ?? $product['product_group_url']) ?: $groupUrl,
            'is_truename' => $input['is_truename'] ?? 0,
            'is_bind_phone' => $input['is_bind_phone'] ?? 0,
            'stock_control' => (int) !empty($input['stock_control']),
            'qty' => (int) ($input['qty'] ?? 0),
            'groupid' => ($input['groupid'] ?? 0) ?: match ($input['type']) {
                'dcim' => 2,
                'clound', 'dcimcloud' => 1,
                default => 3,
            },
            'pay_type' => json_encode($payType),
            'pay_method' => $input['pay_method'] ?: 'prepayment',
            'allow_qty' => (int) !empty($input['allow_qty']),
            'auto_setup' => ($input['auto_setup'] ?? '') ?: '',
            'server_type' => ($input['server_type'] ?? '') ?: '',
            'server_group' => $input['server_group'] ?? 0,
            'recurring_cycles' => $input['recurring_cycles'] ?? 0,
            'auto_terminate_days' => (int) ($input['auto_terminate_days'] ?? 0),
            'auto_terminate_email' => (int) ($input['auto_terminate_email'] ?? 0),
            'config_options_upgrade' => (int) !empty($input['config_options_upgrade']),
            'upgrade_email' => (int) ($input['upgrade_email'] ?? 0),
            'retired' => (int) !empty($input['retired']),
            'is_featured' => (int) !empty($input['is_featured']),
            'hidden' => (int) !empty($input['hidden']),
            'cancel_control' => is_profession() ? (int) !empty($input['cancel_control']) : 1,
            'affiliate_pay_type' => ($input['affiliate_pay_type'] ?? 'default') ?: 'default',
            'affiliate_pay_amount' => ($input['affiliate_pay_amount'] ?? 0) ?: 0.0,
            'affiliateonetime' => (int) !empty($input['affiliateonetime']),
            'update_time' => time(),
            'host' => json_encode(self::host($input)),
            'password' => json_encode(self::password($input)),
            'is_domain' => (int) ($input['is_domain'] ?? 0),
        ];
        for ($option = 1; $option <= 24; $option++) {
            $key = 'config_option'.$option;
            $fields[$key] = $input['packageconfigoption'][$option] ?? $product[$key] ?? '';
        }
        if ($input['type'] === 'dcim') {
            $fields['config_option1'] = $fields['config_option1'] ?: 'rent';
        }

        return [
            'fields' => $fields,
            'description' => self::description($input, $product, $fields, $payType),
            'auto_create_config_options' => $autoConfiguration,
        ];
    }

    private static function configurationMode(array $input, array $product, bool $checkLocalServer): int
    {
        if (!$checkLocalServer || $product['auto_create_config_options'] != 0 || empty($input['server_group'])) {
            return 0;
        }

        $type = $input['type'];
        $server = Db::name('server_groups')->where('id', $input['server_group']);
        if (in_array($type, ['dcim', 'dcimcloud'], true)) {
            $matchingServer = $server->where('system_type', $type)->find();
            if (!$matchingServer) {
                throw new ProductEditException('产品类型和服务器不一致', 406);
            }

            return $matchingServer['system_type'] === $type ? 1 : 0;
        }

        return $type === 'cloud' && $server->value('type') === 'nokvm' ? 2 : 0;
    }

    private static function payType(array $input): array
    {
        if (!getEdition() && ($input['pay_ontrial_num_rule'] ?? 0) >= 1) {
            throw new ProductEditException('试用数量计算规则专业版可用，免费版不可修改', 400);
        }
        if (!getEdition() && ($input['clientscount_rule'] ?? 0) >= 1) {
            throw new ProductEditException('商品数量计算规则专业版可用，免费版不可修改', 400);
        }

        return [
            'pay_type' => $input['pay_type'],
            'pay_hour_cycle' => $input['pay_hour_cycle'] ?? 720,
            'pay_day_cycle' => $input['pay_day_cycle'] ?? 30,
            'pay_ontrial_status' => (int) !empty($input['pay_ontrial_status']),
            'pay_ontrial_cycle' => $input['pay_ontrial_cycle'] ?? 0,
            'pay_ontrial_num' => $input['pay_ontrial_num'] ?? 1,
            'pay_ontrial_condition' => $input['pay_ontrial_condition'] ?? [],
            'pay_ontrial_cycle_type' => ($input['pay_ontrial_cycle_type'] ?? 'day') ?: 'day',
            'pay_ontrial_num_rule' => $input['pay_ontrial_num_rule'] ?? 0,
            'clientscount_rule' => $input['clientscount_rule'] ?? 0,
        ];
    }

    private static function host(array $input): array
    {
        if (!empty($input['host_show'])
            && empty($input['host_rule_upper']) && empty($input['host_rule_lower']) && empty($input['host_rule_num'])) {
            throw new ProductEditException('主机名规则数字、大小写字母至少选择一样', 406);
        }

        return [
            'show' => $input['host_show'] ?? 0,
            'modify' => $input['host_modify'] ?? 0,
            'prefix' => $input['host_prefix'] ?? 'cloud',
            'rule' => [
                'upper' => $input['host_rule_upper'] ?? 0,
                'lower' => $input['host_rule_lower'] ?? 0,
                'num' => $input['host_rule_num'] ?? 0,
                'len_num' => $input['host_rule_len_num'] ?? 12,
            ],
        ];
    }

    private static function password(array $input): array
    {
        $special = $input['password_rule_special'] ?? 0;
        if ($special == 1 && $input['type'] === 'dcim') {
            throw new ProductEditException('魔方DCIM密码不能包含特殊字符！', 406);
        }

        return [
            'show' => $input['password_show'] ?? 0,
            'modify' => $input['password_modify'] ?? 0,
            'rule' => [
                'len_num' => $input['password_rule_len_num'] ?? 12,
                'upper' => $input['password_rule_upper'] ?? 1,
                'lower' => $input['password_rule_lower'] ?? 1,
                'num' => $input['password_rule_num'] ?? 1,
                'special' => $special,
            ],
        ];
    }

    private static function description(array $input, array $old, array $fields, array $payType): string
    {
        $description = self::fieldChanges($input, $old, $fields, [
            'type' => '产品类型', 'gid' => '产品组名', 'name' => '产品名', 'description' => '产品描述',
            'welcome_email' => '产品开通邮箱', 'clientscount' => '单个客户购买此产品的数量',
            'product_shopping_url' => '快速订购连接', 'product_group_url' => '产品组连接',
        ]);
        foreach (['is_truename' => '产品实名认证', 'is_bind_phone' => '产品绑定手机'] as $key => $label) {
            if (!empty($fields[$key]) && $fields[$key] != $old[$key]) {
                $description .= self::toggle($label, $fields[$key] != 0, '关闭', '开启');
            }
        }
        if ($fields['stock_control'] != $old['stock_control']) {
            $description .= self::toggle('库存控制', $fields['stock_control'] === 1, '禁用', '启用');
        }
        if ($fields['qty'] != $old['qty']) {
            $description .= self::change('库存', $old['qty'], $input['qty'] ?? 0);
        }
        if ($fields['pay_method'] != $old['pay_method']) {
            $description .= self::toggle('付款方式', $fields['pay_method'] === 'prepayment', '后付费', '预付费');
        }
        if ($fields['allow_qty'] && $fields['allow_qty'] != $old['allow_qty']) {
            $description .= self::toggle('允许购买多个', $input['allow_qty'] == 1, '关闭', '开启');
        }
        if ($fields['pay_type'] && $fields['pay_type'] != $old['pay_type']) {
            $description .= self::payTypeChanges($old['pay_type'], $payType);
        }
        $description .= self::fieldChanges($input, $old, $fields, ['auto_setup' => '购买后动作设置', 'server_type' => '服务器模块类型']);
        if (!empty($fields['server_group']) && $fields['server_group'] != $old['server_group']) {
            $oldServer = Db::name('server_groups')->where('id', (int) $old['server_group'])->value('name') ?? $old['server_group'];
            $newServer = Db::name('server_groups')->where('id', (int) $fields['server_group'])->value('name') ?? $fields['server_group'];
            $description .= self::change('服务器组', $oldServer, $newServer);
        }
        $description .= self::fieldChanges($input, $old, $fields, [
            'recurring_cycles' => '循环周期', 'auto_terminate_days' => '自动删除/固定周期', 'auto_terminate_email' => '自动终止邮件ID',
        ]);
        if ($fields['config_options_upgrade'] && $fields['config_options_upgrade'] != $old['config_options_upgrade']) {
            $description .= self::change('升级可配置选项', '关闭', '开启');
        }
        $description .= self::fieldChanges($input, $old, $fields, ['upgrade_email' => '升级邮件']);
        foreach ([
            'retired' => ['商品', '上架', '下架'],
            'is_featured' => ['商品特性', '不添加', '添加'],
            'hidden' => ['商品', '显示', '隐藏'],
        ] as $key => [$label, $before, $after]) {
            if ($fields[$key] && $fields[$key] != $old[$key]) {
                $description .= self::change($label, $before, $after);
            }
        }
        if ($fields['cancel_control'] && $fields['cancel_control'] != $old['cancel_control'] && is_profession()) {
            $description .= self::change('商品取消停用', '显示', '隐藏');
        }

        return $description.self::fieldChanges($input, $old, $fields, [
            'affiliate_pay_type' => '自定义佣金设置', 'affiliate_pay_amount' => '金额百分比', 'affiliateonetime' => '一次性支付',
        ]);
    }

    private static function fieldChanges(array $input, array $old, array $fields, array $labels): string
    {
        $description = '';
        foreach ($labels as $key => $label) {
            if (!empty($fields[$key]) && $fields[$key] != $old[$key]) {
                $after = $input[$key] ?? match ($key) {
                    'product_shopping_url', 'product_group_url' => '',
                    'affiliate_pay_type' => 'default',
                    default => $fields[$key],
                };
                $description .= self::change($label, $old[$key], $after);
            }
        }

        return $description;
    }

    private static function payTypeChanges(mixed $stored, array $current): string
    {
        $decoded = json_decode((string) $stored, true);
        $previous = (is_array($decoded) ? $decoded : []) + [
            'pay_type' => 'free', 'pay_ontrial_status' => 0, 'pay_hour_cycle' => 720,
            'pay_day_cycle' => 30, 'pay_ontrial_cycle' => 0, 'pay_ontrial_condition' => [],
        ];
        $previous['pay_ontrial_condition'] = array_filter((array) $previous['pay_ontrial_condition'], 'is_string');
        $description = '';
        if ($previous['pay_type'] != $current['pay_type']) {
            $labels = config('pay_type');
            $description .= self::change('付款类型', $labels[$previous['pay_type']] ?? $previous['pay_type'], $labels[$current['pay_type']]);
        }
        if ($previous['pay_ontrial_status'] != $current['pay_ontrial_status']) {
            $description .= self::toggle('试用', $current['pay_ontrial_status'] === 1, '关闭', '开启');
        }
        foreach (['pay_hour_cycle' => '收费周期小时', 'pay_day_cycle' => '收费周期天', 'pay_ontrial_cycle' => '试用的时间'] as $key => $label) {
            if ($previous[$key] != $current[$key]) {
                $description .= self::change($label, $previous[$key], $current[$key]);
            }
        }
        if ($previous['pay_ontrial_condition'] != $current['pay_ontrial_condition']) {
            $labels = config('pay_ontrial_condition_cn_new');
            $before = implode(',', array_intersect_key($labels, array_flip($previous['pay_ontrial_condition'])));
            $after = implode(',', array_intersect_key($labels, array_flip($current['pay_ontrial_condition'])));
            $description .= self::change('试用条件', $before, $after);
        }

        return $description;
    }

    private static function toggle(string $label, bool $enabled, string $disabledText, string $enabledText): string
    {
        return $enabled
            ? self::change($label, $disabledText, $enabledText)
            : self::change($label, $enabledText, $disabledText);
    }

    private static function change(string $label, mixed $before, mixed $after): string
    {
        return "{$label}由“{$before}”改为“{$after}”，";
    }
}
