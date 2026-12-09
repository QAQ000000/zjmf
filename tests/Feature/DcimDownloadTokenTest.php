<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\DcimDownloadToken;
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
}
