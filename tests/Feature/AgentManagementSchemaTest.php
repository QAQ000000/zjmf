<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\ManagementSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentManagementSchemaTest extends TestCase
{
    use ProductEditDatabase;

    public function test_upgrade_preserves_legacy_articles_and_enables_transactional_writes(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('custom_');
        $this->createProductEditTables(['news', 'news_menu']);
        DB::statement('ALTER TABLE custom_news_menu CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci,
            ENGINE=MyISAM, ADD KEY parent_id_hidden(hidden,parent_id), ADD KEY push_time(push_time)');
        DB::table('news_menu')->insert(['id' => 12, 'parent_id' => 3, 'hidden' => '0', 'title' => '升级前已发布', 'label' => '保留标签']);
        DB::table('news')->insert(['relid' => 12, 'content' => '&lt;p&gt;保留正文&lt;/p&gt;']);
        $metadata = DB::table('news_menu')->first();
        $body = DB::table('news')->first();
        $indices = Schema::getIndexes('news_menu');

        $this->assertFalse(ManagementSchema::operationsAvailable());
        $this->assertFalse(ManagementSchema::articlesWritable());
        $migration = require database_path('migrations/2026_12_11_000002_add_agent_management_tools.php');
        $migration->up();
        $migration->up();

        $this->assertTrue(ManagementSchema::operationsAvailable());
        $this->assertTrue(ManagementSchema::articlesWritable());
        $this->assertEquals($metadata, DB::table('news_menu')->first());
        $this->assertEquals($body, DB::table('news')->first());
        $this->assertSame($indices, Schema::getIndexes('news_menu'));
        $this->assertTrue(Schema::hasIndex(ManagementSchema::OPERATIONS, ['credential_id', 'tool', 'key_hash'], 'unique'));

        DB::beginTransaction();
        DB::table('news_menu')->where('id', 12)->update(['hidden' => '1']);
        DB::table('news')->where('relid', 12)->update(['content' => 'rolled back']);
        DB::table(ManagementSchema::OPERATIONS)->insert(['credential_id' => 31, 'tool' => 'update_article',
            'key_hash' => str_repeat('a', 64), 'payload_hash' => str_repeat('b', 64), 'created_at' => time()]);
        DB::rollBack();
        $this->assertEquals($metadata, DB::table('news_menu')->first());
        $this->assertEquals($body, DB::table('news')->first());
        $this->assertSame(0, DB::table(ManagementSchema::OPERATIONS)->count());
    }
}
