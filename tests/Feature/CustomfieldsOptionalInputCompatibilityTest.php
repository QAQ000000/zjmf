<?php

namespace Tests\Feature;

use App\Services\Logic\Customfields;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CustomfieldsOptionalInputCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('customfields', static function (Blueprint $table): void {
            $table->increments('id');
            foreach (['type', 'fieldname', 'fieldtype', 'description', 'fieldoptions', 'regexpr'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['relid', 'adminonly', 'required', 'showorder', 'sortorder', 'showdetail', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }

    public function test_a_field_name_alone_uses_the_existing_text_and_empty_defaults(): void
    {
        $result = (new Customfields())->add(7, 'product', ['addfieldname' => 'Asset tag']);
        $this->assertSame('success', $result['status']);
        $this->assertDatabaseHas('customfields', [
            'type' => 'product', 'relid' => 7, 'fieldname' => 'Asset tag', 'fieldtype' => 'text',
            'description' => '', 'fieldoptions' => '', 'regexpr' => '', 'adminonly' => 0,
            'required' => 0, 'showorder' => 0, 'sortorder' => 0, 'showdetail' => 0,
        ]);
    }

    public function test_an_omitted_edit_map_leaves_existing_fields_unchanged(): void
    {
        $this->seedField();
        $before = DB::table('customfields')->first();
        $this->assertSame(['status' => 'success', 'dec' => ''], (new Customfields())->edit(7, 'product', []));
        $this->assertEquals($before, DB::table('customfields')->first());
    }

    public function test_a_partial_edit_preserves_omitted_settings_including_visibility_and_required_flags(): void
    {
        $this->seedField();
        $result = (new Customfields())->edit(7, 'product', ['customfieldname' => [11 => 'New name']]);
        $this->assertSame('success', $result['status']);
        $this->assertDatabaseHas('customfields', [
            'id' => 11, 'fieldname' => 'New name', 'fieldtype' => 'dropdown', 'description' => 'Keep description',
            'fieldoptions' => 'One,Two', 'regexpr' => '/^[A-Z]+$/', 'adminonly' => 1,
            'required' => 1, 'showorder' => 1, 'sortorder' => 9, 'showdetail' => 1,
        ]);
    }

    public function test_explicit_empty_and_zero_values_clear_only_the_submitted_settings(): void
    {
        $this->seedField();
        $result = (new Customfields())->edit(7, 'product', [
            'customfieldname' => [11 => 'Original'], 'customfielddesc' => [11 => ''],
            'customrequired' => [11 => 0], 'customsortorder' => [11 => 0],
        ]);
        $this->assertSame('success', $result['status']);
        $this->assertDatabaseHas('customfields', [
            'id' => 11, 'description' => '', 'required' => 0, 'sortorder' => 0,
            'adminonly' => 1, 'showorder' => 1, 'showdetail' => 1, 'fieldtype' => 'dropdown',
        ]);
    }

    public function test_another_products_field_cannot_be_edited_through_the_partial_map(): void
    {
        $this->seedField();
        $before = DB::table('customfields')->first();
        $this->assertSame('success', (new Customfields())->edit(8, 'product', ['customfieldname' => [11 => 'Wrong product']])['status']);
        $this->assertEquals($before, DB::table('customfields')->first());
    }

    public function test_non_array_edit_maps_are_rejected_without_writing(): void
    {
        $this->seedField();
        $before = DB::table('customfields')->first();
        $this->assertSame('error', (new Customfields())->edit(7, 'product', ['customfieldname' => 'bad'])['status']);
        $this->assertSame('error', (new Customfields())->edit(7, 'product', [
            'customfieldname' => [11 => 'Changed'], 'customfielddesc' => 'bad',
        ])['status']);
        $this->assertEquals($before, DB::table('customfields')->first());
    }

    private function seedField(): void
    {
        DB::table('customfields')->insert([
            'id' => 11, 'type' => 'product', 'relid' => 7, 'fieldname' => 'Original', 'fieldtype' => 'dropdown',
            'description' => 'Keep description', 'fieldoptions' => 'One,Two', 'regexpr' => '/^[A-Z]+$/',
            'adminonly' => 1, 'required' => 1, 'showorder' => 1, 'sortorder' => 9, 'showdetail' => 1,
        ]);
    }
}
