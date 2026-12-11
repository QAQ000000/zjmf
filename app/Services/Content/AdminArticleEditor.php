<?php

namespace App\Services\Content;

use Illuminate\Support\Facades\DB;

final class AdminArticleEditor
{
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
        if (!empty($input['head_img'])) {
            $upload = new \app\common\logic\Upload();
            $result = $upload->moveTo($input['head_img'], $uploadPath);
            if (isset($result['error'])) {
                return ['status' => 400, 'msg' => lang('IMAGE_UPLOAD_FAILED')];
            }
        }
        $metadata = ['parent_id' => $input['parent_id'], 'admin_id' => $adminId, 'title' => $input['title'],
            'label' => $input['label'] ?? '', 'keywords' => $input['keywords'] ?? '', 'description' => $input['description'] ?? '',
            'read' => $input['read'] ?? 0, 'head_img' => $input['head_img'] ?? '', 'hidden' => $input['hidden'] ?? 0,
            'sort' => $input['sort'] ?? 0, 'push_time' => $input['push_time'] ?? time()];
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

        return $description ?: '什么都没有修改';
    }
}
