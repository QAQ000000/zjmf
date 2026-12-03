<?php

namespace Tests\Feature;

use App\Services\Logic\AdminProductWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminProductCopyWorkflowTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->seedEditProduct();
        $this->asProductEditor();
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Source group', 'global' => 0]);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 11]);
        DB::table('product_config_options')->insert(['id' => 21, 'gid' => 11, 'option_name' => 'Source option', 'option_type' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 31, 'config_id' => 21, 'option_name' => 'Source choice']);
    }

    public static function missingAdvancedMappings(): array
    {
        return [
            'null column' => [null],
            'empty column' => [''],
            'malformed JSON' => ['{'],
            'JSON null' => ['null'],
            'JSON string' => ['"source"'],
            'JSON number' => ['31'],
            'JSON boolean' => ['true'],
        ];
    }

    #[DataProvider('missingAdvancedMappings')]
    public function test_product_copy_treats_missing_or_invalid_advanced_mapping_as_an_empty_array(?string $mapping): void
    {
        $this->insertAdvancedLink($mapping);

        $result = app(AdminProductWriter::class)->duplicate(4, 'Copy', 'Copied %s as %s');

        $this->assertSame(200, $result['status']);
        $this->assertSame(2, DB::table('products')->count());
        $copiedOption = DB::table('product_config_options')->where('copy_id', 21)->sole();
        $this->assertSame('[]', DB::table('product_config_options_links')->where('config_id', $copiedOption->id)->sole()->sub_id);
        $this->assertSame($mapping, DB::table('product_config_options_links')->where('id', 41)->value('sub_id'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_product_copy_maps_valid_advanced_values_to_the_copied_choice_identifiers(): void
    {
        $mapping = json_encode([31 => ['min' => '1.25', 'max' => '9.50']], JSON_THROW_ON_ERROR);
        $this->insertAdvancedLink($mapping);

        $result = app(AdminProductWriter::class)->duplicate(4, 'Copy', 'Copied %s as %s');

        $this->assertSame(200, $result['status']);
        $copiedOption = DB::table('product_config_options')->where('copy_id', 21)->sole();
        $copiedChoice = DB::table('product_config_options_sub')->where('copy_id', 31)->sole();
        $copiedLink = DB::table('product_config_options_links')->where('config_id', $copiedOption->id)->sole();
        $this->assertSame([$copiedChoice->id => ['min' => '1.25', 'max' => '9.50']], json_decode($copiedLink->sub_id, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($mapping, DB::table('product_config_options_links')->where('id', 41)->value('sub_id'));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function insertAdvancedLink(?string $mapping): void
    {
        if ($mapping === null) {
            // Older/custom installations can retain a nullable version of this
            // column; the shipped schema uses NOT NULL DEFAULT ''.
            Schema::table('product_config_options_links', static function (Blueprint $table): void {
                $table->string('sub_id', 1024)->nullable()->change();
            });
        }
        DB::table('product_config_options_links')->insert([
            'id' => 41, 'config_id' => 21, 'sub_id' => $mapping,
            'relation' => 'and', 'type' => 'condition', 'relation_id' => 0,
        ]);
    }
}
