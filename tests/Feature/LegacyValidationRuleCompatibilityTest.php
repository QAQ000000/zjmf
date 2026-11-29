<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Validate;

class LegacyValidationRuleCompatibilityTest extends TestCase
{
    public static function builtInRules(): iterable
    {
        yield 'mobile' => ['mobile', '13912345678', '12012345678'];
        yield 'Chinese, letters and separators' => ['chsDash', '网关-CNY_2', '网关 CNY'];
        yield 'letters and separators' => ['alphaDash', 'gateway-CNY_2', '网关-CNY'];
        yield 'letters' => ['alpha', 'CNY', '人'];
        yield 'letters and digits' => ['alphaNum', 'Epay123', 'Epay_123'];
        yield 'text fields reject structured input' => ['string', 'backup.example.invalid', ['unexpected' => 'value']];
    }

    #[DataProvider('builtInRules')]
    public function test_legacy_builtin_rules_validate_input_and_keep_the_rule_message(
        string $rule, string $valid, mixed $invalid,
    ): void {
        $validator = Validate::make(['field' => $rule], ['field.'.$rule => 'Invalid value']);

        $this->assertTrue($validator->check(['field' => $valid]));
        $this->assertTrue($validator->check(['field' => '']));
        $this->assertFalse($validator->check(['field' => $invalid]));
        $this->assertSame('Invalid value', $validator->getError());
    }

    public function test_interflow_model_can_be_loaded_without_optional_before_required_deprecation(): void
    {
        $lint = new Process([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-l',
            app_path('Compat/Legacy/admin/model/InterflowKeywordModel.php')]);
        $lint->mustRun();

        $this->assertSame('', $lint->getErrorOutput());
    }
}
