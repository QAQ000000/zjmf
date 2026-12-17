<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Logic\Menu;
use App\Services\System\ClientNavigationData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientNavigationMetadataTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'nav', 'menus', 'menu_active', 'invoices']);
    }

    public function test_upgrade_converts_system_pages_and_copied_labels_without_changing_custom_navigation(): void
    {
        foreach ([
            ['id' => 731, 'name' => '信用额', 'url' => 'credit', 'lang' => '{"english":"Credit","french":"Archives"}'],
            ['id' => 908, 'name' => 'My statements', 'url' => '/creditlimit', 'lang' => '{"english":"My statements"}'],
            ['id' => 1895, 'name' => 'Custom credit page', 'url' => 'credit', 'nav_type' => 3],
            ['id' => 1903, 'name' => 'Website credit page', 'url' => 'credit', 'menu_type' => 2],
            ['id' => 1899, 'name' => 'Similar path', 'url' => 'credit/custom'],
        ] as $row) {
            DB::table('nav')->insert($row + ['menu_type' => 1, 'nav_type' => 0, 'plugin' => '', 'menuid' => 1]);
        }
        $tree = [
            ['id' => 731, 'name' => '信用额', 'lang' => '{"english":"Credit"}', 'muti' => 1, 'son' => [
                ['id' => 908, 'name' => 'My custom history', 'lang' => ['english' => 'My private history'], 'muti' => 1],
            ]],
            ['id' => 1895, 'name' => 'Custom credit page', 'url' => 'credit'],
        ];
        DB::table('menus')->insert(['id' => 55, 'name' => 'Custom', 'nav_list' => json_encode($tree)]);
        $before = DB::table('nav')->orderBy('id')->get()->keyBy('id');
        $migration = new ClientNavigationData();
        $migration->ensure();
        $migration->verify();
        $this->assertDatabaseHas('nav', ['id' => 731, 'availability' => 'credit-history', 'name' => '历史信用账单']);
        $this->assertDatabaseHas('nav', ['id' => 908, 'availability' => 'credit-history', 'name' => 'My statements']);
        $languages = json_decode(DB::table('nav')->where('id', 731)->value('lang'), true);
        foreach (['english' => 'Credit history', 'US' => 'Credit history', 'en-us' => 'Credit history',
            'chinese' => '历史信用账单', 'CN' => '历史信用账单', 'zh-cn' => '历史信用账单',
            'chinese_tw' => '歷史信用帳單', 'HK' => '歷史信用帳單', 'zh-hk' => '歷史信用帳單', 'french' => 'Archives'] as $locale => $label) {
            $this->assertSame($label, $languages[$locale]);
        }
        foreach ([1895, 1899, 1903] as $id) {
            $row = (array) DB::table('nav')->where('id', $id)->first();
            $this->assertSame('', $row['availability']);
            unset($row['availability']);
            $this->assertSame((array) $before[$id], $row);
        }
        $converted = json_decode(DB::table('menus')->where('id', 55)->value('nav_list'), true);
        $this->assertSame('历史信用账单', $converted[0]['name']);
        $this->assertSame('Credit history', json_decode($converted[0]['lang'], true)['english']);
        $this->assertSame('My custom history', $converted[0]['son'][0]['name']);
        $this->assertSame(['english' => 'My private history'], $converted[0]['son'][0]['lang']);
        $this->assertSame(['english' => 'My statements'], json_decode(DB::table('nav')->where('id', 908)->value('lang'), true));
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 55]);
        DB::table('invoices')->insert(['uid' => 7, 'type' => 'credit_limit', 'status' => 'Unpaid']);
        $request = LegacyRequest::create('/clientarea');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $this->assertSame('My custom history', (new Menu())->getNavs(language: 'chinese')[0]['child'][0]['name']);
        $this->assertSame('My private history', (new Menu())->getNavs(language: 'english')[0]['child'][0]['name']);
        $this->assertSame($tree[1], $converted[1]);
        DB::table('nav')->where('id', 908)->update(['availability' => 'custom-capability', 'lang' => '{"english":"Renamed"}']);
        $snapshot = [DB::table('nav')->orderBy('id')->get()->toArray(), DB::table('menus')->get()->toArray()];
        $migration->ensure();
        $this->assertEquals($snapshot, [DB::table('nav')->orderBy('id')->get()->toArray(), DB::table('menus')->get()->toArray()]);
    }

    public function test_visibility_follows_metadata_after_route_change_and_never_accepts_input_uid(): void
    {

        Schema::table('nav', static fn (Blueprint $table) => $table->string('availability')->default(''));
        DB::table('nav')->insert([
            ['id' => 73, 'pid' => 0, 'name' => 'Archive', 'url' => 'renamed-history', 'availability' => 'credit-history', 'nav_type' => 0, 'menuid' => 1],
            ['id' => 74, 'name' => 'Archive detail', 'url' => 'history-detail', 'pid' => 73, 'availability' => '', 'nav_type' => 0, 'menuid' => 1],
            ['id' => 1903, 'pid' => 0, 'name' => 'Custom', 'url' => 'credit', 'availability' => '', 'nav_type' => 0, 'menuid' => 1],
            ['id' => 88, 'pid' => 0, 'name' => 'Unknown capability', 'url' => 'unknown', 'availability' => 'unregistered', 'nav_type' => 0, 'menuid' => 1],
        ]);
        DB::table('menus')->insert(['id' => 1, 'name' => 'Client', 'nav_list' => json_encode([
            ['id' => 73, 'pid' => 0, 'name' => 'Archive', 'son' => [['id' => 74, 'name' => 'Archive detail']]],
            ['id' => 1903, 'pid' => 0, 'name' => 'Custom'],
            ['id' => 88, 'pid' => 0, 'name' => 'Unknown capability'],
        ])]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('invoices')->insert(['uid' => 7, 'type' => 'credit_limit', 'status' => 'Unpaid']);
        $request = LegacyRequest::create('/clientarea?uid=7');
        $this->app->instance('request', $request);
        $menu = new Menu();
        $this->assertSame(['Custom'], array_column($menu->getNavs(), 'name'));
        $this->assertSame(['Custom'], array_column($menu->getNav(1), 'name'));
        $request->attributes->set('uid', 7);
        $this->assertSame(['Archive', 'Custom'], array_column($menu->getNavs(), 'name'));
        $this->assertSame(['Archive', 'Custom'], array_column($menu->getNav(1), 'name'));
        $request->attributes->set('uid', 8);
        $this->assertSame(['Custom'], array_column($menu->getNavs(), 'name'));
    }

    public function test_credit_pages_are_recognised_through_their_normalised_path(): void
    {
        foreach ([
            ['id' => 501, 'name' => 'Credit with query', 'url' => 'credit?from=menu'],
            ['id' => 502, 'name' => 'Trailing slash', 'url' => '/creditlimit/'],
            ['id' => 503, 'name' => 'Nested is not the same page', 'url' => 'credit/detail'],
            ['id' => 504, 'name' => 'External is not internal', 'url' => 'https://example.test/credit'],
        ] as $row) {
            DB::table('nav')->insert($row + ['menu_type' => 1, 'nav_type' => 0, 'plugin' => '', 'menuid' => 1]);
        }

        $migration = new ClientNavigationData();
        $migration->ensure();
        $migration->verify();

        // The path is normalised before comparison, so a query string or a trailing
        // slash still identifies the credit page; a deeper route and an external URL do not.
        $this->assertDatabaseHas('nav', ['id' => 501, 'availability' => 'credit-history']);
        $this->assertDatabaseHas('nav', ['id' => 502, 'availability' => 'credit-history']);
        foreach ([503, 504] as $id) {
            $this->assertDatabaseHas('nav', ['id' => $id, 'availability' => '']);
        }
    }
}
