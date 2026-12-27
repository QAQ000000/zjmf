<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminProductPayTypeCompatibilityTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->withoutExceptionHandling();
        $this->asProductEditor();
    }

    public static function legacyConfigurations(): iterable
    {
        foreach (['', '{broken', 'null', '"legacy"', '12', 'true', '[]', '{}'] as $configuration) {
            yield 'legacy '.var_export($configuration, true) => [$configuration, 0, 0];
        }
        yield 'both rules omitted' => ['{"pay_type":"recurring","pay_monthly_cycle":1}', 0, 0];
        yield 'only trial rule omitted' => ['{"pay_type":"free","clientscount_rule":2}', 0, 2];
        yield 'only client rule omitted' => ['{"pay_type":"free","pay_ontrial_num_rule":2}', 2, 0];
        yield 'existing nonzero rules preserved' => ['{"pay_type":"onetime","pay_ontrial_num_rule":"2","clientscount_rule":"1"}', '2', '1'];
    }

    #[DataProvider('legacyConfigurations')]
    public function test_edit_page_preserves_stored_configuration_and_defaults_missing_rules(string $raw, int|string $trial, int|string $clients): void
    {
        $this->seedEditProduct(overrides: ['pay_type' => $raw]);

        $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.pay_type.pay_ontrial_num_rule', $trial)
            ->assertJsonPath('data.product.pay_type.clientscount_rule', $clients);

        $this->assertSame($raw, DB::table('products')->where('id', 4)->value('pay_type'));
    }

    public function test_created_product_can_be_opened_for_its_first_edit_without_saving_again(): void
    {
        $this->createProductEditTables(['product_first_groups']);
        $origin = 'https://shop.example.test:18090';
        $created = $this->postJson($origin.'/admin/create_product', [
            'type' => 'other', 'gid' => 2, 'ptype' => 5, 'productname' => 'New product',
        ])->assertOk()->assertJsonPath('status', 200);
        $id = $created->json('id');
        $this->assertDatabaseHas('products', [
            'id' => $id, 'product_shopping_url' => $origin.'/cart?action=configureproduct&pid='.$id,
            'product_group_url' => $origin.'/cart?gid=2&fid=1',
        ]);
        $payType = json_decode(DB::table('products')->where('id', $id)->value('pay_type'), true);
        $this->assertSame(0, $payType['pay_ontrial_num_rule']);
        $this->assertSame(0, $payType['clientscount_rule']);
        $this->assertSame(1, $payType['pay_ontrial_num']);

        $this->getJson('/admin/edit_product_page/'.$id)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.pay_type.pay_type', 'free')
            ->assertJsonPath('data.product.pay_type.pay_ontrial_num_rule', 0)
            ->assertJsonPath('data.product.pay_type.clientscount_rule', 0);
    }
}
