<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UpstreamExpiryDatabase
{
    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('auth_rule', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'title', 'app', 'type', 'url', 'language_map'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['pid', 'is_display', 'order', 'status'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('auth_access', function (Blueprint $table): void {
            $table->id();
            $table->integer('role_id');
            $table->integer('rule_id');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            foreach (['user_login', 'user_nickname', 'user_email', 'user_pass', 'mobile', 'signature', 'last_login_ip'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('language')->default('zh-cn');
            $table->integer('user_status')->default(1);
            $table->integer('user_type')->default(1);
            $table->integer('last_login_time')->default(time());
            foreach (['last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'is_receive', 'create_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('auth_role')->default('');
            $table->integer('status')->default(1);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('ticket_department', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('ticket_department_admin', function (Blueprint $table): void {
            $table->integer('admin_id');
            $table->integer('dptid');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            foreach (['create_time', 'description', 'user', 'usertype', 'uid', 'ipaddr', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('message_template', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('sms_operator')->default('fixture');
            $table->integer('range_type');
            $table->integer('status');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('api_type');
            $table->integer('zjmf_api_id');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['productid', 'uid', 'dcimid', 'nextduedate', 'binding_zjmf_api_id'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['domain', 'domainstatus', 'dedicatedip', 'assignedips', 'billingcycle', 'binding_api_type'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'hostname', 'username', 'password', 'type'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('is_resource')->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->string('type');
            $table->string('fieldname');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('relid');
            $table->integer('fieldid');
            $table->string('value');
        });
        DB::table('role')->insert(['id' => 1, 'name' => '超级管理员']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'root', 'user_email' => 'root@example.test', 'user_pass' => cmf_password('OldPassword1')]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'operator']);
        DB::table('user')->insert(['id' => 3, 'user_login' => 'disabled', 'user_status' => 0]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'client-user']);
        foreach ([1, 2] as $id) {
            DB::table('zjmf_finance_api')->insert(['id' => $id, 'name' => "Supplier {$id}", 'hostname' => "https://supplier-{$id}.example.test"]);
        }
        (require base_path('database/migrations/2026_12_02_000001_create_upstream_expiry_monitor.php'))->up();
    }
}
