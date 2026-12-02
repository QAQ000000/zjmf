<?php

use App\Support\AdminOrderHostAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RULES = [
        AdminOrderHostAccess::ORDER_RULE => ['/order-list', '订单主机明细', 'app\\admin\\controller\\OrderController'],
        AdminOrderHostAccess::SUPPLIER_ORDER_RULE => ['/supplier-order-list', '供应商订单主机明细', null],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }

        DB::transaction(function (): void {
            foreach (self::RULES as $name => [$url, $title, $parentName]) {
                if (!DB::table('auth_rule')->where('name', $name)->exists()) {
                    $parents = DB::table('auth_rule')->where('url', $url)->where('is_display', 1);
                    $parentId = $parentName === null ? null : (clone $parents)->where('name', $parentName)->value('id');
                    $parentId ??= $parents->orderBy('id')->value('id');
                    if ($parentId === null) {
                        continue;
                    }
                    DB::table('auth_rule')->insert([
                        'name' => $name, 'app' => 'admin', 'type' => 'admin_url', 'status' => 1, 'is_display' => 0,
                        'pid' => $parentId, 'title' => $title, 'url' => '',
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('auth_rule')) {
            return;
        }

        DB::transaction(function (): void {
            $ids = DB::table('auth_rule')->whereIn('name', array_keys(self::RULES))->pluck('id');
            if (Schema::hasTable('auth_access')) {
                DB::table('auth_access')->whereIn('rule_id', $ids)->delete();
            }
            DB::table('auth_rule')->whereIn('id', $ids)->delete();
        });
    }
};
