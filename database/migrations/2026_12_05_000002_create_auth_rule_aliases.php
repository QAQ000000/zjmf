<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('auth_rule_aliases')) {
            Schema::create('auth_rule_aliases', static function (Blueprint $table): void {
                $table->unsignedInteger('old_rule_id')->primary();
                $table->unsignedInteger('canonical_rule_id')->index();
                $table->json('original_rule');
                $table->unsignedInteger('created_at');
            });
        }
    }

    public function down(): void
    {
        // Aliases resolve IDs submitted by pages opened before maintenance.
        // Their archived rules also form part of the migration audit trail.
    }
};
