<?php

namespace Tests\Feature;

use App\Services\Logic\AdminProductWriter;
use Illuminate\Support\Facades\DB;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminProductWriterBoundaryTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->seedEditProduct();
        $this->asProductEditor();
    }

    public function test_copy_failure_rolls_back_the_product_configuration_prices_and_download_links(): void
    {
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Source group', 'global' => 0]);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 11]);
        DB::table('product_config_options')->insert(['id' => 21, 'gid' => 11, 'option_name' => 'Region', 'option_type' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 31, 'config_id' => 21, 'option_name' => 'Primary']);
        DB::table('pricing')->insert(['type' => 'product', 'currency' => 1, 'relid' => 4, 'monthly' => 12.50]);
        DB::table('product_downloads')->insert(['product_id' => 4, 'download_id' => 8]);
        $before = $this->snapshot();
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_copied_download BEFORE INSERT ON product_downloads
            WHEN NEW.product_id <> 4
            BEGIN SELECT RAISE(ABORT, 'Synthetic product download failure'); END
            SQL);

        $result = app(AdminProductWriter::class)->duplicate(4, 'Must roll back', 'Copied %s as %s');

        $this->assertSame(406, $result['status']);
        $this->assertStringContainsString('Synthetic product download failure', $result['msg']);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_download_association_reuses_validated_body_and_preserves_other_products_links(): void
    {
        $this->seedEditProduct(5);
        DB::table('downloads')->insert(['id' => 8, 'title' => 'Fixture file', 'location' => 'fixture.zip']);
        DB::table('product_downloads')->insert(['product_id' => 5, 'download_id' => 8]);

        foreach ([1, 2] as $attempt) {
            $this->postJson('/admin/product_manage_downloads?id=5', ['id' => 4, 'adddl' => 8])
                ->assertOk()->assertJsonPath('status', 200);
        }
        $this->assertSame(1, DB::table('product_downloads')->where('product_id', 4)->where('download_id', 8)->count());
        $this->postJson('/admin/product_manage_downloads', ['id' => 4, 'remdl' => 8])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('product_downloads', ['product_id' => 4, 'download_id' => 8]);
        $this->assertDatabaseHas('product_downloads', ['product_id' => 5, 'download_id' => 8]);
        $this->assertDatabaseHas('downloads', ['id' => 8, 'location' => 'fixture.zip']);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['products', 'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links', 'pricing', 'product_downloads', 'activity_log'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        }
        return $snapshot;
    }
}
