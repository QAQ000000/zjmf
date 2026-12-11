<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Business\ContentTools;
use App\Services\AgentIntegration\Business\ToolFailure;
use App\Services\Content\AdminArticleEditor;
use App\Services\Content\ArticleSeoSchema;
use App\Services\Content\ArticleWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentContentToolsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::connection()->setTablePrefix('shd_');
        }
        $this->createProductEditTables(['news', 'news_menu', 'news_type']);
        Schema::table('news_type', static fn ($table) => $table->string('alias', 100)->default(''));
        DB::table('news_type')->insert([
            ['id' => 1, 'parent_id' => 0, 'title' => 'News'], ['id' => 2, 'parent_id' => 0, 'title' => 'Help'],
            ['id' => 10, 'parent_id' => 1, 'title' => 'Updates'], ['id' => 20, 'parent_id' => 2, 'title' => 'Guides'],
        ]);
    }

    public function test_category_creation_and_patch_stay_in_the_selected_centre(): void
    {
        $created = $this->callTool('save_content_category', ['section' => 'news', 'title' => 'Releases', 'alias' => 'releases']);
        $id = $created['category_id'];
        $this->assertDatabaseHas('news_type', ['id' => $id, 'parent_id' => 1, 'hidden' => 0, 'alias' => 'releases']);
        $this->callTool('save_content_category', ['section' => 'news', 'category_id' => $id, 'hidden' => true]);
        $result = $this->callTool('list_content_categories', ['section' => 'news']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(['category_id' => $id, 'title' => 'Releases', 'alias' => 'releases', 'hidden' => true, 'sort' => 0], $result['items'][1]);

        try {
            $this->callTool('save_content_category', ['section' => 'help', 'title' => 'Duplicate', 'alias' => 'releases']);
            $this->fail('Expected reserved alias to be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('alias', $error->errors());
        }
        foreach ([1, $id] as $otherCentreId) {
            $this->assertNotFound('save_content_category', ['section' => 'help', 'category_id' => $otherCentreId, 'title' => 'Cross-centre']);
        }
    }

    public function test_draft_to_published_and_withdrawn_keep_body_fields_and_legacy_labels(): void
    {
        $created = $this->callTool('create_article', ['section' => 'news', 'category_id' => 10, 'title' => 'Release guide',
            'content' => "## Update\n\n`<example>`\n\n<script>alert(1)</script>", 'tags' => ['SEO', ' GEO ', 'SEO', 'network_cdn'],
            'description' => 'Search description', 'keywords' => 'Search keywords']);
        $id = $created['article_id'];
        $this->assertFalse($created['published']);
        $this->assertDatabaseHas('news_menu', ['id' => $id, 'label' => 'SEO,GEO,network_cdn', 'hidden' => '1', 'push_time' => 0]);
        $guarded = ['section' => 'news', 'article_id' => $id];
        $article = $this->callTool('get_article', $guarded);
        $this->assertSame(['SEO', 'GEO', 'network_cdn'], $article['tags']);
        $this->assertSame('html', $article['format']);
        $this->assertStringContainsString('<h2>Update</h2>', $article['content']);
        $this->assertStringContainsString('<code>&lt;example&gt;</code>', $article['content']);
        $this->assertStringNotContainsString('<script', $article['content']);
        $this->assertNotFound('get_article', ['section' => 'help', 'article_id' => $id]);
        $this->assertNotFound('update_article', $guarded + ['category_id' => 20]);

        DB::table('news_menu')->where('id', $id)->update(['read' => 42, 'head_img' => 'keep.png']);
        $result = $this->callTool('update_article', $guarded + ['published' => true, 'published_at' => 1750000000]);
        $this->assertTrue($result['published']);
        $this->assertDatabaseHas('news_menu', ['id' => $id, 'label' => 'SEO,GEO,network_cdn', 'hidden' => '0',
            'push_time' => 1750000000, 'read' => 42, 'head_img' => 'keep.png', 'description' => 'Search description', 'keywords' => 'Search keywords']);
        $this->assertSame($article['content'], $this->callTool('get_article', $guarded)['content']);

        // Legacy records have spaces and both forms of comma. Matching is by complete label.
        DB::table('news_menu')->where('id', $id)->update(['label' => ' SEO ， GEO, network_cdn ']);
        foreach (['GEO' => 1, 'network_cdn' => 1, 'network%cdn' => 0, 'EO' => 0] as $tag => $expected) {
            $listed = $this->callTool('list_articles', ['section' => 'news', 'published' => true, 'tag' => $tag]);
            $this->assertSame($expected, $listed['total']);
        }
        $this->callTool('update_article', $guarded + ['published' => false, 'tags' => []]);
        $this->assertDatabaseHas('news_menu', ['id' => $id, 'label' => '', 'hidden' => '1', 'push_time' => 1750000000]);
    }

    public function test_html_can_publish_immediately_and_share_legacy_body_storage(): void
    {
        $item = $this->callTool('create_article', ['section' => 'help', 'category_id' => 20, 'title' => 'Install',
            'content' => '<p onclick="notAllowed()">Answer</p><img src="javascript:notAllowed()">', 'format' => 'html', 'published' => true]);
        $this->assertTrue($item['published']);
        $stored = DB::table('news')->where('relid', $item['article_id'])->value('content');
        $this->assertSame('<p>Answer</p>', ArticleWriter::decodeBody($stored));
        $this->assertGreaterThan(0, DB::table('news_menu')->where('id', $item['article_id'])->value('push_time'));

        DB::table('news_type')->where('id', 20)->update(['hidden' => 1]);
        $this->expectException(ValidationException::class);
        $this->callTool('create_article', ['section' => 'help', 'category_id' => 20, 'title' => 'Hidden category',
            'content' => 'body', 'published' => true]);
    }

    public function test_seo_metadata_is_shared_by_the_agent_and_article_editors(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::table('news_menu', static fn (Blueprint $table) => $table->string('keywords', 255)
                ->charset('utf8')->collation('utf8_general_ci')->default('')->change());
        }
        app(ArticleSeoSchema::class)->ensure();
        $this->createProductEditTables(['activity_log', 'admin_log', 'configuration', 'user']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'article-test']);
        $item = $this->callTool('create_article', ['section' => 'help', 'category_id' => 20, 'title' => 'Install',
            'content' => 'Body', 'description' => 'Article summary', 'keywords' => 'setup, install 🚀',
            'seo_title' => 'Search title', 'seo_description' => 'Search description']);
        $id = $item['article_id'];
        $request = ['section' => 'help', 'article_id' => $id];
        $article = $this->callTool('get_article', $request);
        $this->assertSame('Search title', $article['seo_title']);
        $this->assertSame('Search description', $article['seo_description']);
        $this->assertSame('setup, install 🚀', $article['keywords']);
        $this->assertSame('Article summary', $article['description']);

        $editor = app(AdminArticleEditor::class);
        $legacy = ['id' => $id, 'parent_id' => 20, 'title' => 'Legacy edit', 'description' => 'Updated summary'];
        $messages = ['News_admin_postEditContent' => 'Edit article %d: %s'];
        $this->assertSame(200, $editor->save($legacy, 77, '', $messages)['status']);
        $this->assertDatabaseHas('news_menu', ['id' => $id, 'seo_title' => 'Search title',
            'seo_description' => 'Search description', 'keywords' => 'setup, install 🚀', 'description' => 'Updated summary']);
        $this->assertSame(406, $editor->save($legacy + ['seo_title' => str_repeat('长', 256)], 77, '', $messages)['status']);
        $this->assertSame(200, $editor->save($legacy + ['seo_title' => '', 'seo_description' => ' 新摘要 ', 'keywords' => ' 部署📦 '], 77, '', $messages)['status']);

        $this->callTool('update_article', $request + ['seo_title' => '部署指南']);
        $listed = $this->callTool('list_articles', ['section' => 'help'])['items'][0];
        $this->assertSame('部署指南', $listed['seo_title']);
        $this->assertSame('新摘要', $listed['seo_description']);
        $this->assertSame('部署📦', $listed['keywords']);
        $this->assertSame(200, $editor->save($legacy + ['keywords' => ''], 77, '', $messages)['status']);
        $this->assertSame('', $this->callTool('get_article', $request)['keywords']);
    }

    private function assertNotFound(string $tool, array $inputs): void
    {
        try {
            $this->callTool($tool, $inputs);
            $this->fail('Expected an inaccessible article or category.');
        } catch (ToolFailure $error) {
            $this->assertSame('not_found', $error->errorCode);
        }
    }

    private function callTool(string $tool, array $inputs): array
    {
        return DB::transaction(fn (): array => app(ContentTools::class)->execute($tool, $inputs, ['id' => 77]));
    }
}
