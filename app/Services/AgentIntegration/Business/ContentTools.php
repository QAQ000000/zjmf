<?php

namespace App\Services\AgentIntegration\Business;

use App\Services\Catalog\PublicContent;
use App\Services\Content\ArticleSeoSchema;
use App\Services\Content\ArticleWriter;
use App\Services\Theme\ThemeOutput;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ContentTools
{
    private const ROOTS = ['news' => 1, 'help' => 2];
    private const LIST_COLUMNS = ['m.id', 'm.parent_id', 'm.title', 'm.description', 'm.keywords',
        'm.label', 'm.hidden', 'm.push_time', 'm.create_time', 'm.update_time'];

    public function __construct(private readonly ArticleWriter $articles, private readonly PublicContent $markdown) {}

    public static function definitions(): array
    {
        $section = ['section' => ['type' => 'string', 'enum' => array_keys(self::ROOTS)]];
        $id = ToolDefinition::id();
        $category = ['category_id' => $id];
        $article = ['article_id' => $id];
        $pagination = ToolDefinition::pagination();
        $published = ['published' => ['type' => 'boolean', 'description' => 'Public when true; draft or withdrawn when false.']];
        $tag = self::string(1, 80) + ['pattern' => '^[^,，\r\n]+$'];
        $fields = $category + $published + [
            'title' => self::string(1, 30),
            'content' => self::string(0, 32000),
            'format' => ['type' => 'string', 'enum' => ['markdown', 'html'], 'default' => 'markdown'],
            'description' => self::string(0, 255),
            'keywords' => self::string(0, 255),
            'seo_title' => self::string(0, 255),
            'seo_description' => self::string(0, 255),
            'tags' => ['type' => 'array', 'maxItems' => 40, 'items' => $tag],
            'published_at' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4294967295,
                'description' => 'Unix timestamp for display and sorting. Publication takes effect immediately.'],
        ];

        return [
            'list_content_categories' => ToolDefinition::make('NewsController::getCatsPage', '新闻与帮助分类查询',
                'List editable categories in the news or help centre.', $section + $pagination, ['section']),
            'save_content_category' => ToolDefinition::make('NewsController::postEditCat', '创建或编辑新闻与帮助分类',
                'Create or patch a category in the selected centre. A new category requires a title.', $section + $category + [
                    'title' => self::string(1, 50),
                    'hidden' => ['type' => 'boolean'],
                    'alias' => self::string(0, 100) + ['pattern' => '^[A-Za-z0-9_-]*$'],
                    'sort' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647],
                ], ['section'], 'category_id', true),
            'list_articles' => ToolDefinition::make('NewsController::getList', '新闻与帮助文章查询',
                'List articles by centre, category, exact tag, title and publication status.', $section + $category + $published + $pagination + [
                    'tag' => $tag,
                    'search' => self::string(1, 255),
                ], ['section'], 'category_id'),
            'get_article' => ToolDefinition::make('NewsController::getContent', '读取新闻或帮助文章',
                'Read an article including its sanitized body in HTML format.', $section + $article, ['section', 'article_id'], 'article_id'),
            'create_article' => ToolDefinition::make('NewsController::postEditContent', '创建新闻或帮助文章',
                'Create a draft or publish it immediately by setting published=true.', $section + $fields,
                ['section', 'category_id', 'title', 'content'], 'article_id', true),
            'update_article' => ToolDefinition::make('NewsController::postEditContent', '编辑或发布新闻与帮助文章',
                'Patch an article or change its publication state. Set tags to an empty list to clear them.', $section + $article + $fields,
                ['section', 'article_id'], 'article_id', true),
        ];
    }

    public function execute(string $tool, array $inputs, array $admin): array
    {
        $root = self::ROOTS[$inputs['section']];

        return match ($tool) {
            'list_content_categories' => $this->listCategories($root, $inputs),
            'save_content_category' => $this->saveCategory($root, $inputs),
            'list_articles' => $this->listArticles($root, $inputs),
            'get_article' => $this->getArticle($root, $inputs['article_id']),
            'create_article', 'update_article' => $this->saveArticle($root, $inputs, (int) $admin['id']),
        };
    }

    private function listCategories(int $root, array $inputs): array
    {
        $query = DB::table('news_type')->where('parent_id', $root);
        [$page, $limit] = self::pagination($inputs);
        $total = $query->count();
        $items = $query->orderBy('id')->forPage($page, $limit)->get(['id', 'title', 'alias', 'hidden', 'sort'])
            ->map(static fn (object $row): array => ['category_id' => (int) $row->id, 'title' => $row->title,
                'alias' => $row->alias, 'hidden' => (bool) $row->hidden, 'sort' => (int) $row->sort])->all();

        return ['items' => $items, 'page' => $page, 'per_page' => $limit, 'total' => $total];
    }

    private function saveCategory(int $root, array $inputs): array
    {
        $id = $inputs['category_id'] ?? null;
        $fields = array_intersect_key($inputs, array_flip(['title', 'alias', 'hidden', 'sort']));
        if ($id === null && !isset($fields['title'])) {
            self::invalid('title', '新分类需要标题。');
        }
        self::validateTitle($fields);
        self::requireChanges($fields);

        // The shared roots serialize alias claims across the two MCP sections.
        if (!empty($fields['alias'])) {
            DB::table('news_type')->whereIn('id', array_values(self::ROOTS))->orderBy('id')->lockForUpdate()->get(['id']);
            $duplicates = DB::table('news_type')->where('alias', $fields['alias']);
            if ($id !== null) {
                $duplicates->where('id', '<>', $id);
            }
            if ($duplicates->lockForUpdate()->first(['id'])) {
                self::invalid('alias', '分类别名已使用。');
            }
        }
        if ($id === null) {
            if (!DB::table('news_type')->where('id', $root)->where('parent_id', 0)->exists()) {
                throw self::notFound();
            }
            $id = DB::table('news_type')->insertGetId($fields + ['parent_id' => $root, 'hidden' => 0, 'status' => 1, 'sort' => 0]);
        } else {
            $this->lockCategory($root, $id);
            DB::table('news_type')->where('id', $id)->update($fields);
        }

        return ['category_id' => $id];
    }

    private function listArticles(int $root, array $inputs): array
    {
        $query = $this->articlesIn($root);
        if (isset($inputs['category_id'])) {
            $query->where('m.parent_id', $inputs['category_id']);
        }
        if (isset($inputs['published'])) {
            $query->where('m.hidden', $inputs['published'] ? '=' : '<>', '0');
        }
        if (isset($inputs['search'])) {
            $this->contains($query, 'm.title', trim($inputs['search']));
        }

        [$page, $limit] = self::pagination($inputs);
        $columns = self::articleColumns();
        if (isset($inputs['tag'])) {
            $tag = trim($inputs['tag']);
            if ($tag === '') {
                self::invalid('tag', '标签不能为空。');
            }
            $this->contains($query, 'm.label', $tag);
            $total = 0;
            $items = [];
            $offset = ($page - 1) * $limit;
            foreach ($query->select($columns)->lazyByIdDesc(200, 'm.id', 'id') as $row) {
                if (in_array($tag, self::readTags($row->label), true) && ++$total > $offset && count($items) < $limit) {
                    $items[] = self::summary($row);
                }
            }
        } else {
            $total = $query->count();
            $items = $query->orderByDesc('m.id')->forPage($page, $limit)->get($columns)
                ->map(self::summary(...))->all();
        }

        return ['items' => $items, 'page' => $page, 'per_page' => $limit, 'total' => $total];
    }

    private function getArticle(int $root, int $id): array
    {
        $row = $this->articlesIn($root)->leftJoin('news as n', 'n.relid', '=', 'm.id')->where('m.id', $id)
            ->first([...self::articleColumns(), 'n.content']);
        if (!$row) {
            throw self::notFound();
        }

        return self::summary($row) + ['format' => 'html', 'content' => ThemeOutput::html(ArticleWriter::decodeBody($row->content))];
    }

    private function saveArticle(int $root, array $inputs, int $adminId): array
    {
        $id = $inputs['article_id'] ?? null;
        $fields = array_intersect_key($inputs, array_flip(['title', 'description', 'keywords', ...ArticleSeoSchema::FIELDS]));
        $seo = array_intersect(ArticleSeoSchema::FIELDS, array_keys($fields));
        if ($seo !== [] && !Schema::hasColumns('news_menu', $seo)) {
            self::invalid('seo', '请先完成文章 SEO 数据库升级');
        }
        self::validateTitle($fields);
        $previous = $id === null ? null : $this->articlesIn($root)->where('m.id', $id)->lockForUpdate()
            ->first(['m.parent_id', 'm.hidden', 'm.push_time']);
        if ($id !== null && $previous === null) {
            throw self::notFound();
        }
        $published = $inputs['published'] ?? ((string) ($previous->hidden ?? '') === '0');

        $category = null;
        if (isset($inputs['category_id'])) {
            $category = $this->lockCategory($root, $inputs['category_id']);
            $fields['parent_id'] = $category->id;
        }
        if ($published && (isset($inputs['published']) || $category !== null)) {
            $category ??= $this->lockCategory($root, (int) $previous->parent_id, true);
            if ($category->hidden) {
                self::invalid('category_id', '请先将文章移到可见分类。');
            }
        }
        if (isset($inputs['tags'])) {
            $fields['label'] = implode(',', self::readTags(implode(',', $inputs['tags'])));
        }
        $this->validateMetadata($fields);
        $html = $this->body($inputs);
        if (isset($inputs['published'])) {
            $fields['hidden'] = $published ? '0' : '1';
        }
        if (isset($inputs['published_at'])) {
            $fields['push_time'] = $inputs['published_at'];
        }
        if ($html !== null || $published && isset($inputs['published'])) {
            $body = $html ?? ArticleWriter::decodeBody(DB::table('news')->where('relid', $id)->value('content'));
            if ($published && trim($body) === '') {
                self::invalid('content', '请填写正文后发布。');
            }
        }
        self::requireChanges($fields, $html);
        if ($published && (int) ($previous->push_time ?? 0) === 0) {
            $fields['push_time'] ??= time();
        }
        $fields['admin_id'] = $adminId;
        $fields['update_time'] = time();
        if ($id === null) {
            $fields += ['create_time' => time(), 'hidden' => '1', 'label' => '', 'description' => '', 'keywords' => '',
                'head_img' => '', 'read' => 0, 'sort' => 0, 'push_time' => 0];
        }
        $id = $this->articles->save($id, $fields, $html);

        return ['article_id' => $id, 'published' => $published];
    }

    private function articlesIn(int $root): Builder
    {
        $childIds = DB::table('news_type')->where('parent_id', $root)->select('id');

        return DB::table('news_menu as m')->where(fn (Builder $articles) => $articles
            ->where('m.parent_id', $root)->orWhereIn('m.parent_id', $childIds));
    }

    private static function articleColumns(): array
    {
        $seo = array_intersect(ArticleSeoSchema::FIELDS, Schema::getColumnListing('news_menu'));

        return [...self::LIST_COLUMNS, ...array_map(static fn (string $field): string => 'm.'.$field, $seo)];
    }

    private function lockCategory(int $root, int $id, bool $allowRoot = false): object
    {
        $parent = $allowRoot && $id === $root ? 0 : $root;
        $row = DB::table('news_type')->where('id', $id)->where('parent_id', $parent)
            ->lockForUpdate()->first(['id', 'hidden']);
        if (!$row) {
            throw self::notFound();
        }

        return $row;
    }

    private function body(array $inputs): ?string
    {
        if (!isset($inputs['content'])) {
            if (isset($inputs['format'])) {
                self::invalid('content', '指定正文格式时需要同时提供正文。');
            }

            return null;
        }
        $html = ($inputs['format'] ?? 'markdown') === 'html'
            ? ThemeOutput::html($inputs['content']) : $this->markdown->html($inputs['content']);
        if (strlen(ArticleWriter::encodeBody($html)) > 65535) {
            self::invalid('content', '正文超出存储长度。');
        }

        return $html;
    }

    private function validateMetadata(array $fields): void
    {
        $supplementary = array_filter($fields, static fn ($value): bool => is_string($value)
            && preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) === 1);
        if ($supplementary === [] || DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        // Older news metadata columns use three-byte UTF-8 even when the body uses utf8mb4.
        $columns = DB::query()->fromRaw('information_schema.COLUMNS')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', DB::connection()->getTablePrefix().'news_menu')
            ->whereIn('COLUMN_NAME', array_keys($supplementary))->pluck('CHARACTER_SET_NAME', 'COLUMN_NAME');
        foreach (array_keys($supplementary) as $field) {
            if ($columns->get($field) !== 'utf8mb4') {
                self::invalid($field === 'label' ? 'tags' : $field, '此字段不支持四字节字符。');
            }
        }
    }

    private function contains(Builder $query, string $column, string $value): void
    {
        $identifier = DB::connection()->getQueryGrammar()->wrap($column);
        $query->whereRaw("$identifier LIKE ? ESCAPE '!'", ['%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
    }

    private static function pagination(array $inputs): array
    {
        return [$inputs['page'] ?? 1, $inputs['per_page'] ?? 20];
    }

    private static function summary(object $row): array
    {
        return ['article_id' => (int) $row->id, 'category_id' => (int) $row->parent_id, 'title' => $row->title,
            'description' => $row->description, 'keywords' => $row->keywords, 'tags' => self::readTags($row->label),
            'seo_title' => $row->seo_title ?? '', 'seo_description' => $row->seo_description ?? '',
            'published' => (string) $row->hidden === '0', 'published_at' => (int) $row->push_time,
            'created_at' => (int) $row->create_time, 'updated_at' => (int) $row->update_time];
    }

    private static function readTags(?string $labels): array
    {
        $tags = array_map('trim', preg_split('/[,，]/u', $labels ?? '') ?: []);

        return array_values(array_unique(array_filter($tags, static fn (string $tag): bool => $tag !== '')));
    }

    private static function validateTitle(array &$fields): void
    {
        if (isset($fields['title']) && ($fields['title'] = trim($fields['title'])) === '') {
            self::invalid('title', '标题不能为空。');
        }
    }

    private static function requireChanges(array $fields, ?string $html = null): void
    {
        if ($fields === [] && $html === null) {
            self::invalid('changes', '请选择要修改的字段。');
        }
    }

    private static function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function notFound(): ToolFailure
    {
        return new ToolFailure('not_found', '文章或分类不存在，或不属于所选栏目。');
    }

    private static function string(int $minimum, int $maximum): array
    {
        return ['type' => 'string', 'minLength' => $minimum, 'maxLength' => $maximum];
    }
}
