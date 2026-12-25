<?php

namespace App\Http\Requests\Admin;

use App\Services\Logic\AdminProductCatalog;
use App\Support\AdminRequestInput;
use Illuminate\Support\Facades\Validator as Validation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ProductEditRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        $data = \App\Services\Catalog\PublicationSettings::requestData(AdminRequestInput::all($this));
        if (empty($data['pay_type'])) {
            $this->validationResponse(406, lang('THERE_MUST_BE_A_VALID_PERIOD'));
        }
        if (str_starts_with(strtolower($this->header('Content-Type', '')), 'application/x-www-form-urlencoded')) {
            $data += ['upgradepackages' => [], 'configoptionlinks' => []];
        }
        if (empty($data['password_show'])) {
            unset($data['password_rule_len_num']);
        }
        if (empty($data['host_show'])) {
            unset($data['host_rule_len_num']);
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'regex:/^\d+$/'],
            'type' => ['required'],
            'gid' => ['required', 'regex:/^\d+$/'],
            'name' => ['required', 'max:100'],
            'welcomeemail' => ['nullable', 'regex:/^\d+$/'],
            'hidden' => ['nullable', 'in:1,0'],
            'retired' => ['nullable', 'in:1,0'],
            'stock_control' => ['nullable', 'in:1,0'],
            'is_featured' => ['nullable', 'in:1,0'],
            'allow_qty' => ['nullable', 'in:1,0'],
            'qty' => ['nullable', 'regex:/^\d+$/'],
            'prorata_billing' => ['nullable', 'in:1,0'],
            'prorata_date' => ['nullable', 'regex:/^\d+$/', 'numeric', 'between:1,31'],
            'prorata_charge_next_month' => ['nullable', 'regex:/^\d+$/', 'numeric', 'between:1,31'],
            'pay_type' => ['required', 'in:free,onetime,recurring,day,hour'],
            'pay_hour_status' => ['nullable', 'in:1,0'],
            'pay_hour_cycle' => ['nullable', 'regex:/^\d+$/'],
            'pay_day_status' => ['nullable', 'in:1,0'],
            'pay_day_cycle' => ['nullable', 'regex:/^\d+$/'],
            'pay_ontrial_status' => ['nullable', 'in:1,0'],
            'pay_ontrial_cycle' => ['nullable', 'regex:/^\d+$/'],
            'payontrial_condition' => ['nullable', 'array'],
            'pay_method' => ['required', 'in:prepayment,postpaid'],
            'server_type' => ['nullable'],
            'packageconfigoption' => ['nullable', 'array'],
            'auto_setup' => ['nullable', 'in:on,payment,order'],
            'recurring_cycles' => ['nullable', 'regex:/^\d+$/'],
            'auto_terminate_days' => ['nullable', 'regex:/^\d+$/'],
            'auto_terminate_email' => ['nullable', 'regex:/^\d+$/'],
            'config_options_upgrade' => ['nullable', 'in:1,0'],
            'upgradeemail' => ['nullable', 'regex:/^\d+$/'],
            'configoptionlinks' => ['nullable', 'array'],
            'upgradepackages' => ['nullable', 'array'],
            'affiliateonetime' => ['nullable', 'in:1,0'],
            'host_rule_len_num' => ['nullable', 'regex:/^\d+$/', 'numeric', 'between:4,200'],
            'host_show' => ['nullable', 'in:0,1'],
            'host_modify' => ['nullable', 'in:0,1'],
            'host_prefix' => ['nullable', 'max:100', 'min:1', 'alpha_dash:ascii'],
            'host_rule_upper' => ['nullable', 'in:0,1'],
            'host_rule_lower' => ['nullable', 'in:0,1'],
            'password_rule_len_num' => ['nullable', 'regex:/^\d+$/', 'numeric', 'between:6,20'],
            'host_rule_num' => ['nullable', 'in:0,1'],
            'host_rule_len' => ['nullable', 'in:0,1'],
            'password_show' => ['nullable', 'in:0,1'],
            'password_modify' => ['nullable', 'in:0,1'],
            'password_rule_len' => ['nullable', 'in:0,1'],
            'addadminonly' => ['nullable'],
            'addcustomfielddesc' => ['nullable'],
            'addfieldname' => ['nullable'],
            'addfieldoptions' => ['nullable'],
            'addfieldtype' => ['nullable'],
            'addregexpr' => ['nullable'],
            'addrequired' => ['nullable'],
            'addshowdetail' => ['nullable'],
            'addshoworder' => ['nullable'],
            'addsortorder' => ['nullable'],
            'affiliate_bates' => ['nullable'],
            'affiliate_enabled' => ['nullable'],
            'affiliate_is_renew' => ['nullable'],
            'affiliate_is_reorder' => ['nullable'],
            'affiliate_pay_amount' => ['nullable'],
            'affiliate_pay_type' => ['nullable'],
            'affiliate_renew' => ['nullable'],
            'affiliate_renew_type' => ['nullable'],
            'affiliate_reorder' => ['nullable'],
            'affiliate_reorder_type' => ['nullable'],
            'affiliate_type' => ['nullable'],
            'afpid' => ['nullable'],
            'api_type' => ['nullable'],
            'cancel_control' => ['nullable'],
            'clientscount' => ['nullable'],
            'clientscount_rule' => ['nullable'],
            'currency' => ['nullable'],
            'customadminonly' => ['nullable'],
            'customfielddesc' => ['nullable'],
            'customfieldname' => ['nullable'],
            'customfieldoptions' => ['nullable'],
            'customfieldregexpr' => ['nullable'],
            'customfieldtype' => ['nullable'],
            'customrequired' => ['nullable'],
            'customshowdetail' => ['nullable'],
            'customshoworder' => ['nullable'],
            'customsortorder' => ['nullable'],
            'description' => ['nullable', 'string'],
            'groupid' => ['nullable'],
            'is_bind_phone' => ['nullable'],
            'is_domain' => ['nullable'],
            'is_truename' => ['nullable'],
            'password_rule_lower' => ['nullable'],
            'password_rule_num' => ['nullable'],
            'password_rule_special' => ['nullable'],
            'password_rule_upper' => ['nullable'],
            'pay_ontrial_condition' => ['nullable'],
            'pay_ontrial_cycle_type' => ['nullable'],
            'pay_ontrial_num' => ['nullable'],
            'pay_ontrial_num_rule' => ['nullable'],
            'product_group_url' => ['nullable'],
            'product_shopping_url' => ['nullable'],
            'ptype' => ['nullable'],
            'rate' => ['nullable'],
            'server_group' => ['nullable'],
            'upgrade_email' => ['nullable'],
            'upper_reaches_id' => ['nullable'],
            'upstream_pid' => ['nullable'],
            'upstream_price_type' => ['nullable'],
            'upstream_price_value' => ['nullable'],
            'welcome_email' => ['nullable'],
        ] + \App\Services\Catalog\PublicationSettings::rules('product');
    }

    protected function messageKeys(): array
    {
        return [
            'id.required' => '产品ID不能为空',
            'host_prefix.alpha_dash' => '主机名前缀只能是字母和数字，下划线_及破折号-',
            'host_prefix.min' => '主机名前缀不能小于1个字母',
            'host_prefix.max' => '主机名前缀不能大于10个字母',
            'password_rule_len_num.between' => '密码长度在6-20之间',
            'password_rule_len_num.regex' => '密码长度必须是数字',
            'host_rule_len_num.regex' => '主机名长度必须是数字',
            'host_rule_len_num.between' => '主机名长度在4-200之间',
            'id.regex' => '产品ID必须为数字',
            'type.required' => '产品类型不能为空',
            'type.in' => '产品类型错误',
            'gid.required' => '关联产品组信息不能为空',
            'gid.regex' => '产品组信息必须为数字',
            'name.required' => '产品名不能为空',
            'name.max' => '产品名最大不超过100个字符',
            'welcomeemail.regex' => '开通邮件必须为数字',
            'hidden.in' => '产品隐藏必须是0或者1',
            'retired.in' => '产品下架必须是0或者1',
            'stock_control.in' => '库存控制开关必须是0或者1',
            'is_featured.in' => '特性必须是0或者1',
            'allow_qty.in' => '允许购买多个开关必须是0或者1',
            'qty.regex' => '产品库存必须为数字',
            'prorata_billing.in' => '自定义结算日期开关必须是0或者1',
            'prorata_date.regex' => '结算日期必须为数字',
            'prorata_date.between' => '结算日期范围必须在1-31日',
            'prorata_charge_next_month.regex' => '下月结算日期必须为数字',
            'prorata_charge_next_month.between' => '下月结算日期范围必须在1-31日',
            'pay_type.in' => '付款周期错误',
            'pay_hour_status.in' => '按小时计费开关必须是0或者1',
            'pay_hour_cycle.regex' => '按小时计费周期必须为数字',
            'pay_day_status.in' => '按天计费开关必须是0或者1',
            'pay_day_cycle.regex' => '按天计费周期必须为数字',
            'pay_ontrial_status.in' => '试用开关必须是0或者1',
            'pay_ontrial_cycle.regex' => '试用小时数量必须为数字',
            'pay_ontrial_condition.array' => '试用条件必须为一维数组',
            'pay_method.required' => '付费方式为必填',
            'pay_method.in' => '付费方式只支持prepayment(预付费),postpaid(后付费)',
            'server_group.regex' => '服务器组必须为数字',
            'packageconfigoption.array' => '产品模块配置必须为数组',
            'auto_setup.in' => '模块自动化支持0,on,payment,order',
            'recurring_cycles.regex' => '循环周期限制数量必须为数量',
            'auto_terminate_days.regex' => '自动删除/固定周期必须为数字',
            'auto_terminate_email.regex' => '删除邮件模板配置必须为数字',
            'config_options_upgrade.accepted' => '可配置选项升级开关必须是yes、on或者1',
            'upgradeemail.regex' => '升级邮件模板配置必须为数字',
            'configoptionlinks.array' => '可配置选项关联数据必须为数组',
            'upgradepackages.array' => '可更改套餐数据必须为数组',
        ];
    }
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            foreach ([
                'pay_ontrial_condition' => '试用条件必须为一维数组',
                'currency' => '价格数据必须为数组',
                'configoptionlinks' => '可配置选项关联数据必须为数组',
                'upgradepackages' => '可更改套餐数据必须为数组',
                'customfieldname' => '自定义字段必须为数组',
            ] as $field => $message) {
                if (array_key_exists($field, $data) && !is_array($data[$field])) {
                    $validator->errors()->add($field, $message);
                    return;
                }
            }

            $fields = Validation::make($data, [
                'type' => [Rule::in(array_keys(config('product_type')))],
                'pay_ontrial_condition.*' => 'in:realname,wechat,phone,email',
                'welcome_email' => 'nullable|integer|min:0',
                'upgrade_email' => 'nullable|integer|min:0',
                'currency.*.*' => 'numeric',
                'configoptionlinks.*' => 'integer|min:1',
                'upgradepackages.*' => 'integer|min:1',
                'afpid' => 'nullable|integer|min:0',
                'affiliate_bates' => 'nullable|numeric',
                'affiliate_reorder' => 'nullable|numeric',
                'affiliate_renew' => 'nullable|numeric',
            ], [
                'type.in' => '产品类型错误',
                'pay_ontrial_condition.*.in' => '试用条件数据传递错误',
                'currency.*.*.numeric' => '价格必须为数字',
                'configoptionlinks.*.integer' => '关联可配置选项错误',
                'upgradepackages.*.integer' => '可升级产品选项错误',
            ]);
            if ($fields->fails()) {
                $validator->errors()->merge($fields->errors());
                return;
            }

            if (!app(AdminProductCatalog::class)->groupExists($data['gid'])) {
                $validator->errors()->add('gid', '该产品组未找到');
                return;
            }

            foreach (['hour' => '未传入按小时计费周期', 'day' => '未传入按天计费周期'] as $period => $message) {
                if (!empty($data["pay_{$period}_status"]) && empty($data["pay_{$period}_cycle"])) {
                    $validator->errors()->add("pay_{$period}_cycle", $message);
                    return;
                }
            }
            foreach ($data['currency'] ?? [] as $currency => $prices) {
                if (!ctype_digit((string) $currency) || (int) $currency <= 0) {
                    $validator->errors()->add('currency', '币种无效');
                    return;
                }
                if (!is_array($prices)) {
                    $validator->errors()->add('currency', '币种价格必须为数组');
                    return;
                }
            }
        }];
    }

}
