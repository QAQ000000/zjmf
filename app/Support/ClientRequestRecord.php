<?php

namespace App\Support;

final class ClientRequestRecord
{
    public static function read(int $uid): ?array
    {
        return $uid > 0 ? app(SiteDataCache::class)->client($uid) : null;
    }

    public static function project(int $uid, string $fields): ?array
    {
        $client = self::read($uid);

        return $client === null ? null : array_intersect_key($client, array_flip(explode(',', $fields)));
    }
}
