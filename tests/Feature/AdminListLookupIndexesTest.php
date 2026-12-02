<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class AdminListLookupIndexesTest extends TestCase
{
    public function test_index_migration_is_idempotent_and_preserves_equivalent_existing_indexes(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('sale_products', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('pid');
            $table->unsignedInteger('gid');
            $table->index(['gid', 'pid'], 'legacy_group_product');
        });
        Schema::create('product_config_links', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('pid');
            $table->unsignedInteger('gid');
            $table->index(['pid', 'gid', 'id'], 'existing_product_lookup');
        });
        Schema::create('host', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('nextduedate');
        });
        $migration = require database_path('migrations/2026_12_02_000002_add_admin_list_lookup_indexes.php');

        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasIndex('sale_products', 'idx_sale_products_pid_gid'));
        $this->assertTrue(Schema::hasIndex('sale_products', 'legacy_group_product'));
        $this->assertTrue(Schema::hasIndex('host', 'idx_host_nextduedate_id'));
        $this->assertFalse(Schema::hasIndex('product_config_links', 'idx_product_config_links_pid_gid'));

        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasIndex('sale_products', 'idx_sale_products_pid_gid'));
        $this->assertFalse(Schema::hasIndex('host', 'idx_host_nextduedate_id'));
        $this->assertTrue(Schema::hasIndex('sale_products', 'legacy_group_product'));
        $this->assertTrue(Schema::hasIndex('product_config_links', 'existing_product_lookup'));
    }

    public function test_migration_respects_partial_installations_and_conflicting_index_names(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('sale_products', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('pid');
            $table->unsignedInteger('gid');
            $table->index(['gid', 'pid'], 'idx_sale_products_pid_gid');
        });
        $migration = require database_path('migrations/2026_12_02_000002_add_admin_list_lookup_indexes.php');
        $migration->up();
        $migration->down();
        $this->assertTrue(Schema::hasIndex('sale_products', ['gid', 'pid']));
        $this->assertFalse(Schema::hasIndex('sale_products', ['pid', 'gid']));
    }
}
