<?php

namespace Tests\Feature;

use ErrorException;
use PHPUnit\Framework\TestCase;

class LegacyNullableStringHelpersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ($severity === E_DEPRECATED) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return false;
        }, E_DEPRECATED);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        parent::tearDown();
    }

    public function test_missing_ciphertext_keeps_the_legacy_false_result(): void
    {
        $this->assertFalse(aesPasswordDecode(null));
        $this->assertFalse(aesPasswordDecode(''));
    }

    public function test_null_plaintext_encrypts_as_the_legacy_empty_string(): void
    {
        $this->assertSame(aesPasswordEncode(''), aesPasswordEncode(null));
        $this->assertSame('', aesPasswordDecode(aesPasswordEncode(null)));
    }

    public function test_missing_request_url_keeps_the_legacy_false_result(): void
    {
        $this->assertFalse(getCurlRequest(null));
        $this->assertFalse(getCurlRequest(''));
    }

    public function test_request_helper_still_returns_a_configured_resource(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'zjmf-curl-fixture-');
        $this->assertIsString($path);
        try {
            $expected = '{"synthetic":"cron-configuration"}';
            file_put_contents($path, $expected);
            $this->assertSame($expected, getCurlRequest('file://'.$path));
        } finally {
            unlink($path);
        }
    }
}
