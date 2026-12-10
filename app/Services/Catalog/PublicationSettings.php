<?php

namespace App\Services\Catalog;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

final class PublicationSettings
{
    public const FIELDS = ['publish_mode', 'seo_title', 'seo_description', 'seo_keywords',
        'product_title_template', 'product_description_template', 'content_markdown'];
    public const TEMPLATE_FIELDS = ['product_title_template', 'product_description_template'];
    public const PLACEHOLDERS = ['product_name', 'group_name', 'site_name', 'group_description'];
    public const UPGRADE_MESSAGE = '商品内容发布数据表尚未升级，请先执行数据库升级脚本';

    public function defaults(string $type): array
    {
        $this->assertType($type);
        return ['publish_mode' => $type === 'group' ? 'off' : 'inherit']
            + array_fill_keys(array_diff(self::FIELDS, ['publish_mode']), '');
    }

    public function read(string $type, int $id): array
    {
        $defaults = $this->defaults($type);
        if ($id <= 0 || !CatalogPublicationSchema::available()) {
            return $defaults;
        }
        $row = DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', $type)
            ->where('subject_id', $id)->first(self::FIELDS);
        return $row ? array_replace($defaults, (array) $row) : $defaults;
    }

    public function save(string $type, int $id, array $input): void
    {
        $defaults = $this->defaults($type);
        if ($input === []) {
            return;
        }
        if ($id <= 0) {
            throw new InvalidArgumentException('A publication requires an existing subject ID.');
        }
        $changes = $this->validate($type, $input);
        if (($changes['publish_mode'] ?? null) === '') {
            $changes['publish_mode'] = $defaults['publish_mode'];
        }
        $key = ['subject_type' => $type, 'subject_id' => $id];
        $now = time();
        DB::table(CatalogPublicationSchema::TABLE)->insertOrIgnore($key + $defaults + ['created_at' => $now, 'updated_at' => $now]);
        DB::table(CatalogPublicationSchema::TABLE)->where($key)->update($changes + ['updated_at' => $now]);
    }

    public function validate(string $type, array $input): array
    {
        $validator = Validator::make(['publication' => $input], self::rules($type));
        if ($validator->fails()) {
            throw new HttpResponseException(response()->json(['status' => 406, 'msg' => $validator->errors()->first()]));
        }
        return $validator->validated()['publication'];
    }

    public static function requestData(array $data): array
    {
        if (array_key_exists('publication', $data) && !is_array($data['publication'])) {
            throw new HttpResponseException(response()->json(['status' => 406, 'msg' => '内容发布配置必须为对象']));
        }
        return $data;
    }

    public static function rules(string $type): array
    {
        self::assertType($type);
        $rules = ['publication' => ['sometimes', 'array:'.implode(',', self::FIELDS), static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_array($value) && $value !== [] && !CatalogPublicationSchema::available()) {
                $fail(self::UPGRADE_MESSAGE);
            }
        }]];
        foreach (self::FIELDS as $field) {
            $rules['publication.'.$field] = ['sometimes', 'string', 'max:'.(in_array($field, ['seo_title', 'product_title_template'], true) ? 255 : 16000)];
        }
        $rules['publication.publish_mode'][] = 'in:'.($type === 'group' ? 'on,off' : 'inherit,off');
        foreach (self::TEMPLATE_FIELDS as $field) {
            $rules['publication.'.$field][] = static function (string $attribute, mixed $value, Closure $fail): void {
                if (!is_string($value)) {
                    return;
                }
                if (self::isTemplateHelpText($value)) {
                    $fail('请填写商品模板');
                    return;
                }
                preg_match_all('/\{([^{}]+)\}/u', $value, $matches);
                foreach ($matches[1] as $placeholder) {
                    if (!in_array($placeholder, self::PLACEHOLDERS, true)) {
                        $fail('模板仅支持 {product_name}、{group_name}、{site_name}、{group_description}');
                        return;
                    }
                }
                $literal = preg_replace('/\{(?:'.implode('|', self::PLACEHOLDERS).')\}/u', '', $value);
                if (str_contains($literal, '{') || str_contains($literal, '}')) {
                    $fail('模板占位符格式错误');
                }
            };
        }
        return $rules;
    }

    public static function isTemplateHelpText(?string $template): bool
    {
        return preg_match('/^\s*支持变量\s*[:：]\s*\{(?:'.implode('|', self::PLACEHOLDERS).')\}/u', $template ?? '') === 1;
    }

    private static function assertType(string $type): void
    {
        if (!in_array($type, ['group', 'product'], true)) {
            throw new InvalidArgumentException('Unknown publication subject type.');
        }
    }
}
