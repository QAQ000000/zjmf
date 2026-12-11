<?php

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Illuminate\Support\Facades\DB;

// Only loaded by the CLI harness after it has checked ownership of its scratch database.
return static function (array $input): array {
    if (!str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('Catalog E2E requires an isolated test database.');
    }
    if ($input['step'] === 'seed') {
        $fixture = (require __DIR__.'/sweep.php')(['step' => 'seed']);
        if (!CatalogPublicationSchema::available()) {
            throw new RuntimeException('The real installation must include the catalog publication upgrade.');
        }
        $settings = ['domain' => $input['domain'], 'company_name' => 'Catalog E2E Site'];
        if (isset($input['website_theme'])) {
            $settings['themes_templates'] = $input['website_theme'];
            $settings['is_themes'] = '1';
        }
        foreach ($settings as $setting => $value) {
            DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
        }
        DB::table('product_first_groups')->insertOrIgnore(['id' => 9000, 'name' => 'Catalog E2E First', 'hidden' => 0]);
        DB::table('product_groups')->where('id', 900)->update([
            'gid' => 9000, 'name' => 'Catalog E2E Group', 'headline' => 'Catalog E2E heading',
            'tagline' => 'Catalog E2E baseline description', 'type' => 1, 'hidden' => 0,
        ]);
        DB::table('products')->where('id', 9001)->update([
            'name' => 'Catalog E2E Monthly', 'description' => '<p>Catalog E2E original business description.</p>',
            'affiliate_pay_type' => 'default', 'affiliate_pay_amount' => 0, 'hidden' => 0, 'retired' => 0,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_hour_cycle' => 720, 'pay_day_cycle' => 30,
                'pay_ontrial_status' => 0, 'pay_ontrial_condition' => [], 'pay_ontrial_cycle_type' => 'day']),
        ]);
        // Match the real product editor: unavailable cycles use -1, never schema-default zero prices.
        $prices = [];
        foreach (config('price_type') as $cycle => [$price, $setup]) {
            $prices[$price] = $cycle === 'monthly' ? '12.34' : '-1.00';
            $prices[$setup] = '0.00';
        }
        DB::table('pricing')->where('type', 'product')->where('relid', 9001)->where('currency', 1)->update($prices);
        DB::table('nav')->insert([
            'id' => 99600, 'name' => 'Catalog E2E Products', 'nav_type' => 2, 'relid' => '9001', 'menuid' => 1,
            'pid' => 2, 'order' => 1, 'url' => 'clientarea?action=products', 'lang' => '{}',
        ]);
        $menuId = (int) DB::table('menu_active')->where('type', 'client')->value('menuid');
        if (!$menuId) {
            throw new RuntimeException('The installed client navigation must have an active menu.');
        }
        $navigation = json_decode((string) DB::table('menus')->where('id', $menuId)->value('nav_list'), true) ?: [];
        $navigation[] = ['id' => 99600, 'name' => 'Catalog E2E Products', 'nav_type' => 2,
            'relid' => '9001', 'pid' => 0, 'order' => count($navigation), 'url' => 'service?groupid=99600'];
        DB::table('menus')->where('id', $menuId)->update(['nav_list' => json_encode($navigation)]);
        DB::table(CatalogPublicationSchema::TABLE)->whereIn('subject_id', [900, 9001])->delete();
        return $fixture + ['first_group_id' => 9000, 'group_name' => 'Catalog E2E Group',
            'product_name' => 'Catalog E2E Monthly', 'site_name' => 'Catalog E2E Site', 'price' => '12.34'];
    }
    if ($input['step'] === 'set-price') {
        DB::table('pricing')->where('type', 'product')->where('relid', 9001)->where('currency', 1)->update(['monthly' => '23.45']);
        return ['price' => '23.45'];
    }
    if (in_array($input['step'], ['hide-product', 'show-product', 'hide-group'], true)) {
        $group = $input['step'] === 'hide-group';
        DB::table($group ? 'product_groups' : 'products')->where('id', $group ? 900 : 9001)
            ->update(['hidden' => $input['step'] === 'show-product' ? 0 : 1]);
        return ['hidden' => $input['step'] !== 'show-product'];
    }
    if ($input['step'] === 'batch-seed') {
        $settings = app(PublicationSettings::class);
        $settings->save('group', 900, ['publish_mode' => 'off']);
        $settings->save('product', 9001, ['publish_mode' => 'off']);
        DB::table('products')->where('id', 9002)->update(['name' => 'Catalog E2E Inherited Sibling']);
        DB::table('products')->where('id', 9003)->update(['name' => 'Catalog E2E Closed Sibling']);
        DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', 'product')->where('subject_id', 9002)->delete();
        $settings->save('product', 9003, ['publish_mode' => 'off', 'content_markdown' => 'Closed sibling supplement']);
        $group = (array) DB::table('product_groups')->where('id', 900)->first();
        DB::table('product_groups')->insert(array_replace($group, ['id' => 901, 'name' => 'Catalog E2E Unselected Group']));
        $product = (array) DB::table('products')->where('id', 9001)->first();
        DB::table('products')->insert(array_replace($product, ['id' => 9011, 'gid' => 901, 'name' => 'Catalog E2E Unselected Product']));
        $pricing = (array) DB::table('pricing')->where('type', 'product')->where('relid', 9001)->where('currency', 1)->first();
        unset($pricing['id']);
        DB::table('pricing')->insert(array_replace($pricing, ['relid' => 9011]));
        $settings->save('group', 901, ['publish_mode' => 'off', 'seo_title' => 'Keep unselected group title',
            'content_markdown' => 'Unselected group supplement']);
        return ['inherited_product_id' => 9002, 'inherited_product_name' => 'Catalog E2E Inherited Sibling',
            'closed_product_id' => 9003, 'closed_product_name' => 'Catalog E2E Closed Sibling',
            'unselected_group_id' => 901, 'unselected_product_id' => 9011];
    }
    if ($input['step'] === 'batch-snapshot') {
        return [
            'publications' => DB::table(CatalogPublicationSchema::TABLE)->where(function ($query): void {
                $query->where('subject_type', 'group')->whereIn('subject_id', [900, 901]);
            })->orWhere(function ($query): void {
                $query->where('subject_type', 'product')->whereIn('subject_id', [9001, 9002, 9003, 9011]);
            })->orderBy('subject_type')->orderBy('subject_id')->get(),
            'groups' => DB::table('product_groups')->whereIn('id', [900, 901])->orderBy('id')->get(),
            'products' => DB::table('products')->whereIn('id', [9001, 9002, 9003, 9011])->orderBy('id')->get(),
            'pricing' => DB::table('pricing')->where('type', 'product')->whereIn('relid', [9001, 9002, 9003, 9011])
                ->orderBy('id')->get(),
        ];
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown catalog scenario step.');
    }
    return ['publications' => DB::table(CatalogPublicationSchema::TABLE)->where(function ($query): void {
            $query->where('subject_type', 'group')->where('subject_id', 900);
        })->orWhere(function ($query): void {
            $query->where('subject_type', 'product')->where('subject_id', 9001);
        })->orderBy('subject_type')->get(),
        'group' => DB::table('product_groups')->where('id', 900)->first(),
        'product' => DB::table('products')->where('id', 9001)->first(),
        'monthly_price' => DB::table('pricing')->where('type', 'product')->where('relid', 9001)->where('currency', 1)->value('monthly'),
        'pricing' => DB::table('pricing')->where('type', 'product')->where('relid', 9001)->where('currency', 1)->first()];
};
