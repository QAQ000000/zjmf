<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use think\facade\Cache;

final class RuntimeStatusMenu
{
    private const SYSTEM_INFO = '/system-message';
    private const PAGE = '/runtime-status';
    private const CONTROLLER = 'app\\\\admin\\\\controller\\\\RuntimeStatusController';
    public const VIEW = self::CONTROLLER.'::index';
    public const REFRESH = self::CONTROLLER.'::refresh';

    public function ensure(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }
        $system = DB::table('auth_rule')->where('url', self::SYSTEM_INFO)->where('is_display', 1)->orderBy('id')->first();
        if (!$system) {
            throw new RuntimeException('The system settings menu is missing.');
        }

        DB::transaction(static function () use ($system): void {
            DB::table('auth_rule')->where('id', $system->pid)->lockForUpdate()->first();
            $common = ['app' => 'admin', 'type' => 'admin_url', 'status' => 1];
            $order = isset($system->order) ? ['order' => $system->order] : [];
            DB::table('auth_rule')->updateOrInsert(['name' => self::VIEW], $common + $order + [
                'pid' => $system->pid, 'title' => '缓存与运行状态', 'url' => self::PAGE, 'is_display' => 1,
            ] + AdminNavigationMetadata::columns(self::VIEW, self::PAGE));
            $page = DB::table('auth_rule')->where('name', self::VIEW)->value('id');
            DB::table('auth_rule')->updateOrInsert(['name' => self::REFRESH], $common + [
                'pid' => $page, 'title' => '刷新站点缓存', 'url' => '', 'is_display' => 0,
            ] + AdminNavigationMetadata::columns(self::REFRESH));
        });

        Cache::clear('admin_menus');
    }

    public function verify(): void
    {
        $view = DB::table('auth_rule')->where('name', self::VIEW)->where('url', self::PAGE)
            ->where('status', 1)->where('is_display', 1)->first();
        if (!$view || !DB::table('auth_rule')->where('name', self::REFRESH)->where('status', 1)->where('pid', $view->id)->exists()) {
            throw new RuntimeException('Cache and runtime status permissions are missing.');
        }
    }
}
