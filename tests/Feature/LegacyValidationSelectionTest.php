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
