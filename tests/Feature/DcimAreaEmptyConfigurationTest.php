<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimAreaEmptyConfigurationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['servers', 'dcim_servers']);
    }

    public static function emptyOrInvalidAreas(): array
    {
        return [[''], ['null'], ['{'], ['"scalar"'], ['[null,3]']];
    }

    #[DataProvider('emptyOrInvalidAreas')]
    public function test_public_area_options_tolerate_missing_or_invalid_configuration(string $area): void
    {
        DB::table('dcim_servers')->insert(['serverid' => 1, 'area' => $area]);

        $this->assertSame([], get_all_dcim_area());
    }

    public function test_public_area_options_keep_valid_labels_and_deduplicate_them(): void
    {
        foreach ([1, 2] as $id) {
            DB::table('dcim_servers')->insert([
                'serverid' => $id, 'area' => '[{"id":7,"area":"east","name":"East label"}]',
            ]);
        }

        $this->assertSame([['code' => 'east', 'name' => 'East label']], get_all_dcim_area());
    }

    #[DataProvider('emptyOrInvalidAreas')]
    public function test_area_sync_can_replace_invalid_local_configuration_with_remote_rows(string $area): void
    {
        $this->syncFixture($area);

        (new Cron())->updateDcimArea();

        $rows = json_decode(DB::table('dcim_servers')->where('serverid', 1)->value('area'), true);
        $this->assertSame([
            ['id' => 7, 'area' => 'east', 'name' => ''], ['id' => 8, 'area' => 'west', 'name' => ''],
        ], $rows);
    }

    public function test_area_sync_keeps_existing_labels_and_defaults_new_area_labels(): void
    {
        $this->syncFixture('[{"id":7,"area":"east","name":"Saved label"}]');

        (new Cron())->updateDcimArea();

        $rows = json_decode(DB::table('dcim_servers')->where('serverid', 1)->value('area'), true);
        $this->assertSame('Saved label', $rows[0]['name']);
        $this->assertSame('', $rows[1]['name']);
    }

    private function syncFixture(string $area): void
    {
        DB::table('servers')->insert([
            'id' => 1, 'server_type' => 'dcim', 'hostname' => 'fixture.invalid', 'secure' => 1,
            'username' => 'fixture', 'password' => aesPasswordEncode('fixture-secret'),
        ]);
        DB::table('dcim_servers')->insert(['serverid' => 1, 'area' => $area]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('batchPost')->once()->withArgs(
            static fn ($requests, $timeout): bool => count($requests) === 1 && $timeout === 15
                && $requests[1]['url'] === 'https://fixture.invalid/index.php?m=api&a=getArea'
        )->andReturn([1 => [
            'http_code' => 200, 'status' => 200,
            'data' => [['id' => 7, 'area' => 'east'], ['id' => 8, 'area' => 'west']],
        ]]);
    }
}
