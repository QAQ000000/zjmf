<?php

namespace App\Support;

final class AdminRequestRecord
{
    public static function read(int $id): ?array
    {
        return app(SiteDataCache::class)->remember('admin_user:'.$id,
            static fn () => ThinkDbBridge::name('user')->where('id', $id)->find());
    }

    public static function webToken(int $id): mixed
    {
        return app(SiteDataCache::class)->remember('admin_web_token:'.$id,
            static fn () => ThinkDbBridge::name('user_token')->where('user_id', $id)
                ->where('device_type', 'web')->value('token'));
    }

    public static function roleId(int $id): mixed
    {
        return app(SiteDataCache::class)->remember('admin_roles:'.$id,
            static fn () => ThinkDbBridge::name('role_user')->where('user_id', $id)->value('role_id'));
    }
}
