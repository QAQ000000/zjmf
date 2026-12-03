<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('role_page')) {
            Schema::create('role_page', static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';
                $table->id();
                $table->string('name')->default('');
                $table->string('remark')->default('');
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedInteger('update_time')->default(0);
            });
        } elseif (!Schema::hasColumn('role_page', 'update_time')) {
            Schema::table('role_page', static function (Blueprint $table): void {
                $table->unsignedInteger('update_time')->default(0);
            });
        }

        if (!Schema::hasTable('authpage_access')) {
            Schema::create('authpage_access', static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';
                $table->id();
                $table->unsignedBigInteger('rolepage_id');
                $table->string('rule_name')->default('');
                $table->string('type', 20)->default('admin_url');
            });
        }

        foreach (Schema::getIndexes('authpage_access') as $index) {
            if ($index['name'] === 'idx_authpage_access_rolepage_id' || ($index['columns'][0] ?? null) === 'rolepage_id') {
                return;
            }
        }
        Schema::table('authpage_access', static function (Blueprint $table): void {
            $table->index('rolepage_id', 'idx_authpage_access_rolepage_id');
        });
    }

    public function down(): void
    {
        // Existing deployments may already own these tables, columns and permission records.
    }
};
