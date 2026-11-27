<?php

namespace Tests\Feature;

use App\Services\Logic\SeniorConf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeniorConfigurationReferenceCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('hidden')->default(0);
            $table->string('option_name');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('option_name');
        });
        Schema::create('product_config_options_links', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('relation');
            $table->text('sub_id');
            $table->string('type');
            $table->integer('relation_id');
        });
    }

    public static function displayNames(): array
    {
        return [
            'internal identifiers are hidden' => ['cpu|CPU', 'two|2 核', 'memory|内存', 'four|4 GB'],
            'plain names are unchanged' => ['CPU', '2 核', '内存', '4 GB'],
        ];
    }

    #[DataProvider('displayNames')]
    public function test_advanced_configuration_returns_the_existing_message_instead_of_a_reference_error(
        string $cpu, string $cores, string $memory, string $ram
    ): void {
        $this->seedRules($cpu, $cores, $memory, $ram);
        $senior = new SeniorConf();

        $this->assertSame('【CPU】在2 核 =只允许=【内存】在4 GB',
            $senior->checkConf(7, [1 => 11, 2 => 22]));
        $this->assertNull($senior->checkConf(7, [1 => 11, 2 => 21]));
        $this->assertNull($senior->checkConf(7, [1 => 12, 2 => 22]));
        $this->assertSame(2, DB::table('product_config_options_links')->count());
    }

    public function test_products_without_advanced_rules_keep_the_false_result(): void
    {
        $this->assertFalse((new SeniorConf())->checkConf(7, []));
    }

    private function seedRules(string $cpu, string $cores, string $memory, string $ram): void
    {
        DB::table('product_config_options')->insert([
            ['id' => 1, 'gid' => 70, 'option_name' => $cpu],
            ['id' => 2, 'gid' => 70, 'option_name' => $memory],
        ]);
        DB::table('product_config_links')->insert(['gid' => 70, 'pid' => 7]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 11, 'option_name' => $cores],
            ['id' => 21, 'option_name' => $ram],
        ]);
        $discrete = json_encode([11 => ['qty_minimum' => 0, 'qty_maximum' => 0]]);
        DB::table('product_config_options_links')->insert([
            ['id' => 31, 'config_id' => 1, 'relation' => 'seq', 'sub_id' => $discrete,
                'type' => 'condition', 'relation_id' => 0],
            ['id' => 32, 'config_id' => 2, 'relation' => 'seq',
                'sub_id' => json_encode([21 => ['qty_minimum' => 0, 'qty_maximum' => 0]]),
                'type' => 'result', 'relation_id' => 31],
        ]);
    }
}
