<?php

namespace App\Http\Controllers\Home;

use App\Services\Catalog\PublicSite;
use App\Services\Content\ArticleDocuments;
use App\Services\Content\ArticleWriter;
use App\Services\Content\PublicArticles;
use Symfony\Component\HttpFoundation\Response;

final class ArticleDocumentsController
{
    public function show(string $section, int $id): Response
    {
        abort_if((int) configuration('main_tenance_mode') === 1, 503, '站点维护中');
        $sectionId = $section === 'news' ? 1 : 2;
        $path = ArticleDocuments::canonicalPath($sectionId, $id);
        abort_if($path === null, 404);
        $article = PublicArticles::query($sectionId)->leftJoin('news as n', 'n.relid', '=', 'm.id')
            ->where('m.id', $id)->first(['m.*', 'n.content']);
        abort_if($article === null, 404);
        $article->content = ArticleWriter::decodeBody($article->content);
        $base = PublicSite::baseUrl(configuration('domain'));
        $headers = [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, follow',
        ];
        if ($base !== null) {
            $headers['Link'] = '<'.$base.$path.'>; rel="canonical"';
        }

        return response(ArticleDocuments::markdown((array) $article, $base.$path), 200, $headers);
    }
}
