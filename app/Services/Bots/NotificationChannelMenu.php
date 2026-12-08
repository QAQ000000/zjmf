<?php

namespace App\Services\Bots;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class NotificationChannelMenu
{
    public function parentId(): ?int
    {
        $id = DB::table('auth_rule')->where('name', 'app\\admin\\controller\\ConfigMessageController')
            ->where('is_display', 1)->orderByDesc('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function apply(): void
    {
        DB::transaction(function (): void {
            $id = $this->parentId();
            if ($id === null) {
                return;
            }
            $group = DB::table('auth_rule')->where('id', $id)->lockForUpdate()->first();
            $changes = ['title' => '通知渠道设置'];
            if (Schema::hasColumn('auth_rule', 'language_map')) {
                $languages = json_decode($group->language_map ?? '', true) ?: [];
                $changes['language_map'] = json_encode(array_replace($languages, [
                    'CN' => '通知渠道设置', 'HK' => '通知渠道設置', 'US' => 'Notification Channels',
                    'zh-cn' => '通知渠道设置', 'zh-hk' => '通知渠道設置', 'en-us' => 'Notification Channels',
                ]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
            DB::table('auth_rule')->where('id', $id)->update($changes);
            DB::table('auth_rule')->whereIn('name', [
                'app\\admin\\controller\\BotChannelsController',
                'app\\admin\\controller\\BotDeliveriesController',
            ])->where('pid', '<>', $id)->update(['pid' => $id]);
        });
        app(SiteDataCache::class)->clear();
    }
}
