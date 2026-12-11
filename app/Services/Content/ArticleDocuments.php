<?php

namespace App\Services\Content;

use App\Services\Catalog\PublicContent;
use App\Services\Catalog\PublicSite;
use App\Services\Theme\ThemeOutput;
use App\Services\Theme\ThemeSelection;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;

final class ArticleDocuments
{
    public static function canonicalPattern(int $section): ?string
    {
        $news = $section === 1;
        if (configuration('is_themes')) {
            $web = ThemeSelection::resolve('web', configuration('themes_templates'));
            foreach ($news ? ['newscontent', 'newsarticle'] : ['helpcontent', 'helparticle'] as $template) {
                if (ThemeSelection::templateTheme('web', $web, $template) !== null) {
                    return '/'.$template.'/%d.html';
                }
            }
        }

        $client = ThemeSelection::resolve('clientarea', configuration('clientarea_default_themes'));
        $template = $news ? 'newsview' : 'knowledgebaseview';

        return ThemeSelection::templateTheme('clientarea', $client, $template) === null
            ? null : '/'.$template.'?id=%d';
    }

    public static function canonicalPath(int $section, int $id): ?string
    {
        $pattern = self::canonicalPattern($section);

        return $pattern === null ? null : sprintf($pattern, $id);
    }

    public static function documentPath(int $section, int $id): string
    {
        return sprintf('/%scontent/%d.md', $section === 1 ? 'news' : 'help', $id);
    }

    public static function metadata(array $article, int $section): array
    {
        $base = PublicSite::baseUrl(configuration('domain'));
        $id = (int) ($article['id'] ?? 0);
        $path = $id > 0 && $base !== null ? self::canonicalPath($section, $id) : null;

        return [
            'title' => self::text($article['seo_title'] ?? '') ?: ($article['title'] ?? ''),
            'description' => self::description($article) ?: mb_substr(self::text($article['content'] ?? ''), 0, 180),
            'keywords' => self::text($article['keywords'] ?? ''),
            'canonical' => $path === null ? null : $base.$path,
            'documentUrl' => $path === null ? null : $base.self::documentPath($section, $id),
        ];
    }

    public static function markdown(array $article, string $canonical): string
    {
        $html = '<h1>'.self::escape($article['title']).'</h1>';
        $description = self::description($article);
        if ($description !== '') {
            $html .= '<p>'.self::escape($description).'</p>';
        }
        $seoTitle = self::text($article['seo_title'] ?? '');
        $metadata = [
            'SEO 标题' => $seoTitle !== self::text($article['title']) ? $seoTitle : '',
            '关键词' => self::text($article['keywords'] ?? ''),
            '标签' => self::text($article['label'] ?? ''),
        ];
        foreach ($metadata as $label => $value) {
            if ($value !== '') {
                $html .= '<p>'.$label.'：'.self::escape($value).'</p>';
            }
        }
        $html .= ThemeOutput::html($article['content'] ?? '');
        $html .= '<p>来源：<a href="'.self::escape($canonical).'">'.self::escape($canonical).'</a></p>';

        $converter = new HtmlConverter(['header_style' => 'atx', 'strip_tags' => true]);
        $converter->getEnvironment()->addConverter(new TableConverter());

        return $converter->convert($html)."\n";
    }

    private static function description(array $article): string
    {
        return self::text($article['seo_description'] ?? '')
            ?: self::text($article['description'] ?? '');
    }

    private static function text(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', PublicContent::plain($value)) ?? '');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
