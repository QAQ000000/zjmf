<?php

namespace Tests\Feature;

use Tests\TestCase;
use think\Validate;

class LegacyValidationSelectionTest extends TestCase
{
    public function test_only_selects_fields_without_a_named_scene(): void
    {
        $validate = Validate::make([
            'email' => 'require|email',
            'options' => 'array',
        ])->only(['options']);

        $this->assertTrue($validate->check(['options' => ['username']]));
        $this->assertTrue($validate->check(['options' => []]));
        $this->assertFalse($validate->check(['options' => 'username']));
        $this->assertNotEmpty($validate->getError());
    }

    public function test_only_keeps_selected_required_rules(): void
    {
        $validate = Validate::make([
            'email' => 'require|email',
            'options' => 'require|array',
        ])->only(['email']);

        $this->assertTrue($validate->check(['email' => 'user@example.test']));
        $this->assertFalse($validate->check(['email' => 'invalid']));
        $this->assertFalse($validate->check([]));
    }

    public function test_array_rule_rejects_scalar_values(): void
    {
        $validate = Validate::make(['options' => 'array']);

        $this->assertFalse($validate->check(['options' => 'username']));
        $this->assertFalse($validate->check(['options' => 1]));
        $this->assertTrue($validate->check(['options' => []]));
        $this->assertTrue($validate->check(['options' => ['username']]));
        $this->assertTrue($validate->check([]));
    }

    public function test_named_scenes_keep_their_field_selection(): void
    {
        $validate = $this->sceneValidator();

        $this->assertTrue($validate->scene('contact')->check(['email' => 'user@example.test']));
        $this->assertFalse($validate->check(['email' => 'invalid']));
        $this->assertTrue($validate->scene('profile')->check(['name' => 'test', 'options' => []]));
        $this->assertFalse($validate->check(['name' => 'test', 'options' => 'username']));
        $this->assertFalse($validate->check(['name' => '', 'options' => []]));
    }

    public function test_method_scenes_can_select_and_remove_rules_then_switch_scenes(): void
    {
        $validate = $this->sceneValidator();

        $this->assertTrue($validate->scene('optional_profile')->check(['options' => ['username']]));
        $this->assertFalse($validate->check(['name' => 'too long', 'options' => []]));
        $this->assertFalse($validate->check(['options' => 'username']));
        $this->assertTrue($validate->scene('contact')->check(['email' => 'user@example.test']));
        $this->assertFalse($validate->scene('profile')->check(['options' => []]));
    }

    public function test_append_only_method_overrides_a_static_scene_and_validates_new_fields(): void
    {
        $validate = new class extends Validate {
            protected $rule = ['name|Name' => 'require', 'options' => 'array'];
            protected $scene = ['save' => ['options'], 'name' => ['name']];

            public function sceneSave(): static
            {
                return $this->append('created_at', 'require|integer');
            }
        };

        $this->assertFalse($validate->scene('save')->check(['name' => 'example']));
        $this->assertFalse($validate->check(['created_at' => 'not a timestamp']));
        $this->assertTrue($validate->check(['name' => 'example', 'created_at' => '1700000000']));
        $this->assertTrue($validate->check(['name' => 'example'], [], 'name'));
        $this->assertFalse($validate->check(['name' => 'example']));
    }

    public function test_float_and_numeric_bounds_keep_field_messages_and_string_lengths(): void
    {
        $validate = Validate::make([
            'amount' => 'float|egt:fees|max:4',
            'fees' => 'float|egt:0',
            'taxrate' => 'float|egt:0|elt:1',
        ], ['amount.egt' => 'Amount must cover the fees']);

        $this->assertTrue($validate->check(['amount' => '25.5', 'fees' => '20', 'taxrate' => '1']));
        $this->assertFalse($validate->check(['amount' => '25.55', 'fees' => '20']));
        $this->assertFalse($validate->check(['amount' => '9.5', 'fees' => '10']));
        $this->assertSame('Amount must cover the fees', $validate->getError());
        $this->assertFalse($validate->check(['taxrate' => '-0.01']));
        $this->assertFalse($validate->check(['taxrate' => '1.01']));
        $this->assertFalse($validate->check(['taxrate' => 'not numeric']));
        $this->assertTrue($validate->check(['taxrate' => '0']));
    }

    public function test_between_applies_inclusive_numeric_bounds_and_preserves_custom_messages(): void
    {
        $validate = Validate::make([
            'hour' => 'number|between:0,23',
            'ratio' => 'between:-0.5,1.5',
            'port' => 'number|between:0,65535|length:1,5',
        ], ['hour.between' => 'Hour must be between :min and :max.']);

        $this->assertTrue($validate->check(['hour' => '0', 'ratio' => '-0.5', 'port' => '65535']));
        $this->assertTrue($validate->check(['hour' => '23', 'ratio' => 1.5]));
        $this->assertFalse($validate->check(['hour' => '24']));
        $this->assertSame('Hour must be between 0 and 23.', $validate->getError());
        $this->assertFalse($validate->check(['ratio' => '1.51']));
        $this->assertFalse($validate->check(['ratio' => 'text']));
        $this->assertFalse($validate->check(['port' => '065535']));
    }

    private function sceneValidator(): Validate
    {
        return new class extends Validate {
            protected $rule = [
                'name' => 'require|max:4',
                'email' => 'require|email',
                'options' => 'array',
            ];

            protected $scene = [
                'contact' => ['email'],
                'profile' => ['name', 'options'],
            ];

            public function sceneOptionalProfile(): static
            {
                return $this->only(['name', 'options'])->remove('name', 'require');
            }
        };
    }
}
