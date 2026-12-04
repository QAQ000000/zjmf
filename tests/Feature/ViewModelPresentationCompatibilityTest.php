<?php

namespace Tests\Feature;

use app\home\model\ViewModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ViewModelPresentationCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tables = ['configuration', 'system_message', 'clients', 'currencies', 'products',
            'news_type', 'news_menu', 'news', 'user'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        DB::table('configuration')->insert(['setting' => 'domain', 'value' => 'https://initial.example.test']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
    }

    public function test_site_data_uses_current_model_attributes_and_preserves_the_business_upload_override(): void
    {
        DB::enableQueryLog();
        $model = new class extends ViewModel
        {
            protected function businessUpload()
            {
                return ['company_name' => 'Override company', 'override_marker' => true];
            }
        };
        $this->assertSame(['upload_url', 'domain'], array_keys($model->getAttributes()));
        $this->assertCount(1, DB::getQueryLog());
        $this->assertSame('https://initial.example.test', $model->domain);

        $model->domain = 'https://updated.example.test';
        DB::flushQueryLog();
        $setting = $model->setting();

        $this->assertSame('https://updated.example.test', $setting['web_url']);
        $this->assertSame('https://updated.example.test', $setting['system_url']);
        $this->assertStringStartsWith('https://updated.example.test/themes/', $setting['web_view']);
        $this->assertSame('Override company', $setting['company_name']);
        $this->assertTrue($setting['override_marker']);
        $this->assertSame(0, $setting['unread_num']);
        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_article_and_list_use_the_updated_cover_root_and_keep_the_existing_read_counter(): void
    {
        DB::table('news_type')->insert(['id' => 11, 'parent_id' => 1, 'title' => 'News', 'hidden' => 0]);
        DB::table('news_menu')->insert([
            'id' => 21, 'parent_id' => 11, 'title' => 'Article', 'head_img' => 'cover.png',
            'hidden' => 0, 'read' => 7,
        ]);
        DB::table('news')->insert(['relid' => 21, 'content' => '&amp;lt;p&amp;gt;Body&amp;lt;/p&amp;gt;']);
        $model = new ViewModel();
        $model->upload_url = '/custom/news/';

        $list = $model->newsList([]);
        $this->assertSame('/custom/news/cover.png', $list['list'][0]['head_img']);
        $this->assertSame(7, DB::table('news_menu')->where('id', 21)->value('read'));

        $article = $model->newsContent(['html2' => 21]);
        $this->assertSame('/custom/news/cover.png', $article['head_img']);
        $this->assertSame('<p>Body</p>', $article['content']);
        $this->assertSame(7, $article['read']);
        $this->assertSame(8, DB::table('news_menu')->where('id', 21)->value('read'));
        $this->assertArrayNotHasKey('admin_id', $article);
    }

    public function test_catalogue_keeps_the_model_currency_override(): void
    {
        $model = new class extends ViewModel
        {
            public function currencyPriority($currencyId = '', $uid = '')
            {
                return ['id' => 23, 'code' => 'USD', 'override_currency' => $currencyId];
            }
        };

        $catalogue = $model->product(['currencyid' => '9'], '');

        $this->assertSame(['id' => 23, 'code' => 'USD', 'override_currency' => 9], $catalogue['default_currency']);
        $this->assertSame([], $catalogue['products']);
    }
}
