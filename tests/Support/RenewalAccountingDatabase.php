<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait RenewalAccountingDatabase
{
    private function createTables(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'use_credit_limit', 'is_cron', 'create_time', 'due_time', 'paid_time', 'update_time', 'delete_time', 'is_delete', 'credit_limit_prepayment'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'total'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['type', 'payment', 'payment_status', 'url', 'notes', 'invoice_num'] as $field) {
                $table->string($field)->default('');
            }
            $table->string('status')->default('Unpaid');
            $table->text('credit_limit_prepayment_invoices')->nullable();
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['invoice_id', 'uid', 'rel_id', 'delete_time', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type');
            $table->string('description')->default('');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('renew_cycle', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'expire_time', 'create_time', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type')->default('normal');
            $table->string('new_cycle')->default('monthly');
            $table->string('status')->default('Pending');
            $table->string('paid')->default('N');
            $table->decimal('new_recurring_amount', 10, 2)->default(10);
        });
        Schema::create('cancel_requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->integer('initiative_renew')->default(1);
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'nextduedate', 'nextinvoicedate', 'dcimid', 'promoid', 'flag'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('billingcycle')->default('monthly');
            $table->string('domainstatus')->default('Active');
            $table->string('domain')->default('fixture');
            $table->string('dedicatedip')->default('');
            $table->string('payment')->default('fixture');
            $table->decimal('amount', 10, 2)->default(10);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('pay_type');
            $table->string('api_type')->default('');
            $table->string('type')->default('');
            $table->string('server_type')->default('');
            $table->integer('server_group')->default(0);
            $table->string('pay_method')->default('prepayment');
            $table->decimal('upstream_price_value', 10, 2)->default(0);
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('active_type_param')->nullable();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'create_time', 'last_execute_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'active_user', 'description'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoiceid')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('credit', 10, 2);
            $table->integer('bill_repayment_period');
            $table->integer('groupid')->default(0);
            $table->string('defaultgateway');
            $table->string('username')->default('fixture');
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            $table->integer('type');
            $table->integer('bates');
            $table->integer('products');
            $table->integer('user');
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoice_id');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount_in', 10, 2)->default(0);
            $table->decimal('amount_out', 10, 2)->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $field) {
                $table->integer($field);
            }
            $table->text('description');
            $table->text('notes');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2);
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('dcim_buy_record', function (Blueprint $table): void {
            $table->integer('invoiceid');
            $table->integer('status');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_login');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
    }
}
