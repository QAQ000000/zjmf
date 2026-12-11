<?php

namespace App\Services\Content;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminArticleEditor
{
    private const SEO_LABELS = ['seo_title' => 'SEO 标题', 'seo_description' => 'SEO 描述', 'keywords' => 'SEO 关键词'];

    public function __construct(private readonly ArticleWriter $articles) {}

    public function save(array $input, int $adminId, string $uploadPath, array $language): array
    {
        $id = (int) ($input['id'] ?? 0);
        if ($id > 0 && !DB::table('news_menu')->where('id', $id)->exists()) {
            return ['status' => 406, 'msg' => lang('NEW_NOT_EXIST')];
        }
        if (empty($input['parent_id'])) {
            return ['status' => 406, 'msg' => lang('NEW_TYPE_NOT_EXIST')];
        }
        $seo = [];
        foreach (self::SEO_LABELS as $field => $label) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 255) {
                return ['status' => 406, 'msg' => $label.'必须为 255 字符以内的文本'];
            }
            $seo[$field] = trim($value);
        }
        if (array_intersect(ArticleSeoSchema::FIELDS, array_keys($seo))) {
            foreach (array_diff(ArticleSeoSchema::FIELDS, Schema::getColumnListing('news_menu')) as $field) {
                if (($seo[$field] ?? '') !== '') {
                    return ['status' => 406, 'msg' => '请先完成文章 SEO 数据库升级'];
                }
                unset($seo[$field]);
            }
        }
        if ($id === 0) {
            $seo += ['keywords' => ''];
        }
        if (!empty($input['head_img'])) {
            $upload = new \app\common\logic\Upload();
            $result = $upload->moveTo($input['head_img'], $uploadPath);
            if (isset($result['error'])) {
                return ['status' => 400, 'msg' => lang('IMAGE_UPLOAD_FAILED')];
            }
        }
        $metadata = ['parent_id' => $input['parent_id'], 'admin_id' => $adminId, 'title' => $input['title'],
            'label' => $input['label'] ?? '', 'description' => $input['description'] ?? '',
            'read' => $input['read'] ?? 0, 'head_img' => $input['head_img'] ?? '', 'hidden' => $input['hidden'] ?? 0,
            'sort' => $input['sort'] ?? 0, 'push_time' => $input['push_time'] ?? time()] + $seo;
        $html = (string) ($input['content'] ?? '');
        try {
            return DB::transaction(function () use ($id, $metadata, $html, $language): array {
                if ($id > 0) {
                    $old = DB::table('news_menu')->where('id', $id)->lockForUpdate()->first();
                    if ($old === null) {
                        return ['status' => 406, 'msg' => lang('NEW_NOT_EXIST')];
                    }
                    $this->articles->save($id, $metadata + ['update_time' => time()], $html);
                    active_log(sprintf($language['News_admin_postEditContent'], $id, self::changes($old, $metadata)));
                } else {
                    $created = $this->articles->save(null, $metadata + ['create_time' => time()], $html);
                    active_log(sprintf($language['News_admin_postaddContent'], $created, $metadata['title']));
                }

                return ['status' => 200, 'msg' => lang('ADD SUCCESS')];
            });
        } catch (\Exception) {
            return ['status' => 406, 'msg' => lang('ADD FAIL')];
        }
    }

    private static function changes(object $before, array $after): string
    {
        $description = '';
        if ($after['title'] != $before->title) {
            $description .= '标题由“'.$before->title.'“改为”'.$after['title'].'”，';
        }
        if ($after['parent_id'] != $before->parent_id) {
            $description .= '分类由“'.$before->parent_id.'“改为”'.$after['parent_id'].'”，';
        }
        if ($after['hidden'] != $before->hidden) {
            $description .= $after['hidden'] == 1 ? '由“显示”改为“隐藏”，' : '由“隐藏”改为“显示”，';
        }
        foreach (self::SEO_LABELS as $field => $label) {
            if (isset($after[$field]) && $after[$field] !== ($before->{$field} ?? '')) {
                $description .= '修改了'.$label.'，';
            }
        }

        return $description ?: '什么都没有修改';
    }
}
