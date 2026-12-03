<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminWriteProjectionContractTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->asProductEditor();
        $this->withoutExceptionHandling();
    }

    public function test_configuration_group_writes_option_changes_and_logs_the_actual_discount_flag(): void
    {
        DB::table('product_config_groups')->insert(['id' => 31, 'name' => 'Old group', 'description' => '']);
        DB::table('product_config_options')->insert([
            ['id' => 61, 'gid' => 31, 'option_name' => 'Fixture memory', 'order' => 1, 'hidden' => 0, 'upgrade' => 0, 'is_discount' => 0],
            ['id' => 62, 'gid' => 31, 'option_name' => 'Fixture storage', 'order' => 2, 'hidden' => 0, 'upgrade' => 0, 'is_discount' => 0],
        ]);

        $this->postJson('/admin/options/edit_groups_post', [
            'gid' => 31, 'name' => 'New group', 'description' => '', 'order' => [61 => 3, 62 => 2],
            'hidden' => [61 => 1, 62 => 0], 'upgrade' => [61 => 1, 62 => 0], 'is_discount' => [61 => 0, 62 => 1],
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('product_config_groups', ['id' => 31, 'name' => 'New group']);
        $this->assertDatabaseHas('product_config_options', ['id' => 61, 'order' => 3, 'hidden' => 1, 'upgrade' => 1, 'is_discount' => 0]);
        $this->assertDatabaseHas('product_config_options', ['id' => 62, 'order' => 2, 'hidden' => 0, 'upgrade' => 0, 'is_discount' => 1]);
        $activity = DB::table('activity_log')->sole()->description;
        $this->assertStringContainsString('Fixture memory -排序 1修改为 3', $activity);
        $this->assertStringContainsString('Fixture memory由“显示”改为“隐藏”', $activity);
        $this->assertStringContainsString('Fixture memory升级由“关闭”改为“开启”', $activity);
        $this->assertStringNotContainsString('Fixture memory使用折扣', $activity);
        $this->assertStringContainsString('Fixture storage使用折扣由“关闭”改为“开启”', $activity);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_deleting_a_knowledge_category_removes_orphaned_articles_and_preserves_shared_articles(): void
    {
        $this->createProductEditTables(['knowledge_base', 'knowledge_base_cats', 'knowledge_base_links', 'knowledge_base_tags']);
        DB::table('knowledge_base_cats')->insert([
            ['id' => 21, 'name' => 'Delete this category'], ['id' => 22, 'name' => 'Keep this category'],
        ]);
        DB::table('knowledge_base')->insert([
            ['id' => 41, 'title' => 'Delete this article'], ['id' => 42, 'title' => 'Keep this article'],
        ]);
        DB::table('knowledge_base_links')->insert([
            ['id' => 51, 'category_id' => 21, 'article_id' => 41], ['id' => 52, 'category_id' => 22, 'article_id' => 42],
            ['id' => 53, 'category_id' => 21, 'article_id' => 42],
        ]);
        DB::table('knowledge_base_tags')->insert([
            ['article_id' => 41, 'tag' => 'delete'], ['article_id' => 42, 'tag' => 'keep'],
        ]);

        $this->deleteJson('/admin/knowledge_base/delete_category/21')->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseMissing('knowledge_base_cats', ['id' => 21]);
        $this->assertDatabaseMissing('knowledge_base', ['id' => 41]);
        $this->assertDatabaseMissing('knowledge_base_links', ['category_id' => 21]);
        $this->assertDatabaseMissing('knowledge_base_tags', ['article_id' => 41]);
        $this->assertDatabaseHas('knowledge_base_cats', ['id' => 22]);
        $this->assertDatabaseHas('knowledge_base', ['id' => 42]);
        $this->assertDatabaseHas('knowledge_base_links', ['id' => 52, 'category_id' => 22, 'article_id' => 42]);
        $this->assertDatabaseHas('knowledge_base_tags', ['article_id' => 42, 'tag' => 'keep']);
        $this->assertSame(0, DB::transactionLevel());
    }
}
