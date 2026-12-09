<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\DcimDownloadToken;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * /dcim/download used to accept aesPasswordEncode(time() . '|zjmf'), whose key is the
 * constant md5('shundai') committed in this repository. These checks pin the new
 * signature to the client and the file name so the old scheme stays rejected.
 */
final class DcimDownloadTokenTest extends TestCase
{
    public function test_a_valid_token_only_opens_the_file_it_was_issued_for(): void
    {
        $token = DcimDownloadToken::make(2, 'console');

        $this->assertTrue(DcimDownloadToken::verify($token, 2, 'console'), 'own client and file');
        $this->assertFalse(DcimDownloadToken::verify($token, 3, 'console'), 'another client');
        $this->assertFalse(DcimDownloadToken::verify($token, 2, 'other'), 'another file');
        $this->assertFalse(DcimDownloadToken::verify($token.'x', 2, 'console'), 'tampered signature');
    }

    public function test_a_token_expires(): void
    {
        $this->assertTrue(DcimDownloadToken::verify(DcimDownloadToken::make(2, 'console', time() - 10), 2, 'console'));
        $this->assertFalse(DcimDownloadToken::verify(DcimDownloadToken::make(2, 'console', time() - 120), 2, 'console'));
        $this->assertFalse(DcimDownloadToken::verify(DcimDownloadToken::make(2, 'console', time() + 600), 2, 'console'));
    }

    public function test_the_legacy_aes_token_is_rejected(): void
    {
        // Exactly what an attacker could mint after reading the repository.
        $key = md5('shundai');
        $vector = substr($key, 0, 8);
        $legacy = base64_encode(openssl_encrypt(
            time().'|zjmf', 'DES-EDE3-CBC', str_repeat($vector, 3), OPENSSL_RAW_DATA, $vector,
        ));

        $this->assertFalse(DcimDownloadToken::verify($legacy, 2, 'console'));
    }

    public function test_malformed_input_is_rejected_without_warnings(): void
    {
        foreach (['', 'no-separator', '|', '123|', 'abc|def', 0, null, []] as $value) {
            $this->assertFalse(DcimDownloadToken::verify($value, 2, 'console'));
        }
    }

    #[DataProvider('validKeys')]
    public function test_existing_signing_bytes_are_preserved(?string $appKey, ?string $jwtKey, string $bytes): void
    {
        config(['app.key' => $appKey, 'app.cipher' => 'AES-256-CBC', 'zjmf.jwt_key' => $jwtKey]);
        $time = time();
        $token = $time.'|'.hash_hmac('sha256', '2|console|'.$time, $bytes);

        $this->assertSame($token, DcimDownloadToken::make(2, 'console', $time));
        $this->assertTrue(DcimDownloadToken::verify($token, 2, 'console'));
    }

    public static function validKeys(): array
    {
        $key = str_repeat('k', 32);

        return [
            'raw app key wins' => [$key, 'other-jwt-key', $key],
            'decoded app key' => ['base64:'.base64_encode($key), null, $key],
            'custom jwt fallback' => ['', 'custom-jwt-key', 'custom-jwt-key'],
            'decoded jwt fallback' => [null, 'base64:'.base64_encode('custom-jwt-key'), 'custom-jwt-key'],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_unusable_keys_cannot_sign_or_verify(mixed $appKey, mixed $jwtKey): void
    {
        config(['app.key' => $appKey, 'app.cipher' => 'AES-256-CBC', 'zjmf.jwt_key' => $jwtKey]);

        foreach (['make', 'verify'] as $operation) {
            try {
                $operation === 'make'
                    ? DcimDownloadToken::make(2, 'console')
                    : DcimDownloadToken::verify(time().'|'.str_repeat('0', 64), 2, 'console');
                $this->fail('Unusable key was accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('Download signing requires a valid site-specific key.', $error->getMessage());
            }
        }
    }

    public static function invalidKeys(): array
    {
        $retired = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';

        return [
            'missing' => [null, null],
            'empty' => ['', ''],
            'whitespace' => ['', '  '],
            'invalid app base64' => ['base64:!', 'custom-jwt-key'],
            'invalid jwt base64' => ['', 'base64:!'],
            'empty decoded key' => ['', 'base64:'],
            'invalid app length' => ['short', 'custom-jwt-key'],
            'invalid app type' => [[], 'custom-jwt-key'],
            'invalid jwt type' => ['', []],
            'retired jwt key' => ['', $retired],
            'padded retired jwt key' => ['', str_pad($retired, 32, '0')],
            'decoded retired jwt key' => ['', 'base64:'.base64_encode($retired)],
            'old public fallback' => ['', 'zjmf-local-download-signing'],
        ];
    }
}
