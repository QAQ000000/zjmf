<?php

namespace Tests\Feature;

use App\Services\Content\ArticleWriter;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ArticleDiscoveryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'news_type', 'news_menu', 'news']);
        DB::table('configuration')->insert([
            ['setting' => 'domain', 'value' => 'https://docs.example.test'],
            ['setting' => 'company_name', 'value' => 'Docs'],
            ['setting' => 'themes_templates', 'value' => 'zjmf'],
            ['setting' => 'is_themes', 'value' => '1'],
        ]);
        DB::table('news_type')->insert([
            ['id' => 1, 'parent_id' => 0, 'title' => 'News', 'hidden' => 0],
            ['id' => 2, 'parent_id' => 0, 'title' => 'Help', 'hidden' => 0],
            ['id' => 11, 'parent_id' => 1, 'title' => 'Announcements', 'hidden' => 0],
            ['id' => 12, 'parent_id' => 2, 'title' => 'Guides', 'hidden' => 0],
            ['id' => 13, 'parent_id' => 1, 'title' => 'Private category', 'hidden' => 1],
        ]);
    }

    public function test_discovery_uses_available_canonical_pages_and_excludes_hidden_articles_and_categories(): void
    {
        $this->article(21, 11, 'News [edition]');
        $this->article(22, 12, 'Help guide');
        $this->article(23, 11, 'Draft', '1');
        $this->article(24, 13, 'Private category article');

        $this->get('/sitemap.xml')->assertOk()->assertSee('/catalog/sitemap/news-1.xml')->assertSee('/catalog/sitemap/help-1.xml');
        $this->get('/catalog/sitemap/news-1.xml')->assertOk()->assertSee('https://docs.example.test/newsview?id=21')
            ->assertDontSee('newsview?id=23')->assertDontSee('newsview?id=24')->assertDontSee('knowledgebaseview?id=22');
        $this->get('/catalog/sitemap/help-1.xml')->assertOk()->assertSee('https://docs.example.test/knowledgebaseview?id=22');
        $this->get('/catalog/sitemap/news-2.xml')->assertNotFound();

        $this->get('/llms.txt')->assertOk()->assertSee('[文章 Markdown 文档](https://docs.example.test/articles/index.md)', false);
        $this->get('/articles/index.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('[News \[edition\]](https://docs.example.test/newscontent/21.md)', false)
            ->assertSee('https://docs.example.test/helpcontent/22.md')
            ->assertDontSee('/newscontent/23.md')->assertDontSee('/newscontent/24.md');

        DB::table('news_type')->where('id', 1)->update(['hidden' => 1]);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/catalog/sitemap/news-1.xml');
        $this->get('/catalog/sitemap/news-1.xml')->assertNotFound();
        $this->get('/articles/index.md')->assertOk()->assertDontSee('/newscontent/21.md');
    }

    public function test_article_document_index_has_bounded_pages_and_is_omitted_when_empty(): void
    {
        $catalog = $this->get('/catalog/index.md')->assertOk()->getContent();
        $this->get('/llms.txt')->assertOk()->assertContent($catalog);
        $this->get('/articles/index.md')->assertNotFound();
        for ($id = 1; $id <= 51; $id++) {
            $this->article($id, 11, 'Article '.$id);
        }

        $this->get('/articles/index.md')->assertOk()->assertSee('/newscontent/51.md')->assertDontSee('/newscontent/1.md')
            ->assertSee('[下一页](https://docs.example.test/articles/index.md?page=2)', false);
        $this->get('/articles/index.md?page=2')->assertOk()->assertSee('/newscontent/1.md')->assertDontSee('/newscontent/2.md')
            ->assertSee('[上一页](https://docs.example.test/articles/index.md)', false);
        $this->get('/articles/index.md?page=3')->assertNotFound();
        $this->get('/articles/index.md?page[]=2')->assertNotFound();
    }

    public function test_discovery_uses_clientarea_canonical_when_the_website_is_disabled(): void
    {
        $this->enableClientArea();
        $this->article(21, 11, 'News');
        $this->article(22, 12, 'Help');

        $this->get('/catalog/sitemap/news-1.xml')->assertOk()->assertSee('https://docs.example.test/newsview?id=21')
            ->assertDontSee('/newscontent/21.html');
        $this->get('/catalog/sitemap/help-1.xml')->assertOk()->assertSee('https://docs.example.test/knowledgebaseview?id=22')
            ->assertDontSee('/helpcontent/22.html');
        $this->get('/llms.txt')->assertOk()->assertSee('/articles/index.md');
        $this->get('/articles/index.md')->assertOk()->assertSee('/newscontent/21.md')->assertSee('/helpcontent/22.md');
        foreach (['newsview?id=21' => 'newscontent/21.md', 'knowledgebaseview?id=22' => 'helpcontent/22.md'] as $html => $markdown) {
            $canonical = 'https://docs.example.test/'.$html;
            $this->get('/'.$html)->assertOk()->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
                ->assertSee('<link rel="alternate" type="text/markdown" href="https://docs.example.test/'.$markdown.'">', false);
            $this->get('/'.$markdown)->assertOk()->assertHeader('Link', '<'.$canonical.'>; rel="canonical"');
        }
    }

    public function test_maintenance_mode_suspends_article_discovery_and_documents(): void
    {
        $this->article(21, 11, 'News');
        DB::table('configuration')->insert(['setting' => 'main_tenance_mode', 'value' => '1']);

        foreach (['/sitemap.xml', '/catalog/sitemap/news-1.xml', '/llms.txt', '/articles/index.md', '/newscontent/21.md'] as $path) {
            $this->get($path)->assertServiceUnavailable();
        }
    }

    public function test_legacy_documents_render_safe_body_and_plain_metadata_without_rewriting_storage(): void
    {
        $this->enableClientArea();
        $document = '<!DOCTYPE html><html><head><title>Old wrapper</title></head><body>'
            .'<p onclick="badClick()">选购指南</p><p><strong>精品区</strong></p>'
            .'<script>badScript()</script><a href="javascript:badLink()">链接</a></body></html>';
        $stored = ArticleWriter::encodeBody(ArticleWriter::encodeBody($document));
        $body = ArticleWriter::decodeBody($stored);
        $this->assertStringContainsString('<p>选购指南</p>', $body);
        $this->assertStringNotContainsString('bad', $body);
        $this->assertSame($body, ArticleWriter::decodeBody(ArticleWriter::encodeBody($body)));

        foreach ([[21, 11, 'newsview', 'newscontent'], [22, 12, 'knowledgebaseview', 'helpcontent']] as [$id, $category, $page, $path]) {
            $this->article($id, $category, 'Guide');
            DB::table('news')->insert(['relid' => $id, 'content' => $stored]);
            $this->get("/$page?id=$id")->assertOk()->assertSee('<p>选购指南</p>', false)
                ->assertSee('<meta name="description" content="选购指南 精品区 链接"', false)
                ->assertDontSee('Old wrapper')->assertDontSee('badClick')->assertDontSee('badScript');
            $this->get("/$path/$id.md")->assertOk()->assertSee('**精品区**', false)
                ->assertDontSee('&lt;', false)->assertDontSee('Old wrapper')->assertDontSee('badLink');
            $this->assertSame($stored, DB::table('news')->where('relid', $id)->value('content'));
        }
    }

    public function test_current_article_html_and_literal_code_are_decoded_only_once(): void
    {
        foreach (['<pre><code>&lt;p&gt;示例&lt;/p&gt;</code></pre>', '&lt;p&gt;原样显示&lt;/p&gt;',
            '<p>A &amp; B</p>', '&lt;!DOCTYPE html&gt; 示例', ''] as $value) {
            $this->assertSame($value, ArticleWriter::decodeBody(ArticleWriter::encodeBody($value)));
        }
        $this->assertSame('', ArticleWriter::decodeBody(null));
    }

    private function enableClientArea(): void
    {
        $this->createProductEditTables(['system_message', 'clients', 'currencies', 'customfields', 'customfieldsvalues',
            'menu_active', 'menus', 'nav', 'friendly_links', 'user', 'products', 'product_groups', 'product_first_groups']);
        DB::table('configuration')->insert([
            ['setting' => 'clientarea_default_themes', 'value' => 'QRuser'],
            ['setting' => 'beta_version', 'value' => 'fixture'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('configuration')->where('setting', 'is_themes')->update(['value' => '0']);
    }

    private function article(int $id, int $category, string $title, string $hidden = '0'): void
    {
        DB::table('news_menu')->insert(['id' => $id, 'parent_id' => $category, 'title' => $title, 'hidden' => $hidden]);
    }
}
