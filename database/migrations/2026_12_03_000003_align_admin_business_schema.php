<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'resource_pid')) {
            Schema::table('products', static function (Blueprint $table): void {
                $table->unsignedInteger('resource_pid')->default(0);
            });
        }

        $pageRoles = require __DIR__.'/2026_12_03_000001_complete_page_role_schema.php';
        $pageRoles->up();
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['role_page', 'authpage_access'] as $table) {
                $columns = Schema::getColumns($table);
                if (array_filter($columns, static fn (array $column): bool =>
                    !empty($column['collation']) && $column['collation'] !== 'utf8mb4_general_ci')) {
                    $name = str_replace('`', '``', DB::connection()->getTablePrefix().$table);
                    DB::statement('ALTER TABLE `'.$name.'` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                }
            }
        }

        if (!Schema::hasTable('link_cause')) {
            Schema::create('link_cause', static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->increments('id');
                $table->string('name')->default('');
                $table->unsignedInteger('link_type')->default(0);
                $table->unsignedInteger('parent_id')->default(0);
                $table->unsignedInteger('level')->default(1);
                $table->string('level_view', 1000)->default('');
                $table->unsignedInteger('create_time')->default(0);
                $table->unsignedInteger('update_time')->default(0);
                $table->index('parent_id', 'idx_link_cause_parent');
                $table->index('link_type', 'idx_link_cause_type');
            });
        }

        if (!Schema::hasTable('link_knowledge')) {
            Schema::create('link_knowledge', static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->increments('id');
                $table->string('title')->default('');
                $table->unsignedInteger('link_cause')->default(0);
                $table->unsignedTinyInteger('type')->default(1);
                $table->unsignedTinyInteger('status')->default(1);
                $table->string('module')->default('');
                $table->mediumText('reply');
                $table->unsignedInteger('create_time')->default(0);
                $table->unsignedInteger('update_time')->default(0);
                $table->index('link_cause', 'idx_link_knowledge_cause');
            });
        }

        // Both communication lists and their write paths use this keyword relation.
        if (!Schema::hasTable('link_keywords')) {
            Schema::create('link_keywords', static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->increments('id');
                $table->string('keyword')->default('');
                $table->string('belong', 32)->default('');
                $table->unsignedInteger('relid')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedInteger('create_time')->default(0);
                $table->index(['belong', 'relid'], 'idx_link_keywords_relation');
            });
        }
    }

    public function down(): void
    {
        // Compatibility repairs must retain deployment-owned business and permission data.
    }
};
