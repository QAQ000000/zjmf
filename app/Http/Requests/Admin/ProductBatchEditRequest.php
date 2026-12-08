<?php

namespace App\Http\Requests\Admin;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Closure;

final class ProductBatchEditRequest extends AdminFormRequest
{
    public function rules(): array
    {
        $rules = [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'changes' => ['required', 'array:allow_qty,hidden,is_truename,is_bind_phone,clientscount,clientscount_rule,cancel_control,catalog_publication', 'min:1'],
            'changes.clientscount' => ['sometimes', 'required', 'integer', 'min:0', 'max:2147483647'],
            'changes.catalog_publication' => ['sometimes', 'required', 'integer', 'in:0,1', static function (string $attribute, mixed $value, Closure $fail): void {
                if (!CatalogPublicationSchema::available()) {
                    $fail(PublicationSettings::UPGRADE_MESSAGE);
                }
            }],
        ];
        foreach (['allow_qty', 'hidden', 'is_truename', 'is_bind_phone', 'clientscount_rule', 'cancel_control'] as $field) {
            $rules['changes.'.$field] = ['sometimes', 'required', 'integer', 'in:0,1'];
        }

        return $rules;
    }

    protected function messageKeys(): array
    {
        return [
            'ids.required' => '请选择需要修改的商品',
            'ids.array' => '商品选择必须为数组',
            'ids.list' => '商品选择必须为列表',
            'ids.min' => '请选择需要修改的商品',
            'ids.*.required' => '商品ID不能为空',
            'ids.*.integer' => '商品ID必须为正整数',
            'ids.*.min' => '商品ID必须为正整数',
            'ids.*.distinct' => '商品不能重复选择',
            'changes.required' => '请至少选择一个修改项',
            'changes.array' => '批量修改项包含不支持的字段',
            'changes.min' => '请至少选择一个修改项',
            'changes.*.required' => '已选择的修改项不能为空',
            'changes.*.integer' => '修改项必须为整数',
            'changes.*.in' => '开关和数量计算规则只能为0或1',
            'changes.clientscount.min' => '单个客户最大购买数量不能小于0',
            'changes.clientscount.max' => '单个客户最大购买数量超出范围',
        ];
    }
}
