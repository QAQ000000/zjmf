<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** Fixture for the public web theme: the tables a public page renders plus the site settings. */
trait WebThemeDatabase
{
    private string $workspace;

    protected function bootWebThemeDatabase(): void
    {
        RenderedViewData::observe();
        $tables = ['configuration', 'system_message', 'clients', 'currencies', 'customfields', 'customfieldsvalues',
            'menu_active', 'menus', 'nav', 'friendly_links', 'news_type', 'news_menu', 'news', 'user',
            'products', 'product_groups', 'product_first_groups', 'pricing', 'user_product_bates', 'user_products',
            'product_config_links', 'product_config_groups', 'product_config_options', 'product_config_options_sub'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        foreach (['themes_templates' => 'zjmf', 'is_themes' => '1', 'domain' => 'http://localhost',
            'company_email' => '', 'main_address' => '', 'main_phone' => '', 'company_qq' => '', 'beta_version' => 'fixture',
            'company_name' => 'Fixture Cloud', 'company_profile' => 'Fixture profile', 'cookie_clientarea_nmae' => 'web-test'] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('news_type')->insert([
            ['id' => 11, 'parent_id' => 1, 'title' => 'News category', 'hidden' => 0],
            ['id' => 12, 'parent_id' => 2, 'title' => 'Help category', 'hidden' => 0],
        ]);
        DB::table('news_menu')->insert([
            ['id' => 21, 'parent_id' => 11, 'title' => 'Fixture News', 'hidden' => 0],
            ['id' => 22, 'parent_id' => 12, 'title' => 'Fixture Help', 'hidden' => 0],
        ]);
        DB::table('news')->insert([
            ['relid' => 21, 'content' => '<p>News body</p>'],
            ['relid' => 22, 'content' => '<p>Help body</p>'],
        ]);
        $this->workspace = sys_get_temp_dir().'/zjmf-web-blade-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace);
        $this->app['view']->getFinder()->prependLocation($this->workspace.'/views');
    }

    protected function closeWebThemeDatabase(): void
    {
        File::deleteDirectory($this->workspace);
    }

    /** Write a temporary web theme view into the isolated workspace. */
    protected function writeWebView(string $relative, string $source): void
    {
        $path = $this->workspace.'/views/themes/web/'.$relative.'.blade.php';
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $source);
    }
}
