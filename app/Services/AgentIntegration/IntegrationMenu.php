<?php

namespace App\Services\AgentIntegration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class IntegrationMenu
{
    public const PAGE = '/agent-integration';
    private const RULE = 'app\\admin\\controller\\AgentIntegrationController::index';

    public function ensure(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }
        app(\App\Services\System\AdminNavigationSchema::class)->ensure();
        $sibling = DB::table('auth_rule')->where('url', '/system-message')->where('is_display', 1)->orderBy('id')->first();
        if (!$sibling) {
            throw new RuntimeException('The system settings menu is missing.');
        }

        DB::transaction(static function () use ($sibling): void {
            DB::table('auth_rule')->where('id', $sibling->pid)->lockForUpdate()->first();
            $metadata = \App\Services\System\AdminNavigationMetadata::forRule([
                'url' => self::PAGE, 'navigation' => ['audience' => 'super_admin'],
            ], DB::table('auth_rule')->where('name', self::RULE)->value('navigation'));
            DB::table('auth_rule')->updateOrInsert(['name' => self::RULE], [
                'app' => 'admin', 'type' => 'admin_url', 'status' => 1, 'pid' => $sibling->pid,
                'title' => 'Agent 接入', 'url' => self::PAGE, 'is_display' => 1,
                'navigation' => $metadata,
            ] + (isset($sibling->order) ? ['order' => $sibling->order] : []));
        });
        \think\facade\Cache::clear('admin_menus');
    }

    public function verify(): void
    {
        if (!DB::table('auth_rule')->where('name', self::RULE)->where('url', self::PAGE)
            ->where('status', 1)->where('is_display', 1)->exists()) {
            throw new RuntimeException('The Agent integration menu is missing.');
        }
    }
}
