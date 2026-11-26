<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LegacyCredentialCompatibilityTest extends TestCase
{
    #[DataProvider('legacyCredentialVectors')]
    public function test_decrypts_existing_des_credentials(string $plaintext, string $ciphertext): void
    {
        $this->assertSame($plaintext, aesPasswordDecode($ciphertext));
    }

    #[DataProvider('legacyCredentialVectors')]
    public function test_encrypts_to_identical_legacy_ciphertext(string $plaintext, string $ciphertext): void
    {
        $this->assertSame($ciphertext, aesPasswordEncode($plaintext));
    }

    public static function legacyCredentialVectors(): array
    {
        // Generated with /www/wwwroot/zjmf/app/common.php's original helpers under PHP 7.2.
        return [
            'empty' => ['', 'kw5X9eEtoeU='],
            'ascii' => ['legacy-api-password', 'wmQdaSSQpzzQnENfuMIrIww5V2y+h7Iv'],
            'one block' => ['12345678', 'Y5ByrB74aLkqNNXdQADj0A=='],
            'chinese' => ['迁移测试密码', 'vPvj3gwodgCF4vSQMXdfe8UFINONTgLp'],
            'multiple blocks' => [
                'legacy-block-legacy-block-legacy-block-legacy-block-legacy-block-legacy-block-',
                'vTsuQMWUZFnZZaGFn4WSnOGNDqBSqMuUO+aro7J0naPzLpRxfbxAs59i7YfjEHTo6PXQkYWjeWJIhyZ0DtHwYmTeli49UAIXBXud5Pp1owo=',
            ],
            'special characters' => ["a+b/c=_%&?\"'\\\n\r\t", 'kZedck7mGLKMK0w4ADx33aM5hD30VnkW'],
        ];
    }

    #[DataProvider('damagedCredentialCiphertexts')]
    public function test_damaged_ciphertext_returns_false(string $ciphertext): void
    {
        $this->assertFalse(aesPasswordDecode($ciphertext));
    }

    public static function damagedCredentialCiphertexts(): array
    {
        return [
            'empty ciphertext' => [''],
            'invalid base64' => ['%%%not-base64%%%'],
            'truncated block' => ['dHJ1bmNhdGVk'],
        ];
    }
}
