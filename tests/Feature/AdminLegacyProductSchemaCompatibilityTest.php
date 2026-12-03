<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminLegacyProductSchemaCompatibilityTest extends TestCase
{
    use AdminProductEditFixtures;

    public function test_local_product_can_be_saved_before_the_resource_column_repair_is_applied(): void
    {
        $this->setUpAdminProductEdit();
        $this->seedEditProduct();
        Schema::table('products', static fn (Blueprint $table) => $table->dropColumn('resource_pid'));
        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload(['name' => 'Legacy local product']))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Legacy local product']);
        $this->assertSame(0, DB::transactionLevel());
    }
}
