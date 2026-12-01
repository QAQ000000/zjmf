<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ACTIONS = [
        'config' => '查看到期监控配置', 'listing' => '查看到期监控列表', 'logs' => '查看到期告警日志',
        'saveConfig' => '修改到期监控配置', 'run' => '手动执行到期巡检',
    ];

    private const RULE = 'app\\admin\\controller\\UpstreamExpiryMonitorController';

    public function up(): void
    {
        foreach (['other_contact_type' => 20, 'other_contact' => 2048] as $column => $length) {
            if (!Schema::hasColumn('user', $column)) {
                Schema::table('user', fn (Blueprint $table) => $table->string($column, $length)->default(''));
            }
        }
        if (!Schema::hasTable('upstream_expiry_monitors')) {
            Schema::create('upstream_expiry_monitors', function (Blueprint $table): void {
                $table->unsignedBigInteger('host_id')->primary();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('uid');
                $table->unsignedBigInteger('supplier_id')->index();
                $table->string('api_type', 20);
                foreach (['local_nextduedate', 'upstream_nextduedate', 'diff_seconds', 'last_alert_at',
                    'recovered_at', 'last_checked_at', 'created_at', 'updated_at'] as $column) {
                    $table->unsignedBigInteger($column)->default(0);
                }
                $table->decimal('diff_days', 15, 4)->default(0);
                $table->string('direction', 20)->default('normal');
                $table->string('status', 16)->default('normal')->index();
                $table->string('mismatch_signature', 64)->default('');
                $table->unsignedInteger('alert_count')->default(0);
                $table->string('last_error', 255)->default('');
            });
        }
        if (!Schema::hasTable('upstream_expiry_alert_logs')) {
            Schema::create('upstream_expiry_alert_logs', function (Blueprint $table): void {
                $table->id();
                $table->uuid('batch_id')->index();
                $table->unsignedBigInteger('admin_id')->index();
                $table->string('channel', 16);
                $table->string('target', 120)->default('');
                $table->unsignedInteger('host_count');
                $table->longText('host_ids');
                $table->string('status', 16);
                $table->string('error_message', 255)->default('');
                $table->longText('summary');
                $table->unsignedBigInteger('created_at')->index();
            });
        }

        DB::transaction(function (): void {
            $rules = DB::table('auth_rule');
            $common = ['app' => 'admin', 'type' => 'admin_url', 'status' => 1];
            $rules->updateOrInsert(['name' => self::RULE], $common + [
                'pid' => 2110, 'is_display' => 1, 'order' => 720, 'url' => '/upstream-expiry-monitor',
                'title' => '到期差异监控',
                'language_map' => json_encode([
                    'CN' => '到期差异监控', 'HK' => '到期差異監控', 'US' => 'Expiry discrepancy monitor',
                    'zh-cn' => '到期差异监控', 'zh-hk' => '到期差異監控', 'en-us' => 'Expiry discrepancy monitor',
                ], JSON_UNESCAPED_UNICODE),
            ]);
            $parent = DB::table('auth_rule')->where('name', self::RULE)->value('id');
            foreach (self::ACTIONS as $action => $title) {
                DB::table('auth_rule')->updateOrInsert(['name' => self::RULE.'::'.$action], $common + [
                    'pid' => $parent, 'title' => $title, 'is_display' => 0,
                ]);
            }
            $key = 'upstream_expiry_monitor_rules';
            if (!DB::table('configuration')->where('setting', $key)->exists()) {
                DB::table('configuration')->insert(['setting' => $key, 'value' => '{}', 'create_time' => time()]);
            }
        });
    }

    public function down(): void
    {
        $names = array_map(static fn ($action) => self::RULE.'::'.$action, array_keys(self::ACTIONS));
        $rules = DB::table('auth_rule')->whereIn('name', [self::RULE, ...$names]);
        $ids = $rules->pluck('id');
        DB::table('auth_access')->whereIn('rule_id', $ids)->delete();
        DB::table('auth_rule')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('upstream_expiry_alert_logs');
        Schema::dropIfExists('upstream_expiry_monitors');
        // Keep contact fields and their values on installations that already supplied them.
    }
};
