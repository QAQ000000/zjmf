<?php

namespace Tests\Feature;

use App\Services\Client\PublicContentReadModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientPublicContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->string('domainstatus');
        });
        Schema::create('knowledge_base', function (Blueprint $table) {
            $table->increments('id');
            foreach (['title', 'article', 'public_by', 'public_time'] as $field) {
                $table->text($field)->default('');
            }
            foreach (['hidden', 'login_view', 'host_view', 'order', 'views'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('knowledge_base_cats', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->default('');
            $table->string('description')->default('');
            $table->integer('hidden')->default(0);
        });
        Schema::create('knowledge_base_links', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('category_id');
            $table->integer('article_id');
        });
        Schema::create('news_type', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id')->default(0);
            $table->string('title')->default('');
            $table->integer('sort')->default(0);
            $table->integer('hidden')->default(0);
        });
        Schema::create('news_menu', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id');
            $table->string('title');
            $table->string('description')->default('');
            $table->integer('hidden')->default(0);
            $table->integer('push_time')->default(0);
        });
        Schema::create('news', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('relid');
            $table->text('content');
        });
    }

    public function test_empty_public_knowledgebase_and_missing_article_have_valid_json(): void
    {
        $this->getJson('/v1/client/public/knowledgebase')->assertOk()->assertJsonPath('data.list', [])
            ->assertJsonPath('data.total', 0)->assertJsonPath('data.categories', []);
        $this->getJson('/v1/client/public/knowledgebase/99')->assertNotFound()->assertJsonPath('status', 404);
    }

    public function test_private_knowledgebase_visibility_is_scoped_to_actual_account_and_active_hosts(): void
    {
        DB::table('knowledge_base_cats')->insert([['id' => 1, 'name' => 'visible', 'hidden' => 0], ['id' => 2, 'name' => 'hidden', 'hidden' => 1]]);
        foreach ([1 => [], 2 => ['login_view' => 1], 3 => ['host_view' => 1], 4 => ['hidden' => 1], 5 => []] as $id => $flags) {
            DB::table('knowledge_base')->insert(['id' => $id, 'title' => 'article-'.$id, 'article' => '<p>body</p>'] + $flags);
            DB::table('knowledge_base_links')->insert(['category_id' => $id === 5 ? 2 : 1, 'article_id' => $id]);
        }
        DB::table('host')->insert([['uid' => 7, 'domainstatus' => 'Active'], ['uid' => 8, 'domainstatus' => 'Suspended']]);
        $read = app(PublicContentReadModel::class);
        $request = Request::create('/v1/client/public/knowledgebase', 'GET');
        $this->assertSame([1], array_column($read->knowledgebase($request)['list'], 'id'));
        $request->attributes->set('uid', 8);
        $this->assertEqualsCanonicalizing([1, 2], array_column($read->knowledgebase($request)['list'], 'id'));
        $this->assertNull($read->knowledgebase($request, 3));
        $request->attributes->set('uid', 7);
        $this->assertEqualsCanonicalizing([1, 2, 3], array_column($read->knowledgebase($request)['list'], 'id'));
        $this->assertSame('<p>body</p>', $read->knowledgebase($request, 3)['content']);
        $this->assertNull($read->knowledgebase($request, 4));
        $this->assertNull($read->knowledgebase($request, 5));
        $request->attributes->set('uid', 0);
        $this->assertNull($read->knowledgebase($request, 2), 'A previous account must not populate a public article cache.');

        DB::table('knowledge_base_links')->insert(['category_id' => 2, 'article_id' => 1]);
        $hiddenCategory = Request::create('/', 'GET', ['category' => 2]);
        $this->assertSame([], $read->knowledgebase($hiddenCategory)['list'], 'A visible article must not expose its association to a hidden category.');
    }

    public function test_knowledgebase_multiple_categories_do_not_duplicate_rows_or_scale_queries(): void
    {
        DB::table('knowledge_base_cats')->insert([['id' => 1, 'name' => 'one'], ['id' => 2, 'name' => 'two']]);
        foreach (range(1, 20) as $id) {
            DB::table('knowledge_base')->insert(['id' => $id, 'title' => 'article-'.$id]);
            DB::table('knowledge_base_links')->insert([['category_id' => 1, 'article_id' => $id], ['category_id' => 2, 'article_id' => $id]]);
        }
        DB::enableQueryLog();
        $data = app(PublicContentReadModel::class)->knowledgebase(Request::create('/', 'GET', ['limit' => 20]));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(20, $data['list']);
        $this->assertSame(20, $data['total']);
        $this->assertCount(3, $queries);
        $this->assertNotContains('article', array_keys($data['list'][0]), 'List payloads must not ship complete rich-text bodies.');
    }

    public function test_news_root_category_is_included_and_hidden_categories_are_excluded(): void
    {
        DB::table('news_type')->insert([['id' => 1, 'parent_id' => 0, 'hidden' => 0], ['id' => 3, 'parent_id' => 1, 'hidden' => 0], ['id' => 4, 'parent_id' => 1, 'hidden' => 1]]);
        DB::table('news_menu')->insert([
            ['id' => 1, 'parent_id' => 1, 'title' => 'root', 'hidden' => 0], ['id' => 2, 'parent_id' => 3, 'title' => 'child', 'hidden' => 0],
            ['id' => 3, 'parent_id' => 4, 'title' => 'hidden parent', 'hidden' => 0], ['id' => 4, 'parent_id' => 3, 'title' => 'hidden', 'hidden' => 1],
        ]);
        $this->getJson('/v1/client/public/news?page=1&limit=20')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson('/v1/client/public/news/3')->assertNotFound();
        $this->getJson('/v1/client/public/news?category=4')->assertOk()->assertJsonPath('data.list', []);
        $this->getJson('/v1/client/public/news?search=child')->assertOk()->assertJsonPath('data.list.0.title', 'child');
    }

    public function test_download_catalog_uses_real_schema_and_hides_storage_locations(): void
    {
        Schema::create('downloadcats', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parentid')->default(0);
            $table->string('name');
            $table->string('description')->default('');
            $table->integer('hidden')->default(0);
        });
        Schema::create('downloads', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('category');
            $table->string('title');
            $table->string('description')->default('');
            $table->integer('hidden')->default(0);
            $table->integer('clientsonly')->default(0);
            $table->integer('productdownload')->default(0);
            $table->integer('downloads')->default(0);
            $table->string('location')->default('/private/path.zip');
        });
        DB::table('downloadcats')->insert([['id' => 1, 'parentid' => 0, 'name' => 'parent'], ['id' => 2, 'parentid' => 1, 'name' => 'child']]);
        DB::table('downloads')->insert([
            ['id' => 1, 'category' => 1, 'title' => 'visible', 'hidden' => 0],
            ['id' => 2, 'category' => 2, 'title' => 'child', 'hidden' => 0],
            ['id' => 3, 'category' => 2, 'title' => 'hidden', 'hidden' => 1],
        ]);
        DB::enableQueryLog();
        $data = app(PublicContentReadModel::class)->downloads(Request::create('/', 'GET'));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame(2, $data['total']);
        $this->assertSame(2, $data['categories'][0]['file_count']);
        $this->assertSame(1, $data['categories'][1]['file_count']);
        $this->assertArrayNotHasKey('location', $data['list'][0]);
        $this->assertCount(4, $queries);
    }
}
