<?php

namespace Tests\Feature;

use App\Services\Logic\HostUpstreamBinding;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HostUpstreamBindingMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_28_000005_add_upstream_binding_to_host.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->setTablePrefix('tenant_');
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('productid');
            $table->integer('dcimid')->default(0);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('api_type')->default('');
            $table->string('type')->default('other');
            $table->integer('zjmf_api_id')->default(0);
            $table->integer('upstream_pid')->default(0);
            $table->integer('upstream_version')->default(0);
            $table->integer('resource_pid')->default(0);
            $table->integer('server_group')->default(0);
            $table->integer('upper_reaches_id')->default(0);
            $table->string('server_type')->default('');
            $table->string('config_option1')->default('');
        });
    }

    public function test_migration_backfills_current_binding_once_and_preserves_existing_remote_id(): void
    {
        DB::table('products')->insert([
            'id' => 51, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 7, 'upstream_pid' => 81,
            'upstream_version' => 2, 'server_group' => 7, 'type' => 'dcim', 'config_option1' => 'bms',
        ]);
        DB::table('products')->insert(['id' => 52, 'api_type' => '', 'type' => 'other']);
        DB::table('host')->insert([
            ['id' => 11, 'productid' => 51, 'dcimid' => 101],
            ['id' => 12, 'productid' => 52, 'dcimid' => 0],
            ['id' => 13, 'productid' => 999, 'dcimid' => 0],
        ]);
        $migration = require base_path(self::MIGRATION);
        $migration->up();
        $this->assertDatabaseHas('host', [
            'id' => 11, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 7, 'binding_upstream_pid' => 81,
            'binding_upstream_version' => 2, 'binding_server_group' => 7, 'binding_product_type' => 'dcim',
            'binding_config_option1' => 'bms', 'dcimid' => 101,
        ]);
        $this->assertDatabaseHas('host', ['id' => 12, 'binding_api_type' => 'normal']);
        $this->assertDatabaseHas('host', ['id' => 13, 'binding_api_type' => '']);

        DB::table('products')->where('id', 51)->update(['api_type' => 'normal', 'zjmf_api_id' => 9, 'upstream_pid' => 91]);
        $migration->up();
        $this->assertDatabaseHas('host', ['id' => 11, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 7, 'binding_upstream_pid' => 81]);
        $this->assertSame(7, HostUpstreamBinding::forHost(11)['zjmf_api_id']);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('host', 'binding_api_type'));
        $this->assertDatabaseHas('host', ['id' => 11, 'productid' => 51, 'dcimid' => 101]);
    }

    public function test_legacy_and_unbound_rows_use_products_and_pinned_zero_fields_do_not_drift(): void
    {
        DB::table('products')->insert([
            'id' => 51, 'api_type' => 'manual', 'upper_reaches_id' => 7, 'type' => 'dcim',
        ]);
        DB::table('host')->insert(['id' => 11, 'productid' => 51]);

        $this->assertSame(7, HostUpstreamBinding::forHost(11)['upper_reaches_id']);
        $this->assertSame([], HostUpstreamBinding::snapshot(HostUpstreamBinding::forHost(11)));

        (require base_path(self::MIGRATION))->up();
        DB::table('host')->insert(['id' => 12, 'productid' => 51, 'binding_api_type' => '0']);
        DB::table('products')->where('id', 51)->update(['api_type' => 'whmcs', 'zjmf_api_id' => 9, 'type' => 'other']);

        $query = ThinkDbBridge::name('host')->alias('h')->field('h.id')
            ->leftJoin('products p', 'p.id=h.productid')->order('h.id');
        $rows = HostUpstreamBinding::project($query, 'h', 'p', [
            'api_type', 'zjmf_api_id', 'product_type' => 'type',
        ])->select()->toArray();

        $this->assertSame([
            ['id' => 11, 'api_type' => 'manual', 'zjmf_api_id' => 0, 'product_type' => 'dcim'],
            ['id' => 12, 'api_type' => 'whmcs', 'zjmf_api_id' => 9, 'product_type' => 'other'],
        ], $rows);
        $this->assertSame(0, HostUpstreamBinding::forHost(11)['zjmf_api_id']);
        $this->assertSame(9, HostUpstreamBinding::forHost(12)['zjmf_api_id']);

        $owned = ThinkDbBridge::name('host')->alias('h')->leftJoin('products p', 'p.id=h.productid');
        HostUpstreamBinding::where($owned, 'h', 'p', 'api_type', ['manual', 'normal']);
        HostUpstreamBinding::where($owned, 'h', 'p', 'type', 'dcim');
        $this->assertSame([11], $owned->column('h.id'));

        $native = DB::table('host as h')->select('h.id')
            ->leftJoin('products as p', 'p.id', '=', 'h.productid')->orderBy('h.id');
        HostUpstreamBinding::project($native, 'h', 'p', ['api_type', 'zjmf_api_id', 'product_type' => 'type']);
        $this->assertSame($rows, $native->get()->map(static fn ($row): array => (array) $row)->all());

        HostUpstreamBinding::where($native, 'h', 'p', 'api_type', ['manual', 'normal']);
        HostUpstreamBinding::where($native, 'h', 'p', 'type', 'dcim');
        $this->assertSame([11], $native->get()->pluck('id')->all());
    }

    public function test_migration_supports_the_original_baseline_product_columns(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn([
            'api_type', 'zjmf_api_id', 'upstream_pid', 'upstream_version', 'resource_pid', 'upper_reaches_id',
        ]));
        DB::table('products')->insert(['id' => 51, 'server_group' => 75, 'server_type' => 'legacy-module']);
        DB::table('host')->insert(['id' => 11, 'productid' => 51]);

        (require base_path(self::MIGRATION))->up();

        $this->assertDatabaseHas('host', [
            'id' => 11, 'binding_api_type' => 'normal', 'binding_server_group' => 75,
            'binding_server_type' => 'legacy-module', 'binding_zjmf_api_id' => 0,
        ]);
    }
}
