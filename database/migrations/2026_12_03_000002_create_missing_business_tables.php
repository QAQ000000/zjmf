<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('announce_ments')) {
            Schema::create('announce_ments', static function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('parentid')->default(0);
                $table->unsignedInteger('date')->default(0);
                $table->string('title')->default('');
                $table->mediumText('announcement');
                $table->unsignedTinyInteger('hidden')->default(0);
                $table->string('language', 32)->default('');
                $table->unsignedInteger('create_time')->default(0);
                $table->unsignedInteger('update_time')->default(0);
                $table->index(['parentid', 'language'], 'idx_announce_parent_language');
            });
        }

        if (!Schema::hasTable('remark')) {
            Schema::create('remark', static function (Blueprint $table): void {
                $table->increments('id');
                $table->text('remark');
                $table->unsignedTinyInteger('stick')->default(0);
                $table->unsignedInteger('uid')->default(0);
                $table->unsignedInteger('admin_id')->default(0);
                $table->unsignedInteger('create_time')->default(0);
                $table->index(['stick', 'id'], 'idx_remark_stick_id');
            });
        }

        if (!Schema::hasTable('link_types')) {
            Schema::create('link_types', static function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->default('');
            });
        }

        if (!Schema::hasTable('robot_clients')) {
            Schema::create('robot_clients', static function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('uid')->default(0);
                $table->text('qq');
                $table->unsignedInteger('create_time')->default(0);
                $table->unsignedInteger('update_time')->default(0);
                $table->index('uid', 'idx_robot_clients_uid');
            });
        }

        if (!Schema::hasTable('product_divert')) {
            Schema::create('product_divert', static function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('hostid')->default(0);
                $table->string('product_name')->default('');
                $table->string('product_domain')->default('');
                $table->string('product_ip')->default('');
                $table->unsignedInteger('push_userid')->default(0);
                $table->unsignedInteger('pull_userid')->default(0);
                $table->string('push_username')->default('');
                $table->string('pull_username')->default('');
                $table->decimal('push_cost', 10, 2)->default(0);
                $table->decimal('pull_cost', 10, 2)->default(0);
                $table->unsignedInteger('push_invoice_id')->default(0);
                $table->unsignedInteger('pull_invoice_id')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedInteger('create_time')->default(0);
                $table->unsignedInteger('update_time')->default(0);
                $table->unsignedInteger('due_time')->default(0);
                $table->unsignedInteger('end_time')->default(0);
                $table->index(['hostid', 'status'], 'idx_product_divert_host_status');
                $table->index('push_userid', 'idx_product_divert_push_user');
                $table->index('pull_userid', 'idx_product_divert_pull_user');
            });
        }
    }

    public function down(): void
    {
        // Repair migrations also run on deployments which already own these
        // business tables. Roll back the migration ledger without deleting
        // customer data; a subsequent up() safely reuses the existing schema.
    }
};
