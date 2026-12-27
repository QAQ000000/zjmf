<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CartPricingTables
{
    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(0);
            $table->boolean('send_close')->default(false);
            foreach (['username', 'defaultgateway', 'phonenumber', 'phone_code'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('¥');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 4)->default(1);
            $table->integer('default')->default(0);
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->text('cart_data');
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['is_truename', 'is_bind_phone', 'clientscount', 'upstream_pid', 'zjmf_api_id',
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'gid', 'groupid', 'upstream_version', 'upstream_price_value'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'auto_setup', 'type', 'upstream_price_type'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(0);
            $table->decimal('msetupfee', 10, 2)->default(0);
            $table->decimal('ontrial', 10, 2)->default(0);
            $table->decimal('ontrialfee', 10, 2)->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder')->default(0);
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('fieldid');
            $table->integer('relid');
            $table->text('value');
            $table->integer('create_time');
        });
        Schema::create('api_user_product', function (Blueprint $table): void {
            foreach (['uid', 'pid', 'ontrial', 'qty'] as $field) {
                $table->integer($field);
            }
        });
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        Schema::create('plugin', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['name', 'title', 'module'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('server_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'serverid', 'regdate', 'nextduedate', 'nextinvoicedate',
                'create_time', 'dcim_os', 'percent_value', 'flag', 'promoid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os',
                'password', 'domain', 'flag_cycle', 'stream_info'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty')->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_groups', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name')->default('');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('option_type')->default(1);
            $table->string('option_name')->default('');
            $table->string('unit')->default('');
            foreach (['hidden', 'order', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate', 'qty_stage', 'linkage_pid', 'linkage_top_pid', 'upgrade'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name')->default('');
            foreach (['hidden', 'sort_order', 'qty_minimum', 'qty_maximum'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'products', 'user'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['code', 'type', 'appliesto', 'cycles', 'requires'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['start_time', 'expiration_time', 'max_times', 'used', 'only_new_client',
                'only_old_client', 'once_per_client', 'requires_exist', 'recurring', 'is_discount', 'one_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->decimal('value', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->text($field)->default('');
            }
            $table->text('payment_status')->default('');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoiceid', 'create_time', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ordernum', 'status', 'payment', 'notes', 'promo_code', 'promo_type', 'promo_value'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'rel_id', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'description', 'description2', 'payment'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('is_receive')->default(0);
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type')->default('');
            $table->integer('menuid')->default(0);
        });
        Schema::create('menus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->text('nav_list')->nullable();
        });
        Schema::create('nav', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('url')->default('');
            $table->string('plugin')->default('');
            $table->integer('nav_type')->default(2);
            $table->text('lang')->default('');
        });
        Schema::create('nav_group', fn (Blueprint $table) => $table->id());
        Schema::create('product_groups', fn (Blueprint $table) => $table->id());
    }
}
