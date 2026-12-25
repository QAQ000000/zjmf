<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Controller;
use App\Services\Catalog\PublicCatalogue;
use App\Services\Catalog\PublicContent;
use App\Services\Catalog\PublicSite;
use App\Services\Content\ArticleDiscovery;
use App\Services\Theme\ThemeOutput;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CatalogController extends Controller
{
    public function __construct(private readonly PublicCatalogue $catalogue, private readonly PublicContent $content,
        private readonly PublicSite $site, private readonly ArticleDiscovery $articles) {}

    public function index(Request $request): Response
    {
        $this->maintenance();
        $page = $this->page($request);
        $groups = $this->catalogue->groups($page);
        abort_if($page > $groups['pages'], 404);
        $url = $this->site->url('/catalog'.($page > 1 ? '?page='.$page : ''));
        return $this->html('catalog.index', ['groups' => $groups, 'title' => '商品目录 | '.$this->site->name(),
            'description' => '公开商品介绍、默认配置与游客报价。', 'keywords' => '', 'canonical' => $url,
            'documentUrl' => $this->site->url('/catalog/index.md'.($page > 1 ? '?page='.$page : '')), 'structured' => []]);
    }

    public function group(Request $request, int $id): Response
    {
        $this->maintenance();
        $page = $this->page($request);
        $group = $this->catalogue->group($id, $page);
        abort_if(!$group || $page > $group['pages'], 404);
        $url = $group['url'].($page > 1 ? '?page='.$page : '');
        if (str_ends_with($request->path(), '.md')) {
            return $this->markdown($this->content->group($group), $url);
        }
        return $this->html('catalog.group', ['group' => $group, 'title' => $group['title'], 'description' => $group['description'],
            'keywords' => $group['keywords'], 'canonical' => $url, 'documentUrl' => $group['url'].'.md'.($page > 1 ? '?page='.$page : ''),
            'body' => $this->content->html($this->content->group($group)), 'structured' => $this->content->structuredGroup($group)]);
    }

    public function product(Request $request, int $id): Response
    {
        $this->maintenance();
        $product = $this->catalogue->product($id);
        abort_if(!$product, 404);
        $markdown = $this->content->product($product);
        if (str_ends_with($request->path(), '.md')) {
            return $this->markdown($markdown, $product['url']);
        }
        return $this->html('catalog.product', ['product' => $product, 'title' => $product['title'], 'description' => $product['description'],
            'keywords' => $product['keywords'], 'canonical' => $product['url'], 'documentUrl' => $product['url'].'.md',
            'body' => $this->content->html($markdown, tables: true), 'structured' => $this->content->structuredProduct($product)]);
    }

    public function documents(Request $request): Response
    {
        $this->maintenance();
        $groups = $this->catalogue->groups($this->page($request));
        abort_if($groups['page'] > $groups['pages'], 404);
        return $this->markdown($this->content->index($groups, $this->site),
            $this->site->url('/catalog'.($groups['page'] > 1 ? '?page='.$groups['page'] : '')));
    }

    public function llms(): Response
    {
        $this->maintenance();
        $index = $this->content->index($this->catalogue->groups(1), $this->site).$this->articles->llmsLink();
        return response($index, 200, $this->headers('text/plain; charset=UTF-8'));
    }

    public function articleIndex(Request $request): Response
    {
        $this->maintenance();
        $markdown = $this->articles->markdown($this->page($request));
        abort_if($markdown === null, 404);
        return response($markdown, 200, $this->headers('text/markdown; charset=UTF-8') + ['X-Robots-Tag' => 'noindex, follow']);
    }

    public function sitemap(): Response
    {
        $this->maintenance();
        $items = [];
        foreach ($this->catalogue->sitemapCounts() + $this->articles->sitemapCounts() as $type => $count) {
            for ($page = 1; $page <= (int) ceil($count / PublicCatalogue::SITEMAP_SIZE); $page++) {
                $items[] = ['url' => $this->site->url("/catalog/sitemap/$type-$page.xml")];
            }
        }
        return response()->view('catalog.sitemap-index', compact('items'), 200, $this->headers('application/xml; charset=UTF-8'));
    }

    public function sitemapPage(string $type, int $page): Response
    {
        $this->maintenance();
        $items = match ($type) {
            'catalog' => $page === 1 ? [['url' => $this->site->url('/catalog')]] : [],
            'groups', 'products' => $this->catalogue->sitemap($type, $page),
            default => $this->articles->sitemap($type, $page),
        };
        abort_if(!$items, 404);
        return response()->view('catalog.sitemap', compact('items'), 200, $this->headers('application/xml; charset=UTF-8'));
    }

    public function robots(): Response
    {
        $admin = trim((string) config('zjmf.admin_prefix', 'admin'), '/');
        return response("User-agent: *\nDisallow: /$admin/\nAllow: /catalog\nSitemap: ".$this->site->url('/sitemap.xml')."\n",
            200, $this->headers('text/plain; charset=UTF-8'));
    }

    private function html(string $view, array $data): Response
    {
        $data['siteName'] = $this->site->name();
        $data['catalogUrl'] = $this->site->url('/catalog');
        $structured = $data['structured'];
        if ($structured) {
            unset($structured['@context']);
            $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => '商品目录', 'item' => $data['catalogUrl']]];
            if (isset($data['product'])) {
                $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $data['product']['group_name'], 'item' => $data['product']['group_url']];
            }
            $entity = $data['product'] ?? $data['group'];
            $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => $entity['name'], 'item' => $entity['url']];
            $structured = ['@context' => 'https://schema.org', '@graph' => [$structured,
                ['@type' => 'BreadcrumbList', 'itemListElement' => $crumbs]]];
        }
        $data['structuredJson'] = $structured ? ThemeOutput::json($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        return response()->view($view, $data, 200, $this->headers('text/html; charset=UTF-8'));
    }

    private function markdown(string $body, string $canonical): Response
    {
        return response($body, 200, $this->headers('text/markdown; charset=UTF-8') + [
            'Link' => '<'.$canonical.'>; rel="canonical"', 'X-Robots-Tag' => 'noindex, follow',
        ]);
    }

    private function headers(string $type): array
    {
        // Re-read business facts on each request rather than serving a stale price snapshot.
        return ['Content-Type' => $type, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
    }

    private function page(Request $request): int
    {
        $page = $request->query('page', '1');
        abort_unless(is_scalar($page) && preg_match('/^[1-9]\d{0,8}$/D', (string) $page), 404);
        return (int) $page;
    }

    private function maintenance(): void
    {
        abort_if((int) ($this->site->settings()['main_tenance_mode'] ?? 0) === 1, 503, '站点维护中');
    }
}
