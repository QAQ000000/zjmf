<?php

namespace Tests\Feature;

use App\Services\Logic\Upgrade;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpgradeConfigurationChangeTextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('host_config_options', function (Blueprint $table) {
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('option_name');
            $table->integer('option_type');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('option_name');
        });
    }

    #[DataProvider('configurationChanges')]
    public function test_configuration_log_keeps_legacy_labels_and_values(
        int $type, int $quantity, int $newValue, string $name,
        string $oldLabel, string $newLabel, string $expected
    ): void {
        DB::table('product_config_options')->insert([
            'id' => 11, 'option_type' => $type, 'option_name' => $name,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 101, 'option_name' => $oldLabel],
            ['id' => 102, 'option_name' => $newLabel],
        ]);
        $original = ['relid' => 41, 'configid' => 11, 'optionid' => 101, 'qty' => $quantity];
        DB::table('host_config_options')->insert($original);

        $this->assertSame(
            ['data' => '主机配置修改 Host ID:41 '.$expected],
            (new Upgrade())->checkChangeText(41, [11 => $newValue])
        );
        $this->assertSame($original, (array) DB::table('host_config_options')->first());
    }

    public static function configurationChanges(): array
    {
        // Expected log wording follows /www/wwwroot/zjmf/app/common/logic/Upgrade.php.
        return [
            'changed selection' => [1, 1, 102, 'region|地区', 'hk|香港', 'sg|新加坡', '地区由 香港 变更为新加坡、'],
            'unchanged selection' => [1, 1, 101, 'region|地区', 'hk|香港', 'sg|新加坡', '未修改'],
            'changed quantity' => [4, 20, 40, 'disk|磁盘', 'unused', 'unused', '磁盘由 20 变更为40、'],
            'unchanged quantity' => [4, 20, 20, 'disk|磁盘', 'unused', 'unused', '未修改'],
            'plain labels' => [1, 1, 102, '地区', '香港', '新加坡', '地区由 香港 变更为新加坡、'],
            'last segment is the label' => [1, 1, 102, 'code|alias|地区', 'hk|alias|香港', 'sg|alias|新加坡', '地区由 香港 变更为新加坡、'],
            'empty final labels' => [1, 1, 102, 'region|', 'hk|', 'sg|', '由  变更为、'],
        ];
    }

    public function test_a_host_without_configuration_has_no_change_log_entries(): void
    {
        $this->assertSame(['data' => '主机配置修改 Host ID:41 未修改'], (new Upgrade())->checkChangeText(41, []));
    }

    public function test_change_detection_and_text_read_configuration_in_batches(): void
    {
        $original = $changes = $expected = [];
        foreach (range(11, 30) as $id) {
            DB::table('product_config_options')->insert(['id' => $id, 'option_name' => "option|Option $id", 'option_type' => 1]);
            DB::table('product_config_options_sub')->insert([
                ['id' => $id * 10 + 1, 'option_name' => 'old|Old'],
                ['id' => $id * 10 + 2, 'option_name' => 'new|New'],
            ]);
            $original[$id] = $id * 10 + 1;
            $changes[$id] = $id * 10 + 2;
            $expected[] = "Option {$id}由 Old 变更为New、";
            DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $id, 'optionid' => $original[$id], 'qty' => 1]);
        }

        DB::enableQueryLog();
        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->checkChange(41, $original));
        $this->assertCount(1, DB::getQueryLog());

        DB::flushQueryLog();
        $this->assertSame(['data' => '主机配置修改 Host ID:41 '.implode('', $expected)], $upgrade->checkChangeText(41, $changes));
        $this->assertCount(2, DB::getQueryLog());
    }
}
