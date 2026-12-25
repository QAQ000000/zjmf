<?php

namespace App\Services\Content;

use App\Services\Catalog\PublicCatalogue;
use App\Services\Catalog\PublicSite;
use Illuminate\Support\Facades\Schema;

final class ArticleDiscovery
{
    private const SECTIONS = ['news' => 1, 'help' => 2];
    private const PAGE_SIZE = 50;

    public function __construct(private readonly PublicSite $site) {}

    public function homepageHelp(): array
    {
        $pattern = $this->sections()['help'] ?? null;
        if ($pattern === null) {
            return [];
        }

        return PublicArticles::query(self::SECTIONS['help'])->where('m.title', '<>', '')
            ->orderByDesc('m.push_time')->orderByDesc('m.id')->limit(4)->get(['m.id', 'm.title'])
            ->map(static fn ($article) => [
                'url' => sprintf($pattern, $article->id),
                'title' => html_entity_decode($article->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ])->all();
    }

    public function sitemapCounts(): array
    {
        $counts = [];
        foreach (array_keys($this->sections()) as $type) {
            $counts[$type] = PublicArticles::query(self::SECTIONS[$type])->count();
        }
        return $counts;
    }

    public function sitemap(string $type, int $page): array
    {
        $pattern = $this->sections()[$type] ?? null;
        if ($pattern === null) {
            return [];
        }

        return PublicArticles::query(self::SECTIONS[$type])->orderBy('m.id')->forPage($page, PublicCatalogue::SITEMAP_SIZE)
            ->get(['m.id', 'm.create_time', 'm.update_time', 'm.push_time'])
            ->map(fn ($article) => [
                'url' => $this->site->url(sprintf($pattern, $article->id)),
                'updated_at' => max((int) $article->create_time, (int) $article->update_time, (int) $article->push_time),
            ])->all();
    }

    public function llmsLink(): string
    {
        $sections = $this->sections();
        if ($sections === [] || !PublicArticles::query($this->singleSection($sections))->exists()) {
            return '';
        }

        return "\n## 新闻与帮助中心\n\n- [文章 Markdown 文档](".$this->indexUrl().")\n";
    }

    public function markdown(int $page): ?string
    {
        $sections = $this->sections();
        if ($sections === []) {
            return null;
        }

        $articles = PublicArticles::query($this->singleSection($sections))->join('news_type as c', 'c.id', '=', 'm.parent_id')
            ->orderByDesc('m.id')->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE + 1)
            ->get(['m.id', 'm.title', 'c.id as category_id', 'c.parent_id as parent_category_id']);
        if ($articles->isEmpty()) {
            return null;
        }

        $lines = ['# 新闻与帮助中心', ''];
        foreach ($articles->take(self::PAGE_SIZE) as $article) {
            $section = (int) ($article->parent_category_id ?: $article->category_id);
            $url = $this->site->url(ArticleDocuments::documentPath($section, $article->id));
            $title = preg_replace('/\s+/u', ' ', mb_scrub(html_entity_decode($article->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8'));
            $lines[] = '- ['.addcslashes(trim($title), '\\`*_[]<>').']('.$url.')';
        }
        if ($page > 1) {
            array_push($lines, '', '[上一页]('.$this->indexUrl($page - 1).')');
        }
        if ($articles->count() > self::PAGE_SIZE) {
            array_push($lines, '', '[下一页]('.$this->indexUrl($page + 1).')');
        }

        return implode("\n", $lines)."\n";
    }

    private function sections(): array
    {
        $sections = array_filter(array_map(ArticleDocuments::canonicalPattern(...), self::SECTIONS));

        return $sections && Schema::hasTable('news_menu') && Schema::hasTable('news_type') && Schema::hasTable('news') ? $sections : [];
    }

    private function singleSection(array $sections): ?int
    {
        return count($sections) === 1 ? self::SECTIONS[array_key_first($sections)] : null;
    }

    private function indexUrl(int $page = 1): string
    {
        return $this->site->url('/articles/index.md'.($page > 1 ? '?page='.$page : ''));
    }
}
