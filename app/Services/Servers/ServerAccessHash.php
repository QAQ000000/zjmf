<?php

namespace App\Services\Servers;

use App\Support\Credentials\CredentialCipher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SensitiveParameter;

final class ServerAccessHash
{
    public const PURPOSE = 'server-accesshash';

    public const INVALID = '访问密钥格式不正确或存储字段尚未升级';

    public static function encrypt(#[SensitiveParameter] mixed $input): ?string
    {
        if (! is_scalar($input)) {
            return null;
        }
        $plain = (string) $input;
        if ($plain === '') {
            return '';
        }
        // MySQL in legacy mode can silently truncate ciphertext before the upgrade.
        if (DB::connection()->getDriverName() === 'mysql'
            && ! in_array(Schema::getColumnType('servers', 'accesshash'), ['mediumtext', 'longtext'], true)) {
            return null;
        }

        return CredentialCipher::encrypt($plain, self::PURPOSE);
    }

    public static function decode(#[SensitiveParameter] ?string $stored): string
    {
        $stored ??= '';

        return CredentialCipher::isEncrypted($stored) ? CredentialCipher::decrypt($stored, self::PURPOSE) : $stored;
    }
}
