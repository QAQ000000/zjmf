<?php

namespace App\Services\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class LegacyContractSchema
{
    public function ensure(): void
    {
        foreach ($this->definitions() as $name => $define) {
            if (!Schema::hasTable($name)) {
                Schema::create($name, $define);
            }
        }
    }

    public function missingTables(): array
    {
        $missing = [];
        foreach ($this->definitions() as $name => $define) {
            if (!Schema::hasTable($name)) {
                $missing[] = $name;
                continue;
            }
            $blueprint = new Blueprint(DB::connection(), $name, $define);
            $required = array_map(static fn ($column) => $column->name, $blueprint->getColumns());
            $absent = array_udiff($required, Schema::getColumnListing($name), 'strcasecmp');
            if ($absent) {
                throw new RuntimeException("Missing columns in $name: ".implode(', ', $absent));
            }
        }
        return $missing;
    }

    public function verify(): void
    {
        if ($missing = $this->missingTables()) {
            throw new RuntimeException('Missing legacy tables: '.implode(', ', $missing));
        }
    }

    private function definitions(): array
    {
        return [
            'notify_log' => static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->increments('id');
                $table->unsignedInteger('create_time')->default(0);
                $table->string('to', 500)->default('');
                $table->mediumText('message');
                $table->string('type', 20)->default('email');
                $table->string('subject')->default('');
                $table->unsignedInteger('uid')->default(0);
                $table->string('cc', 500)->default('');
                $table->string('bcc', 500)->default('');
                $table->index('create_time', 'idx_notify_log_create_time');
            },
            'certssl_product' => static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';
                $table->integer('id', autoIncrement: true);
                $table->integer('p_id')->default(0);
                $table->string('brand_name')->default('');
                $table->string('brand_type')->default('');
                $table->string('cert_type')->default('');
                $table->integer('rep_csr')->default(1);
                $table->string('algorithm', 100)->default('');
                $table->integer('dcv_token')->default(1);
                $table->string('server_name', 100)->default('');
                $table->index(['p_id', 'server_name'], 'idx_certssl_product_lookup');
            },
            'certssl_orderinfo' => static function (Blueprint $table): void {
                $table->charset = 'utf8';
                $table->collation = 'utf8_unicode_ci';
                $table->increments('id');
                $table->char('year', 5)->nullable();
                $table->string('dcvMethod', 20)->default('dns');
                $table->text('csr');
                $table->string('domainNames')->default('');
                $table->string('lastname', 50)->default('');
                $table->string('firstname', 50)->default('');
                $table->string('position')->default('');
                $table->string('email', 100)->default('');
                $table->string('telephone', 50)->default('');
                $table->string('orgName', 200)->default('');
                $table->string('creditCode', 50)->default('');
                $table->string('country', 100)->default('');
                $table->string('province', 100)->default('');
                $table->string('locality', 100)->default('');
                $table->string('address')->default('');
                $table->string('postalCode', 50)->default('');
                $table->string('joiCountry', 100)->default('');
                $table->string('joiProvince', 100)->default('');
                $table->string('joiLocality', 100)->default('');
                $table->string('registryAddr')->default('');
                $table->string('dateOfIncorporation', 100)->default('');
                $table->string('certID', 100)->default('');
                $table->string('orderNo', 100)->default('');
                $table->integer('hostid')->default(0);
                $table->integer('cert_pid')->default(0);
                $table->integer('cost')->default(0);
                $table->integer('priceDiff')->default(0);
                $table->text('csr_key');
                $table->tinyInteger('is_csr')->default(0);
                $table->integer('issus_time')->nullable()->default(0);
                $table->string('company_phone', 50)->default('');
                $table->string('used_domainNames')->default('');
                $table->integer('certPrepareStatus')->default(0);
                $table->integer('certStatus')->default(0);
                $table->integer('dcvStatus')->default(0);
                $table->enum('isReSignOrder', ['Y', 'N'])->default('N');
                $table->integer('orderStatus')->default(0);
                $table->integer('ovValidationStatus')->default(0);
                $table->integer('evValidationStatus')->default(0);
                $table->string('down_path', 100)->default('');
                $table->integer('due_time')->default(0);
                $table->string('server_name', 100)->default('');
                $table->index('hostid', 'idx_certssl_orderinfo_host');
            },
            'certssl_download' => static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';
                $table->integer('id', autoIncrement: true);
                $table->integer('co_id')->default(0);
                $table->text('certContent');
                $table->text('midCertContent');
                $table->string('notBefore', 20)->default('0');
                $table->string('notAfter', 20)->default('0');
                $table->string('privatekey', 100)->default('');
                $table->integer('create_time')->default(0);
                $table->index('co_id', 'idx_certssl_download_order');
            },
            'admin_menu' => static function (Blueprint $table): void {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->increments('id');
                $table->unsignedInteger('parent_id')->default(0);
                $table->unsignedTinyInteger('type')->default(0);
                $table->unsignedTinyInteger('status')->default(0);
                $table->double('list_order')->default(0);
                $table->string('app', 40)->default('');
                $table->string('controller', 80)->default('');
                $table->string('action', 80)->default('');
                $table->string('param')->default('');
                $table->string('name', 100)->default('');
                $table->string('icon', 100)->default('');
                $table->string('remark')->default('');
                $table->index(['parent_id', 'status', 'list_order'], 'idx_admin_menu_tree');
                $table->index(['app', 'controller', 'action'], 'idx_admin_menu_route');
            },
        ];
    }
}
