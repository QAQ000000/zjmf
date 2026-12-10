<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use App\Services\Database\BusinessDatabaseUpgrade;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CatalogPublicationUpgradeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        config(['database.connections.mysql.prefix' => 'shd_']);
        DB::connection()->setTablePrefix('shd_');
    }

    public function test_shared_schema_is_idempotent_and_keeps_existing_publications_with_required_indexes(): void
    {
        $schema = app(CatalogPublicationSchema::class);
        $schema->ensure();
        app(PublicationSettings::class)->save('group', 2, ['publish_mode' => 'on', 'content_markdown' => '# Original']);
        $before = DB::table(CatalogPublicationSchema::TABLE)->first();
        $schema->ensure();
        $this->assertEquals($before, DB::table(CatalogPublicationSchema::TABLE)->first());
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 1);
        $indexes = collect(Schema::getIndexes(CatalogPublicationSchema::TABLE));
        $this->assertTrue($indexes->contains(static fn ($index) => $index['unique'] && $index['columns'] === ['subject_type', 'subject_id']));
        $this->assertTrue($indexes->contains(static fn ($index) => $index['columns'] === ['subject_type', 'publish_mode', 'subject_id']));
    }

    public function test_old_completed_upgrade_does_not_skip_new_schema_and_business_data_stays_in_place(): void
    {
        $this->createProductEditTables([
            'configuration', 'clients', 'host', 'accounts', 'credit', 'invoices', 'pricing', 'customfields',
            'customfieldsvalues', 'host_config_options', 'orders', 'invoice_items', 'ticket_reply',
            'auth_rule', 'auth_access', 'role', 'role_user', 'user', 'email_templates',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Keep customer', 'credit' => '20.66']);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'total' => '12.34', 'subtotal' => '12.34', 'status' => 'Unpaid']);
        DB::table('invoice_items')->insert(['id' => 201, 'invoice_id' => 101, 'uid' => 7, 'amount' => '12.34', 'type' => 'host']);
        DB::table('auth_rule')->insert([
            ['id' => 10, 'name' => 'system', 'title' => '系统相关', 'is_display' => 1, 'pid' => 0, 'url' => null],
            ['id' => 11, 'name' => 'system-message', 'title' => '系统信息', 'is_display' => 1, 'pid' => 10, 'url' => '/system-message'],
        ]);
        Schema::create('database_upgrade_history', static function (Blueprint $table): void {
            $table->id();
            $table->string('version', 64)->index();
            $table->string('status', 16);
            $table->string('phase', 64);
            $table->text('backup_manifest');
            $table->unsignedInteger('started_at');
            $table->unsignedInteger('completed_at')->default(0);
        });
        DB::table('database_upgrade_history')->insert([
            'version' => 'database-refactor-20261206', 'status' => 'completed', 'phase' => 'completed',
            'backup_manifest' => '/old-manifest.json', 'started_at' => 1, 'completed_at' => 2,
        ]);
        $maintenance = new ArrayMaintenanceMode();
        $this->app->instance(MaintenanceMode::class, $maintenance);
        $root = sys_get_temp_dir().'/zjmf-catalog-upgrade-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($root));
        $upgrade = app(BusinessDatabaseUpgrade::class);
        $database = DB::connection()->getDatabaseName();
        $this->assertFalse($upgrade->preview()['completed']);
        $result = $upgrade->apply($root, true, '/www/server/mysql/bin/mysql', '/www/server/mysql/bin/mysqldump');
        $this->assertSame('completed', $result['status']);
        $this->assertSame(BusinessDatabaseUpgrade::VERSION, $result['version']);
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Keep customer', 'credit' => '20.66']);
        $this->assertDatabaseHas('invoices', ['id' => 101, 'uid' => 7, 'total' => '12.34', 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['id' => 201, 'invoice_id' => 101, 'uid' => 7, 'amount' => '12.34']);
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 0);
        app(IntegrationSchema::class)->verify();
        $this->assertSame('already_current', $upgrade->apply($root, true)['status']);
        $this->assertDatabaseCount('database_upgrade_history', 2);
        $this->assertCount(1, glob($root.'/database-refactor-*/manifest.json'));
        $this->assertFalse($maintenance->active());
    }
}
