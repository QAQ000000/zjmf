<?php

namespace Tests\Feature;

use App\Support\PasswordHashes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PasswordHashBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    public static function unsafeBcryptInputs(): array
    {
        return ['long ASCII' => [str_repeat('x', 73)], 'long UTF-8' => [str_repeat('密', 25)],
            'NUL byte' => ["password\0suffix"]];
    }

    #[DataProvider('unsafeBcryptInputs')]
    public function test_new_hashes_reject_inputs_bcrypt_cannot_preserve(string $password): void
    {
        $this->expectException(ValidationException::class);
        cmf_password($password);
    }

    public function test_seventy_two_bytes_work_and_appending_bytes_does_not_match(): void
    {
        $password = str_repeat('x', 72);
        $stored = cmf_password($password);
        $this->assertTrue(cmf_compare_password($password, $stored));
        $this->assertFalse(cmf_compare_password($password.'suffix', $stored));
    }

    public function test_long_legacy_api_password_is_verified_without_unsafe_truncation(): void
    {
        $this->createProductEditTables(['api']);
        $password = str_repeat('x', 73);
        $stored = md5($password);
        $id = DB::table('api')->insertGetId(['username' => 'long-password-fixture', 'password' => $stored]);
        $this->assertTrue(PasswordHashes::verify($password, $stored, api: true));
        $this->assertSame($stored, PasswordHashes::upgrade('api', $id, $password, $stored, api: true));
        $this->assertSame($stored, DB::table('api')->where('id', $id)->value('password'));
        $this->assertFalse(PasswordHashes::verify(substr($password, 0, 72).'y', $stored, api: true));
    }
}
