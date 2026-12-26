<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_security_groups', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('uid')->index();
            $table->string('name', 60);
            $table->string('description', 250)->default('');
            $table->json('rules');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('client_security_deployments', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('host_id')->index();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('remote_host_id');
            $table->unsignedBigInteger('group_id')->index();
            $table->unsignedInteger('revision');
            $table->string('remote_name', 48);
            $table->unsignedBigInteger('remote_id')->nullable();
            $table->json('rules');
            $table->json('remote_rule_ids');
            $table->boolean('linked')->default(false);
            $table->string('state', 16)->default('ready');
            $table->string('operation', 16)->default('');
            $table->timestamps();
            $table->unique(['supplier_id', 'remote_id'], 'sg_remote_group');
            $table->unique(['host_id', 'supplier_id', 'remote_host_id', 'group_id', 'revision'], 'sg_version');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_security_deployments');
        Schema::dropIfExists('client_security_groups');
    }
};
